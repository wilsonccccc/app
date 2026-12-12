// @vitest-environment jsdom

import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { TooltipProvider } from "@zilfu/ui/tooltip";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { ConfirmationProvider } from "@/components/confirmation-provider";
import { SidebarProvider, SidebarTrigger } from "@/components/ui/sidebar";
import type { OrganizationRole, SpacePermission } from "@/shared/types";
import { resetInertia, router, setPageProps } from "@/test/inertia";
import { AppSidebar } from "./app-sidebar";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

// jsdom ships no matchMedia, and SidebarProvider's useIsMobile reaches for it.
// Taking the viewport as an argument keeps a test that wants the phone shell
// from leaving it stubbed that way for everything after it.
function stubViewport(isMobile: boolean) {
  vi.stubGlobal("innerWidth", isMobile ? 375 : 1024);
  vi.stubGlobal("matchMedia", (query: string) => {
    return {
      matches: isMobile,
      media: query,
      addEventListener: () => {},
      removeEventListener: () => {},
    };
  });
}

beforeEach(() => {
  stubViewport(false);
  // The support row only exists where a Crisp website id does.
  vi.stubGlobal("__ZILFU_TELEMETRY__", { crispWebsiteId: "website-id" });
});

afterEach(() => {
  resetInertia();
  localStorage.clear();
  vi.unstubAllGlobals();
});

function renderSidebar({
  isOwner = true,
  role = isOwner ? "owner" : null,
  permissions = [],
  accounts = [],
  alerts = { disconnected: [], degraded: [] },
  failedPosts = false,
  approvalWaiting = 0,
  showTrigger = false,
  assistant = false,
}: {
  isOwner?: boolean;
  role?: OrganizationRole | null;
  permissions?: SpacePermission[];
  alerts?: { disconnected: string[]; degraded: string[] };
  failedPosts?: boolean;
  approvalWaiting?: number;
  showTrigger?: boolean;
  assistant?: boolean;
  accounts?: Array<{
    id: number;
    social: string;
    display_name: string;
    handler: string;
    avatar: string | null;
    is_active: boolean;
    disconnected_at: string | null;
    profile_url?: string | null;
  }>;
} = {}) {
  setPageProps({
    auth: {
      user: {
        id: 1,
        name: "Ada",
        email: "ada@example.com",
        email_verified_at: null,
        is_admin: false,
      },
      spaces: [{ id: 1, name: "Space", is_owner: isOwner, role, permissions }],
    },
    current_space_id: 1,
    inbox_unanswered: 10,
    sidebar_accounts: accounts,
    account_alerts: alerts,
    failed_posts: failedPosts,
    approval_waiting: approvalWaiting,
    features: { assistant },
  });

  return render(
    // The account rows offer "Remove account", so the panel now sits under the
    // same confirmation context the app root mounts.
    <ConfirmationProvider>
      <TooltipProvider>
        <SidebarProvider>
          {showTrigger && <SidebarTrigger />}
          <AppSidebar />
        </SidebarProvider>
      </TooltipProvider>
    </ConfirmationProvider>,
  );
}

/** The Posts row goes to the calendar, where a failure is just another tile —
 * so the failure gets a control of its own, pointed at the list that can retry
 * it. Nothing to fix, nothing to show. */
it("shortcuts to the failed posts only while publishing is broken", () => {
  const { unmount } = renderSidebar({ failedPosts: true });

  const menu = screen.getByRole("navigation", { name: "Workspace menu" });

  expect(
    within(menu).getByRole("link", { name: "Review posts that failed to publish" }),
  ).toHaveAttribute("href", "/posts?tab=errors&view=table");

  unmount();
  resetInertia();
  renderSidebar();

  expect(
    screen.queryByRole("link", { name: "Review posts that failed to publish" }),
  ).not.toBeInTheDocument();
});

it("groups product links and a single support menu in named navigation landmarks", () => {
  renderSidebar();

  const menu = screen.getByRole("navigation", { name: "Workspace menu" });

  expect(within(menu).getByRole("link", { name: "Posts" })).toHaveAttribute(
    "href",
    "/posts?tab=all",
  );
  expect(within(menu).getByRole("link", { name: "Settings" })).toBeInTheDocument();
  expect(within(menu).queryByRole("link", { name: "Accounts" })).not.toBeInTheDocument();
  expect(within(menu).queryByRole("button", { name: "Help & Support" })).not.toBeInTheDocument();
  expect(within(menu).queryByRole("link", { name: "Feedback & Roadmap" })).not.toBeInTheDocument();

  const support = screen.getByRole("navigation", { name: "Contextual support" });

  expect(screen.getAllByRole("button", { name: "Help & Support" })).toHaveLength(1);
  expect(within(support).getByRole("button", { name: "Help & Support" })).toBeInTheDocument();
  expect(within(support).getByRole("link", { name: "Feedback & Roadmap" })).toBeInTheDocument();
});

it("copies the workspace selector into the contextual panel header", () => {
  renderSidebar();

  const header = screen.getByRole("banner", { name: "Workspace selector" });

  expect(within(header).getByRole("button", { name: "Switch workspace: Space" })).toHaveTextContent(
    "Space",
  );
});

it("gives creating a post its own row under the workspace selector", async () => {
  const user = userEvent.setup();

  renderSidebar();

  const header = screen.getByRole("banner", { name: "Workspace selector" });

  expect(within(header).queryByRole("button", { name: "New post" })).not.toBeInTheDocument();

  await user.click(screen.getByRole("button", { name: "New post" }));

  expect(router.visit).toHaveBeenCalledWith("/posts?compose=1");
});

it("opens the composer with the C shortcut, but not while typing", async () => {
  const user = userEvent.setup();

  renderSidebar();

  const input = document.createElement("input");

  document.body.append(input);
  input.focus();
  await user.keyboard("c");

  expect(router.visit).not.toHaveBeenCalled();

  input.blur();
  input.remove();
  await user.keyboard("c");

  expect(router.visit).toHaveBeenCalledWith("/posts?compose=1");
});

it("hides the compose action and its shortcut without post creation permission", async () => {
  const user = userEvent.setup();

  renderSidebar({ isOwner: false, role: null, permissions: [] });

  expect(screen.queryByRole("button", { name: "New post" })).not.toBeInTheDocument();

  await user.keyboard("c");

  expect(router.visit).not.toHaveBeenCalled();
});

it("does not expose a desktop sidebar toggle", () => {
  renderSidebar();

  expect(screen.queryByRole("button", { name: "Toggle Sidebar" })).not.toBeInTheDocument();
});

it("shows the current workspace accounts in a separate navigation panel", () => {
  renderSidebar({
    accounts: [
      {
        id: 17,
        social: "instagram",
        display_name: "Atlas Coffee",
        handler: "atlascoffee",
        avatar: null,
        is_active: true,
        disconnected_at: null,
      },
    ],
  });

  const accounts = screen.getByRole("navigation", { name: "Accounts" });
  const account = within(accounts).getByRole("link", { name: "Atlas Coffee (Instagram)" });

  expect(within(account).getByText("@atlascoffee")).toBeInTheDocument();
  expect(account).toHaveAttribute("href", "/posts?tab=all&account_ids%5B%5D=17");
});

/**
 * Both used to open a sheet of their own holding a second copy of the platform
 * grid. The Accounts panel already has that grid, so they point at it instead.
 */
it("sends the accounts action to the panel that already connects accounts", () => {
  renderSidebar();

  expect(screen.getByRole("link", { name: "Connect account" })).toHaveAttribute(
    "href",
    "/?panel=settings&settings=accounts",
  );
});

it("keeps the account connection CTA away from non-managers", () => {
  renderSidebar({ isOwner: false });

  expect(screen.queryByRole("link", { name: "Connect an account" })).not.toBeInTheDocument();
  expect(
    screen.getByText("A workspace manager can connect an account for your team."),
  ).toBeInTheDocument();
});

it("shows Inbox and Link in Bio to creators but not approvers", () => {
  const { unmount } = renderSidebar({
    isOwner: false,
    role: "creator",
    permissions: ["create_posts", "edit_posts"],
  });

  const creatorMenu = screen.getByRole("navigation", { name: "Workspace menu" });

  expect(within(creatorMenu).getByRole("link", { name: "Approvals" })).toBeInTheDocument();
  expect(within(creatorMenu).getByRole("link", { name: /^Inbox/ })).toBeInTheDocument();
  expect(within(creatorMenu).getByRole("link", { name: "Link in Bio" })).toBeInTheDocument();

  unmount();
  resetInertia();
  renderSidebar({ isOwner: false, role: "approver", permissions: ["approve_posts"] });

  const approverMenu = screen.getByRole("navigation", { name: "Workspace menu" });

  expect(within(approverMenu).getByRole("link", { name: "Approvals" })).toHaveAttribute(
    "href",
    "/approvals",
  );
  expect(within(approverMenu).queryByRole("link", { name: "Posts" })).not.toBeInTheDocument();
  expect(within(approverMenu).queryByRole("link", { name: /^Inbox/ })).not.toBeInTheDocument();
  expect(within(approverMenu).queryByRole("link", { name: "Link in Bio" })).not.toBeInTheDocument();
});

it("shows approval work as a count on the dedicated navigation item", () => {
  renderSidebar({
    isOwner: false,
    role: "approver",
    permissions: ["approve_posts"],
    approvalWaiting: 4,
  });

  expect(
    screen.getByRole("link", { name: "Approvals — 4 waiting for approval" }),
  ).toBeInTheDocument();
  expect(screen.getByText("4")).toBeInTheDocument();
});

it("offers the feedback link to a read-only member", () => {
  renderSidebar({ isOwner: false });

  expect(screen.getAllByRole("link", { name: "Feedback & Roadmap" })).toHaveLength(1);
});

it("offers an account's repairs from the row rather than a page", async () => {
  renderSidebar({
    accounts: [
      {
        id: 17,
        social: "instagram",
        display_name: "Atlas Coffee",
        handler: "atlascoffee",
        avatar: null,
        is_active: true,
        disconnected_at: null,
        profile_url: "https://instagram.com/atlascoffee",
      },
    ],
  });

  await userEvent.click(screen.getByRole("button", { name: "Actions for Atlas Coffee" }));

  const menu = screen.getByRole("menu");

  expect(within(menu).getByRole("menuitem", { name: "Reconnect" })).toHaveAttribute(
    "href",
    "/oauth/redirect?social=instagram&reconnect=17",
  );
  expect(within(menu).getByRole("menuitem", { name: "View on Instagram" })).toHaveAttribute(
    "href",
    "https://instagram.com/atlascoffee",
  );
  expect(within(menu).getByRole("menuitem", { name: "Manage accounts" })).toHaveAttribute(
    "href",
    "/?panel=settings&settings=accounts",
  );
  expect(within(menu).getByRole("menuitem", { name: "Remove account" })).toBeInTheDocument();
});

it("names a dead connection on its own row and points at the panel that repairs it", () => {
  renderSidebar({
    accounts: [
      {
        id: 17,
        social: "instagram",
        display_name: "Atlas Coffee",
        handler: "atlascoffee",
        avatar: null,
        is_active: true,
        disconnected_at: "2026-08-01T00:00:00+00:00",
      },
    ],
    alerts: { disconnected: ["17"], degraded: [] },
  });

  const accounts = screen.getByRole("navigation", { name: "Accounts" });

  expect(
    within(accounts).getByRole("link", { name: "Atlas Coffee (Instagram) — Needs reconnect" }),
  ).toBeInTheDocument();
  expect(screen.getByRole("link", { name: /1 account needs to be reconnected/ })).toHaveAttribute(
    "href",
    "/?panel=settings&settings=accounts",
  );
});

it("distinguishes a missing permission from a dead connection", () => {
  renderSidebar({
    accounts: [
      {
        id: 17,
        social: "instagram",
        display_name: "Atlas Coffee",
        handler: "atlascoffee",
        avatar: null,
        is_active: true,
        disconnected_at: null,
      },
    ],
    alerts: { disconnected: [], degraded: ["17:inbox"] },
  });

  const accounts = screen.getByRole("navigation", { name: "Accounts" });

  expect(
    within(accounts).getByRole("link", { name: "Atlas Coffee (Instagram) — Missing a permission" }),
  ).toBeInTheDocument();
});

it("keeps a read-only member out of the account repairs", () => {
  renderSidebar({
    isOwner: false,
    accounts: [
      {
        id: 17,
        social: "instagram",
        display_name: "Atlas Coffee",
        handler: "atlascoffee",
        avatar: null,
        is_active: true,
        disconnected_at: "2026-08-01T00:00:00+00:00",
      },
    ],
    alerts: { disconnected: ["17"], degraded: [] },
  });

  expect(
    screen.queryByRole("button", { name: "Actions for Atlas Coffee" }),
  ).not.toBeInTheDocument();
  expect(screen.queryByRole("link", { name: /needs to be reconnected/ })).not.toBeInTheDocument();
});

it("uses the panel menu and account roster in the mobile drawer", async () => {
  stubViewport(true);

  renderSidebar({
    showTrigger: true,
    accounts: [
      {
        id: 17,
        social: "instagram",
        display_name: "Atlas Coffee",
        handler: "atlascoffee",
        avatar: null,
        is_active: true,
        disconnected_at: "2026-08-01T00:00:00+00:00",
      },
    ],
    alerts: { disconnected: ["17"], degraded: [] },
  });

  await userEvent.click(screen.getByRole("button", { name: "Toggle Sidebar" }));

  expect(screen.getByRole("dialog")).toHaveAttribute("data-mobile", "true");
  const menu = screen.getByRole("navigation", { name: "Workspace menu" });

  expect(within(menu).getByRole("link", { name: "Posts" })).toBeInTheDocument();
  expect(within(menu).getByRole("link", { name: "Settings" })).toBeInTheDocument();

  const accounts = screen.getByRole("navigation", { name: "Accounts" });

  expect(
    within(accounts).getByRole("link", { name: "Atlas Coffee (Instagram) — Needs reconnect" }),
  ).toBeInTheDocument();
  expect(screen.getByRole("button", { name: "Actions for Atlas Coffee" })).toBeEnabled();
  expect(screen.getByRole("link", { name: /1 account needs to be reconnected/ })).toHaveAttribute(
    "href",
    "/?panel=settings&settings=accounts",
  );
  expect(screen.getByRole("navigation", { name: "Contextual support" })).toBeInTheDocument();

  await userEvent.click(screen.getByRole("button", { name: "Actions for Atlas Coffee" }));
  expect(screen.getByRole("menuitem", { name: "Reconnect" })).toHaveAttribute(
    "href",
    "/oauth/redirect?social=instagram&reconnect=17",
  );
});

/** The assistant is behind a feature flag, so the row is there only for the
 * people it has been turned on for. */
it("lists the assistant only when its feature flag is on", () => {
  const { unmount } = renderSidebar();

  expect(screen.queryByRole("link", { name: "Assistant" })).toBeNull();
  unmount();

  renderSidebar({ assistant: true });
  expect(screen.getByRole("link", { name: "Assistant" }).getAttribute("href")).toBe("/assistant");
});
