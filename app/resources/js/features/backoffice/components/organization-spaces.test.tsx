// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import { TooltipProvider } from "@zilfu/ui/tooltip";
import { describe, expect, it, vi } from "vitest";
import type { BackofficeOrganizationSpace } from "../types";
import { OrganizationSpaces } from "./organization-spaces";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

function space(overrides: Partial<BackofficeOrganizationSpace> = {}): BackofficeOrganizationSpace {
  return {
    id: 7,
    name: "Acme",
    created_at: "2026-07-01T09:00:00+00:00",
    accounts_count: 0,
    slots_count: 0,
    posts_this_month: 0,
    last_published_at: null,
    owner: null,
    owned_by_organization_owner: true,
    ...overrides,
  };
}

function renderSpaces(spaces: BackofficeOrganizationSpace[]) {
  return render(
    <TooltipProvider>
      <OrganizationSpaces spaces={spaces} />
    </TooltipProvider>,
  );
}

describe("OrganizationSpaces", () => {
  it("links each space to its backoffice detail page", () => {
    renderSpaces([space()]);

    expect(screen.getByRole("link", { name: "View space" })).toHaveAttribute(
      "href",
      "/backoffice/spaces/7",
    );
  });

  it("says so when the organization holds no spaces", () => {
    renderSpaces([]);

    expect(screen.getByText("This organization holds no spaces.")).toBeInTheDocument();
    expect(screen.queryByRole("link")).not.toBeInTheDocument();
  });

  it("shows account counts without expandable rows or a members column", () => {
    renderSpaces([space({ accounts_count: 3 })]);

    expect(screen.getByRole("cell", { name: "3" })).toBeInTheDocument();
    expect(screen.queryByRole("columnheader", { name: "Timezone" })).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { expanded: false })).not.toBeInTheDocument();
    expect(screen.queryByRole("columnheader", { name: "Members" })).not.toBeInTheDocument();
  });

  it("offers no disclosure for a space with no accounts", () => {
    renderSpaces([space()]);

    expect(screen.queryByRole("button", { expanded: false })).not.toBeInTheDocument();
  });
});
