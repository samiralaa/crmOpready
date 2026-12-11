<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Models\User;
use Modules\Core\Notifications\InviteUser;
use Modules\Core\Notifications\ResetPassword;
use Modules\Core\Support\Roles;

beforeEach(function () {
    $this->admin = $this->userWithRole(Roles::SYSTEM_MANAGER, ['name' => 'سمير']);
});

it('invites a new user, who chooses a password from the link and is signed in', function () {
    Notification::fake();

    $this->actingAs($this->admin)->post($this->tenantUrl('app/settings/users'), [
        'name' => 'ليلى', 'email' => 'layla@example.com', 'invite' => true, 'roles' => [Roles::SALES_USER],
    ])->assertSessionHasNoErrors()->assertSessionHas('invite_link');

    $user = User::query()->where('email', 'layla@example.com')->sole();
    $link = session('invite_link');

    Notification::assertSentTo($user, InviteUser::class, fn (InviteUser $n) => $n->url === $link && $n->invitedBy === 'سمير');
    expect($link)->toStartWith('http://'.$this->domain.'/reset-password/')->toContain('invite=1');

    auth()->logout();
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
    $token = basename((string) parse_url($link, PHP_URL_PATH));

    $this->get($link)->assertInertia(fn (Assert $page) => $page->component('Auth/ResetPassword')->where('invite', true)->where('email', 'layla@example.com'));

    $this->post($this->tenantUrl('reset-password'), [
        'token' => $token, 'email' => 'layla@example.com', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1', 'invite' => true,
    ])->assertRedirect('/app');

    expect(Auth::id())->toBe($user->id)
        ->and(Hash::check('new-secret-1', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->email_verified_at)->not->toBeNull();

    // The link works once.
    auth()->logout();
    $this->post($this->tenantUrl('reset-password'), [
        'token' => $token, 'email' => 'layla@example.com', 'password' => 'other-secret-2', 'password_confirmation' => 'other-secret-2', 'invite' => true,
    ])->assertSessionHasErrors('email');
});

it('still requires a password when not inviting, and resends invitations', function () {
    Notification::fake();

    $this->actingAs($this->admin)->post($this->tenantUrl('app/settings/users'), ['name' => 'x', 'email' => 'x@example.com'])
        ->assertSessionHasErrors('password');

    $member = $this->userWithRole(Roles::SALES_USER);

    $this->actingAs($this->admin)->post($this->tenantUrl("app/settings/users/{$member->id}/invite"))
        ->assertSessionHas('invite_link');

    Notification::assertSentTo($member, InviteUser::class);

    $this->actingAs($member)->post($this->tenantUrl("app/settings/users/{$this->admin->id}/invite"))->assertForbidden();
});

it('sends a reset link on the company domain without revealing which emails exist', function () {
    Notification::fake();
    $member = $this->userWithRole(Roles::SALES_USER, ['email' => 'member@example.com']);

    $this->get($this->tenantUrl('forgot-password'))->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));

    $this->post($this->tenantUrl('forgot-password'), ['email' => 'member@example.com'])->assertSessionHas('success');
    $this->post($this->tenantUrl('forgot-password'), ['email' => 'nobody@example.com'])->assertSessionHas('success');

    $url = null;
    Notification::assertSentTo($member, ResetPassword::class, function (ResetPassword $n) use (&$url) {
        $url = $n->url;

        return true;
    });
    Notification::assertCount(1);

    expect($url)->toStartWith('http://'.$this->domain.'/reset-password/')->not->toContain('invite');

    // A reset token is not an invitation token.
    $token = basename((string) parse_url((string) $url, PHP_URL_PATH));
    $this->post($this->tenantUrl('reset-password'), [
        'token' => $token, 'email' => 'member@example.com', 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1', 'invite' => true,
    ])->assertSessionHasErrors('email');

    $this->post($this->tenantUrl('reset-password'), [
        'token' => $token, 'email' => 'member@example.com', 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1',
    ])->assertRedirect('/app');

    expect(Hash::check('abcdefgh1', $member->fresh()->password))->toBeTrue();
});

it('does not reset passwords of deactivated users', function () {
    Notification::fake();
    $this->userWithRole(Roles::SALES_USER, ['email' => 'gone@example.com', 'is_active' => false]);

    $this->post($this->tenantUrl('forgot-password'), ['email' => 'gone@example.com'])->assertSessionHas('success');

    Notification::assertNothingSent();
});
