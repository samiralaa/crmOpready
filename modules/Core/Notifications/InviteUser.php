<?php

declare(strict_types=1);

namespace Modules\Core\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "You have been added to <company>": a link to choose a password.
 */
class InviteUser extends Notification
{
    public function __construct(
        public readonly string $url,
        public readonly string $company,
        public readonly string $invitedBy,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('auth_flow.invite.subject', ['company' => $this->company]))
            ->greeting(__('auth_flow.invite.greeting', ['name' => $notifiable->name ?? '']))
            ->line(__('auth_flow.invite.line', ['inviter' => $this->invitedBy, 'company' => $this->company]))
            ->action(__('auth_flow.invite.action'), $this->url)
            ->line(__('auth_flow.invite.expiry'));
    }
}
