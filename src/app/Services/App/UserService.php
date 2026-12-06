<?php

namespace App\Services\App;

use App\Models\User\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class UserService
{
    public function getUsersPagination(int $paginate, string $search = ''): LengthAwarePaginator
    {
        $query = User::query()
            ->select([
                'id',
                'name',
                'rang_id',
                'avatar',
            ])
            ->with('rang');

        if ($search !== '') {
            $literal = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
            $query->whereRaw("name LIKE ? ESCAPE '!'", ['%'.$literal.'%']);
        }

        return $query->orderBy('id')->paginate($paginate);
    }

    public function update(User $user, array $userData, array $userInfoData = [], ?array $userConfigData = [])
    {
        $user->fill($userData);
        $user->save();

        if(!empty($userInfoData)){
            (new UserInfoService())->update($user, $userInfoData);
        }

        if(!empty($userConfigData)){
            (new UserConfigService())->update($user, $userConfigData);
        }
    }

    public function uploadAvatar(User $user, UploadedFile $image)
    {
        // Создание менеджера изображений
        $manager = new ImageManager(
            new Driver()
        );

        // Создание экземпляра изображения
        $img = $manager->read($image);

        // Изменение размера изображения, если необходимо
        if ($img->width() > $img->height()) {
            $img->scale(height: 240);
        } else {
            $img->scale(width: 180);
        }

        // Сохранение изображения
        $fileName = time() . '.' . $image->getClientOriginalExtension();
        $path = $user->getAvatarDir();
        if (!Storage::exists($path)) {
            Storage::makeDirectory($path, 0755, true);
        }

        Storage::delete($user->getAvatarDir() . $user->avatar); // Удаляем прошлый автар
        $img->save(Storage::path($path . $fileName)); // Сохраняем новый аватар

        $user->avatar = $fileName;
        $user->save();
    }

    public function removeAvatar(User $user)
    {
        Storage::delete($user->getAvatarDir() . $user->avatar); // Удаляем прошлый автар
        Auth::user()->avatar = null;
        Auth::user()->save();
    }

    /**
     * Получает заданное количество случайных слов
     * @param int $id - идентификатор пользователя
     * @return mixed
     */
    public function getById(int $id){
        $user = User::with([
            'gender',
            'rang:id,title,alias',
            'infos',
            'config',
            'config.email',
            'config.facebook',
            'config.twitter',
            'config.vk',
            'config.odnoklassniki',
            'config.telegram',
            'config.viber',
            'config.instagram',
            'config.youtube',
            'config.info',
            'config.sex',
            ])
            ->where('id', $id)
            ->get()
            ->first();

        return $user;
    }

    /**
     * Получаем количество зарегистрированных пользователей
     * @return int
     */
    public function countUsersRegister(){
        $usersCount = User::whereNotNull('email_verified_at')->count();

        return $usersCount;
    }

    // Формирует url на соц сети
    private function formatSocialLinks($user){

        $user->infos->setAttribute('facebook_link', 'https://fb.com/' . $user->infos->facebook);
        $user->infos->setAttribute('odnoklassniki_link', 'https://fb.com/' . $user->infos->odnoklassniki);
        $user->infos->setAttribute('twitter_link', 'https://fb.com/' . $user->infos->twitter);
        $user->infos->setAttribute('vk_link', 'https://fb.com/' . $user->infos->vk);
        $user->infos->setAttribute('youtube_link', 'https://fb.com/' . $user->infos->youtube);
        $user->infos->setAttribute('instagram_link', 'https://fb.com/' . $user->infos->instagram);

        return $user;
    }
}
