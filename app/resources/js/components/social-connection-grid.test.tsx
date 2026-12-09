// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { resetInertia, setPageProps } from "@/test/inertia";
import { SocialConnectionGrid } from "./social-connection-grid";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

/**
 * The frontend half of the connect gate: it filters the registry by the
 * `connect_socials` prop the server shares. OAuthController is what actually
 * refuses a hand-typed URL — this only decides which tiles a viewer is offered,
 * off the same list.
 */
afterEach(() => {
  resetInertia();
});

/** The mock defaults auth.user to null, so every case has to seed a real user. */
function signIn(isAppOwner: boolean) {
  setPageProps({
    auth: {
      user: {
        id: 1,
        name: "Ada",
        email: "ada@example.com",
        email_verified_at: null,
        is_admin: false,
        is_app_owner: isAppOwner,
      },
      spaces: [{ id: 1, name: "Space", is_owner: true, permissions: [] }],
    },
  });
}

const GA_TILES = ["Threads", "Instagram", "Facebook Page", "LinkedIn", "TikTok", "Pinterest"];

it("offers the rolled-out platforms and hides youtube from an ordinary user", () => {
  signIn(false);

  render(<SocialConnectionGrid />);

  for (const name of GA_TILES) {
    expect(screen.getByText(name)).toBeInTheDocument();
  }

  expect(screen.queryByText("YouTube")).not.toBeInTheDocument();
  expect(screen.queryByText("X")).not.toBeInTheDocument();
});

it("offers youtube to the app owner", () => {
  signIn(true);

  render(<SocialConnectionGrid />);

  expect(screen.getByText("YouTube").closest("a")).toHaveAttribute(
    "href",
    "/oauth/redirect?social=youtube",
  );
  expect(screen.queryByText("X")).not.toBeInTheDocument();
});

it("carries the return path onto the tile, url-encoded", () => {
  signIn(true);

  render(<SocialConnectionGrid redirectTo="/settings?panel=accounts" />);

  expect(screen.getByText("YouTube").closest("a")).toHaveAttribute(
    "href",
    "/oauth/redirect?social=youtube&redirect_to=%2Fsettings%3Fpanel%3Daccounts",
  );
});

/**
 * The gate is the server's, so a rollout is a config line with nothing to
 * change here — and a social the server drops disappears from the grid without
 * a frontend deploy.
 */
it("follows the server's rollout list rather than a list of its own", () => {
  signIn(false);
  setPageProps({
    auth: {
      user: {
        id: 1,
        name: "Ada",
        email: "ada@example.com",
        email_verified_at: null,
        is_admin: false,
        is_app_owner: false,
      },
      spaces: [{ id: 1, name: "Space", is_owner: true, permissions: [] }],
    },
    connect_socials: {
      supported: ["threads", "instagram", "youtube"],
      enabled: ["threads", "youtube"],
    },
  });

  render(<SocialConnectionGrid />);

  expect(screen.getByText("Threads")).toBeInTheDocument();
  expect(screen.getByText("YouTube")).toBeInTheDocument();
  expect(screen.queryByText("Instagram")).not.toBeInTheDocument();
  expect(screen.queryByText("X")).not.toBeInTheDocument();
});
