<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('learning_session_dialogues', function (Blueprint $table) {
            $table->foreignId('session_id')->primary()->constrained('learning_sessions')->cascadeOnDelete();
            $table->foreignUuid('media_id')->constrained('learning_media')->restrictOnDelete();
            $table->text('text');
            $table->json('word_starts_ms');
            $table->uuid('revision');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_session_dialogues');
    }
};
