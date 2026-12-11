<?php

declare(strict_types=1);

namespace Modules\Messaging\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;

/**
 * A WhatsApp chat with one customer number.
 *
 * @property int $id
 * @property int $channel_id
 * @property string $wa_id
 * @property string|null $contact_name
 * @property int|null $lead_id
 * @property int|null $contact_id
 * @property int|null $organization_id
 * @property int|null $assigned_to
 * @property string $status
 * @property int $unread_count
 * @property string|null $last_message_preview
 * @property Carbon|null $last_message_at
 * @property Carbon|null $last_inbound_at
 */
class Conversation extends Model
{
    public const OPEN = 'open';

    public const CLOSED = 'closed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'unread_count' => 'integer',
        ];
    }

    /**
     * Free-form messages are allowed only within 24 hours of the customer's
     * last message; after that only approved templates can be sent.
     */
    public function windowOpen(): bool
    {
        return $this->last_inbound_at !== null && $this->last_inbound_at->gt(now()->subDay());
    }

    public function phone(): string
    {
        return '+'.$this->wa_id;
    }

    /**
     * Managers see every conversation; others see theirs and unassigned ones.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSystemManager() || $user->hasRole(Roles::SALES_MANAGER)) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('assigned_to', $user->id)->orWhereNull('assigned_to'));
    }

    /**
     * @return BelongsTo<Channel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}
