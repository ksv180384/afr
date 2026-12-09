<?php

use Database\Seeders\GrammarPracticeSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        (new GrammarPracticeSeeder())->run();
    }

    public function down(): void
    {
        // Edited exercises belong to the topic until the practice columns are rolled back.
    }
};
