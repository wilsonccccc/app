// @vitest-environment jsdom

import { renderHook } from "@testing-library/react";
import { afterEach, expect, it } from "vitest";
import { usePostsView } from "./use-posts-view";

afterEach(() => {
  localStorage.clear();
  window.history.replaceState(null, "", "/posts");
});

it("falls back to the calendar when nothing has been chosen", () => {
  const { result } = renderHook(() => {
    return usePostsView();
  });

  expect(result.current[0]).toBe("calendar");
});

/** The deep link decides this visit on the first render, so the page never
 * mounts the stored view — nor fires its month fetch — on the way. */
it("opens on a linked view and takes the link back out of the URL", () => {
  window.history.replaceState(null, "", "/posts?tab=errors&view=table");

  const { result } = renderHook(() => {
    return usePostsView();
  });

  expect(result.current[0]).toBe("table");
  expect(window.location.search).toBe("?tab=errors");
});

/** The choice is saved, so leaving `view=` in the URL would only serve to undo
 * a later flip of the view toggle on the next reload. */
it("keeps the linked view after the URL has been cleaned", () => {
  window.history.replaceState(null, "", "/posts?view=feed");

  renderHook(() => {
    return usePostsView();
  });

  const { result } = renderHook(() => {
    return usePostsView();
  });

  expect(result.current[0]).toBe("feed");
  expect(window.location.search).toBe("");
});

it("ignores a view the page cannot render", () => {
  localStorage.setItem("posts:view", JSON.stringify("feed"));
  window.history.replaceState(null, "", "/posts?view=gallery");

  const { result } = renderHook(() => {
    return usePostsView();
  });

  expect(result.current[0]).toBe("feed");
  expect(window.location.search).toBe("?view=gallery");
});
