<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('learning_sessions', fn (Blueprint $table) => $table->text('dialogue_draft_text')->nullable());
    }

    public function down(): void
    {
        Schema::table('learning_sessions', fn (Blueprint $table) => $table->dropColumn('dialogue_draft_text'));
    }
};
