<?php

namespace App\Http\Middleware;

use App\Models\FeedbackMessage;
use App\Models\Learning\LearningContentReport;
use App\Models\Post\Post;
use App\Models\Post\PostStatus;
use App\Support\LegalDocuments;
use App\Support\SiteThemes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    public function rootView(Request $request)
    {
        $admin = $request->is('admin', 'admin/*');
        config(['inertia.ssr.url' => config($admin ? 'inertia.ssr.admin_url' : 'inertia.ssr.public_url')]);

        return $admin ? 'admin' : $this->rootView;
    }

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        // Inertia will refresh the document once when the active stylesheet changes.
        $theme = app(SiteThemes::class)->active($request);

        return md5(parent::version($request).'|'.implode('|', $theme));
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $isAdmin = $request->is('admin', 'admin/*') && $request->user()?->is_admin;

        return [
            ...parent::share($request),
            'pendingPostsCount' => fn () => $isAdmin ? Post::withStatusAlias(PostStatus::MODERATION_ALIAS)->count() : null,
            'openReportsCount' => fn () => $isAdmin ? LearningContentReport::where('status', 'open')->count() : null,
            // The migration panel must be accessible before the new table exists.
            'unreadFeedbackCount' => fn () => $isAdmin && Schema::hasTable('feedback_messages')
                ? FeedbackMessage::whereNull('read_at')->count() : null,
            'legalVersion' => LegalDocuments::VERSION,
            'local_pronunciation' => $request->is('admin/*') && app()->environment('local'),
            'daily_practice_enabled' => (bool) config('daily_practice.enabled'),
            'practiceResetVersion' => (int) $request->user()?->practice_reset_version,
            'auth' => [
                'user' => $request->user(),
            ],
            'ziggy' => fn () => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],
            'query' => $request->query(),
        ];
    }
}
