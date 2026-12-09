<?php

namespace App\Services\Learning;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class LocalPronunciationWorker
{
    public const MODEL_RULE = 'sometimes|required|string|in:qwen3-tts,drama-3';

    public static function request(string $method, string $endpoint, array $data): array
    {
        abort_unless(app()->environment('local'), 404);
        try {
            $result = Http::connectTimeout(2)->timeout(15)->$method('http://pronunciation:8080/'.$endpoint, $data);
        } catch (ConnectionException) {
            abort(503, 'Генератор недоступен. Запустите локальный сервис командой docker compose --profile audio up -d pronunciation.');
        }
        if ($result->status() === 422) {
            abort(422, $result->json('message') ?? 'Проверьте текст для озвучки.');
        }
        abort_unless($result->successful(), 503, 'Локальный генератор не смог обработать запрос.');

        return $result->json();
    }
}
