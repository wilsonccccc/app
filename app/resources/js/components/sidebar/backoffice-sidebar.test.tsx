// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import { TooltipProvider } from "@zilfu/ui/tooltip";
import { afterEach, beforeAll, expect, it, vi } from "vitest";
import { SidebarProvider } from "@/components/ui/sidebar";
import { resetInertia, setPageProps } from "@/test/inertia";
import { BackofficeSidebar } from "./backoffice-sidebar";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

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

it("keeps account details out of the backoffice sidebar", () => {
  setPageProps({
    auth: {
      user: {
        id: 1,
        name: "Admin User",
        email: "admin@example.com",
        email_verified_at: null,
        is_admin: true,
        is_app_owner: true,
      },
      spaces: [],
    },
  });

  render(
    <TooltipProvider>
      <SidebarProvider>
        <BackofficeSidebar />
      </SidebarProvider>
    </TooltipProvider>,
  );

  expect(screen.queryByText("Admin User")).not.toBeInTheDocument();
  expect(screen.queryByText("admin@example.com")).not.toBeInTheDocument();
  expect(screen.queryByText("App owner only")).not.toBeInTheDocument();
  expect(screen.getByText("Backoffice")).toBeInTheDocument();
  expect(screen.queryByRole("link", { name: "Backoffice" })).not.toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Back to app" })).toHaveAttribute("href", "/posts");
});
