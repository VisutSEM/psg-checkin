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

        if ($rows->isEmpty() || ! filled($branch->telegram_chat_id)) {
            return;
        }

        $total = $rows->count();
        $checkedOut = $rows->whereNotNull('check_out_at')->count();
        $openCount = $total - $checkedOut;
        $earlyCount = $rows->filter(fn ($row) => $row->checkInStatus() === 'early')->count();
        $goodCount = $rows->filter(fn ($row) => $row->checkInStatus() === 'good')->count();
        $lateCount = $rows->filter(fn ($row) => $row->checkInStatus() === 'late')->count();

        $summary = compact('total', 'checkedOut', 'openCount', 'earlyCount', 'goodCount', 'lateCount');

        $tempDir = storage_path('app/mpdf');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $pdf = new Mpdf([
            'tempDir' => $tempDir,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);
        $pdf->WriteHTML(view('reports.attendance', [
            'branch' => $branch,
            'date' => $this->date,
            'rows' => $rows,
            'summary' => $summary,
        ])->render());

        $token = config('attendance.telegram_token');

        Http::timeout(30)
            ->attach('document', $pdf->Output('', Destination::STRING_RETURN), "PSG-Checkin-{$this->branchId}-{$this->date}.pdf")
            ->post("https://api.telegram.org/bot{$token}/sendDocument", [
                'chat_id' => $branch->telegram_chat_id,
                'caption' => "Daily Attendance Report: {$branch->name} ({$this->date})\nTotal users scanned: {$total} (Early: {$earlyCount}, Good: {$goodCount}, Late: {$lateCount})\nChecked out: {$checkedOut} | Pending check-out: {$openCount}",
            ])
            ->throw();

        DB::table('branch_reports')->updateOrInsert(
            ['branch_id' => $branch->id, 'work_date' => $this->date],
            ['sent_at' => now()]
        );
    }
}
