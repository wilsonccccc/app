// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import type { Account } from "@/shared/types";
import { SpaceAccounts } from "./space-accounts";

function account(overrides: Partial<Account> = {}): Account {
  return {
    id: 3,
    social: "instagram",
    display_name: "Example Coffee",
    handler: "examplecoffee",
    avatar: null,
    is_active: true,
    quota_parked_at: null,
    disconnected_at: null,
    ...overrides,
  };
}

describe("SpaceAccounts", () => {
  it("shows accounts immediately", () => {
    render(<SpaceAccounts accounts={[account()]} />);

    expect(screen.getByText("Example Coffee")).toBeInTheDocument();
    expect(screen.getByText("@examplecoffee")).toBeInTheDocument();
    expect(screen.getByText("instagram")).toBeInTheDocument();
    expect(screen.queryByText("Disconnected")).not.toBeInTheDocument();
  });

  it("flags a disconnected account", () => {
    render(<SpaceAccounts accounts={[account({ disconnected_at: "2026-08-01T00:00:00Z" })]} />);

    expect(screen.getByText("Disconnected")).toBeInTheDocument();
  });

  it("shows an empty state for a space with no accounts", () => {
    render(<SpaceAccounts accounts={[]} />);

    expect(screen.getByText("This space has no accounts.")).toBeInTheDocument();
  });
});
