<?php

namespace App\Http\Requests\Post;

use Illuminate\Foundation\Http\FormRequest;

class PostListRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tags' => ['sometimes', 'array', 'list'],
            'tags.*' => ['integer', 'min:1'],
            'status' => ['nullable', 'string'],
        ];
    }

    public function tagIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->validated('tags', []))));
    }
}
