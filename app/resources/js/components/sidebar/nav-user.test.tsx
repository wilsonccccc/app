// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { TooltipProvider } from "@zilfu/ui/tooltip";
import { afterEach, beforeAll, expect, it, vi } from "vitest";
import { SidebarProvider } from "@/components/ui/sidebar";
import type { OrganizationRole, SpacePermission } from "@/shared/types";
import { resetInertia, setPageProps } from "@/test/inertia";
import { NavUser } from "./nav-user";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

const consent = vi.hoisted(() => {
  return { asksForConsent: true };
});

vi.mock("@/telemetry", () => {
  return {
    telemetry: { openSettings: vi.fn() },
    get asksForConsent() {
      return consent.asksForConsent;
    },
  };
});

// jsdom ships no matchMedia, and SidebarProvider's useIsMobile reaches for it.
beforeAll(() => {
  vi.stubGlobal("matchMedia", (query: string) => {
    return {
      matches: false,
      media: query,
      addEventListener: () => {},
      removeEventListener: () => {},
    };
  });
});

afterEach(() => {
  return resetInertia();
});

async function openMenu({
  isAdmin,
  isOwner = true,
  role = isOwner ? "owner" : null,
  permissions = [],
  billingEnabled = true,
}: {
  isAdmin: boolean;
  billingEnabled?: boolean;
  isOwner?: boolean;
  role?: OrganizationRole | null;
  permissions?: SpacePermission[];
}) {
  setPageProps({
    auth: {
      user: {
        id: 1,
        name: "Ada",
        email: "ada@example.com",
        email_verified_at: null,
        is_admin: isAdmin,
      },
      spaces: [{ id: 1, name: "Space", is_owner: isOwner, role, permissions }],
    },
    current_space_id: 1,
    billing_enabled: billingEnabled,
  });

  const view = render(
    <TooltipProvider>
      <SidebarProvider>
        <NavUser />
      </SidebarProvider>
    </TooltipProvider>,
  );

  await userEvent.click(screen.getByRole("button", { name: /Ada/ }));

  return view;
}

/** The way in to /backoffice. It is the only entry point the section has, so
 * losing it from this menu makes the whole thing URL-only again. */
it("offers the backoffice to an administrator", async () => {
  await openMenu({ isAdmin: true });

  expect(screen.getByRole("menuitem", { name: "Backoffice" })).toHaveAttribute(
    "href",
    "/backoffice",
  );
});

/** Everyone else is refused by the route anyway — this keeps them from finding
 * a door that only ever answers 403. */
it("hides the backoffice from everyone else", async () => {
  await openMenu({ isAdmin: false });

  expect(screen.queryByRole("menuitem", { name: "Backoffice" })).not.toBeInTheDocument();
});

it("shows Team to managers and hides it from content roles", async () => {
  const { unmount } = await openMenu({
    isAdmin: false,
    isOwner: false,
    role: "manager",
    permissions: [
      "create_posts",
      "edit_posts",
      "publish_posts",
      "approve_posts",
      "delete_posts",
      "manage_accounts",
      "manage_team",
    ],
  });

  expect(screen.getByRole("menuitem", { name: "Team" })).toHaveAttribute(
    "href",
    "/settings/organization/team",
  );

  unmount();
  resetInertia();
  await openMenu({
    isAdmin: false,
    isOwner: false,
    role: "publisher",
    permissions: ["create_posts", "edit_posts", "publish_posts", "delete_posts"],
  });

  expect(screen.queryByRole("menuitem", { name: "Team" })).not.toBeInTheDocument();
});

it("links to Plan & billing only where billing is on", async () => {
  const { unmount } = await openMenu({ isAdmin: false });

  expect(screen.getByRole("menuitem", { name: "Plan & billing" })).toHaveAttribute(
    "href",
    "/settings/subscription",
  );

  unmount();
  resetInertia();
  await openMenu({ isAdmin: false, billingEnabled: false });

  expect(screen.queryByRole("menuitem", { name: "Plan & billing" })).not.toBeInTheDocument();
});

it("offers cookie settings only where there are optional cookies", async () => {
  const { unmount } = await openMenu({ isAdmin: false });

  expect(screen.getByRole("menuitem", { name: "Cookie settings" })).toBeInTheDocument();

  unmount();
  consent.asksForConsent = false;
  await openMenu({ isAdmin: false });

  expect(screen.queryByRole("menuitem", { name: "Cookie settings" })).not.toBeInTheDocument();
});
