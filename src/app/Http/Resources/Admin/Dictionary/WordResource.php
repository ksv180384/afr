<?php

namespace App\Http\Resources\Admin\Dictionary;

use App\Services\Learning\PronunciationRecordings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WordResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $result = [
            'id' => $this->id,
            'word' => $this->word,
            'translation' => $this->translation,
            'transcription' => $this->transcription,
            'part_of_speech' => $this->part_of_speech?->title,
            'voice_count' => count(PronunciationRecordings::forText($this->word)),
        ];

        return $result;
    }
}
