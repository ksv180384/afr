<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $cards = json_decode(file_get_contents(database_path('data/daily_postcards.json')), true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($cards) {
            foreach (array_chunk($cards, 40) as $batch) {
                DB::table('daily_postcards')->insertOrIgnore($batch);
            }
        });
    }

    public function down(): void
    {
        // The calendar may already contain the administrator's revisions.
    }
};
