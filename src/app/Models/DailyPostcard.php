<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyPostcard extends Model
{
    protected $primaryKey = 'day_key';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['day_key', 'category', 'french', 'transcription', 'translation', 'answer'];

    public static function cleanTranscription(string $value): string
    {
        $words = str_replace(['[', ']', '/', '\\', '|'], ' ', $value);
        return trim(preg_replace(['/\h+/u', '/ *(\R) */u', '/ +([.,!?…])/u'], [' ', '$1', '$1'], $words));
    }
}
