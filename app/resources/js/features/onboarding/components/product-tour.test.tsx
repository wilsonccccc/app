// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { useState } from "react";
import { afterEach, beforeAll, expect, it, vi } from "vitest";
import { SidebarProvider } from "@/components/ui/sidebar";
import { ProductTourProvider, useProductTour } from "@/shared/hooks/use-product-tour";
import { resetInertia, router, setPageProps } from "@/test/inertia";
import { ProductTour } from "./product-tour";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

// Reduced motion zeroes every glide, so a step's card is up right after the
// opening beat instead of after a second of travel.
beforeAll(() => {
  vi.stubGlobal("matchMedia", (query: string) => {
    return {
      matches: query.includes("reduced-motion"),
      media: query,
      addEventListener: () => {},
      removeEventListener: () => {},
    };
  });
});

afterEach(() => {
  sessionStorage.clear();

  return resetInertia();
});

const WAIT = { timeout: 3000 };

const user = userEvent.setup({ pointerEventsCheck: 0 });

// The card is queried by text and label rather than role: jsdom lays nothing
// out, so Radix reads the anchor as detached and hides the card, which drops
// it from the accessibility tree the role queries walk. The same hiding sets
// `pointer-events: none`, so the clicks skip that check.

function Replay() {
  const { start } = useProductTour();

  return (
    <button type="button" onClick={start}>
      Replay
    </button>
  );
}

/** Connect, opening a stand-in for the accounts sheet as the real one does. */
function Connect() {
  const [open, setOpen] = useState(false);

  return (
    <>
      <button
        type="button"
        data-tour="connect"
        onClick={() => {
          setOpen(true);
        }}
      >
        Connect
      </button>
      {open && (
        <div role="dialog" data-state="open">
          <button
            type="button"
            onClick={() => {
              setOpen(false);
            }}
          >
            Close accounts
          </button>
        </div>
      )}
    </>
  );
}

/** A dialog that has nothing to do with the tour. */
function Preview() {
  const [open, setOpen] = useState(false);

  return (
    <>
      <button
        type="button"
        onClick={() => {
          setOpen(true);
        }}
      >
        Preview
      </button>
      {open && (
        <div role="dialog" data-state="open">
          <button
            type="button"
            onClick={() => {
              setOpen(false);
            }}
          >
            Close preview
          </button>
        </div>
      )}
    </>
  );
}

/** A page-level target that goes away when the user leaves, and comes back. */
function PostsPage() {
  const [here, setHere] = useState(true);

  return (
    <>
      <a href="/" data-tour="nav-posts">
        Posts
      </a>
      {here && <div data-tour="posts-view">Views</div>}
      <button
        type="button"
        onClick={() => {
          setHere(!here);
        }}
      >
        {here ? "Leave" : "Return"}
      </button>
    </>
  );
}

/** A stand-in shell: the elements the tour points at, minus the ones this user would not have. */
function renderShell(extra?: React.ReactNode) {
  return render(
    <SidebarProvider>
      <ProductTourProvider>
        <Connect />
        <button type="button" data-tour="new-post">
          New post
        </button>
        {extra}
        <a href="/posts?settings=accounts" data-tour="settings">
          Settings
        </a>
        <Replay />
        <ProductTour />
      </ProductTourProvider>
    </SidebarProvider>,
  );
}

it("walks the steps this user has and records the finish", async () => {
  setPageProps({ product_tour: true });
  renderShell();

  expect(await screen.findByText("Connect your accounts", undefined, WAIT)).toBeInTheDocument();
  expect(screen.getByText("1 of 3")).toBeInTheDocument();

  await user.click(screen.getByText("Next"));
  expect(await screen.findByText("Write a post", undefined, WAIT)).toBeInTheDocument();

  // No calendar, inbox or analytics in this shell: straight on to Settings.
  await user.click(screen.getByText("Next"));
  expect(await screen.findByText("3 of 3", undefined, WAIT)).toBeInTheDocument();

  await user.click(screen.getByText("Done"));

  await vi.waitFor(() => {
    expect(router.post).toHaveBeenCalledWith(
      "/tour/seen",
      { completed: true, step: 3, steps: 3 },
      expect.anything(),
    );
  });

  // Recorded at once; the cursor fades out after.
  await vi.waitFor(() => {
    expect(screen.queryByTestId("tour-cursor")).toBeNull();
  });
});

it("records a skip with the step it was closed on", async () => {
  setPageProps({ product_tour: true });
  renderShell();

  await screen.findByText("Connect your accounts", undefined, WAIT);
  await user.click(screen.getByText("Next"));
  await screen.findByText("Write a post", undefined, WAIT);
  await user.click(screen.getByLabelText("Close tour"));

  await vi.waitFor(() => {
    expect(router.post).toHaveBeenCalledWith(
      "/tour/seen",
      { completed: false, step: 2, steps: 3 },
      expect.anything(),
    );
  });
});

it("clicks through to a step's page before opening its card", async () => {
  let onFinish: ((event: unknown) => void) | null = null;

  // Once: the next test must get the stock mock back, not this one.
  vi.mocked(router.on).mockImplementationOnce(((event: string, callback: () => void) => {
    if (event === "finish") {
      onFinish = callback;
    }

    return () => {
      onFinish = null;
    };
  }) as never);

  const visited = vi.fn();

  setPageProps({ product_tour: true });
  renderShell(
    <a
      href="/analytics"
      data-tour="nav-analytics"
      onClick={(event) => {
        event.preventDefault();
        visited();
        // The layout's poll finishing is not this visit; the tour waits on.
        onFinish?.({ detail: { visit: { url: new URL("http://localhost/posts") } } });
        onFinish?.({ detail: { visit: { url: new URL("http://localhost/analytics") } } });
      }}
    >
      Analytics
    </a>,
  );

  await screen.findByText("Connect your accounts", undefined, WAIT);
  await user.click(screen.getByText("Next"));
  await screen.findByText("Write a post", undefined, WAIT);
  expect(visited).not.toHaveBeenCalled();

  await user.click(screen.getByText("Next"));

  expect(await screen.findByText("Track what works", undefined, WAIT)).toBeInTheDocument();
  expect(visited).toHaveBeenCalledTimes(1);
});

it("steps aside for what its card opened, then carries on from the next step", async () => {
  setPageProps({ product_tour: true });
  renderShell();

  await screen.findByText("Connect your accounts", undefined, WAIT);
  await user.click(screen.getByText("Connect"));

  await vi.waitFor(() => {
    expect(screen.queryByText("Connect your accounts")).toBeNull();
  });

  // Nothing comes back over the sheet, however long it stays open.
  await new Promise((resolve) => {
    setTimeout(resolve, 700);
  });
  expect(screen.queryByText("Write a post")).toBeNull();

  await user.click(screen.getByText("Close accounts"));

  expect(await screen.findByText("Write a post", undefined, WAIT)).toBeInTheDocument();
  expect(screen.getByText("2 of 3")).toBeInTheDocument();
});

const AUTH = { user: { id: 7 }, spaces: [], paused_organizations: [] };

it("picks up after a connect's round trip at the step after it", async () => {
  sessionStorage.setItem(
    "zilfu.product-tour",
    JSON.stringify({ user: 7, step: "connect", acted: true }),
  );
  setPageProps({ product_tour: true, auth: AUTH });
  renderShell();

  expect(await screen.findByText("Write a post", undefined, WAIT)).toBeInTheDocument();
  expect(screen.queryByText("Connect your accounts")).toBeNull();
});

it("starts its own tour for whoever signs in next in the tab", async () => {
  sessionStorage.setItem(
    "zilfu.product-tour",
    JSON.stringify({ user: 3, step: "new-post", acted: true }),
  );
  setPageProps({ product_tour: true, auth: AUTH });
  renderShell();

  expect(await screen.findByText("Connect your accounts", undefined, WAIT)).toBeInTheDocument();
  expect(screen.getByText("1 of 3")).toBeInTheDocument();
});

it("brings the same step back after a dialog it didn't open", async () => {
  setPageProps({ product_tour: true });
  renderShell(<Preview />);

  await screen.findByText("Connect your accounts", undefined, WAIT);
  await user.click(screen.getByText("Preview"));

  await vi.waitFor(() => {
    expect(screen.queryByText("Connect your accounts")).toBeNull();
  });

  await user.click(screen.getByText("Close preview"));

  expect(await screen.findByText("Connect your accounts", undefined, WAIT)).toBeInTheDocument();
  expect(screen.getByText("1 of 3")).toBeInTheDocument();
});

it("waits for a step's target to come back when the user leaves its page", async () => {
  setPageProps({ product_tour: true });
  renderShell(<PostsPage />);

  await screen.findByText("Connect your accounts", undefined, WAIT);
  await user.click(screen.getByText("Next"));
  await screen.findByText("Write a post", undefined, WAIT);
  await user.click(screen.getByText("Next"));
  await screen.findByText("See what's scheduled", undefined, WAIT);

  await user.click(screen.getByText("Leave"));

  await vi.waitFor(() => {
    expect(screen.queryByText("See what's scheduled")).toBeNull();
  });

  await user.click(screen.getByText("Return"));

  expect(await screen.findByText("See what's scheduled", undefined, WAIT)).toBeInTheDocument();
  expect(screen.getByText("3 of 4")).toBeInTheDocument();
});

it("ends only on an Escape aimed at the card", async () => {
  setPageProps({ product_tour: true });
  renderShell(<input aria-label="Search" />);

  await screen.findByText("Connect your accounts", undefined, WAIT);

  // Clearing a field elsewhere on the page leaves the tour alone.
  await user.click(screen.getByLabelText("Search"));
  await user.keyboard("{Escape}");
  expect(screen.getByText("Connect your accounts")).toBeInTheDocument();
  expect(router.post).not.toHaveBeenCalled();

  screen.getByText("Next").focus();
  await user.keyboard("{Escape}");

  await vi.waitFor(() => {
    expect(router.post).toHaveBeenCalledWith(
      "/tour/seen",
      { completed: false, step: 1, steps: 3 },
      expect.anything(),
    );
  });
});

it("never starts on a phone", async () => {
  const width = window.innerWidth;

  Object.defineProperty(window, "innerWidth", { configurable: true, value: 390 });

  try {
    setPageProps({ product_tour: true });
    renderShell();

    await new Promise((resolve) => {
      setTimeout(resolve, 700);
    });

    expect(screen.queryByText("Connect your accounts")).toBeNull();
    expect(screen.queryByTestId("tour-cursor")).toBeNull();
    expect(router.post).not.toHaveBeenCalled();
  } finally {
    Object.defineProperty(window, "innerWidth", { configurable: true, value: width });
  }
});

it("waits for the trial offer to be answered", async () => {
  setPageProps({ product_tour: true, trial_offer: { days: 7, plan: {} } });
  renderShell();

  await new Promise((resolve) => {
    setTimeout(resolve, 700);
  });

  expect(screen.queryByText("Connect your accounts")).toBeNull();
  expect(screen.queryByTestId("tour-cursor")).toBeNull();
});

it("replays on request without recording anything", async () => {
  setPageProps({ product_tour: false });
  renderShell();

  expect(screen.queryByTestId("tour-cursor")).toBeNull();

  await user.click(screen.getByRole("button", { name: "Replay" }));
  await screen.findByText("Connect your accounts", undefined, WAIT);
  await user.click(screen.getByLabelText("Close tour"));

  await vi.waitFor(() => {
    expect(screen.queryByTestId("tour-cursor")).toBeNull();
  });
  expect(router.post).not.toHaveBeenCalled();
});
