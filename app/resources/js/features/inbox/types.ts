/** Tab slugs mirror InboxController::TABS. */
export type InboxTab = "unanswered" | "open" | "archived";

export type InboxFilters = {
  tab: InboxTab;
  account_ids: string[];
};

export type InboxComment = {
  id: number;
  status: number;
  remote_comment_id: string;
  remote_parent_id: string | null;
  author_username: string | null;
  author_name: string | null;
  author_avatar: string | null;
  content: string | null;
  permalink: string | null;
  is_verified: boolean;
  remote_created_at: string | null;
  latest_activity_at: string | null;
  account_id: number;
  post_id: number | null;
  account?: {
    id: number;
    social: string;
    display_name: string;
    handler: string;
    avatar: string | null;
  };
  post?: {
    id: number;
    preview: string;
    /** The post's URL on the platform; null for drafts/unpublished. */
    permalink?: string | null;
    /** First media, for a thumbnail; only present on the opened conversation. */
    media?: { url: string; type: string; alt: string | null } | null;
  } | null;
  thread?: ThreadTurn[];
  last_message?: { content: string; is_owned: boolean } | null;
};

/** One turn in a conversation: either side's platform comment, or an in-app reply. */
export type ThreadTurn = {
  key: string;
  direction: "incoming" | "outgoing";
  source: "platform" | "app";
  content: string | null;
  at: string | null;
  permalink: string | null;
  author_username: string | null;
  author_name: string | null;
  author_avatar: string | null;
  /** Root turn only — the resource ships no per-turn flag for later turns. */
  is_verified?: boolean;
  status: number | null;
  error: string | null;
  /** Present only on in-app reply turns (source "app"); the row to retry. */
  reply_id: number | null;
};
