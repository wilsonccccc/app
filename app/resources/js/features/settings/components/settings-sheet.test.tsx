// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, expect, it, vi } from "vitest";
import { SettingsSheet } from "./settings-sheet";

const inertia = vi.hoisted(() => {
  return {
    url: "/posts?tab=all&panel=settings",
    visit: vi.fn(),
    props: {
      settings_panel: null,
      current_space_id: 1,
      auth: {
        user: { id: 1, name: "Ada", email: "ada@example.com" },
        spaces: [{ id: 1, name: "Space", is_owner: true, role: "owner", permissions: [] }],
      },
    } as Record<string, unknown>,
  };
});

vi.mock("@inertiajs/react", async () => {
  const { Link } = await import("@/test/inertia");

  return {
    Link,
    router: { visit: inertia.visit },
    usePage: () => {
      return { props: inertia.props, url: inertia.url };
    },
  };
});

afterEach(() => {
  inertia.url = "/posts?tab=all&panel=settings";
  inertia.props = {
    settings_panel: null,
    current_space_id: 1,
    auth: {
      user: { id: 1, name: "Ada", email: "ada@example.com" },
      spaces: [{ id: 1, name: "Space", is_owner: true, role: "owner", permissions: [] }],
    },
  };
  inertia.visit.mockClear();
});

it("reopens from a shared URL", () => {
  render(<SettingsSheet />);

  expect(screen.getByRole("dialog", { name: "Settings" })).toBeInTheDocument();
  screen.getByRole("navigation", { name: "Settings sections" });
  // The rail sorts the sections into the groups the data always described but
  // the nav never drew, and each group names its own list.
  expect(screen.getByRole("list", { name: "General" })).toBeInTheDocument();
  expect(screen.getByRole("list", { name: "Developer" })).toBeInTheDocument();
  expect(screen.getByRole("heading", { name: "Accounts", level: 2 })).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Accounts" })).toHaveAttribute("aria-current", "page");
  expect(screen.queryByRole("link", { name: "General" })).not.toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Webhooks" })).not.toHaveAttribute("aria-current");
  expect(screen.getByRole("link", { name: "Posting times" })).toHaveAttribute(
    "href",
    "/posts?tab=all&panel=settings&settings=posting-times",
  );
  expect(screen.getByRole("link", { name: "AI agents" })).toHaveAttribute(
    "href",
    "/posts?tab=all&panel=settings&settings=ai-agents",
  );
  expect(screen.getByRole("link", { name: "REST APIs" })).toHaveAttribute(
    "href",
    "/posts?tab=all&panel=settings&settings=api",
  );
  expect(screen.queryByRole("link", { name: "Workspace" })).not.toBeInTheDocument();
  expect(screen.queryByRole("link", { name: "Team & permissions" })).not.toBeInTheDocument();
  expect(screen.queryByRole("link", { name: "Billing" })).not.toBeInTheDocument();
});

it("renders the existing Posting times screen inside Settings", () => {
  inertia.url = "/posts?tab=all&panel=settings&settings=posting-times";

  render(
    <SettingsSheet
      sectionContent={{
        "posting-times": <div>Real posting-time controls from the existing page</div>,
      }}
    />,
  );

  expect(screen.getByRole("heading", { name: "Posting times", level: 2 })).toBeInTheDocument();
  expect(screen.getByText("Real posting-time controls from the existing page")).toBeInTheDocument();
  expect(screen.queryByText("Mock setting")).not.toBeInTheDocument();
});

it("restores the selected submenu section from a shared URL", () => {
  inertia.url = "/posts?tab=all&panel=settings&settings=webhooks";

  render(
    <SettingsSheet
      sectionContent={{ webhooks: <div>Real webhook settings from the existing page</div> }}
    />,
  );

  expect(screen.getByRole("heading", { name: "Webhooks", level: 2 })).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Webhooks" })).toHaveAttribute("aria-current", "page");
  expect(screen.getByText("Real webhook settings from the existing page")).toBeInTheDocument();
  expect(screen.queryByText("Mock setting")).not.toBeInTheDocument();
});

it("removes only its own URL state when closed", async () => {
  inertia.url = "/posts?tab=all&panel=settings&settings=webhooks";
  render(<SettingsSheet />);

  await userEvent.click(screen.getByRole("button", { name: "Close" }));

  // Partial: closing over the page it opened on drops the panel's props and
  // leaves the page's own alone, rather than reloading it behind the sheet.
  expect(inertia.visit).toHaveBeenCalledWith("/posts?tab=all", {
    only: ["settings_panel", "quota"],
    preserveScroll: true,
    preserveState: true,
    replace: true,
  });
});

it("stays closed without the URL state", () => {
  inertia.url = "/posts?tab=all";

  render(<SettingsSheet />);

  expect(screen.queryByRole("dialog", { name: "Settings" })).not.toBeInTheDocument();
});

it("shows content roles only their personal developer settings", () => {
  inertia.url = "/posts?panel=settings&settings=webhooks";
  inertia.props = {
    settings_panel: null,
    current_space_id: 1,
    auth: {
      user: { id: 2, name: "Chris", email: "chris@example.com" },
      spaces: [
        {
          id: 1,
          name: "Space",
          is_owner: false,
          role: "creator",
          permissions: ["create_posts", "edit_posts"],
        },
      ],
    },
  };

  render(<SettingsSheet />);

  expect(screen.getByRole("link", { name: "AI agents" })).toHaveAttribute("aria-current", "page");
  expect(screen.getByRole("link", { name: "REST APIs" })).toBeInTheDocument();
  expect(screen.queryByRole("link", { name: "General" })).not.toBeInTheDocument();
  expect(screen.queryByRole("link", { name: "Accounts" })).not.toBeInTheDocument();
  expect(screen.queryByRole("link", { name: "Posting times" })).not.toBeInTheDocument();
  expect(screen.queryByRole("link", { name: "Webhooks" })).not.toBeInTheDocument();
});

it("keeps Accounts available to legacy members with manage_accounts", () => {
  inertia.url = "/posts?panel=settings&settings=accounts";
  inertia.props = {
    settings_panel: null,
    current_space_id: 1,
    auth: {
      user: { id: 2, name: "Chris", email: "chris@example.com" },
      spaces: [
        {
          id: 1,
          name: "Space",
          is_owner: false,
          role: null,
          permissions: ["manage_accounts"],
        },
      ],
    },
  };

  render(<SettingsSheet sectionContent={{ accounts: <div>Legacy account controls</div> }} />);

  expect(screen.getByRole("link", { name: "Accounts" })).toHaveAttribute("aria-current", "page");
  expect(screen.getByText("Legacy account controls")).toBeInTheDocument();
  expect(screen.queryByRole("link", { name: "General" })).not.toBeInTheDocument();
  expect(screen.queryByRole("link", { name: "Posting times" })).not.toBeInTheDocument();
  expect(screen.queryByRole("link", { name: "Webhooks" })).not.toBeInTheDocument();
});
