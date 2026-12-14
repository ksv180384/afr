<?php

namespace App\Http\Requests\Admin\Post;

use App\Models\Post\PostStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePostStatusRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status_id' => ['required', 'integer', Rule::exists(PostStatus::class, 'id')
                ->whereNot('alias', PostStatus::SCHEDULED_ALIAS)],
        ];
    }
}
