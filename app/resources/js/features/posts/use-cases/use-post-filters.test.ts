// @vitest-environment jsdom
import { renderHook } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { resetInertia, router } from "@/test/inertia";
import type { SortOption, StatusTab } from "../types";
import { usePostFilters } from "./use-post-filters";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

function apply(
  current: { tab: StatusTab; account_ids: string[]; sort: SortOption },
  next: Parameters<ReturnType<typeof usePostFilters>["applyFilters"]>[0],
) {
  const { result } = renderHook(() => {
    return usePostFilters(current);
  });

  result.current.applyFilters(next);

  return router.get.mock.calls[0]?.[1] as Record<string, string | string[]>;
}

describe("usePostFilters", () => {
  beforeEach(() => {
    resetInertia();
  });

  it("keeps the filters it was not asked to change", () => {
    const params = apply(
      { tab: "drafts", account_ids: ["4"], sort: "updated" },
      { sort: "newest" },
    );

    expect(params).toEqual({ tab: "drafts", account_ids: ["4"], sort: "newest" });
  });

  /** A plain /posts link should be the plain view, not a URL carrying defaults. */
  it("leaves the default sort out of the URL", () => {
    const params = apply({ tab: "queue", account_ids: [], sort: "newest" }, { sort: "oldest" });

    expect(params).toEqual({ tab: "queue" });
  });

  /**
   * The default differs per tab, so a sort left at the current tab's default was
   * never chosen — the tab being switched to gets its own default instead.
   */
  it("hands a tab switch the new tab's default rather than the old tab's", () => {
    const params = apply({ tab: "queue", account_ids: [], sort: "oldest" }, { tab: "sent" });

    expect(params).toEqual({ tab: "sent" });
  });

  it("carries an explicitly chosen sort across a tab switch", () => {
    const params = apply({ tab: "queue", account_ids: [], sort: "created" }, { tab: "sent" });

    expect(params).toEqual({ tab: "sent", sort: "created" });
  });

  it("resets the merged posts list so a switch shows page 1 instead of appending", () => {
    apply({ tab: "queue", account_ids: [], sort: "newest" }, { sort: "created" });

    expect(router.get.mock.calls[0]?.[2]).toMatchObject({ reset: ["posts"] });
  });
});
