<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('attendance.admin_email');
        $password = config('attendance.admin_password');

        $admin = User::firstOrNew(['email' => $email]);
        $admin->name = 'Admin';
        $admin->password = $password;
        $admin->role = 'admin';
        $admin->is_active = true;
        $admin->save();

        $this->command->info("Admin seeded: $email");
    }
}
