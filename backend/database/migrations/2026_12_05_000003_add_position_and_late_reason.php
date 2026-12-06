<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('position')->nullable());
        Schema::table('attendances', fn (Blueprint $t) => $t->string('late_reason', 500)->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('position'));
        Schema::table('attendances', fn (Blueprint $t) => $t->dropColumn('late_reason'));
    }
};
