<?php

declare(strict_types=1);

namespace Modules\Messaging\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Central table: WhatsApp phone_number_id → company. Lets one webhook URL
 * serve every company on the platform.
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $external_id
 * @property string|null $app_secret
 */
class MessagingRoute extends Model
{
    use CentralConnection;

    protected $table = 'messaging_routes';

    protected $guarded = ['id'];

    protected $hidden = ['app_secret'];

    protected function casts(): array
    {
        return ['app_secret' => 'encrypted'];
    }
}
