<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class GrammarPracticeSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach (range(1, 15) as $topicId) {
                $rules = File::json(resource_path("grammar/{$topicId}.json"), JSON_THROW_ON_ERROR);
                DB::table('grammars')->where('id', $topicId)->whereNull('practice_rules')
                    ->update(['practice_rules' => json_encode($rules, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            }
        });
    }
}
