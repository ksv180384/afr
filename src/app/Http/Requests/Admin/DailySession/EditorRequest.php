<?php

namespace App\Http\Requests\Admin\DailySession;

use App\Services\Learning\TopicBackgroundService;
use Illuminate\Validation\Rule;

class EditorRequest extends ContentOperationRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->route()->getActionMethod() === 'importDialogue' && is_string($this->input('word_starts_ms'))) {
            $this->merge(['word_starts_ms' => json_decode($this->input('word_starts_ms'), true)]);
        }
    }

    public function rules(): array
    {
        return match ($this->route()->getActionMethod()) {
            'index', 'catalog', 'reports', 'media' => [
                'search' => ['nullable', 'string', 'max:200'],
                'dialogue' => ['nullable', Rule::in(['missing_text', 'missing_audio', 'missing_both'])],
                'level' => ['nullable', Rule::in(array_column(config('daily_practice.levels'), 'code'))],
                'unit' => ['nullable', 'string', 'max:128'],
                'status' => ['nullable', Rule::in(['draft', 'reviewed', 'published', 'archived', 'open', 'in_review', 'resolved', 'dismissed', 'pending', 'approved'])],
                'version' => ['nullable', 'integer', 'min:1'],
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
                'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
                'curricula_page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            ],
            'renameSession', 'renameUnit' => ['slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'], 'expected_slug' => ['required', 'string', 'max:200'], 'confirmed' => ['required', 'accepted']],
            'uploadUnitBackground' => ['file' => [
                'required', 'image', 'mimes:jpg,jpeg,png,webp',
                'max:'.TopicBackgroundService::MAX_KILOBYTES, 'dimensions:max_width=4096,max_height=4096',
            ]],
            'storeMedia' => ['file' => ['required', 'file', 'max:10240', 'mimetypes:audio/wav,audio/x-wav,audio/vnd.wave,audio/mpeg']],
            'importDialogue' => [
                'code' => ['required', 'string', 'max:128'], 'expected_revision' => ['present', 'nullable', 'uuid'],
                'file' => ['required', 'file', 'max:10240', 'mimetypes:audio/wav,audio/x-wav,audio/vnd.wave,audio/mpeg'],
                'text' => ['required', 'string', 'max:16000'], 'word_starts_ms' => ['present', 'array', 'list', 'max:1000'],
                'word_starts_ms.*' => ['integer', 'min:0'],
            ],
            'approveMedia', 'deleteReport' => ['confirmed' => ['required', 'accepted']],
            'saveDialogue' => [
                'expected_revision' => ['present', 'nullable', 'uuid'], 'remove' => ['sometimes', 'boolean'],
                'media_id' => ['required_unless:remove,true', 'uuid'],
                'text' => ['required_unless:remove,true', 'string', 'max:16000'],
                'word_starts_ms' => ['sometimes', 'array', 'list', 'max:1000'],
                'word_starts_ms.*' => ['integer', 'min:0'],
            ],
            'storeReport' => ['version_id' => ['required', 'integer', 'min:1'], 'task_id' => ['nullable', 'string', 'max:128'], 'text' => ['required', 'string', 'max:10000']],
            'updateReport' => ['status' => ['required', Rule::in(['open', 'in_review', 'resolved', 'dismissed'])], 'editor_notes' => ['nullable', 'string', 'max:10000']],
            'preview' => ['frame' => ['nullable', 'boolean'], 'scenario' => ['nullable', Rule::in(['session', 'load_error', 'empty', 'exhausted', 'save'])]],
            default => [],
        };
    }
}
