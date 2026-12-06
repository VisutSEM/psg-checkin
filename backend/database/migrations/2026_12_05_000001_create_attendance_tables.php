<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->boolean('is_admin')->default(false));

        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->decimal('latitude', 10, 7);
            $t->decimal('longitude', 10, 7);
            $t->unsignedInteger('radius_m')->default(100);
            $t->string('telegram_chat_id');
            $t->string('qr_secret', 64);
            $t->string('kiosk_key', 64);
            $t->timestamps();
        });

        Schema::create('branch_user', function (Blueprint $t) {
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['branch_id', 'user_id']);
        });

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->date('work_date');
            $t->dateTime('check_in_at');
            $t->dateTime('check_out_at')->nullable();
            $t->decimal('check_in_lat', 10, 7);
            $t->decimal('check_in_lng', 10, 7);
            $t->decimal('check_out_lat', 10, 7)->nullable();
            $t->decimal('check_out_lng', 10, 7)->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'work_date']);
            $t->index(['branch_id', 'work_date']);
        });

        Schema::create('attendance_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->string('result');
            $t->string('reason')->nullable();
            $t->unsignedInteger('distance_m')->nullable();
            $t->timestamps();
        });

        Schema::create('branch_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained();
            $t->date('work_date');
            $t->dateTime('sent_at');
            $t->unique(['branch_id', 'work_date']);
        });
    }

    public function down(): void
    {
        foreach (['branch_reports', 'attendance_logs', 'attendances', 'branch_user', 'branches'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_admin'));
    }
};
