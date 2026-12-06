<?php

namespace Tests\Feature;

use App\Jobs\SendBranchReport;
use App\Jobs\SendTelegramMessage;
use App\Models\Branch;
use App\Models\User;
use App\Support\QrToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(today()->setTime(9, 0));

        $this->branch = Branch::create([
            'name' => 'Test', 'latitude' => 13.7563, 'longitude' => 100.5018,
            'radius_m' => 100, 'telegram_chat_id' => '-1',
        ]);
        $this->user = User::factory()->create();
        $this->user->branches()->attach($this->branch);
        Sanctum::actingAs($this->user);
    }

    private function scan(float $latitude = 13.7563, ?Branch $branch = null, float $accuracy = 10, ?string $reason = null)
    {
        $target = $branch ?? $this->branch;

        return $this->postJson('/api/attendance/scan', [
            'qr' => QrToken::make($target->id, $target->qr_secret),
            'latitude' => $latitude,
            'longitude' => 100.5018,
            'accuracy' => $accuracy,
            'reason' => $reason,
        ]);
    }

    public function test_outside_branch_is_rejected(): void
    {
        $this->scan(13.7663)->assertStatus(422);
        $this->assertDatabaseCount('attendances', 0);
        $this->assertDatabaseHas('attendance_logs', [
            'user_id' => $this->user->id,
            'branch_id' => $this->branch->id,
            'result' => 'rejected',
            'reason' => 'Outside branch',
        ]);
    }

    public function test_check_in_then_check_out_sends_report(): void
    {
        $this->scan()->assertOk()->assertJson(['action' => 'check_in', 'status' => 'late']);
        Queue::assertPushed(SendTelegramMessage::class, fn ($job) => $job->text === "{$this->user->name} checked in 🔴 Late 1h\nBranch: Test\nReason: -");
        Queue::assertNotPushed(SendBranchReport::class);

        $this->travel(8)->hours();
        $this->scan()->assertOk()->assertJson(['action' => 'check_out', 'status' => 'good']);
        Queue::assertPushed(SendTelegramMessage::class, fn ($job) => $job->text === "{$this->user->name} checked out 🔵 Good\nBranch: Test");
        Queue::assertPushed(SendBranchReport::class, 1);
    }

    public function test_early_check_out_before_five_pm_reports_early(): void
    {
        $this->travelTo(today()->setTime(8, 0));
        $this->scan()->assertOk()->assertJson(['action' => 'check_in', 'status' => 'good']);

        $this->travelTo(today()->setTime(16, 30));
        $this->scan()->assertOk()->assertJson(['action' => 'check_out', 'status' => 'early']);
        Queue::assertPushed(SendTelegramMessage::class, fn ($job) => $job->text === "{$this->user->name} checked out 🟠 Early\nBranch: Test");
    }

    public function test_check_in_punctuality_early_good_and_late_thresholds(): void
    {
        // 07:48 -> Early 12m (green) with Position
        $earlyUser = User::factory()->create(['position' => 'Barista']);
        $earlyUser->branches()->attach($this->branch);
        Sanctum::actingAs($earlyUser);
        $this->travelTo(today()->setTime(7, 48));
        $this->scan()->assertOk()->assertJson(['action' => 'check_in', 'status' => 'early']);
        Queue::assertPushed(SendTelegramMessage::class, fn ($job) => $job->text === "{$earlyUser->name} checked in 🟢 Early 12m\nPosition: Barista\nBranch: Test");

        // Exactly 08:00 -> Good (blue) with Position
        $goodAtEight = User::factory()->create(['position' => 'Cashier']);
        $goodAtEight->branches()->attach($this->branch);
        Sanctum::actingAs($goodAtEight);
        $this->travelTo(today()->setTime(8, 0));
        $this->scan()->assertOk()->assertJson(['action' => 'check_in', 'status' => 'good']);
        Queue::assertPushed(SendTelegramMessage::class, fn ($job) => $job->text === "{$goodAtEight->name} checked in 🔵 Good\nPosition: Cashier\nBranch: Test");

        // 08:15 -> still Good (blue)
        $goodAtFifteen = User::factory()->create();
        $goodAtFifteen->branches()->attach($this->branch);
        Sanctum::actingAs($goodAtFifteen);
        $this->travelTo(today()->setTime(8, 15));
        $this->scan()->assertOk()->assertJson(['action' => 'check_in', 'status' => 'good']);
        Queue::assertPushed(SendTelegramMessage::class, fn ($job) => $job->text === "{$goodAtFifteen->name} checked in 🔵 Good\nBranch: Test");

        // 13:56 -> Late 5h 56m (red) with Position and Reason
        $late = User::factory()->create(['position' => 'Software Developer']);
        $late->branches()->attach($this->branch);
        Sanctum::actingAs($late);
        $this->travelTo(today()->setTime(13, 56));
        $this->scan(reason: 'Traffic jam')->assertOk()->assertJson(['action' => 'check_in', 'status' => 'late']);
        Queue::assertPushed(SendTelegramMessage::class, fn ($job) => $job->text === "{$late->name} checked in 🔴 Late 5h 56m\nPosition: Software Developer\nBranch: Test\nReason: Traffic jam");
    }

    public function test_invalid_qr_is_rejected(): void
    {
        $this->postJson('/api/attendance/scan', [
            'qr' => "{$this->branch->id}.forged-signature",
            'latitude' => 13.7563, 'longitude' => 100.5018, 'accuracy' => 10,
        ])->assertStatus(422);
    }

    public function test_branch_qr_does_not_expire_over_time(): void
    {
        $staticQr = QrToken::make($this->branch->id, $this->branch->qr_secret);

        $this->travel(30)->days();

        $this->postJson('/api/attendance/scan', [
            'qr' => $staticQr,
            'latitude' => 13.7563, 'longitude' => 100.5018, 'accuracy' => 10,
        ])->assertOk()->assertJson(['action' => 'check_in']);
    }

    public function test_reset_kiosk_invalidates_previous_branch_qr(): void
    {
        $oldQr = QrToken::make($this->branch->id, $this->branch->qr_secret);

        $this->branch->forceFill(['qr_secret' => bin2hex(random_bytes(32))])->save();

        $this->postJson('/api/attendance/scan', [
            'qr' => $oldQr,
            'latitude' => 13.7563, 'longitude' => 100.5018, 'accuracy' => 10,
        ])->assertStatus(422);

        $this->scan()->assertOk()->assertJson(['action' => 'check_in']);
    }

    public function test_unassigned_branch_is_rejected(): void
    {
        $other = Branch::create([
            'name' => 'Other', 'latitude' => 13.7563, 'longitude' => 100.5018,
            'radius_m' => 100, 'telegram_chat_id' => '-2',
        ]);

        $this->scan(branch: $other)->assertStatus(422);
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_weak_gps_accuracy_is_rejected(): void
    {
        $this->scan(accuracy: 80)->assertStatus(422);
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_must_check_out_at_same_branch_and_after_one_minute(): void
    {
        $other = Branch::create([
            'name' => 'Other', 'latitude' => 13.7563, 'longitude' => 100.5018,
            'radius_m' => 100, 'telegram_chat_id' => '-2',
        ]);
        $this->user->branches()->attach($other);

        $this->scan()->assertOk();

        // Immediate double scan (< 1 minute) is rejected.
        $this->travel(30)->seconds();
        $this->scan()->assertStatus(422);

        // Checking out at a different branch is rejected.
        $this->travel(1)->hours();
        $this->scan(branch: $other)->assertStatus(422);
    }

    public function test_cannot_check_in_twice_on_same_work_day(): void
    {
        $this->scan()->assertOk();
        $this->travel(8)->hours();
        $this->scan()->assertOk();

        $this->travel(1)->hours();
        $this->scan()->assertStatus(422);
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_report_sent_only_after_last_staff_checks_out(): void
    {
        $secondUser = User::factory()->create();
        $secondUser->branches()->attach($this->branch);

        // Staff 1 and Staff 2 check in.
        $this->scan()->assertOk();
        Sanctum::actingAs($secondUser);
        $this->scan()->assertOk();

        // Staff 1 checks out: Staff 2 is still open, so no report yet.
        $this->travel(8)->hours();
        Sanctum::actingAs($this->user);
        $this->scan()->assertOk();
        Queue::assertNotPushed(SendBranchReport::class);

        // Staff 2 checks out: nobody left open, so report is dispatched.
        Sanctum::actingAs($secondUser);
        $this->scan()->assertOk();
        Queue::assertPushed(SendBranchReport::class, 1);
    }
}
