<?php

namespace App\Http\Controllers\Admin;

use App\Models\DailyPostcard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use JsonException;

class DailyPostcardController
{
    public function index(): Response
    {
        return Inertia::render('DailyPostcards/Index', [
            'days' => DailyPostcard::orderBy('day_key')->pluck('day_key'),
        ]);
    }

    public function export(): JsonResponse
    {
        $cards = DailyPostcard::orderBy('day_key')->get([
            'day_key', 'category', 'french', 'transcription', 'translation', 'answer',
        ]);

        return response()->json($cards, 200, [
            'Content-Disposition' => 'attachment; filename="daily_postcards.json"',
            'Cache-Control' => 'private, no-store',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'cards' => ['required', 'array', 'list', 'max:20'],
            'cards.*' => ['required', 'array'],
            'cards.*.day_key' => ['bail', 'required', 'string', 'distinct', 'regex:/^\d{2}-\d{2}$/D'],
        ]);

        $cards = $request->input('cards');
        $results = DB::transaction(function () use ($cards) {
            $results = [];
            foreach ($cards as $card) {
                $day = $card['day_key'];
                try {
                    $values = $this->validatedPostcard($card);
                } catch (ValidationException $error) {
                    $results[$day] = ['error' => $error->validator->errors()->first()];
                    continue;
                }

                $saved = DailyPostcard::updateOrCreate(['day_key' => $day], $values);
                $results[$day] = ['created' => $saved->wasRecentlyCreated];
            }

            return $results;
        }, 3);

        return response()->json(['results' => $results]);
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate(['calendar' => ['required', 'file']]);
        $json = $request->file('calendar')->get();
        try {
            $entries = json_decode(str_starts_with($json, "\xEF\xBB\xBF") ? substr($json, 3) : $json, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['calendar' => 'Не удалось прочитать JSON. Проверьте синтаксис и кодировку UTF-8.']);
        }
        if (! is_array($entries) || $entries === []) {
            throw ValidationException::withMessages(['calendar' => 'В JSON ожидается непустой массив открыток.']);
        }

        $cards = [];
        foreach ($entries as $index => $entry) {
            $day = $entry->day_key ?? null;
            try {
                $card = $this->validatedPostcard((array) $entry);
            } catch (ValidationException $error) {
                $label = is_string($day) ? "Открытка $day" : 'Запись №'.($index + 1);
                throw ValidationException::withMessages(['calendar' => $label.'. '.$error->validator->errors()->first()]);
            }
            $cards[$day] = $card;
        }

        ksort($cards);
        $days = array_keys($cards);
        $updated = DB::transaction(function () use ($cards, $days) {
            $existing = DailyPostcard::whereIn('day_key', $days)->orderBy('day_key')->lockForUpdate()->pluck('day_key');
            foreach (array_chunk($cards, 40) as $batch) {
                DailyPostcard::upsert($batch, ['day_key'], ['category', 'french', 'transcription', 'translation', 'answer']);
            }
            return $existing->count();
        }, 3);

        return response()->json(['days' => $days, 'created' => count($days) - $updated, 'updated' => $updated]);
    }

    private function validatedPostcard(array $card): array
    {
        $day = $card['day_key'] ?? null;
        if (! is_string($day) || ! preg_match('/^(\d{2})-(\d{2})$/D', $day, $parts)
            || ! checkdate((int) $parts[1], (int) $parts[2], 2000)) {
            throw ValidationException::withMessages(['day_key' => 'Укажите существующую дату в формате MM-DD.']);
        }
        if (is_string($card['transcription'] ?? null)) {
            $card['transcription'] = DailyPostcard::cleanTranscription($card['transcription']);
        }
        foreach (['category', 'answer'] as $field) {
            if (is_string($card[$field] ?? null) && trim($card[$field]) === '') {
                $card[$field] = null;
            }
        }
        $fields = Validator::make($card, [
            'category' => ['bail', 'nullable', 'string', 'max:80'],
            'french' => ['bail', 'required', 'string', 'max:8000'],
            'transcription' => ['bail', 'required', 'string', 'max:8000'],
            'translation' => ['bail', 'required', 'string', 'max:8000'],
            'answer' => ['bail', 'nullable', 'string', 'max:2000'],
        ], [
            'required' => 'Заполните поле «:attribute».',
            'string' => 'В поле «:attribute» нужен текст.',
            'max.string' => 'В поле «:attribute» допустимо до :max символов.',
        ], [
            'category' => 'Рубрика', 'french' => 'Французский текст', 'transcription' => 'Транскрипция',
            'translation' => 'Перевод', 'answer' => 'Ответ',
        ])->validate();

        return ['day_key' => $day, 'category' => null, 'answer' => null, ...$fields];
    }
}
