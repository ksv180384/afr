<?php

namespace App\Http\Controllers\Admin;

use App\Models\DailyPostcard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class DailyPostcardController
{
    public function index(): Response
    {
        return Inertia::render('DailyPostcards/Index', [
            'days' => DailyPostcard::orderBy('day_key')->pluck('day_key'),
        ]);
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
                [$month, $number] = explode('-', $day);
                if (! checkdate((int) $month, (int) $number, 2000)) {
                    $results[$day] = ['error' => 'Такой даты в календаре нет.'];
                    continue;
                }

                if (is_string($card['transcription'] ?? null)) {
                    $card['transcription'] = DailyPostcard::cleanTranscription($card['transcription']);
                }
                $validator = Validator::make($card, [
                    'category' => ['nullable', 'string', 'max:80'],
                    'french' => ['required', 'string', 'max:8000'],
                    'transcription' => ['required', 'string', 'max:8000'],
                    'translation' => ['required', 'string', 'max:8000'],
                    'answer' => ['nullable', 'string', 'max:2000'],
                ], [
                    'required' => 'Заполните поле «:attribute».',
                    'string' => 'В поле «:attribute» нужен текст.',
                    'max.string' => 'В поле «:attribute» допустимо до :max символов.',
                ], [
                    'category' => 'Рубрика', 'french' => 'Французский текст', 'transcription' => 'Транскрипция',
                    'translation' => 'Перевод', 'answer' => 'Ответ',
                ]);
                if ($validator->fails()) {
                    $results[$day] = ['error' => $validator->errors()->first()];
                    continue;
                }

                $saved = DailyPostcard::updateOrCreate(['day_key' => $day], [
                    'category' => null, 'answer' => null, ...$validator->validated(),
                ]);
                $results[$day] = ['created' => $saved->wasRecentlyCreated];
            }

            return $results;
        }, 3);

        return response()->json(['results' => $results]);
    }
}
