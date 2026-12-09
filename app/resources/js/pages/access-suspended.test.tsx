// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import AccessSuspended from "./access-suspended";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

it("reassures a suspended member and names every paused organization", () => {
  render(
    <AccessSuspended
      organizations={[
        { id: 1, name: "Northwind Studio" },
        { id: 2, name: "Contoso Social" },
      ]}
    />,
  );

  expect(screen.getByRole("heading", { name: "Your account is still active" })).toBeInTheDocument();
  expect(screen.getByText("Northwind Studio")).toBeInTheDocument();
  expect(screen.getByText("Contoso Social")).toBeInTheDocument();
  expect(screen.getByText("Paused organizations")).toBeInTheDocument();
  expect(screen.getByText("2 affected")).toBeInTheDocument();
  expect(screen.getByText(/You won’t need another invitation/)).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Check access again" })).toHaveAttribute(
    "href",
    "/posts",
  );
  expect(screen.getByRole("link", { name: "Sign out" })).toHaveAttribute("href", "/signout");
});

it("handles the no-workspace fallback without showing an empty organization list", () => {
  render(<AccessSuspended organizations={[]} />);

  expect(
    screen.getByText("There are currently no workspaces available for this account."),
  ).toBeInTheDocument();
  expect(screen.queryByRole("heading", { name: /Paused organization/ })).not.toBeInTheDocument();
  expect(screen.queryByText("Your access is preserved")).not.toBeInTheDocument();
  expect(screen.getByText(/Ask a workspace owner to invite you/)).toBeInTheDocument();
});
