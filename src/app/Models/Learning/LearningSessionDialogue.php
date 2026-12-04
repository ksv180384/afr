<?php

namespace App\Models\Learning;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningSessionDialogue extends Model
{
    protected $primaryKey = 'session_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['text', 'media_id', 'word_starts_ms', 'revision'];
    protected $casts = ['word_starts_ms' => 'array'];

    public function media(): BelongsTo
    {
        return $this->belongsTo(LearningMedia::class, 'media_id');
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->whereHas('media', fn (Builder $media) => $media->where('review_status', 'approved')->whereNull('archived_at'));
    }

    public function forPlayer(string $audioUrl): array
    {
        return ['text' => $this->text, 'word_starts_ms' => $this->word_starts_ms,
            'duration_ms' => $this->media->duration_ms, 'audio_url' => $audioUrl];
    }

    public function forEditor(): array
    {
        return [...$this->forPlayer(route('admin.daily-practice.media.file', $this->media_id, false)),
            'filename' => basename($this->media->path), 'media_id' => $this->media_id, 'revision' => $this->revision];
    }
}
