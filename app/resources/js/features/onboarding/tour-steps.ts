export type TourStep = {
  /** The `data-tour` value of the element the step points at. */
  target: string;
  title: string;
  body: string;
  /** Which side of the target the card opens on. */
  side: "right" | "bottom";
  align?: "start" | "center" | "end";
  /**
   * A `data-tour` link the cursor clicks first when it leads to another page:
   * the target itself for a nav row, or the row that reaches a page-level
   * target. Skipped when its page is already the one showing.
   */
  via?: string;
};

/**
 * The tour, in the order the week runs: connect, write, schedule, reply,
 * measure, then where the setup lives. A step whose element is not on screen
 * for this user (no permission for it) is dropped when the tour starts.
 */
export const TOUR_STEPS: TourStep[] = [
  {
    target: "connect",
    title: "Connect your accounts",
    body: "Add the profiles you post to. They show up in this list, and clicking one filters your posts to it.",
    side: "right",
  },
  {
    target: "new-post",
    title: "Write a post",
    body: "Write it once, pick the accounts, then publish now or schedule it. Press C on any page to start one.",
    side: "right",
  },
  {
    target: "posts-view",
    title: "See what's scheduled",
    body: "Your posts on a calendar, a feed or a table. In the calendar, drag a post to another day to move it.",
    side: "bottom",
    align: "end",
    via: "nav-posts",
  },
  {
    target: "nav-inbox",
    title: "Reply to comments",
    body: "Comments on your Instagram, Facebook and Threads posts land here, so you can answer without opening each app.",
    side: "right",
    via: "nav-inbox",
  },
  {
    target: "nav-analytics",
    title: "Track what works",
    body: "Followers, engagement and per-post numbers for each account. Share the report as a link or export it.",
    side: "right",
    via: "nav-analytics",
  },
  {
    target: "settings",
    title: "Settings",
    body: "Manage your accounts, set your posting times, and connect AI agents or the API.",
    side: "right",
  },
];
