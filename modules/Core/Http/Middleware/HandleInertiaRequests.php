<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Modules\Core\Models\User;
use Modules\Core\Support\Workspace;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Props every page receives.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $locale = app()->getLocale();
        $inTenant = function_exists('tenancy') && tenancy()->initialized;
        $user = $inTenant ? $request->user() : null;

        return [
            ...parent::share($request),
            'app' => [
                'name' => config('app.name'),
                'locale' => $locale,
                'dir' => in_array($locale, ['ar', 'fa', 'he', 'ur'], true) ? 'rtl' : 'ltr',
            ],
            'tenant' => $inTenant ? [
                'id' => tenant()?->getTenantKey(),
                'name' => tenant('name'),
            ] : null,
            'auth' => [
                'user' => $user instanceof User ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $user->getRoleNames()->values()->all(),
                ] : null,
            ],
            'notifications_unread' => fn () => $user instanceof User ? $user->unreadNotifications()->count() : 0,
            'menu' => fn () => $user instanceof User ? app(Workspace::class)->menuFor($user, $locale) : [],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'invite_link' => fn () => $request->session()->get('invite_link'),
            ],
            'translations' => fn () => $this->translations($locale),
        ];
    }

    /**
     * UI strings for the frontend, from lang/{locale}.json.
     *
     * @return array<string, string>
     */
    private function translations(string $locale): array
    {
        $file = lang_path("{$locale}.json");

        if (! is_file($file)) {
            return [];
        }

        $strings = json_decode((string) file_get_contents($file), true);

        return is_array($strings) ? $strings : [];
    }
}
