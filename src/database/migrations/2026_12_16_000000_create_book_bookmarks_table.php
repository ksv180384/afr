<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 100);
            $table->unique(['user_id', 'slug']);
            // Clearing the position keeps its revision so older devices cannot restore it.
            $table->unsignedSmallInteger('chapter_number')->nullable();
            $table->unsignedInteger('position_ms')->nullable();
            $table->unsignedInteger('revision');
            $table->char('writer', 32);
            $table->unsignedInteger('sequence');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_bookmarks');
    }
};
