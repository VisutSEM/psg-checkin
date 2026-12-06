# Task 7: Testing

**backend/tests/Feature/AttendanceTest.php**
```php
<?php

namespace Tests\Feature;

use App\Jobs\SendBranchReport;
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

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(today()->setTime(9, 0));

        $this->branch = Branch::create([
            'name' => 'Test', 'latitude' => 13.7563, 'longitude' => 100.5018,
            'radius_m' => 100, 'telegram_chat_id' => '-1',
        ]);
        $user = User::factory()->create();
        $user->branches()->attach($this->branch);
        Sanctum::actingAs($user);
    }

    private function scan(float $latitude = 13.7563)
    {
        return $this->postJson('/api/attendance/scan', [
            'qr' => QrToken::make($this->branch->id, $this->branch->qr_secret, now()->timestamp, 30),
            'latitude' => $latitude,
            'longitude' => 100.5018,
            'accuracy' => 10,
        ]);
    }

    public function test_outside_branch_is_rejected(): void
    {
        $this->scan(13.7663)->assertStatus(422);
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_check_in_then_check_out_sends_report(): void
    {
        $this->scan()->assertOk()->assertJson(['action' => 'check_in']);
        Queue::assertNotPushed(SendBranchReport::class);

        $this->travel(8)->hours();
        $this->scan()->assertOk()->assertJson(['action' => 'check_out']);
        Queue::assertPushed(SendBranchReport::class);
    }

    public function test_expired_qr_is_rejected(): void
    {
        $this->postJson('/api/attendance/scan', [
            'qr' => QrToken::make($this->branch->id, $this->branch->qr_secret, now()->timestamp - 120, 30),
            'latitude' => 13.7563, 'longitude' => 100.5018, 'accuracy' => 10,
        ])->assertStatus(422);
    }
}
```

```bash
cd backend && php artisan test
cd ../frontend && npm run build
```

## Manual checklist
- [ ] Android Chrome and iPhone Safari: camera and GPS prompts work.
- [ ] Outside radius is blocked; GPS denied is blocked.
- [ ] Screenshot of QR fails after 60 seconds.
- [ ] Two staff: report arrives only after both check out.
- [ ] Thai names display correctly in the PDF.
- [ ] `php artisan attendance:daily-report` covers a forgotten check-out.
