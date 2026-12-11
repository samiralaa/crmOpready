<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Modules\Core\Models\User;
use Modules\Core\Notifications\InviteUser;
use Throwable;

/**
 * Invitation links: valid for 7 days, used once, on the company's own
 * domain. The link is also shown to the manager, who can send it on
 * WhatsApp if email is not set up.
 */
class Invitations
{
    public const BROKER = 'invites';

    /**
     * @return array{link: string, emailed: bool}
     */
    public function send(User $user, User $by): array
    {
        $link = $this->link($user);

        try {
            $user->notify(new InviteUser($link, (string) (tenant('name') ?? config('app.name')), $by->name));
            $emailed = true;
        } catch (Throwable $e) {
            Log::warning('Invitation email failed', ['user' => $user->id, 'error' => $e->getMessage()]);
            $emailed = false;
        }

        return ['link' => $link, 'emailed' => $emailed];
    }

    public function link(User $user): string
    {
        /** @var PasswordBroker $broker */
        $broker = Password::broker(self::BROKER);
        $token = $broker->createToken($user);

        return url('/reset-password/'.$token).'?'.http_build_query(['email' => $user->email, 'invite' => 1]);
    }
}
