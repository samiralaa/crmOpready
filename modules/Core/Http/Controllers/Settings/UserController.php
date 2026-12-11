<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers\Settings;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Models\User;
use Modules\Core\Services\Invitations;
use Modules\Core\Support\Roles;
use Spatie\Permission\Models\Role;

/**
 * Users and their roles in one company. System Manager only.
 */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeManager($request);

        return Inertia::render('Settings/Users', [
            'users' => User::query()
                ->with('roles:id,name')
                ->orderBy('name')
                ->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_active' => $user->is_active,
                    'roles' => $user->roles->pluck('name')->values(),
                    'created_at' => $user->created_at?->toIso8601String(),
                ]),
            'roles' => $this->roles(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorizeManager($request);

        return Inertia::render('Settings/UserForm', ['user' => null, 'roles' => $this->roles()]);
    }

    public function store(Request $request, Invitations $invitations): RedirectResponse
    {

        $manager = $this->authorizeManager($request);
        $invite = $request->boolean('invite');
        $data = $request->validate($this->rules(null, $invite));

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            // Invited users choose their own password from the link.
            'password' => Hash::make($invite ? Str::random(40) : $data['password']),
            'is_active' => $data['is_active'] ?? true,
        ]);
        $user->syncRoles($data['roles'] ?? []);

        $redirect = redirect('/app/settings/users');

        if (! $invite) {
            return $redirect->with('success', __('settings.user_created', ['name' => $user->name]));
        }

        $sent = $invitations->send($user, $manager);

        return $redirect
            ->with('success', __($sent['emailed'] ? 'settings.invite_sent' : 'settings.invite_not_emailed', ['name' => $user->name, 'email' => $user->email]))
            ->with('invite_link', $sent['link']);
    }

    /**
     * Send (again) the "choose your password" link.
     */
    public function invite(Request $request, Invitations $invitations, string $id): RedirectResponse
    {
        $manager = $this->authorizeManager($request);
        $user = User::query()->where('is_active', true)->findOrFail((int) $id);

        $sent = $invitations->send($user, $manager);

        return back()
            ->with('success', __($sent['emailed'] ? 'settings.invite_sent' : 'settings.invite_not_emailed', ['name' => $user->name, 'email' => $user->email]))
            ->with('invite_link', $sent['link']);
    }

    public function edit(Request $request, string $id): Response
    {
        $this->authorizeManager($request);

        $user = User::query()->with('roles:id,name')->findOrFail((int) $id);

        return Inertia::render('Settings/UserForm', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
                'roles' => $user->roles->pluck('name')->values(),
            ],
            'roles' => $this->roles(),
        ]);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $manager = $this->authorizeManager($request);
        $user = User::query()->findOrFail((int) $id);

        $data = $request->validate($this->rules($user));
        $roles = $data['roles'] ?? [];
        $active = (bool) ($data['is_active'] ?? true);

        // Never lock yourself out.
        if ($user->is($manager) && (! $active || ! in_array(Roles::SYSTEM_MANAGER, $roles, true))) {
            throw ValidationException::withMessages(['roles' => __('settings.cannot_lock_self')]);
        }

        $user->fill(['name' => $data['name'], 'email' => $data['email'], 'is_active' => $active]);

        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();
        $user->syncRoles($roles);

        return redirect('/app/settings/users')->with('success', __('settings.user_saved', ['name' => $user->name]));
    }

    private function authorizeManager(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->isSystemManager(), 403);

        return $user;
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(?User $user, bool $invite = false): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => [$user === null && ! $invite ? 'required' : 'nullable', 'string', Password::min(8)],
            'is_active' => ['sometimes', 'boolean'],
            'roles' => ['array'],
            'roles.*' => ['string', Rule::exists('roles', 'name')],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function roles(): array
    {
        return Role::query()
            ->orderBy('id')
            ->pluck('name')
            ->map(fn (string $name) => ['value' => $name, 'label' => __("settings.roles.{$name}") === "settings.roles.{$name}" ? $name : __("settings.roles.{$name}")])
            ->values()
            ->all();
    }
}
