# Task 5: Telegram bot and PDF report

All paths are inside `backend/`.

**app/Jobs/SendTelegramMessage.php**
```php
<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

class SendTelegramMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public array $backoff = [10, 30, 60, 120];

    public function __construct(public string $chatId, public string $text) {}

    public function handle(): void
    {
        $token = config('attendance.telegram_token');

        Http::timeout(15)
            ->post("https://api.telegram.org/bot{$token}/sendMessage", ['chat_id' => $this->chatId, 'text' => $this->text])
            ->throw();
    }
}
```

**app/Jobs/SendBranchReport.php**
```php
<?php

namespace App\Jobs;

use App\Models\Attendance;
use App\Models\Branch;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class SendBranchReport implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Queueable;

    public int $tries = 5;
    public array $backoff = [10, 30, 60, 120];
    public int $uniqueFor = 600;

    public function __construct(public int $branchId, public string $date) {}

    public function uniqueId(): string
    {
        return "{$this->branchId}-{$this->date}";
    }

    public function handle(): void
    {
        $branch = Branch::findOrFail($this->branchId);
        $rows = Attendance::with('user')
            ->where('branch_id', $branch->id)
            ->whereDate('work_date', $this->date)
            ->orderBy('check_in_at')
            ->get();

        if ($rows->isEmpty()) {
            return;
        }

        $pdf = new Mpdf([
            'tempDir' => storage_path('app/mpdf'),
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);
        $pdf->WriteHTML(view('reports.attendance', [
            'branch' => $branch,
            'date' => $this->date,
            'rows' => $rows,
        ])->render());

        $token = config('attendance.telegram_token');

        Http::timeout(30)
            ->attach('document', $pdf->Output('', Destination::STRING_RETURN), "PSG-Checkin-{$this->branchId}-{$this->date}.pdf")
            ->post("https://api.telegram.org/bot{$token}/sendDocument", [
                'chat_id' => $branch->telegram_chat_id,
                'caption' => "Attendance report: {$branch->name} ({$this->date})",
            ])
            ->throw();

        DB::table('branch_reports')->updateOrInsert(
            ['branch_id' => $branch->id, 'work_date' => $this->date],
            ['sent_at' => now()]
        );
    }
}
```

**resources/views/reports/attendance.blade.php**
```blade
<h2>PSG-Checkin Attendance Report</h2>
<p>Branch: {{ $branch->name }}<br>Date: {{ $date }}<br>Total staff: {{ $rows->count() }}</p>

<table width="100%" border="1" cellpadding="6" style="border-collapse: collapse">
    <thead>
        <tr><th>#</th><th>Name</th><th>Check-in</th><th>Check-out</th><th>Hours</th></tr>
    </thead>
    <tbody>
    @foreach ($rows as $row)
        <tr>
            <td>{{ $loop->iteration }}</td>
            <td>{{ $row->user->name }}</td>
            <td>{{ $row->check_in_at->format('d/m H:i') }}</td>
            <td>{{ $row->check_out_at?->format('d/m H:i') ?? 'No check-out' }}</td>
            <td>{{ $row->check_out_at ? gmdate('H:i', (int) $row->check_in_at->diffInSeconds($row->check_out_at, true)) : '-' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
```

**routes/console.php** (23:55 fallback for forgotten check-outs)
```php
<?php

use App\Jobs\SendBranchReport;
use App\Models\Attendance;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('attendance:daily-report', function () {
    $date = today()->toDateString();

    foreach (Attendance::whereDate('work_date', $date)->distinct()->pluck('branch_id') as $branchId) {
        $sent = DB::table('branch_reports')->where('branch_id', $branchId)->whereDate('work_date', $date)->exists();
        $open = Attendance::where('branch_id', $branchId)->whereDate('work_date', $date)->whereNull('check_out_at')->exists();

        if (! $sent || $open) {
            SendBranchReport::dispatch((int) $branchId, $date);
        }
    }
})->purpose('Send reports still pending today');

Schedule::command('attendance:daily-report')->dailyAt('23:55');
```

```bash
mkdir -p storage/app/mpdf
php artisan queue:work    # keep running
```

Overnight shifts still open at 23:55 show "No check-out"; an updated report is sent when they check out.
