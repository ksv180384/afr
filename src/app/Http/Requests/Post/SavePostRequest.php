<?php

namespace App\Http\Requests\Post;

use App\Models\Post\PostStatus;
use App\Models\Post\PostTag;
use App\Rules\MinContentLength;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Stevebauman\Purify\Facades\Purify;

class SavePostRequest extends FormRequest
{
    private const MAX_HTML_LENGTH = 60000;

    protected function prepareForValidation(): void
    {
        $content = $this->input('content');
        if (is_string($content) && mb_strlen($content) <= self::MAX_HTML_LENGTH) {
            $this->merge(['content' => Purify::config('post')->clean($content)]);
        }
    }

    public function rules(): array
    {
        if ($this->routeIs('post.preview')) {
            return ['content' => ['bail', 'present', 'nullable', 'string', 'max:'.self::MAX_HTML_LENGTH]];
        }

        $tagRules = [
            'tag_ids' => ['sometimes', 'array', 'list'],
            'tag_ids.*' => ['bail', 'integer', 'distinct', Rule::exists(PostTag::class, 'id')],
        ];
        if ($this->route('id') !== null && $this->has('tag_ids')
            && ! $this->hasAny(['title', 'content', 'status_id', 'scheduled_at'])) {
            return $tagRules;
        }

        return [
            ...$tagRules,
            'title' => ['bail', 'required', 'string', 'min:2', 'max:255'],
            'content' => ['bail', 'required', 'string', 'max:'.self::MAX_HTML_LENGTH, new MinContentLength],
            'status_id' => ['bail', 'required', 'integer', Rule::exists(PostStatus::class, 'id')
                ->where('for_create', true)->whereNotIn('alias', PostStatus::INTERNAL_ALIASES)],
            'scheduled_at' => ['bail', 'nullable', 'string', 'date_format:Y-m-d\TH:i'],
        ];
    }

    public function messages(): array
    {
        return [
            'tag_ids.array' => 'Выберите теги из списка.',
            'tag_ids.*.exists' => 'Один из выбранных тегов отсутствует в справочнике.',
            'status_id.exists' => 'Выберите доступный статус публикации.',
            'scheduled_at.date_format' => 'Укажите дату и время публикации.',
            'content.max' => 'Текст со всем форматированием может содержать до 60 000 символов.',
        ];
    }

    public function attributes(): array
    {
        return ['title' => 'заголовок', 'content' => 'текст поста', 'status_id' => 'статус'];
    }
}
