<?php

namespace App\Enums;

enum OrganizationRole: string
{
    case Owner = 'owner';
    case Creator = 'creator';
    case Publisher = 'publisher';
    case Approver = 'approver';
    case Manager = 'manager';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Creator => 'Creator',
            self::Publisher => 'Publisher',
            self::Approver => 'Approver',
            self::Manager => 'Manager',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Owner => 'Owns the organization and has full access.',
            self::Creator => 'Creates and edits posts. Publishing always goes through approval.',
            self::Publisher => 'Creates, edits, publishes, retries, and deletes posts without approval.',
            self::Approver => 'Reviews and approves posts without creating or publishing them.',
            self::Manager => 'Manages content, approvals, social accounts, and teammates.',
        };
    }

    /**
     * The capabilities granted by this role. Owners are identified by
     * organization ownership rather than by a membership row, but their
     * effective permission set is still all permissions.
     *
     * @return array<int, SpacePermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner, self::Manager => SpacePermission::all(),
            self::Creator => [
                SpacePermission::CreatePosts,
                SpacePermission::EditPosts,
            ],
            self::Publisher => [
                SpacePermission::CreatePosts,
                SpacePermission::EditPosts,
                SpacePermission::PublishPosts,
                SpacePermission::DeletePosts,
            ],
            self::Approver => [SpacePermission::ApprovePosts],
        };
    }

    /** @return array<int, string> */
    public function permissionValues(): array
    {
        return array_map(fn (SpacePermission $permission) => $permission->value, $this->permissions());
    }

    public function isAssignable(): bool
    {
        return $this !== self::Owner;
    }

    public static function default(): self
    {
        return self::Creator;
    }

    /** @return array<int, self> */
    public static function assignable(): array
    {
        return [self::Creator, self::Publisher, self::Approver, self::Manager];
    }

    /** @return array<int, string> */
    public static function assignableValues(): array
    {
        return array_map(fn (self $role) => $role->value, self::assignable());
    }

    /**
     * Data used by the role picker. Keeping it here means the UI never carries
     * a second copy of the role-to-permission mapping.
     *
     * @return array<int, array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $role) => [
            'value' => $role->value,
            'label' => $role->label(),
            'description' => $role->description(),
        ], self::assignable());
    }

    /**
     * Resolve an exact permission bundle. Anything else is a legacy assignment
     * and deliberately remains unresolved until an administrator changes it.
     *
     * @param  iterable<int, SpacePermission|string>  $permissions
     */
    public static function fromPermissions(iterable $permissions): ?self
    {
        $actual = [];

        foreach ($permissions as $permission) {
            $actual[] = $permission instanceof SpacePermission ? $permission->value : $permission;
        }

        sort($actual);

        foreach (self::assignable() as $role) {
            $expected = $role->permissionValues();
            sort($expected);

            if ($actual === $expected) {
                return $role;
            }
        }

        return null;
    }
}
