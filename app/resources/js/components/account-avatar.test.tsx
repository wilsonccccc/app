// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import { expect, it } from "vitest";
import { AccountAvatar } from "./account-avatar";

function badge(container: HTMLElement) {
  return container.querySelector('[data-slot="account-avatar-badge"]');
}

it("badges the account's network onto its face", () => {
  const { container } = render(
    <AccountAvatar social="instagram" name="Atlas Coffee" src="/atlas.jpg" />,
  );

  expect(badge(container)).toBeInTheDocument();
});

/**
 * A social we don't know is not a reason to draw an empty chip over the face —
 * the roster can hold a connection made before a platform was renamed.
 */
it("leaves the face unbadged when the network is absent or unknown", () => {
  const { container, rerender } = render(<AccountAvatar name="Atlas Coffee" />);

  expect(badge(container)).not.toBeInTheDocument();

  rerender(<AccountAvatar social="myspace" name="Atlas Coffee" />);
  expect(badge(container)).not.toBeInTheDocument();
});

it("falls back to the account's initial", () => {
  render(<AccountAvatar social="threads" name="  atlas coffee" />);

  expect(screen.getByText("A")).toBeInTheDocument();
});

/**
 * The glyph is decorative markup, so a mark standing on its own — a bare table
 * cell — has to say in words what it says in pixels. Rows that already name the
 * account and its network beside it stay quiet.
 */
it("names the account and network only when asked", () => {
  const { rerender } = render(<AccountAvatar social="facebook" name="Atlas Coffee" />);

  expect(screen.queryByText("Atlas Coffee on Facebook")).not.toBeInTheDocument();

  rerender(<AccountAvatar social="facebook" name="Atlas Coffee" announceNetwork />);
  expect(screen.getByText("Atlas Coffee on Facebook")).toBeInTheDocument();
});
