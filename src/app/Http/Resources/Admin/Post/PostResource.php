<?php

namespace App\Http\Resources\Admin\Post;

use App\Support\ViewerTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostResource extends JsonResource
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
            'preview' => $this->preview,
            'user' => $this->user,
            'views_count' => $this->views_count,
            'comments_count' => $this->comments_count,
            'status' => $this->status,
            'scheduled_at' => ViewerTime::format($this->scheduled_at, $request, 'd.m.Y H:i T'),
            'created_at' => ViewerTime::format($this->created_at, $request),
            'created' => $this->created_at?->diffForHumans(),
            'updated_at' => ViewerTime::format($this->updated_at, $request),
            'updated' => $this->updated_at?->diffForHumans(),
        ];

        return $result;
    }
}
