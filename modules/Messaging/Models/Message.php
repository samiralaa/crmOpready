<?php

declare(strict_types=1);

namespace Modules\Messaging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Models\User;

/**
 * @property int $id
 * @property int $conversation_id
 * @property string $direction
 * @property string $type
 * @property string|null $body
 * @property string|null $media_id
 * @property string|null $media_mime
 * @property string|null $media_name
 * @property string|null $template_name
 * @property string|null $external_id
 * @property string $status
 * @property string|null $error
 * @property int|null $sent_by
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 */
class Message extends Model
{
    public const IN = 'in';

    public const OUT = 'out';

    /** Delivery statuses in the order WhatsApp reports them. */
    public const STATUS_ORDER = ['queued' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /**
     * Short text for conversation lists.
     */
    public function preview(): string
    {
        return match ($this->type) {
            'text', 'template' => mb_strimwidth((string) $this->body, 0, 120, '…'),
            'image' => '📷 '.($this->body ?: __('messaging.types.image')),
            'document' => '📄 '.($this->media_name ?: __('messaging.types.document')),
            'audio' => '🎤 '.__('messaging.types.audio'),
            'video' => '🎬 '.__('messaging.types.video'),
            'location' => '📍 '.__('messaging.types.location'),
            default => __('messaging.types.other'),
        };
    }
}
