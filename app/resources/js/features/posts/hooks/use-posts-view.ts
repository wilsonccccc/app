import { useState } from "react";
import { useStorage } from "@/shared/hooks/use-storage";
import type { ViewMode } from "../types";

const STORAGE_KEY = "posts:view";

const VIEW_MODES = new Set<ViewMode>(["table", "calendar", "feed"]);

/**
 * Adopt a `?view=` deep link, then take it back out of the URL.
 *
 * Stripping it keeps the link from outliving the visit: leaving `view=table`
 * behind would make a later flip of the view toggle spring back on the next
 * reload, and the choice is already saved.
 */
function consumeViewParam(): void {
  const params = new URLSearchParams(window.location.search);
  const view = params.get("view");

  if (!view || !VIEW_MODES.has(view as ViewMode)) {
    return;
  }

  localStorage.setItem(STORAGE_KEY, JSON.stringify(view));
  params.delete("view");

  const query = params.toString();

  // Carrying the existing state object over rather than passing null: Inertia
  // keeps the visited page in there, and dropping it leaves the back button
  // with nothing to restore.
  window.history.replaceState(
    window.history.state,
    "",
    `${window.location.pathname}${query ? `?${query}` : ""}`,
  );
}

/**
 * The posts view, honouring a `?view=` deep link ahead of the stored preference.
 *
 * The link is consumed in a state initializer rather than an effect so the
 * write lands before `useStorage` reads it on the very same render. An effect
 * runs after the children have mounted, which would open the stored view — and
 * fire the calendar's month fetch — for a frame before swapping it out.
 */
export function usePostsView(): [ViewMode, (view: ViewMode) => void] {
  useState(consumeViewParam);

  return useStorage<ViewMode>(STORAGE_KEY, "calendar");
}
