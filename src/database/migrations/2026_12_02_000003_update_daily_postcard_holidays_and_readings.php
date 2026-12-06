<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $catalog = json_decode(file_get_contents(database_path('data/daily_postcards.json')), true, flags: JSON_THROW_ON_ERROR);
        $original = json_decode(file_get_contents(database_path('data/daily_postcards_original_sha256.json')), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($catalog, $original) {
            $stored = DB::table('daily_postcards')->lockForUpdate()->get()->keyBy('day_key');
            foreach ($catalog as $card) {
                $day = $card['day_key'];
                $row = $stored->get($day);
                if (! $row) {
                    continue;
                }

                // Holiday stories replace the whole card. On other dates an edited translation can stay.
                $holiday = isset($original['holidays'][$day]);
                if (! $holiday && $card['french'] !== $row->french) {
                    // This update only replaces the reading. A later edition may have a different French text.
                    continue;
                }
                $fields = $holiday ? ['category', 'french', 'transcription', 'translation', 'answer'] : ['french', 'transcription'];
                $values = array_map(fn ($field) => $row->$field, $fields);
                $hash = hash('sha256', json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                $expected = $original['holidays'][$day] ?? $original['transcriptions'][$day] ?? null;
                if ($hash === $expected) {
                    $changes = $holiday ? array_intersect_key($card, array_flip($fields)) : ['transcription' => $card['transcription']];
                    DB::table('daily_postcards')->where('day_key', $day)->update($changes);
                }
            }
        });
    }

    public function down(): void
    {
        // Rolling back the application must not overwrite subsequent editorial work.
    }
};
