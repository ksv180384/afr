<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('grammars', function (Blueprint $table) {
            $table->json('practice_rules')->nullable();
            $table->unsignedInteger('practice_revision')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('grammars', fn (Blueprint $table) => $table->dropColumn(['practice_rules', 'practice_revision']));
    }
};
