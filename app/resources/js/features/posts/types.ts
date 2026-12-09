export type AvailableSlot = {
  datetime: string;
  timestamp_ms: number;
  label: string;
};

export type ViewMode = "table" | "calendar" | "feed";

export type StatusTab = "errors" | "queue" | "drafts" | "sent";

/**
 * `newest`/`oldest` sort the tab's own date (published_at on the sent tab,
 * scheduled_at elsewhere); `created`/`updated` sort the row's timestamps.
 */
export type SortOption = "newest" | "oldest" | "created" | "updated";
