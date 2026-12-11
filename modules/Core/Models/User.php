<?php

declare(strict_types=1);

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Modules\Core\Database\Factories\UserFactory;
use Modules\Core\Notifications\ResetPassword;
use Modules\Core\Support\Roles;
use Spatie\Permission\Traits\HasRoles;

/**
 * A user of one company. Lives in the tenant database.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $locale
 * @property bool $is_active
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles;
    use Notifiable;

    protected string $guard_name = 'web';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'locale',
        'is_active',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Reset link on the company's own domain, in Arabic.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPassword(url('/reset-password/'.$token).'?'.http_build_query(['email' => $this->email])));
    }

    public function isSystemManager(): bool
    {
        return $this->hasRole(Roles::SYSTEM_MANAGER);
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
