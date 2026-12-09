/**
 * Mirrors App\Enums\InboxCommentStatus (serialized as its int value) — keep in sync.
 *
 * `Archived` is the stored name and the one the API and the `archived` tab slug
 * speak; the UI calls it **Ignored** throughout. Rename the strings, not this.
 */
export const INBOX_STATUS = { Open: 0, Replied: 1, Archived: 2 } as const;

/** Mirrors the backend comment-reply status enum (serialized as its int value) — keep in sync. */
export const REPLY_STATUS = { Draft: 0, Processing: 1, Published: 2, Error: 3 } as const;
