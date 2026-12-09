<?php

namespace App\Http\Resources\Admin\User;

use App\Support\ViewerTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserShowResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified_at' => ViewerTime::format($this->email_verified_at, $request),
            'send_verified_email_at' => $this->send_verified_email_at,
            'avatar' => $this->avatar,
            'avatar_link' => $this->avatar_link,
            'gender_id' => $this->gender_id,
            'gender' => $this->gender,
            'info' => $this->info,
            'signature' => $this->signature,
            'rang_id' => $this->rang_id,
            'rang' => $this->rang,
            'admin' => (bool) $this->admin,
            'is_admin' => $this->is_admin,
            'is_moderator' => $this->is_moderator,
            'is_ban' => $this->is_ban,
            'has_confirm_token' => filled($this->confirm_token),
            'created_at' => ViewerTime::format($this->created_at, $request),
            'updated_at' => ViewerTime::format($this->updated_at, $request),
            'infos' => [
                'facebook' => data_get($this, 'infos.facebook'),
                'twitter' => data_get($this, 'infos.twitter'),
                'vk' => data_get($this, 'infos.vk'),
                'odnoklassniki' => data_get($this, 'infos.odnoklassniki'),
                'telegram' => data_get($this, 'infos.telegram'),
                'viber' => data_get($this, 'infos.viber'),
                'instagram' => data_get($this, 'infos.instagram'),
                'youtube' => data_get($this, 'infos.youtube'),
            ],
            'config' => [
                'email' => data_get($this, 'config.email'),
                'facebook' => data_get($this, 'config.facebook'),
                'twitter' => data_get($this, 'config.twitter'),
                'vk' => data_get($this, 'config.vk'),
                'odnoklassniki' => data_get($this, 'config.odnoklassniki'),
                'telegram' => data_get($this, 'config.telegram'),
                'viber' => data_get($this, 'config.viber'),
                'instagram' => data_get($this, 'config.instagram'),
                'youtube' => data_get($this, 'config.youtube'),
                'info' => data_get($this, 'config.info'),
                'sex' => data_get($this, 'config.sex'),
            ],
        ];
    }
}
