// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { TooltipProvider } from "@zilfu/ui/tooltip";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { SidebarMenu, SidebarProvider } from "@/components/ui/sidebar";
import { NavSupport } from "./nav-support";

const { openSupportChat } = vi.hoisted(() => {
  return { openSupportChat: vi.fn() };
});

vi.mock("@/support", async () => {
  const actual = await vi.importActual<typeof import("@/support")>("@/support");

  return { ...actual, openSupportChat };
});

// jsdom ships no matchMedia, and SidebarProvider's useIsMobile reaches for it.
beforeEach(() => {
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
  vi.unstubAllGlobals();
  vi.clearAllMocks();
});

function renderSupport() {
  return render(
    <TooltipProvider>
      <SidebarProvider>
        {/* The component is a row; the footer owns the list it sits in. */}
        <SidebarMenu>
          <NavSupport />
        </SidebarMenu>
      </SidebarProvider>
    </TooltipProvider>,
  );
}

it("opens the support chat when asked", async () => {
  vi.stubGlobal("__ZILFU_TELEMETRY__", { crispWebsiteId: "website-id" });
  renderSupport();

  await userEvent.click(screen.getByRole("button", { name: "Help & Support" }));

  expect(openSupportChat).toHaveBeenCalled();
});

it("offers nothing where there is no chat to reach", () => {
  vi.stubGlobal("__ZILFU_TELEMETRY__", { crispWebsiteId: null });
  renderSupport();

  expect(screen.queryByRole("button", { name: "Help & Support" })).not.toBeInTheDocument();
});
