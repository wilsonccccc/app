<?php

namespace App\Enums;

enum SpacePermission: string
{
    case CreatePosts = 'create_posts';
    case EditPosts = 'edit_posts';
    case PublishPosts = 'publish_posts';
    case ApprovePosts = 'approve_posts';
    case DeletePosts = 'delete_posts';
    case ManageAccounts = 'manage_accounts';
    case ManageTeam = 'manage_team';

    public function label(): string
    {
        return match ($this) {
            self::CreatePosts => 'Create posts',
            self::EditPosts => 'Edit posts',
            self::PublishPosts => 'Publish posts',
            self::ApprovePosts => 'Approve posts',
            self::DeletePosts => 'Delete posts',
            self::ManageAccounts => 'Manage accounts',
            self::ManageTeam => 'Manage team',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::CreatePosts => 'Compose new posts and drafts.',
            self::EditPosts => 'Edit existing posts.',
            self::PublishPosts => 'Schedule, publish, and retry posts.',
            self::ApprovePosts => 'Review and approve posts submitted for approval.',
            self::DeletePosts => 'Delete posts.',
            self::ManageAccounts => 'Connect and disconnect social accounts.',
            self::ManageTeam => 'Invite, remove, and re-permission members.',
        };
    }

    /**
     * All permission backing values.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $permission) => $permission->value, self::cases());
    }

    /**
     * All permissions.
     *
     * @return array<int, self>
     */
    public static function all(): array
    {
        return self::cases();
    }

    /**
     * Permissions that grant some level of post/content access.
     *
     * Holding any of these makes a member a content collaborator (e.g. bio page access).
     *
     * @return array<int, self>
     */
    public static function postPermissions(): array
    {
        return [self::CreatePosts, self::EditPosts, self::PublishPosts, self::DeletePosts];
    }
}
