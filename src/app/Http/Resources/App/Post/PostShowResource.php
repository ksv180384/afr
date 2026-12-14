<?php

namespace App\Http\Resources\App\Post;

use App\Http\Resources\App\User\UserResource;
use App\Support\ViewerTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostShowResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $date = $this->published_at ?? $this->created_at;
        $result = [
            'id' => $this->id,
            'title' => $this->title,
            'tags' => $this->tags,
            'content' => $this->content,
            'user' => UserResource::make($this->user),
            'status' => $this->status,
            'scheduled_at' => ViewerTime::format($this->scheduled_at, $request, 'Y-m-d\TH:i'),
            'created_at' => ViewerTime::format($date, $request),
            'created_at_iso' => $date?->toIso8601String(),
            'created' => $date?->diffForHumans(),
            'updated_at' => ViewerTime::format($this->updated_at, $request),
            'updated_at_iso' => $this->updated_at?->toIso8601String(),
            'updated' => $this->updated_at?->diffForHumans(),
        ];

        return $result;
    }
}
