<?php

declare(strict_types=1);

namespace Modules\Automation\Notifications;

use Illuminate\Notifications\Notification;

/**
 * In-app notification (the bell) sent by an automation rule.
 */
class AutomationNotification extends Notification
{
    public function __construct(
        public readonly string $title,
        public readonly ?string $body,
        public readonly ?string $url,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
        ];
    }
}
