// @vitest-environment jsdom
import { renderHook } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { router } from "@/test/inertia";
import { resetInertia } from "@/test/inertia";
import type { ViewMode } from "../types";
import { useChangeView } from "./use-change-view";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

function change(from: ViewMode, to: ViewMode) {
  const setView = vi.fn();

  const { result } = renderHook(() => {
    return useChangeView(from, setView);
  });

  result.current(to);

  return setView;
}

describe("useChangeView", () => {
  beforeEach(() => {
    resetInertia();
    router.reload.mockClear();
  });

  it("drops the accumulated pages when moving between the two list views", () => {
    const setView = change("feed", "table");

    expect(setView).toHaveBeenCalledWith("table");
    expect(router.reload).toHaveBeenCalledWith({ only: ["posts"], reset: ["posts"] });
  });

  it("drops them in the other direction too", () => {
    change("table", "feed");

    expect(router.reload).toHaveBeenCalledWith({ only: ["posts"], reset: ["posts"] });
  });

  // The calendar fetches its own range, so it neither leaves an accumulation
  // behind nor inherits one.
  it("leaves the list alone when the calendar is either end of the switch", () => {
    change("calendar", "table");
    change("feed", "calendar");

    expect(router.reload).not.toHaveBeenCalled();
  });

  it("does nothing when the view is already the one asked for", () => {
    const setView = change("table", "table");

    expect(setView).not.toHaveBeenCalled();
    expect(router.reload).not.toHaveBeenCalled();
  });
});
