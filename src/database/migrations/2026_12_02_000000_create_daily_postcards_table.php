<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('daily_postcards', function (Blueprint $table) {
            $table->char('day_key', 5)->primary();
            $table->string('category', 80)->nullable();
            $table->text('french');
            $table->text('transcription');
            $table->text('translation');
            $table->text('answer')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_postcards');
    }
};
