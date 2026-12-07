<?php

return [
    'telegram_token' => env('TELEGRAM_BOT_TOKEN'),
    'max_accuracy_m' => (int) env('GPS_MAX_ACCURACY_M', 50),
    'max_shift_hours' => 20,
    'work_start' => env('ATTENDANCE_WORK_START', '08:00'),
    'late_at' => env('ATTENDANCE_LATE_AT', '08:16'),
    'work_end' => env('ATTENDANCE_WORK_END', '17:00'),
    'daily_report_time' => env('ATTENDANCE_REPORT_TIME', '17:30'),
    'admin_email' => env('ADMIN_EMAIL', 'adminpsg@gmail.com'),
    'admin_password' => env('ADMIN_PASSWORD', 'psgadmin'),
];
