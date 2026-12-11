<?php

declare(strict_types=1);

namespace Modules\Messaging\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;
use Modules\Core\Support\Workspace;
use Modules\DocType\Support\RecordActions;
use Modules\Messaging\Models\Conversation;

class MessagingServiceProvider extends ServiceProvider
{
    public function boot(Workspace $workspace, RecordActions $actions): void
    {
        Route::group([], __DIR__.'/../routes/central.php');

        $workspace->addLink('sales', ['ar' => 'صندوق الواتساب', 'en' => 'WhatsApp inbox'], '/app/inbox');
        $workspace->addLink('settings', ['ar' => 'واتساب', 'en' => 'WhatsApp'], '/app/settings/whatsapp', Roles::SYSTEM_MANAGER);

        $label = ['ar' => 'واتساب', 'en' => 'WhatsApp'];
        $actions->add('Lead', 'whatsapp', $label, 'whatsapp', '/app/inbox/start?doctype=Lead&id={id}', ['mobile']);
        $actions->add('Contact', 'whatsapp', $label, 'whatsapp', '/app/inbox/start?doctype=Contact&id={id}', ['whatsapp', 'mobile']);
        $actions->add('Quote', 'whatsapp', ['ar' => 'إرسال واتساب', 'en' => 'Send on WhatsApp'], 'whatsapp', '/app/inbox/start?doctype=Quote&id={id}', ['contact_id']);

        // Unread chats for the badge in the top bar.
        Inertia::share('inbox_unread', function (): ?int {
            $user = auth()->user();

            if (! tenancy()->initialized || ! $user instanceof User) {
                return null;
            }

            return Conversation::query()
                ->visibleTo($user)
                ->where('status', Conversation::OPEN)
                ->where('unread_count', '>', 0)
                ->where(fn ($q) => $q->where('assigned_to', $user->id)->orWhereNull('assigned_to'))
                ->count();
        });
    }
}
