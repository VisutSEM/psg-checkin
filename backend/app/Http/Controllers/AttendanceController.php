<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Services\AttendanceService;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function me(Request $request)
    {
        $today = Attendance::where('user_id', $request->user()->id)->whereDate('work_date', today())->first();

        return [
            'name' => $request->user()->name,
            'role' => $request->user()->role,
            'position' => $request->user()->position,
            'avatar_url' => $request->user()->avatar_url,
            'today' => $today,
            'status' => $today?->checkInStatus(),
            'check_out_status' => $today?->checkOutStatus(),
        ];
    }

    public function scan(Request $request, AttendanceService $service)
    {
        return $service->scan($request->user(), $request->validate([
            'qr' => 'required|string|max:200',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'accuracy' => 'required|numeric|min:0',
            'reason' => 'nullable|string|max:500',
        ]));
    }
}
