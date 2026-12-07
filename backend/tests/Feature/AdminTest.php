<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private function actingRole(string $role): User
    {
        $user = User::factory()->create();
        $user->role = $role;
        $user->save();
        Sanctum::actingAs($user);

        return $user;
    }

    private function payload(string $role, array $overrides = []): array
    {
        return array_merge([
            'name' => 'New', 'email' => 'new@example.com', 'password' => 'secret-123',
            'role' => $role, 'is_active' => true, 'branch_ids' => [],
        ], $overrides);
    }

    public function test_staff_cannot_open_admin(): void
    {
        $this->actingRole('staff');
        $this->getJson('/api/admin/users')->assertForbidden();
    }

    public function test_hr_cannot_create_hr_or_branch(): void
    {
        $this->actingRole('hr');
        $this->postJson('/api/admin/users', $this->payload('hr'))->assertStatus(422);
        $this->postJson('/api/admin/branches', [])->assertForbidden();
    }

    public function test_admin_can_create_hr(): void
    {
        $this->actingRole('admin');
        $this->postJson('/api/admin/users', $this->payload('hr'))->assertSuccessful();
        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'role' => 'hr']);
    }

    public function test_hr_can_manage_staff_and_view_branches_without_kiosk_key(): void
    {
        $branch = Branch::create([
            'name' => 'Silom', 'latitude' => 13.729, 'longitude' => 100.53,
            'radius_m' => 100, 'telegram_chat_id' => '-1001',
        ]);

        $this->actingRole('hr');

        $branches = $this->getJson('/api/admin/branches')->assertOk()->json();
        $this->assertCount(1, $branches);
        $this->assertArrayNotHasKey('kiosk_key', $branches[0]);

        $staff = $this->postJson('/api/admin/users', $this->payload('staff', [
            'email' => 'staff1@example.com',
            'position' => 'Software Developer',
            'branch_ids' => [$branch->id],
        ]))->assertCreated()->assertJson(['position' => 'Software Developer'])->json();

        $this->putJson("/api/admin/users/{$staff['id']}", [
            'name' => 'Updated Staff',
            'email' => 'staff1@example.com',
            'password' => '',
            'role' => 'staff',
            'is_active' => false,
            'branch_ids' => [],
        ])->assertOk()->assertJson(['name' => 'Updated Staff', 'is_active' => false]);
    }

    public function test_inactive_user_cannot_login_and_deactivation_revokes_tokens(): void
    {
        $staff = User::factory()->create(['password' => 'secret-123']);
        $token = $staff->createToken('pwa')->plainTextToken;
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->actingRole('admin');
        $this->putJson("/api/admin/users/{$staff->id}", [
            'name' => $staff->name,
            'email' => $staff->email,
            'password' => '',
            'role' => 'staff',
            'is_active' => false,
            'branch_ids' => [],
        ])->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->postJson('/api/login', ['email' => $staff->email, 'password' => 'secret-123'])
            ->assertStatus(422);
    }

    public function test_admin_can_reset_kiosk_key_and_secret(): void
    {
        $branch = Branch::create([
            'name' => 'Asok', 'latitude' => 13.737, 'longitude' => 100.56,
            'radius_m' => 100, 'telegram_chat_id' => '-1002',
        ]);
        $oldKey = $branch->kiosk_key;
        $oldSecret = $branch->qr_secret;

        $this->actingRole('admin');
        $updated = $this->postJson("/api/admin/branches/{$branch->id}/reset-kiosk")
            ->assertOk()
            ->json();

        $this->assertNotEquals($oldKey, $updated['kiosk_key']);
        $this->assertNotEquals($oldSecret, $branch->fresh()->qr_secret);

        $this->withHeaders(['X-Kiosk-Key' => $oldKey])->getJson("/api/kiosk/{$branch->id}/qr")->assertForbidden();
        $this->withHeaders(['X-Kiosk-Key' => $updated['kiosk_key']])->getJson("/api/kiosk/{$branch->id}/qr")->assertOk();
    }

    public function test_staff_and_hr_can_login_with_phone_and_admin_can_upload_and_remove_avatar(): void
    {
        Storage::fake('public');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $file = UploadedFile::fake()->createWithContent('avatar.png', $png);

        $this->actingRole('admin');

        $created = $this->post('/api/admin/users', [
            'name' => 'Dev HR',
            'email' => 'hrdev@example.com',
            'phone' => '012-345-678',
            'password' => 'secret-123',
            'position' => 'Software Developer',
            'role' => 'hr',
            'is_active' => '1',
            'avatar' => $file,
        ], ['Accept' => 'application/json'])->assertCreated()->json();

        $this->assertSame('012345678', $created['phone']);
        $this->assertNotNull($created['avatar_url']);
        Storage::disk('public')->assertExists('avatars/' . basename($created['avatar_url']));

        // Serve avatar over API route
        $this->get($created['avatar_url'])->assertOk();

        // Duplicate phone number is rejected
        $this->postJson('/api/admin/users', $this->payload('staff', [
            'email' => 'dup@example.com',
            'phone' => '012 345 678',
        ]))->assertStatus(422);

        // Login by phone (with or without dashes) works and /api/me returns avatar_url
        $login = $this->postJson('/api/login', [
            'login' => '012 345 678',
            'password' => 'secret-123',
        ])->assertOk()->json();

        $this->assertSame('hr', $login['role']);
        $this->app['auth']->forgetGuards();
        $this->withToken($login['token'])->getJson('/api/me')
            ->assertOk()
            ->assertJson([
                'role' => 'hr',
                'position' => 'Software Developer',
                'avatar_url' => $created['avatar_url'],
            ]);

        // Remove avatar via update
        $this->actingRole('admin');
        $updated = $this->post("/api/admin/users/{$created['id']}", [
            '_method' => 'PUT',
            'name' => 'Dev HR',
            'email' => 'hrdev@example.com',
            'phone' => '012345678',
            'position' => 'Software Developer',
            'role' => 'hr',
            'is_active' => '1',
            'remove_avatar' => '1',
        ], ['Accept' => 'application/json'])->assertOk()->json();

        $this->assertNull($updated['avatar_url']);
        Storage::disk('public')->assertMissing('avatars/' . basename($created['avatar_url']));
    }
}
