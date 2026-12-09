<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dateTime('practice_retention_since')->nullable()->index();
            $table->unsignedInteger('practice_reset_version')->default(0);
        });

        // Historical sessions expire, so they cannot prove six months of absence.
        DB::table('users')->whereNull('practice_retention_since')->update(['practice_retention_since' => now('UTC')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['practice_retention_since']);
            $table->dropColumn(['practice_retention_since', 'practice_reset_version']);
        });
    }
};
