// @vitest-environment jsdom

import { render, renderHook, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, expect, it, vi } from "vitest";
import { useAppBanners } from "@/shared/hooks/use-app-banners";
import { resetInertia, router, setPageProps } from "@/test/inertia";
import { AppBanners } from "./app-banners";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

function bannersFor({
  disconnected = [] as string[],
  degraded = [] as string[],
  impersonating = false,
  isOwner = true,
  pastDue = false,
  platformIncidents = [] as Array<{
    platform: string;
    name: string;
    source: string;
    source_url: string;
  }>,
} = {}) {
  setPageProps({
    auth: {
      user: { id: 1, name: "Ada", email: "ada@example.com" },
      spaces: [{ id: 1, name: "Space", is_owner: isOwner, permissions: [] }],
    },
    current_space_id: 1,
    account_alerts: { disconnected, degraded },
    impersonating,
    platform_incidents: platformIncidents,
    quota: { past_due: pastDue },
  });

  return renderHook(() => {
    return useAppBanners();
  }).result.current;
}

afterEach(resetInertia);

it("pins nothing over an ordinary session", () => {
  const banners = bannersFor();

  expect(banners.count).toBe(0);

  render(<AppBanners banners={banners} />);

  expect(screen.queryByRole("button", { name: "Stop" })).not.toBeInTheDocument();
});

it("names who is being borrowed and offers the way back", async () => {
  const banners = bannersFor({ impersonating: true });

  expect(banners.count).toBe(1);

  render(<AppBanners banners={banners} />);

  expect(screen.getByText("Impersonating Ada")).toBeInTheDocument();

  await userEvent.click(screen.getByRole("button", { name: "Stop" }));

  expect(router.post).toHaveBeenCalledWith("/backoffice/impersonate/stop");
});

/**
 * A broken connection used to take a bar of its own here, above whatever the
 * reader was doing. It says the same thing on the account row it belongs to
 * now, which is also where the repair lives.
 */
it("leaves a broken connection to the account it belongs to", () => {
  const banners = bannersFor({ disconnected: ["7"], degraded: ["9:inbox"] });

  expect(banners.count).toBe(0);

  render(<AppBanners banners={banners} />);

  expect(screen.queryByText(/reconnect/i)).not.toBeInTheDocument();
});

it("tells the owner a charge failed and points at the card", () => {
  const banners = bannersFor({ pastDue: true });

  expect(banners.count).toBe(1);

  render(<AppBanners banners={banners} />);

  expect(screen.getByText("Payment failed.")).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Update card" })).toHaveAttribute(
    "href",
    "/settings/subscription",
  );
});

/**
 * The bars are fixed, so the only thing holding the shell off them is the count:
 * a stack the count under-reports is a stack lying over the sidebar and the page.
 */
it("reserves a row for every bar it stacks", () => {
  const banners = bannersFor({ impersonating: true, pastDue: true });

  expect(banners.count).toBe(2);

  render(<AppBanners banners={banners} />);

  expect(screen.getByText("Impersonating Ada")).toBeInTheDocument();
  expect(screen.getByText("Payment failed.")).toBeInTheDocument();
});

/**
 * The quota prop is the owner's whether or not the reader is the owner, and the
 * page it points at bounces everyone else back to the posts list.
 */
it("keeps a failed charge from the members who cannot settle it", () => {
  const banners = bannersFor({ pastDue: true, isOwner: false });

  expect(banners.count).toBe(0);

  render(<AppBanners banners={banners} />);

  expect(screen.queryByText("Payment failed.")).not.toBeInTheDocument();
});

it("says nothing about billing while the card is good", () => {
  const banners = bannersFor();

  expect(banners.count).toBe(0);

  render(<AppBanners banners={banners} />);

  expect(screen.queryByText("Payment failed.")).not.toBeInTheDocument();
});

it("names affected platforms and links to the provider status", () => {
  const banners = bannersFor({
    platformIncidents: [
      {
        platform: "instagram",
        name: "Instagram",
        source: "meta",
        source_url: "https://metastatus.com/graph-api",
      },
      {
        platform: "facebook",
        name: "Facebook",
        source: "meta",
        source_url: "https://metastatus.com/graph-api",
      },
    ],
  });

  expect(banners.count).toBe(1);

  render(<AppBanners banners={banners} />);

  expect(screen.getByText("Instagram and Facebook API disruption.")).toBeInTheDocument();
  expect(screen.getByText("Publishing may be delayed.")).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "View status" })).toHaveAttribute(
    "href",
    "https://metastatus.com/graph-api",
  );
});
