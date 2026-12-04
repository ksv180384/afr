<?php

use App\Models\DailyPostcard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            $cards = DB::table('daily_postcards')->get(['day_key', 'transcription']);
            foreach ($cards as $card) {
                $clean = DailyPostcard::cleanTranscription($card->transcription);
                if ($clean !== $card->transcription) {
                    DB::table('daily_postcards')->where('day_key', $card->day_key)
                        ->where('transcription', $card->transcription)->update(['transcription' => $clean]);
                }
            }
        });
    }

    public function down(): void
    {
        // The text remains readable on earlier versions of the site.
    }
};
