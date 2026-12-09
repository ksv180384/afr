<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('learning_sessions', function (Blueprint $table) {
            $table->uuid('dialogue_audio_epoch')->nullable();
            $table->uuid('dialogue_batch_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('learning_sessions', fn (Blueprint $table) => $table->dropColumn(['dialogue_audio_epoch', 'dialogue_batch_id']));
    }
};
