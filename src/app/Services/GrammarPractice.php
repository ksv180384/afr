<?php

namespace App\Services;

use App\Models\Grammar;
use App\Services\Learning\Validation\CanonicalJson;

class GrammarPractice
{
    public static function recordings(): array
    {
        return array_map('basename', glob(public_path('grammar-audio/*.mp3')) ?: []);
    }

    public static function counts(array $rules): array
    {
        $examples = 0;
        foreach ($rules as $rule) {
            $examples += count($rule['examples']);
        }

        return ['rules' => count($rules), 'examples' => $examples];
    }

    public static function save(Grammar $topic, array $rules, int $revision): int
    {
        $updated = Grammar::whereKey($topic->id)->where('practice_revision', $revision)->update([
            'practice_rules' => json_encode($rules, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'practice_revision' => $revision + 1,
        ]);
        if ($updated) {
            return $revision + 1;
        }

        $topic->refresh();
        abort_unless(CanonicalJson::encode($topic->practice_rules ?? []) === CanonicalJson::encode($rules), 409,
            'Упражнения изменились в другой вкладке. Скопируйте свои правки и обновите страницу.');

        return $topic->practice_revision;
    }
}
