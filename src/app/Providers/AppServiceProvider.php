<?php

namespace App\Providers;

use App\Models\User\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Keep file-only hosting synchronous even with an older cached queue configuration.
        config(['queue.default' => 'sync']);
        $this->app->scoped(\App\Services\Learning\GuestImportContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        Event::listen(Login::class, function (Login $event) {
            if ($event->guard === 'web' && request()->hasSession()) {
                request()->session()->put(User::SESSION_VERSION_KEY, (int) $event->user->session_version);
                $event->user->recordSiteVisit();
            }
        });

        RateLimiter::for('post-write', fn (Request $request) => Limit::perMinute(12)
            ->by($request->user()->getAuthIdentifier())
            ->response(function (Request $request, array $headers) {
                $message = 'Слишком много попыток сохранения. Попробуйте через минуту.';

                return $request->inertia()
                    ? back()->withErrors(['rate' => $message])
                    : response()->json(['message' => $message], 429, $headers);
            }));

        // Чтоб ресурсы возвращали результат без data
        ResourceCollection::withoutWrapping();

        VerifyEmail::toMailUsing(function (object $notifiable, string $url) {

            return (new MailMessage)
                ->subject('Подтвердите Email')
                ->line('Нажмите на кнопку ниже, чтобы подтвердить свой адрес электронной почты.')
                ->action('Подтвердить Email', $url);
        });

    }
}
