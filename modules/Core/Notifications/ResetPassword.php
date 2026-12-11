<?php

declare(strict_types=1);

namespace Modules\Core\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPassword extends Notification
{
    public function __construct(public readonly string $url) {}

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
            ->subject(__('auth_flow.reset.subject'))
            ->line(__('auth_flow.reset.line'))
            ->action(__('auth_flow.reset.action'), $this->url)
            ->line(__('auth_flow.reset.expiry'))
            ->line(__('auth_flow.reset.ignore'));
    }
}
