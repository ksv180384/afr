<?php

namespace App\Services\Books;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ChapterValidator
{
    public const VOICE = 'required|in:lea,paul,wolf,fairy,elder,younger,cat,marquis,king,ogre,villager,loisel,forestier,jeweller';
    private const WORD = "/[\p{L}\p{N}][\p{L}\p{M}\p{N}]*(?:[’'‑-][\p{L}\p{N}][\p{L}\p{M}\p{N}]*)*/u";

    public const KEY = [
        'slug' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9-]{0,99}$/D'],
        'number' => 'required|integer|between:1,9999',
    ];

    public function __construct(private BookLibrary $library) {}

    // Keep elisions together and distinguish the nasal marker н: from sentence punctuation.
    public static function transcription(string $fr, string $value): string
    {
        $clean = trim(str_replace(['[', ']'], '', $value));
        $count = preg_match_all('/[а-яё](?:[а-яё\p{M}]|(?<=н):|[-‑](?=[а-яё]))*/iu', $clean, $matches);
        if (! $count || $count !== preg_match_all(self::WORD, $fr) || preg_match('/[\d\p{Latin}]/u', $clean)) {
            return $clean;
        }
        $index = 0;
        return preg_replace_callback(self::WORD, static function ($match) use ($matches, &$index) {
            $word = mb_strtolower($matches[0][$index++]);
            if (preg_match('/^\p{Lu}{2,}$/u', $match[0])) {
                return mb_strtoupper($word);
            }
            return preg_match('/^\p{Lu}/u', $match[0]) ? mb_strtoupper(mb_substr($word, 0, 1)).mb_substr($word, 1) : $word;
        }, $fr);
    }

    public function validate(array $input, bool $publish): array
    {
        $required = $publish ? 'required' : 'nullable';
        $rules = [
            ...self::KEY, 'title' => 'required|string|max:200', 'fr' => 'required|string|max:200',
            'author' => 'required|string|max:140', 'source' => 'nullable|url:https,http|max:1000',
            'chapter' => 'required|string|max:200',
            'sentences' => 'required|array|list|min:1|max:1500',
        ];
        $data = Validator::make($input, $rules)->validate();
        $data['number'] = (int) $data['number'];
        // Validate one excerpt at a time. Expanding nested wildcard rules for a novel is quadratic.
        foreach ($data['sentences'] as $i => $item) {
            $position = $i + 1;
            $validator = Validator::make(['line' => $item], [
                'line' => 'required|array:fr,paragraph,voice,narration,translation,transcription,notes,take,ms,starts',
                'line.fr' => 'required|string|max:1200',
                'line.paragraph' => 'required|boolean',
                'line.voice' => self::VOICE,
                'line.narration' => 'nullable|string|max:1200',
                'line.translation' => "$required|string|max:3000",
                'line.transcription' => [$required, 'string', 'max:3000', 'regex:/[а-яё]/iu'],
                'line.notes' => 'present|array|list|max:30',
                'line.notes.*' => 'array:phrase,body',
                'line.notes.*.phrase' => 'required|string|max:300',
                'line.notes.*.body' => 'required|string|max:2000',
                'line.take' => [$required, 'string', 'regex:/^[a-f0-9]{64}$/D'],
                'line.ms' => 'required_with:line.take|integer|between:1,600000',
                'line.starts' => 'required_with:line.take|array|list|min:1|max:1200',
            ], [
                'line.transcription.regex' => 'Запишите произношение русскими буквами.',
                'line.take.required' => 'Нужна запись Drama 3.',
                'line.translation.required' => 'Добавьте перевод.',
                'line.transcription.required' => 'Добавьте транскрипцию.',
            ]);
            $fail = static function (string $message) use ($position): never {
                throw ValidationException::withMessages(['sentences' => "Фраза №$position. $message"]);
            };
            if ($validator->fails()) {
                $fail($validator->errors()->first());
            }
            if (! empty($item['narration']) && substr_count($item['fr'], $item['narration']) !== 1) {
                $fail('Слова автора должны встречаться в тексте фразы ровно один раз.');
            }
            if (isset($item['transcription'])) {
                $data['sentences'][$i]['transcription'] = self::transcription($item['fr'], $item['transcription']);
            }
            foreach ($item['notes'] as $note) {
                if (! str_contains($item['fr'], $note['phrase'])) {
                    $fail('Выражение из сноски отсутствует в тексте.');
                }
            }
            if (! empty($item['take'])) {
                $path = $this->library->take($item['take']);
                if (! is_file($path) || filesize($path) !== $item['ms'] * 8) {
                    $fail('Аудиозапись отсутствует или повреждена.');
                }
                $count = preg_match_all(self::WORD, $item['fr']);
                if ($count !== count($item['starts'])) {
                    $fail('Количество временных меток не совпадает с количеством слов.');
                }
                $last = -1;
                foreach ($item['starts'] as $start) {
                    if (! is_int($start) || $start <= $last || $start >= $item['ms']) {
                        $fail('Проверьте порядок и границы временных меток.');
                    }
                    $last = $start;
                }
            }
        }

        return $data;
    }
}
