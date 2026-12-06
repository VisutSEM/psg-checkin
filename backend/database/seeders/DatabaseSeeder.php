<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = str()->password(16);
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => $password]);
        $admin->role = 'admin';
        $admin->save();

        $this->command->info("Admin password: $password");
    }
}
