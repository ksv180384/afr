<?php

namespace App\Models\User;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserConfig extends Model
{
    use HasFactory;

    protected $primaryKey = 'user_id';

    public $timestamps = false;

    protected $hidden = ['skype', 'day_birthday', 'yar_birthday', 'whatsapp', 'residence'];

    protected $fillable = [
        'user_id',
        'email',
        'facebook',
        'skype',
        'twitter',
        'vk',
        'odnoklassniki',
        'telegram',
        'whatsapp',
        'viber',
        'instagram',
        'youtube',
        'info',
        'residence',
        'sex',
    ];

    public function email(){
        return $this->hasOne(UserConfigsView::class, 'id', 'email');
    }

    public function facebook(){
        return $this->hasOne(UserConfigsView::class, 'id', 'facebook');
    }

    public function twitter(){
        return $this->hasOne(UserConfigsView::class, 'id', 'twitter');
    }

    public function vk(){
        return $this->hasOne(UserConfigsView::class, 'id', 'vk');
    }

    public function odnoklassniki(){
        return $this->hasOne(UserConfigsView::class, 'id', 'odnoklassniki');
    }

    public function telegram(){
        return $this->hasOne(UserConfigsView::class, 'id', 'telegram');
    }

    public function viber(){
        return $this->hasOne(UserConfigsView::class, 'id', 'viber');
    }

    public function instagram(){
        return $this->hasOne(UserConfigsView::class, 'id', 'instagram');
    }

    public function youtube(){
        return $this->hasOne(UserConfigsView::class, 'id', 'youtube');
    }

    public function info(){
        return $this->hasOne(UserConfigsView::class, 'id', 'info');
    }

    public function sex(){
        return $this->hasOne(UserConfigsView::class, 'id', 'sex');
    }
}
