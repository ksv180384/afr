<?php

namespace App\Models\User;

use App\Models\Player\PlayerSongs;
use App\Notifications\ResetPasswordNotification;
use Database\Factories\User\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory;
    use Notifiable;

    const NO_AVATAR = '/img/none_avatar.png';
    public const BANNED_MESSAGE = 'Ваш аккаунт заблокирован.';
    public const LEGACY_BANNED_RANK = 'zabanen';
    public const SESSION_VERSION_KEY = 'auth.account_version';

    protected $fillable = [
        'name',
        'timezone',
        'email',
        'email_verified_at',
        'send_verified_email_at',
        'password',
        'avatar',
        'gender_id',
        'info',
        'signature',
        'rang_id',
        'admin',
        'confirm_token',
        'created_at',
        'updated_at',
    ];

    protected $hidden = [
        'password', 'remember_token', 'birthday', 'residence', 'word_exercise_dictionary', 'session_version',
        'practice_retention_since', 'practice_reset_version',
    ];


    protected $casts = [
        'email_verified_at' => 'datetime:d.m.Y H:i:s',
        'banned_at' => 'datetime',
        'session_version' => 'integer',
    ];

    protected $appends = [
        'avatar_link',
    ];

    public function rang(){
        return $this->belongsTo(Rang::class, 'rang_id', 'id');
    }

    public function songs()
    {
        return $this->hasMany(PlayerSongs::class, 'user_id');
    }

    public function gender(){
        return $this->belongsTo(Gender::class, 'gender_id');
    }

    public function infos(){
        return $this->hasOne(UserInfo::class);
    }

    public function config(){
        return $this->hasOne(UserConfig::class, 'user_id', 'id');
    }

    public function getIsAdminAttribute(): bool
    {
        return ! $this->is_ban && $this->rang?->alias === 'administrator';
    }

    public function getIsModeratorAttribute(): bool
    {
        return ! $this->is_ban && $this->rang?->alias === 'moderator';
    }

    public function getIsBanAttribute(): bool
    {
        return $this->banned_at !== null || $this->rang?->alias === self::LEGACY_BANNED_RANK;
    }

    public function getAvatarLinkAttribute(): string
    {
        if(empty($this->avatar)){
            return asset(self::NO_AVATAR);
        }

        $fileName = basename($this->avatar);
        return Storage::url($this->getAvatarDir() . $fileName);
    }

    public function recordSiteVisit(): void
    {
        // Administrators must still be able to sign in and open the migration page during deployment.
        if (! array_key_exists('practice_retention_since', $this->getAttributes()) && ! Schema::hasColumn('users', 'practice_retention_since')) {
            return;
        }

        $now = now('UTC')->toDateTimeString();
        if ($this->practice_retention_since >= $now) {
            return;
        }

        DB::table('users')->where('id', $this->id)
            ->where(fn ($query) => $query->whereNull('practice_retention_since')->orWhere('practice_retention_since', '<', $now))
            ->update(['practice_retention_since' => $now]);
        $this->practice_retention_since = $now;
        $this->syncOriginalAttribute('practice_retention_since');
    }

    /**
     * Проверяем подтвердил ли пользователь емаил
     * @return bool
     */
    public function isConfirmed(){
        return !empty($this->email_verified_at);
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function getAvatarDir()
    {
        return 'user/' . $this->id . '/images/';
    }

    public function getMinData()
    {
        return ($this)->only([
            'id',
            'name',
            'avatar',
            'avatar_link',
            'rang_id',
            'is_admin',
            'is_moderator',
            'is_ban'
        ]);
    }

    protected static function boot()
    {
        parent::boot();

        static::created(function ($user) {

            $configsView = UserConfigsView::where('alias', '=', UserConfigsView::NE_POKAZYVAT_NIKOMU)->first(['id']);

            UserConfig::create([
                'user_id' => $user->id,
                'email' => $configsView->id,
                'facebook' => $configsView->id,
                'skype' => $configsView->id,
                'twitter' => $configsView->id,
                'vk' => $configsView->id,
                'odnoklassniki' => $configsView->id,
                'telegram' => $configsView->id,
                'whatsapp' => $configsView->id,
                'viber' => $configsView->id,
                'instagram' => $configsView->id,
                'youtube' => $configsView->id,
                'info' => $configsView->id,
                'residence' => $configsView->id,
                'sex' => $configsView->id,
            ]);

            UserInfo::create([
                'user_id' => $user->id,
            ]);
        });
    }
}
