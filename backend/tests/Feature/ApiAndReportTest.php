<?php

namespace Tests\Feature;

use App\Jobs\SendBranchReport;
use App\Jobs\SendTelegramMessage;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiAndReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_me_and_logout_flow(): void
    {
        $branch = Branch::create([
            'name' => 'HQ', 'latitude' => 13.7563, 'longitude' => 100.5018,
            'radius_m' => 100, 'telegram_chat_id' => '-1001',
        ]);
        $user = User::factory()->create(['password' => 'secret1234']);
        $user->branches()->attach($branch);

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertStatus(422);

        $login = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'secret1234'])
            ->assertOk()
            ->json();

        $this->assertSame('staff', $login['role']);

        $this->withToken($login['token'])->getJson('/api/me')
            ->assertOk()
            ->assertJson(['name' => $user->name, 'role' => 'staff', 'today' => null]);

        $this->withToken($login['token'])->postJson('/api/logout')
            ->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_kiosk_qr_requires_valid_key_and_produces_scannable_qr(): void
    {
        Queue::fake();
        $branch = Branch::create([
            'name' => 'Branch A', 'latitude' => 13.7563, 'longitude' => 100.5018,
            'radius_m' => 100, 'telegram_chat_id' => '-1002',
        ]);
        $user = User::factory()->create();
        $user->branches()->attach($branch);

        $this->getJson("/api/kiosk/{$branch->id}/qr")->assertForbidden();
        $this->withHeaders(['X-Kiosk-Key' => 'wrong-key'])->getJson("/api/kiosk/{$branch->id}/qr")->assertForbidden();

        $qr = $this->withHeaders(['X-Kiosk-Key' => $branch->kiosk_key])
            ->getJson("/api/kiosk/{$branch->id}/qr")
            ->assertOk()
            ->assertJson(['branch' => 'Branch A'])
            ->json('qr');

        Sanctum::actingAs($user);
        $this->postJson('/api/attendance/scan', [
            'qr' => $qr,
            'latitude' => 13.7563,
            'longitude' => 100.5018,
            'accuracy' => 10,
        ])->assertOk()->assertJson(['action' => 'check_in', 'branch' => 'Branch A']);
    }

    public function test_admin_endpoints_enforce_roles_and_manage_records(): void
    {
        $staff = User::factory()->create();
        Sanctum::actingAs($staff);

        $this->postJson('/api/admin/branches', [
            'name' => 'Blocked', 'latitude' => 13.75, 'longitude' => 100.5,
            'radius_m' => 100, 'telegram_chat_id' => '-100',
        ])->assertForbidden();

        $admin = User::factory()->create();
        $admin->role = 'admin';
        $admin->save();
        Sanctum::actingAs($admin);

        $created = $this->postJson('/api/admin/branches', [
            'name' => 'Chiang Mai', 'latitude' => 18.7883, 'longitude' => 98.9853,
            'radius_m' => 150, 'telegram_chat_id' => '-100999',
        ])->assertCreated()->json();

        $this->assertNotEmpty($created['kiosk_key']);

        $this->putJson("/api/admin/branches/{$created['id']}", [
            'name' => 'Chiang Mai Main', 'latitude' => 18.7883, 'longitude' => 98.9853,
            'radius_m' => 200, 'telegram_chat_id' => '-100999',
        ])->assertOk()->assertJson(['name' => 'Chiang Mai Main', 'radius_m' => 200]);

        $newStaff = $this->postJson('/api/admin/users', [
            'name' => 'สมหญิง ใจดี',
            'email' => 'somying@example.com',
            'password' => 'password123',
            'role' => 'staff',
            'is_active' => true,
            'branch_ids' => [$created['id']],
        ])->assertCreated()->json();

        $this->assertCount(1, $newStaff['branches']);

        $attendance = Attendance::create([
            'user_id' => $newStaff['id'],
            'branch_id' => $created['id'],
            'work_date' => today(),
            'check_in_at' => today()->setTime(9, 0),
            'check_in_lat' => 18.7883,
            'check_in_lng' => 98.9853,
        ]);

        $this->putJson("/api/admin/attendances/{$attendance->id}", [
            'check_out_at' => today()->setTime(8, 30)->toDateTimeString(),
        ])->assertStatus(422);

        $this->putJson("/api/admin/attendances/{$attendance->id}", [
            'check_out_at' => today()->setTime(18, 0)->toDateTimeString(),
        ])->assertOk();

        $this->assertNotNull($attendance->fresh()->check_out_at);
    }

    public function test_telegram_jobs_send_message_and_thai_pdf_report(): void
    {
        config(['attendance.telegram_token' => 'test-bot-token']);
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true], 200)]);

        $branch = Branch::create([
            'name' => 'สาขากรุงเทพ', 'latitude' => 13.7563, 'longitude' => 100.5018,
            'radius_m' => 100, 'telegram_chat_id' => '-100888',
        ]);
        $user = User::factory()->create(['name' => 'สมชาย ใจดี']);

        Attendance::create([
            'user_id' => $user->id,
            'branch_id' => $branch->id,
            'work_date' => today(),
            'check_in_at' => today()->setTime(9, 0),
            'check_out_at' => today()->setTime(17, 30),
            'check_in_lat' => 13.7563,
            'check_in_lng' => 100.5018,
            'check_out_lat' => 13.7563,
            'check_out_lng' => 100.5018,
        ]);

        (new SendTelegramMessage($branch->telegram_chat_id, 'Test alert'))->handle();
        (new SendBranchReport($branch->id, today()->toDateString()))->handle();

        Http::assertSent(fn ($req) => str_contains($req->url(), '/bottest-bot-token/sendMessage')
            && $req['chat_id'] === '-100888');

        Http::assertSent(fn ($req) => str_contains($req->url(), '/bottest-bot-token/sendDocument')
            && $req->isMultipart()
            && str_contains($req->body(), 'Total users scanned: 1')
            && str_contains($req->body(), '%PDF-'));

        $this->assertDatabaseHas('branch_reports', [
            'branch_id' => $branch->id,
            'work_date' => today()->toDateString(),
        ]);
    }

    public function test_daily_report_command_dispatches_only_pending_or_open_branches(): void
    {
        Queue::fake();

        $pendingBranch = Branch::create([
            'name' => 'Pending', 'latitude' => 13.75, 'longitude' => 100.5,
            'radius_m' => 100, 'telegram_chat_id' => '-101',
        ]);
        $doneBranch = Branch::create([
            'name' => 'Done', 'latitude' => 13.75, 'longitude' => 100.5,
            'radius_m' => 100, 'telegram_chat_id' => '-102',
        ]);

        $u1 = User::factory()->create();
        $u2 = User::factory()->create();

        // Pending branch has an open attendance without a sent report.
        Attendance::create([
            'user_id' => $u1->id, 'branch_id' => $pendingBranch->id,
            'work_date' => today(), 'check_in_at' => today()->setTime(9, 0),
            'check_in_lat' => 13.75, 'check_in_lng' => 100.5,
        ]);

        // Done branch has closed attendance and report already sent.
        Attendance::create([
            'user_id' => $u2->id, 'branch_id' => $doneBranch->id,
            'work_date' => today(), 'check_in_at' => today()->setTime(9, 0),
            'check_out_at' => today()->setTime(17, 0),
            'check_in_lat' => 13.75, 'check_in_lng' => 100.5,
            'check_out_lat' => 13.75, 'check_out_lng' => 100.5,
        ]);
        DB::table('branch_reports')->insert([
            'branch_id' => $doneBranch->id,
            'work_date' => today()->toDateString(),
            'sent_at' => now(),
        ]);

        $this->artisan('attendance:daily-report --pending')->assertExitCode(0);

        Queue::assertPushed(SendBranchReport::class, fn ($job) => $job->branchId === $pendingBranch->id);
        Queue::assertNotPushed(SendBranchReport::class, fn ($job) => $job->branchId === $doneBranch->id);

        // Full daily run (scheduled at 17:30) includes every branch with scans today.
        $this->artisan('attendance:daily-report')->assertExitCode(0);

        Queue::assertPushed(SendBranchReport::class, fn ($job) => $job->branchId === $doneBranch->id);
    }
}
