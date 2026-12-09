<?php

namespace App\Enums;

/**
 * A user-facing capability that depends on OAuth scopes the account may not
 * carry.
 *
 * These names are the contract with the frontend deliberately: the UI must
 * never see `instagram_business_manage_comments`. Which scopes each one needs,
 * per platform, lives in config('oauth.capability_scopes').
 */
enum AccountCapability: string
{
    case FirstComment = 'first_comment';
    case Inbox = 'inbox';
    case PostImport = 'post_import';
    case PostInsights = 'post_insights';

    /** Short wording for the reconnect prompt. */
    public function label(): string
    {
        return match ($this) {
            self::FirstComment => 'Follow-up comments',
            self::Inbox => 'Inbox',
            self::PostImport => 'Post import',
            self::PostInsights => 'Post insights',
        };
    }

    /**
     * Whether this capability is worth naming in a reconnect prompt.
     *
     * Post import is background enrichment nobody asked for by name, so a badge
     * about it would be noise.
     *
     * The Inbox used to be owner-only here too, because naming a page that 403s
     * would send a customer hunting for a feature they could not open. It is no
     * longer gated, so it names itself like any other capability.
     *
     * Post insights is in that owner-only state now: read_insights is only
     * requested for the app owner while it is unapproved, so every customer
     * account legitimately lacks it and naming it would put a reconnect badge
     * on every Facebook Page in the install — one that reconnecting cannot
     * clear, because the dialog will not offer the permission.
     */
    public function isNameable(): bool
    {
        return match ($this) {
            self::FirstComment, self::Inbox => true,
            self::PostImport, self::PostInsights => false,
        };
    }
}
