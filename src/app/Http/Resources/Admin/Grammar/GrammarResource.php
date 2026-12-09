<?php

namespace App\Http\Resources\Admin\Grammar;

use App\Services\GrammarPractice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GrammarResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'practice' => GrammarPractice::counts($this->practice_rules ?? []),
        ];
    }
}
