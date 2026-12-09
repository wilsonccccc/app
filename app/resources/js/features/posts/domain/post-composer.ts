import { CalendarIcon, ClockIcon, FileTextIcon, SendIcon } from "lucide-react";
import type { Account, ScheduledComment } from "@/shared/types";

export const MODE_OPTIONS = [
  { value: "publish", label: "Publish Now", icon: SendIcon },
  { value: "schedule", label: "Schedule", icon: CalendarIcon },
  { value: "slot", label: "Slot", icon: ClockIcon },
  { value: "draft", label: "Draft", icon: FileTextIcon },
] as const;

export type PostMode = (typeof MODE_OPTIONS)[number]["value"];

/** The delay we recommend (and default to) so users don't have to decide every time. */
export const RECOMMENDED_COMMENT_DELAY_MINUTES = 45;

export const DEFAULT_COMMENT_DELAY_MINUTES = RECOMMENDED_COMMENT_DELAY_MINUTES;

export const COMMENT_DELAY_OPTIONS = [
  { value: 5, label: "5 minutes after" },
  { value: 15, label: "15 minutes after" },
  { value: 30, label: "30 minutes after" },
  { value: 45, label: "45 minutes after" },
  { value: 60, label: "1 hour after" },
  { value: 120, label: "2 hours after" },
] as const;

/** A follow-up comment scheduled to publish a delay after the post goes live. */
export type CommentDraft = {
  content: string;
  delay_minutes: number;
};

/** Mirrors App\Enums\ScheduledCommentStatus (serialized as its int value). */
export const SCHEDULED_COMMENT_STATUS = {
  Pending: 0,
  Scheduled: 1,
  Processing: 2,
  Published: 3,
  Error: 4,
  Skipped: 5,
  Cancelled: 6,
} as const;

export const COMMENT_STATUS_LABEL: Record<number, string> = {
  0: "Pending",
  1: "Scheduled",
  2: "Publishing",
  3: "Published",
  4: "Failed",
  5: "Skipped",
  6: "Cancelled",
};

/** A comment can still be edited or cancelled until it starts publishing. */
export function isScheduledCommentEditable(status: number): boolean {
  return (
    status === SCHEDULED_COMMENT_STATUS.Pending || status === SCHEDULED_COMMENT_STATUS.Scheduled
  );
}

export type PostMetadata = {
  topic_tag: string;
  privacy_level: string;
  allow_comments: boolean;
  allow_duet: boolean;
  allow_stitch: boolean;
  branded_content: boolean;
  brand_organic: boolean;
  board_id: string;
  title: string;
  link: string;
  privacy_status: string;
  made_for_kids: boolean;
  category_id: string;
};

export const DEFAULT_METADATA: PostMetadata = {
  topic_tag: "",
  privacy_level: "PUBLIC_TO_EVERYONE",
  allow_comments: false,
  allow_duet: false,
  allow_stitch: false,
  branded_content: false,
  brand_organic: false,
  board_id: "",
  title: "",
  link: "",
  // Private, not public, and deliberately: while the compliance audit is
  // pending YouTube locks every API upload to private anyway, and a wrongly
  // public video cannot be recalled from a viewer's feed while a wrongly
  // private one is one click to fix.
  privacy_status: "private",
  made_for_kids: false,
  category_id: "",
};

/**
 * The metadata keys each platform understands. A platform absent from here has
 * no settings surface at all, which is a different thing from having one that
 * happens to be empty — see `ownsMetadata`.
 */
const METADATA_KEYS: Record<string, string[]> = {
  threads: ["topic_tag"],
  tiktok: [
    "title",
    "privacy_level",
    "allow_comments",
    "allow_duet",
    "allow_stitch",
    "branded_content",
    "brand_organic",
  ],
  pinterest: ["board_id", "title", "link"],
  youtube: ["title", "privacy_status", "made_for_kids", "category_id"],
};

/** Keep only the metadata keys the account's platform understands, dropping empty values. */
export function metadataForAccount(
  account: Account,
  meta: PostMetadata,
  media: { type: string }[] = [],
): Record<string, unknown> {
  const allowedKeys = METADATA_KEYS[account.social] ?? [];

  return Object.fromEntries(
    Object.entries(meta)
      .filter(([k]) => {
        return allowedKeys.includes(k);
      })
      .filter(([k]) => {
        return k !== "title" || account.social !== "tiktok" || media[0]?.type === "image";
      })
      .filter(([, v]) => {
        return v !== "" && v !== null && v !== undefined;
      }),
  );
}

/**
 * Whether this account's platform has a settings surface the composer owns.
 *
 * What the update path needs to know before deciding to send an *empty*
 * metadata bag. Api\PostController replaces the settings when the key is
 * present and leaves them alone when it is absent, so a platform with settings
 * has to send one either way or its last setting can never be cleared. A
 * platform with none has nothing to say about the column and does not send one.
 */
export function ownsMetadata(account: Account): boolean {
  return (METADATA_KEYS[account.social] ?? []).length > 0;
}

/** Seed editable metadata state from a post's stored metadata. */
export function metadataFromPost(raw: Record<string, unknown> | null | undefined): PostMetadata {
  const m = raw ?? {};

  return {
    topic_tag: (m.topic_tag as string) ?? "",
    privacy_level: (m.privacy_level as string) ?? "",
    allow_comments: !!(m.allow_comments ?? false),
    allow_duet: !!(m.allow_duet ?? false),
    allow_stitch: !!(m.allow_stitch ?? false),
    branded_content: !!(m.branded_content ?? false),
    brand_organic: !!(m.brand_organic ?? false),
    board_id: (m.board_id as string) ?? "",
    title: (m.title as string) ?? "",
    link: (m.link as string) ?? "",
    /**
     * Falls back to the composer's own default rather than blank: a post
     * created through the API or MCP carries no privacy_status (the driver
     * defaults it at publish time), and an empty string matches no option, so
     * the Privacy select would render its placeholder instead of the audience
     * the video will actually get.
     */
    privacy_status: (m.privacy_status as string) || DEFAULT_METADATA.privacy_status,
    made_for_kids: !!(m.made_for_kids ?? false),
    category_id: (m.category_id as string) ?? "",
  };
}

/** One account's slice of a submitted post: its text and its platform settings. */
export type ComposerItem = {
  account: Account;
  content: string;
  metadata: Record<string, unknown>;
};

/**
 * What the composer has assembled, in the one shape both submit paths read.
 *
 * Creating a post fans this out into an `items` array for Inertia; updating one
 * unwraps its single item into a flat PUT body. Assembling it once is what lets
 * a single composer feed either.
 */
export type ComposerDraft = {
  mode: PostMode;
  /** The moment the post is aimed at, or undefined for a draft or publish-now. */
  at: number | undefined;
  media: { url: string; type: string }[];
  /** The follow-up comment, or null when none was written or none is possible. */
  comment: CommentDraft | null;
  items: ComposerItem[];
};

/** What the composer is being used for. */
export type ComposerIntent = "create" | "edit";

/**
 * What the submit button says it will do.
 *
 * A member without publish rights does not get a quieter version of publishing
 * — their save goes to a reviewer, and the button says so rather than letting
 * them believe the post is on its way out.
 */
export function composerSubmitLabel(
  intent: ComposerIntent,
  mode: PostMode,
  goesToApproval: boolean,
): string {
  if (intent === "create") {
    if (goesToApproval) {
      return "Submit for Approval";
    }

    return mode === "publish"
      ? "Publish Now"
      : mode === "schedule"
        ? "Schedule"
        : mode === "slot"
          ? "Schedule Slot"
          : "Save Draft";
  }

  if (goesToApproval) {
    return "Update & Submit for Approval";
  }

  return mode === "publish"
    ? "Update & Publish"
    : mode === "schedule" || mode === "slot"
      ? "Update Schedule"
      : "Update Draft";
}

/** What a save has to do about the post's follow-up comment. */
export type ScheduledCommentAction = "none" | "create" | "update" | "delete";

/**
 * Bring the post's follow-up comment in line with what the composer holds:
 * blanked means cancel it, changed means rewrite it, new means schedule it.
 *
 * A comment that has already started publishing is out of our hands, so it is
 * left alone whatever the composer says — which is also why the composer
 * renders it as prose rather than as a form.
 */
export function scheduledCommentAction(
  existing: ScheduledComment | null,
  next: CommentDraft | null,
): ScheduledCommentAction {
  if (existing) {
    if (!isScheduledCommentEditable(existing.status)) {
      return "none";
    }

    if (!next) {
      return "delete";
    }

    const changed =
      next.content !== existing.content || next.delay_minutes !== existing.delay_minutes;

    return changed ? "update" : "none";
  }

  return next ? "create" : "none";
}
