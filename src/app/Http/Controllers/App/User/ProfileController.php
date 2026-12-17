<?php

namespace App\Http\Controllers\App\User;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\User\ProfileUpdateRequest;
use App\Http\Requests\User\UploadAvatar;
use App\Models\User\Gender;
use App\Models\User\UserConfigsView;
use App\Rules\CustomCurrentPassword;
use App\Services\App\ProverbService;
use App\Services\App\UserService;
use App\Services\App\WordExerciseDictionary;
use App\Services\Learning\AccountRunService;
use App\Services\Learning\AvailableLevels;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(
        Request $request,
        WordExerciseDictionary $dictionary,
        ProverbService $proverbService,
    ): Response {
        $authUser = Helper::getUserData();
        $proverb = $proverbService->proverbRandomOne();

        $genders = Gender::all();
        $userConfigsView = UserConfigsView::query()->where('alias', '!=', 'druzyam')->get();
        $user = Auth::user()->load([
            'infos',
            'rang',
            'config:user_id,email,vk,odnoklassniki,telegram,youtube,info,sex',
            'config.email',
            'config.vk',
            'config.odnoklassniki',
            'config.telegram',
            'config.youtube',
            'config.info',
            'config.sex',
        ]);

        return Inertia::render('Profile/Edit', [
            'authUser' => $authUser,
            'wordTraining' => fn () => $dictionary->batch($request->user(), 'preview'),
            'proverb' => $proverb,
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'genders' => $genders,
            'user' => $user,
            'userConfigsView' => $userConfigsView,
            'status' => session('status'),
            'practiceLevels' => fn () => AvailableLevels::choices(),
            'practiceTimezone' => $request->user()->timezone,
            'timezones' => array_values(array_filter(\DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), fn (string $zone) => str_contains($zone, '/') || $zone === 'UTC')),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request, UserService $userService): RedirectResponse
    {
        //        $request->user()->fill($request->validated());

        //        if ($request->user()->isDirty('email')) {
        //            $request->user()->email_verified_at = null;
        //        }

        $validatedData = collect($request->validated());
        $userData = $validatedData->only(['name', 'gender_id', 'info'])->toArray();
        $userInfoData = $validatedData->only(['odnoklassniki', 'telegram', 'vk', 'youtube'])->toArray();
        $userConfigData = $validatedData->only([
            'view_email', 'view_info', 'view_odnoklassniki', 'view_sex',
            'view_telegram', 'view_vk', 'view_youtube',
        ])->mapWithKeys(fn ($value, $key) => [Str::after($key, 'view_') => $value])->toArray();

        $userService->update($request->user(), $userData, $userInfoData, $userConfigData);
        if ($request->has('timezone')) {
            app(AccountRunService::class)->updateTimezone($request->user(), $request->validated('timezone'));
        }

        return Redirect::route('profile.edit');
    }

    public function uploadAvatar(UploadAvatar $request, UserService $userService)
    {
        $image = $request->file('avatar');
        $userService->uploadAvatar(Auth::user(), $image);

        return response()->json([
            'message' => 'Аватар успешно изменен.',
            'data' => [
                'avatar' => Auth::user()->avatar,
                'avatar_link' => Auth::user()->avatar_link,
            ],
        ]);
    }

    public function removeAvatar(UserService $userService)
    {
        $userService->removeAvatar(Auth::user());

        return response()->json([
            'message' => 'Аватар успешно удален.',
            'data' => [
                'avatar' => Auth::user()->avatar,
                'avatar_link' => Auth::user()->avatar_link,
            ],
        ]);
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', new CustomCurrentPassword],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
