// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { TooltipProvider } from "@zilfu/ui/tooltip";
import { afterEach, describe, expect, it, vi } from "vitest";
import { resetInertia, router } from "@/test/inertia";
import type { AccountPosts, PostRow } from "../types";
import { PostsTable } from "./posts-table";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

afterEach(() => {
  resetInertia();
});

function row(overrides: Partial<PostRow> = {}): PostRow {
  return {
    post_id: 1,
    published_at: "2026-07-24T10:00:00+00:00",
    permalink: "https://instagram.com/p/1",
    imported: false,
    excerpt: "Behind the scenes of building Zilfu.",
    thumbnail: null,
    metrics: {
      likes: { value: 40, status: "ok", reason: null },
      saves: { value: 7, status: "ok", reason: null },
    },
    interactions: {
      total: 47,
      source: "summed",
      components: { likes: 40, saves: 7 },
      status: "ok",
      reason: null,
    },
    ...overrides,
  };
}

/**
 * The catalogue is the server's, so the fixture carries it whole — a table
 * that named its own columns is exactly what this payload exists to prevent.
 */
function posts(overrides: Partial<AccountPosts> = {}): AccountPosts {
  return {
    contract: "analytics.v2",
    account: {
      id: 7,
      social: "instagram",
      display_name: "Zilfu",
      handler: null,
      avatar: null,
      disconnected_at: null,
    },
    range: {
      from: "2026-07-01",
      to: "2026-07-31",
      timezone: "Europe/Rome",
      days: 31,
      previous_from: "2026-06-01",
      previous_to: "2026-06-30",
    },
    collection: {
      state: "ok",
      reason: null,
      remedy: null,
      last_collected_at: null,
      cadence_hours: 6,
      polling_window_days: 30,
    },
    sort: {
      key: "published_at",
      direction: "desc",
      options: [
        { key: "published_at", label: "Published", sortable: true, reason: null },
        { key: "interactions", label: "Interactions", sortable: true, reason: null },
        { key: "likes", label: "Likes", sortable: true, reason: null },
        { key: "saves", label: "Saves", sortable: true, reason: null },
      ],
    },
    columns: [
      {
        key: "likes",
        label: "Likes",
        definition: "People who liked the post.",
        unit: "actions",
        headline: false,
        status: "ok",
        reason: null,
      },
      {
        key: "saves",
        label: "Saves",
        definition: "People who saved the post.",
        unit: "actions",
        headline: false,
        status: "ok",
        reason: null,
      },
    ],
    data: [row()],
    meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
    ...overrides,
  };
}

/**
 * The provider opens on no delay: the tooltip is what an unsortable header
 * offers in place of a sort, so a test that touches the trigger has to watch it
 * open inside the test rather than let it mount on a timer once the run is over.
 */
function renderTable(payload: AccountPosts) {
  return render(
    <TooltipProvider delayDuration={0}>
      <PostsTable posts={payload} />
    </TooltipProvider>,
  );
}

describe("PostsTable", () => {
  it("takes its columns from the account's own catalogue", () => {
    renderTable(posts());

    const headers = screen.getAllByRole("columnheader").map((header) => {
      return header.textContent;
    });

    expect(headers).toEqual(["Post", "Published", "Likes", "Saves"]);
    expect(screen.getByText("40")).toBeInTheDocument();
    expect(screen.getByText("7")).toBeInTheDocument();
  });

  /**
   * The score gets no column of its own: where a platform publishes a total the
   * catalogue already carries it, and where it does not, the column was a name
   * Zilfu coined standing among the network's own — beside the very components
   * it was summed from. `KpiRow` refuses the same tile for the same reason.
   */
  it("gives the derived interaction score no column of its own", () => {
    renderTable(posts());

    const headers = screen.getAllByRole("columnheader").map((header) => {
      return header.textContent;
    });

    expect(headers).not.toContain("Interactions");
    expect(screen.queryByText("47")).not.toBeInTheDocument();
  });

  /**
   * The score is derived per post and the metrics live in a JSON blob, so the
   * order can only come from the server — and going through the URL is what
   * makes the sorted view survive a refresh.
   */
  it("sorts by a column when its header is clicked", async () => {
    const user = userEvent.setup();

    renderTable(posts());

    await user.click(screen.getByRole("button", { name: "Saves" }));

    expect(router.get).toHaveBeenCalledWith(
      "/analytics",
      {
        account_id: "7",
        from: "2026-07-01",
        to: "2026-07-31",
        sort: "saves",
        dir: "desc",
        page: "1",
      },
      expect.objectContaining({ only: ["posts"], preserveScroll: true, preserveState: true }),
    );
  });

  it("flips the direction when the column already in force is clicked", async () => {
    const user = userEvent.setup();

    renderTable(posts());

    await user.click(screen.getByRole("button", { name: "Published" }));

    expect(router.get).toHaveBeenCalledWith(
      "/analytics",
      expect.objectContaining({ sort: "published_at", dir: "asc" }),
      expect.anything(),
    );
  });

  it("returns to the first page when the order changes", async () => {
    const user = userEvent.setup();

    renderTable(posts({ meta: { current_page: 3, last_page: 5, per_page: 20, total: 95 } }));

    await user.click(screen.getByRole("button", { name: "Likes" }));

    expect(router.get).toHaveBeenCalledWith(
      "/analytics",
      expect.objectContaining({ page: "1" }),
      expect.anything(),
    );
  });

  /**
   * A metric the account declares but cannot collect keeps its column — the
   * gap is the finding — but every cell under it is an em-dash, so ordering by
   * it would shuffle the rows on nothing at all. The reason has to be readable,
   * not merely labelled, so the tooltip is opened here too.
   */
  it("refuses to sort by a metric that carries no values, and says why", async () => {
    const user = userEvent.setup();
    const payload = posts();

    const saves = payload.sort.options.find((option) => {
      return option.key === "saves";
    });

    Object.assign(saves!, { sortable: false, reason: "permission_missing" });
    renderTable(payload);

    expect(screen.queryByRole("button", { name: "Saves" })).not.toBeInTheDocument();

    const header = screen.getByRole("button", {
      name: "Saves: This connection is missing the permission it needs.",
    });

    await user.hover(header);

    expect(await screen.findByRole("tooltip")).toHaveTextContent(
      "This connection is missing the permission it needs.",
    );

    await user.click(header);

    expect(router.get).not.toHaveBeenCalled();
  });

  /**
   * A metric that was never collected is not a metric that measured nothing,
   * and a column of zeros reads as a quiet account rather than a missing
   * permission.
   */
  it("shows an em-dash, never a zero, for a metric that was not collected", () => {
    renderTable(
      posts({
        data: [
          row({
            metrics: {
              likes: { value: 40, status: "ok", reason: null },
              saves: { value: null, status: "unavailable", reason: "permission_missing" },
            },
          }),
        ],
      }),
    );

    expect(screen.getByText("40")).toBeInTheDocument();
    expect(screen.getByText("—")).toBeInTheDocument();
    expect(screen.queryByText("0")).not.toBeInTheDocument();
  });

  it("opens the post from its own caption", () => {
    renderTable(posts());

    const link = screen.getByRole("link", { name: /Behind the scenes of building Zilfu/ });

    expect(link).toHaveAttribute("href", "https://instagram.com/p/1");
    expect(link).toHaveAttribute("target", "_blank");
    expect(link).toHaveAttribute("rel", expect.stringContaining("noopener"));
  });

  /**
   * TikTok returns no permalink on any publish path. The caption is still the
   * row's label, so it stays put and simply stops being a link — where the old
   * icon column had to vanish entirely and shift the first column with it.
   */
  it("leaves the caption unlinked when the post cannot be opened", () => {
    renderTable(posts({ data: [row({ permalink: null })] }));

    expect(screen.getByText("Behind the scenes of building Zilfu.")).toBeInTheDocument();
    expect(screen.queryByRole("link", { name: /Behind the scenes/ })).not.toBeInTheDocument();
  });

  it("pages through the range without disturbing the report above it", () => {
    renderTable(posts({ meta: { current_page: 2, last_page: 4, per_page: 20, total: 67 } }));

    expect(screen.getByText(/of 67 posts/)).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Go to page 3" })).toHaveAttribute(
      "href",
      "/analytics?account_id=7&from=2026-07-01&to=2026-07-31&sort=published_at&dir=desc&page=3",
    );
    expect(screen.getByRole("link", { name: "Go to next page" })).toHaveAttribute(
      "href",
      "/analytics?account_id=7&from=2026-07-01&to=2026-07-31&sort=published_at&dir=desc&page=3",
    );
  });

  it("says what the range holds when nothing was published in it", () => {
    renderTable(
      posts({ data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }),
    );

    expect(screen.getByText("No published posts in this range")).toBeInTheDocument();
  });
});
