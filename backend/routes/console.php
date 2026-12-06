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
