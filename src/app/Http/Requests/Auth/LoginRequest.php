<?php

namespace App\Http\Requests\Auth;

use App\Models\User\User;
use App\Support\LegalDocuments;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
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
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $allowLogin = function (User $user): bool {
            if ($user->is_ban) {
                RateLimiter::hit($this->throttleKey());
                throw ValidationException::withMessages(['email' => User::BANNED_MESSAGE]);
            }
            if (! LegalDocuments::acceptedBy($user)) {
                Validator::make($this->only(array_keys(LegalDocuments::RULES)), LegalDocuments::RULES, LegalDocuments::MESSAGES)->validate();
                LegalDocuments::record($user);
            }

            return true;
        };

        if (! Auth::attemptWhen($this->getCredentials(), $allowLogin, $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    public function getCredentials()
    {

        $email = $this->get('email');
        $password = md5($this->get('password'));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'name' => $email,
                'password' => $password
            ];
        }

        return [
            'email' => $email,
            'password' => $password
        ];
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
