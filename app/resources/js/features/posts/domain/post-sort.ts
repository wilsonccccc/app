import type { SortOption, StatusTab } from "../types";

/**
 * Every tab but Sent lists work that is still ahead, so it reads forwards —
 * what publishes next belongs on top. Sent is a history and reads backwards.
 *
 * Mirrors the server default in `routes/web.php`; the two must agree or the
 * client would drop a sort from the URL that the server then resolves
 * differently.
 */
export function defaultSort(tab: StatusTab): SortOption {
  return tab === "sent" ? "newest" : "oldest";
}
