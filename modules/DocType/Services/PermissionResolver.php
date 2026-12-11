<?php

declare(strict_types=1);

namespace Modules\DocType\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Modules\Core\Models\User;
use Modules\DocType\Models\DynamicRecord;
use Modules\DocType\Support\DocTypeDefinition;

/**
 * Permissions on three levels, all read from the DocType definition:
 *
 *  - DocType: may this role read / create / write / delete / export at all?
 *  - Record:  "own" (records they own) or "all".
 *  - Field:   hidden_for / read_only_for roles on each field.
 *
 * System Manager always has full access.
 */
class PermissionResolver
{
    public const READ = 'read';

    public const CREATE = 'create';

    public const WRITE = 'write';

    public const DELETE = 'delete';

    public const EXPORT = 'export';

    public const ACTIONS = [self::READ, self::CREATE, self::WRITE, self::DELETE, self::EXPORT];

    public const SCOPE_ALL = 'all';

    public const SCOPE_OWN = 'own';

    /**
     * The widest scope any of the user's roles grants for $action, or null.
     */
    public function scope(DocTypeDefinition $definition, User $user, string $action): ?string
    {
        if ($user->isSystemManager()) {
            return self::SCOPE_ALL;
        }

        $roles = $user->getRoleNames()->all();
        $best = null;

        foreach ($definition->permissions as $rule) {
            if (! in_array($rule['role'] ?? null, $roles, true)) {
                continue;
            }

            $value = $rule[$action] ?? null;

            if ($value === true || $value === self::SCOPE_ALL) {
                return self::SCOPE_ALL;
            }

            if ($value === self::SCOPE_OWN) {
                $best = self::SCOPE_OWN;
            }
        }

        return $best;
    }

    public function can(DocTypeDefinition $definition, User $user, string $action): bool
    {
        return $this->scope($definition, $user, $action) !== null;
    }

    /**
     * @throws AuthorizationException
     */
    public function authorize(DocTypeDefinition $definition, User $user, string $action): string
    {
        return $this->scope($definition, $user, $action)
            ?? throw new AuthorizationException(__('doctype.forbidden'));
    }

    public function canOnRecord(DocTypeDefinition $definition, User $user, string $action, DynamicRecord $record): bool
    {
        return match ($this->scope($definition, $user, $action)) {
            self::SCOPE_ALL => true,
            self::SCOPE_OWN => (int) $record->getAttribute($definition->ownerField()) === $user->id,
            default => false,
        };
    }

    /**
     * @throws AuthorizationException
     */
    public function authorizeRecord(DocTypeDefinition $definition, User $user, string $action, DynamicRecord $record): void
    {
        if (! $this->canOnRecord($definition, $user, $action, $record)) {
            throw new AuthorizationException(__('doctype.forbidden'));
        }
    }

    /**
     * Fields this user must never see.
     *
     * @return list<string>
     */
    public function hiddenFields(DocTypeDefinition $definition, User $user): array
    {
        return $this->fieldsForRoles($definition, $user, 'hiddenFor');
    }

    /**
     * Fields this user can see but not change (includes hidden ones).
     * Users who may only write their own records cannot hand a record to
     * someone else, so owner_id is locked for them too.
     *
     * @return list<string>
     */
    public function readOnlyFields(DocTypeDefinition $definition, User $user): array
    {
        $fields = [
            ...$this->fieldsForRoles($definition, $user, 'readOnlyFor'),
            ...$this->hiddenFields($definition, $user),
        ];

        if ($definition->hasField('owner_id') && $this->scope($definition, $user, self::WRITE) !== self::SCOPE_ALL) {
            $fields[] = 'owner_id';
        }

        return array_values(array_unique($fields));
    }

    /**
     * @return array<string, bool>
     */
    public function abilities(DocTypeDefinition $definition, User $user): array
    {
        $abilities = [];

        foreach (self::ACTIONS as $action) {
            $abilities[$action] = $this->can($definition, $user, $action);
        }

        return $abilities;
    }

    /**
     * @param  'hiddenFor'|'readOnlyFor'  $property
     * @return list<string>
     */
    private function fieldsForRoles(DocTypeDefinition $definition, User $user, string $property): array
    {
        if ($user->isSystemManager()) {
            return [];
        }

        $roles = $user->getRoleNames()->all();
        $fields = [];

        foreach ($definition->fields as $field) {
            if (array_intersect($field->{$property}, $roles) !== []) {
                $fields[] = $field->name;
            }
        }

        return $fields;
    }
}
