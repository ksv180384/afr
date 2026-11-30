<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'gender_id' => 'nullable|exists:genders,id',
            'info' => 'nullable|string',
            'timezone' => 'sometimes|required|timezone:all',
            'odnoklassniki' => 'nullable|string',
            'telegram' => 'nullable|string',
            'vk' => 'nullable|string',
            'youtube' => 'nullable|string',
            'view_email' => 'nullable|exists:user_configs_views,id',
            'view_info' => 'nullable|exists:user_configs_views,id',
            'view_odnoklassniki' => 'nullable|exists:user_configs_views,id',
            'view_sex' => 'nullable|exists:user_configs_views,id',
            'view_telegram' => 'nullable|exists:user_configs_views,id',
            'view_vk' => 'nullable|exists:user_configs_views,id',
            'view_youtube' => 'nullable|exists:user_configs_views,id',
        ];
    }

    public function attributes()
    {
        return [
            'timezone' => 'Часовой пояс',
        ];
    }
}
