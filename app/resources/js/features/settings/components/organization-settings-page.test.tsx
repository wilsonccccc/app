// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { resetInertia, setPageProps } from "@/test/inertia";
import {
  OrganizationSettingsPage,
  type OrganizationSettingsTab,
} from "./organization-settings-page";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

afterEach(resetInertia);

function renderFrame({
  active = "details" as OrganizationSettingsTab,
  canManageOrganization = true,
  canViewMembers = true,
} = {}) {
  setPageProps({
    organization: {
      id: 1,
      name: "Harbour & Co",
      logo_url: null,
      people: [
        { id: 1, name: "Ada" },
        { id: 2, name: "Zoe" },
      ],
      space_count: 2,
    },
  });

  render(
    <OrganizationSettingsPage
      active={active}
      description="The brand every client report carries."
      canManageOrganization={canManageOrganization}
      canViewMembers={canViewMembers}
    >
      <p>tab content</p>
    </OrganizationSettingsPage>,
  );
}

it("heads the page and counts the team on its tab", () => {
  renderFrame();

  expect(screen.getByRole("heading", { name: "Organization" })).toBeInTheDocument();
  expect(screen.getByText("The brand every client report carries.")).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Team2" })).toHaveAttribute(
    "href",
    "/settings/organization/team",
  );
});

it("marks the tab being viewed", () => {
  renderFrame({ active: "team" });

  expect(screen.getByRole("link", { name: "Team2" })).toHaveAttribute("aria-current", "page");
  expect(screen.getByRole("link", { name: "Details" })).not.toHaveAttribute("aria-current");
});

/** A member of someone else's organization has a team to read and no brand to change. */
it("hides the details tab from someone who cannot manage the organization", () => {
  renderFrame({ active: "team", canManageOrganization: false });

  expect(screen.queryByRole("link", { name: "Details" })).not.toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Team2" })).toBeInTheDocument();
});

it("hides the team tab from someone who cannot see the roster", () => {
  renderFrame({ canViewMembers: false });

  expect(screen.queryByRole("link", { name: /Team/ })).not.toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Details" })).toBeInTheDocument();
});
