<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Grammar extends Model
{
    use HasFactory;

    protected $casts = ['practice_rules' => 'array', 'practice_revision' => 'integer'];

    protected $fillable = [
        'title',
        'description',
        'content',
        'source',
    ];
}
