<?php

declare(strict_types=1);

namespace Modules\Messaging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Models\User;

/**
 * A company's WhatsApp number. Driver "fake" lets a company try the inbox
 * before connecting Meta; driver "meta" talks to the WhatsApp Cloud API.
 *
 * @property int $id
 * @property string $name
 * @property string $driver
 * @property string|null $phone_number_id
 * @property string|null $display_phone
 * @property string|null $waba_id
 * @property string|null $access_token
 * @property string|null $app_secret
 * @property string $default_country_code
 * @property bool $auto_create_lead
 * @property int|null $default_owner_id
 * @property bool $is_active
 */
class Channel extends Model
{
    public const DRIVER_FAKE = 'fake';

    public const DRIVER_META = 'meta';

    protected $table = 'messaging_channels';

    protected $guarded = ['id'];

    /** Same defaults as the table, so new models behave like saved ones. */
    protected $attributes = [
        'type' => 'whatsapp',
        'driver' => self::DRIVER_FAKE,
        'default_country_code' => '966',
        'auto_create_lead' => true,
        'is_active' => true,
    ];

    protected $hidden = ['access_token', 'app_secret'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'app_secret' => 'encrypted',
            'auto_create_lead' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * The company's active WhatsApp channel (one per company in v1).
     */
    public static function current(): ?self
    {
        return self::query()->where('type', 'whatsapp')->where('is_active', true)->orderBy('id')->first();
    }

    public function isFake(): bool
    {
        return $this->driver === self::DRIVER_FAKE;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function defaultOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_owner_id');
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'channel_id');
    }

    /**
     * @return HasMany<WhatsAppTemplate, $this>
     */
    public function templates(): HasMany
    {
        return $this->hasMany(WhatsAppTemplate::class, 'channel_id');
    }
}
