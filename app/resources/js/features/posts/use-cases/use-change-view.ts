import { router } from "@inertiajs/react";
import { useCallback } from "react";
import type { ViewMode } from "../types";

/** The two views that read the `posts` prop; the calendar fetches its own range. */
const LIST_VIEWS = new Set<ViewMode>(["feed", "table"]);

/**
 * Switch the posts view, clearing the list when the new view would read the old
 * one's pages.
 *
 * `posts` is a scroll prop, so the feed's "Load more" leaves several pages
 * merged into one array while `meta` still describes only the last of them. The
 * table pages one screen at a time against that `meta`, so inheriting the feed's
 * accumulation puts 45 rows under a "Page 3 of N" counter — and the reverse
 * hands the feed a window starting mid-list. Resetting on the way between them
 * means each view opens on its own page 1.
 */
export function useChangeView(
  current: ViewMode,
  setView: (view: ViewMode) => void,
): (next: ViewMode) => void {
  return useCallback(
    (next: ViewMode) => {
      if (next === current) {
        return;
      }

      setView(next);

      if (LIST_VIEWS.has(current) && LIST_VIEWS.has(next)) {
        router.reload({ only: ["posts"], reset: ["posts"] });
      }
    },
    [current, setView],
  );
}
