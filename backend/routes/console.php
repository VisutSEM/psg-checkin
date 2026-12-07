<?php

use App\Jobs\SendBranchReport;
use App\Models\Attendance;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('attendance:daily-report {--pending : Only send branches without a sent report or with open check-outs}', function () {
    $date = today()->toDateString();
    $pendingOnly = (bool) $this->option('pending');

    foreach (Attendance::whereDate('work_date', $date)->distinct()->pluck('branch_id') as $branchId) {
        if ($pendingOnly) {
            $sent = DB::table('branch_reports')->where('branch_id', $branchId)->whereDate('work_date', $date)->exists();
            $open = Attendance::where('branch_id', $branchId)->whereDate('work_date', $date)->whereNull('check_out_at')->exists();

            if ($sent && ! $open) {
                continue;
            }
        }

        SendBranchReport::dispatch((int) $branchId, $date);
    }
})->purpose('Send daily attendance PDF reports for all branches with scans today');

Schedule::command('attendance:daily-report')->dailyAt(config('attendance.daily_report_time', '17:30'));
