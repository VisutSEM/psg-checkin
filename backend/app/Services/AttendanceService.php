<?php

namespace App\Services;

use App\Jobs\SendBranchReport;
use App\Jobs\SendTelegramMessage;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\User;
use App\Support\Geo;
use App\Support\QrToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public function scan(User $user, array $data): array
    {
        $branch = Branch::find((int) strtok($data['qr'], '.'));

        if (! $branch || ! QrToken::valid($data['qr'], $branch->id, $branch->qr_secret)) {
            $this->reject($user, null, 'QR code invalid');
        }
        if (! $user->branches()->whereKey($branch->id)->exists()) {
            $this->reject($user, $branch, 'You are not assigned to this branch');
        }
        if ($data['accuracy'] > config('attendance.max_accuracy_m')) {
            $this->reject($user, $branch, 'GPS signal too weak, please retry');
        }

        $distance = (int) round(Geo::distance($data['latitude'], $data['longitude'], (float) $branch->latitude, (float) $branch->longitude));
        if ($distance > $branch->radius_m) {
            $this->reject($user, $branch, 'Outside branch', $distance);
        }

        [$action, $attendance] = DB::transaction(function () use ($user, $branch, $data, $distance) {
            // Lock the user row so a double tap cannot create two records.
            User::whereKey($user->id)->lockForUpdate()->first();

            $open = Attendance::where('user_id', $user->id)
                ->whereNull('check_out_at')
                ->where('check_in_at', '>=', now()->subHours(config('attendance.max_shift_hours')))
                ->latest('check_in_at')
                ->first();

            if ($open) {
                if ($open->branch_id !== $branch->id) {
                    $this->fail('Check out at the branch where you checked in');
                }
                if ($open->check_in_at->gt(now()->subMinute())) {
                    $this->fail('You just checked in');
                }
                $open->update([
                    'check_out_at' => now(),
                    'check_out_lat' => $data['latitude'],
                    'check_out_lng' => $data['longitude'],
                ]);
                $result = ['check_out', $open];
            } else {
                if (Attendance::where('user_id', $user->id)->whereDate('work_date', today())->exists()) {
                    $this->fail('Attendance already completed today');
                }
                $result = ['check_in', Attendance::create([
                    'user_id' => $user->id,
                    'branch_id' => $branch->id,
                    'work_date' => today(),
                    'check_in_at' => now(),
                    'check_in_lat' => $data['latitude'],
                    'check_in_lng' => $data['longitude'],
                    'late_reason' => isset($data['reason']) && trim($data['reason']) !== '' ? trim($data['reason']) : null,
                ])];
            }

            $this->log($user, $branch, $result[0], null, $distance);

            return $result;
        });

        $status = $action === 'check_in' ? $attendance->checkInStatus() : $attendance->checkOutStatus();
        SendTelegramMessage::dispatch(
            $branch->telegram_chat_id,
            $this->formatTelegramAlert($action, $status, $user, $branch, $attendance)
        );

        if ($action === 'check_out' && ! Attendance::where('branch_id', $branch->id)
            ->whereDate('work_date', $attendance->work_date)
            ->whereNull('check_out_at')
            ->exists()) {
            SendBranchReport::dispatch($branch->id, $attendance->work_date->toDateString());
        }

        return [
            'action' => $action,
            'status' => $status,
            'branch' => $branch->name,
            'time' => now()->toIso8601String(),
        ];
    }

    private function formatTelegramAlert(string $action, ?string $status, User $user, Branch $branch, Attendance $attendance): string
    {
        if ($action === 'check_out') {
            $badge = $status === 'early' ? '🟠 Early' : '🔵 Good';
            $headline = "{$user->name} checked out {$badge}";
        } elseif ($status === 'early') {
            $headline = "{$user->name} checked in 🟢 Early {$attendance->punctualityDuration()}";
        } elseif ($status === 'good') {
            $headline = "{$user->name} checked in 🔵 Good";
        } else {
            $headline = "{$user->name} checked in 🔴 Late {$attendance->punctualityDuration()}";
        }

        $lines = [$headline];
        if (filled($user->position)) {
            $lines[] = "Position: {$user->position}";
        }
        $lines[] = "Branch: {$branch->name}";

        if ($action === 'check_in' && $status === 'late') {
            $lines[] = 'Reason: ' . ($attendance->late_reason ?? '-');
        }

        return implode("\n", $lines);
    }

    private function reject(User $user, ?Branch $branch, string $reason, ?int $distance = null): never
    {
        $this->log($user, $branch, 'rejected', $reason, $distance);
        $this->fail($reason);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['scan' => $message]);
    }

    private function log(User $user, ?Branch $branch, string $result, ?string $reason, ?int $distance): void
    {
        DB::table('attendance_logs')->insert([
            'user_id' => $user->id,
            'branch_id' => $branch?->id,
            'result' => $result,
            'reason' => $reason,
            'distance_m' => $distance,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
