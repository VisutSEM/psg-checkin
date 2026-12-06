<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['work_date' => 'date:Y-m-d', 'check_in_at' => 'datetime', 'check_out_at' => 'datetime'];
    }

    public function checkInStatus(): string
    {
        $earlyBefore = $this->check_in_at->copy()->setTimeFromTimeString(config('attendance.work_start', '08:00'));
        $lateFrom = $this->check_in_at->copy()->setTimeFromTimeString(config('attendance.late_at', '08:16'));

        if ($this->check_in_at->lt($earlyBefore)) {
            return 'early';
        }

        return $this->check_in_at->lt($lateFrom) ? 'good' : 'late';
    }

    public function checkOutStatus(): ?string
    {
        if (! $this->check_out_at) {
            return null;
        }

        $workEnd = $this->check_out_at->copy()->setTimeFromTimeString(config('attendance.work_end', '17:00'));

        return $this->check_out_at->lt($workEnd) ? 'early' : 'good';
    }

    public function punctualityDuration(): ?string
    {
        $status = $this->checkInStatus();
        if ($status === 'good') {
            return null;
        }

        $workStart = $this->check_in_at->copy()->setTimeFromTimeString(config('attendance.work_start', '08:00'));
        $minutes = (int) round($workStart->diffInMinutes($this->check_in_at->copy()->startOfMinute(), true));
        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        if ($hours > 0 && $mins > 0) {
            return "{$hours}h {$mins}m";
        }

        return $hours > 0 ? "{$hours}h" : "{$mins}m";
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}
