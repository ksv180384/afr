<?php

namespace App\Http\Resources\App\Post;

use App\Support\ViewerTime;
use App\Http\Resources\App\User\UserResource;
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
        $result = [
            'id' => $this->id,
            'title' => $this->title,
            'tags' => $this->tags,
            'content' => $this->content,
            'user' => UserResource::make($this->user),
            'status' => $this->status,
            'created_at' => ViewerTime::format($this->created_at, $request),
            'created_at_iso' => $this->created_at?->toIso8601String(),
            'created' => $this->created_at?->diffForHumans(),
            'updated_at' => ViewerTime::format($this->updated_at, $request),
            'updated_at_iso' => $this->updated_at?->toIso8601String(),
            'updated' => $this->updated_at?->diffForHumans(),
        ];

        return $result;
    }
}
