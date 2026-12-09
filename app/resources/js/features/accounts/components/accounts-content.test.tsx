// @vitest-environment jsdom

import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { toast } from "sonner";
import { beforeEach, expect, it, vi } from "vitest";
import { ConfirmationProvider } from "@/components/confirmation-provider";
import type { Account } from "@/shared/types";
import { resetInertia, router, setPageProps, setRouterErrors } from "@/test/inertia";
import { AccountsContent } from "./accounts-content";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

/** The roster has no Toaster of its own — the app mounts one — so this is where a refusal lands. */
vi.mock("@/shared/lib/api", () => {
  return {
    $fetch: vi.fn(async () => {
      return {
        id: 9,
        url: "https://zilfu.test/connect/new-token",
        expires_at: new Date(Date.now() + 48 * 3600 * 1000).toISOString(),
      };
    }),
  };
});

vi.mock("sonner", () => {
  return { toast: { error: vi.fn(), success: vi.fn() } };
});

const space = { id: 3, name: "My Space" };

const account: Account = {
  id: 7,
  social: "facebook",
  display_name: "Acme Studio",
  handler: "Acme Studio",
  profile_url: "https://www.facebook.com/102938475",
  avatar: null,
  is_active: true,
  quota_parked_at: null,
  disconnected_at: null,
};

/** A plan with room for exactly `cap` active accounts, which is all the roster reads. */
function quotaCapping(cap: number | null) {
  return {
    subscribed: false,
    is_gifted: false,
    plan: "free",
    plan_label: "Free",
    accounts_used: 300,
    max_connectable_accounts: cap,
    posts_used_this_month: 0,
    monthly_post_limit: null,
    on_trial: false,
    trial_ends_at: null,
    has_payment_method: false,
    past_due: false,
  };
}

function renderAccounts(
  accounts: Array<Partial<Account>> = [{}],
  connectLinks?: {
    available: boolean;
    can_upgrade: boolean;
    active: { id: number; url: string; expires_at: string } | null;
  },
  clientAccountIds: number[] = [],
) {
  return render(
    <ConfirmationProvider>
      <AccountsContent
        space={space}
        connect_links={connectLinks}
        client_account_ids={clientAccountIds}
        accounts={{
          data: accounts.map((overrides, index) => {
            return { ...account, id: 7 + index, ...overrides };
          }),
        }}
      />
    </ConfirmationProvider>,
  );
}

async function openMenu(user: ReturnType<typeof userEvent.setup>) {
  await user.click(screen.getByRole("button", { name: "Actions for Acme Studio" }));
}

beforeEach(() => {
  resetInertia();
  vi.restoreAllMocks();
});

it("links the view option to the account's profile on the platform", async () => {
  const user = userEvent.setup();

  renderAccounts();

  await openMenu(user);

  expect(screen.getByRole("menuitem", { name: "View account" })).toHaveAttribute(
    "href",
    "https://www.facebook.com/102938475",
  );
});

it("omits the view option when the platform has no addressable profile", async () => {
  const user = userEvent.setup();

  renderAccounts([{ profile_url: null }]);

  await openMenu(user);

  expect(screen.getByRole("menuitem", { name: "Delete account" })).toBeInTheDocument();
  expect(screen.queryByRole("menuitem", { name: "View account" })).not.toBeInTheDocument();
});

it("names the account in the question it asks first", async () => {
  const user = userEvent.setup();

  renderAccounts();

  await openMenu(user);
  await user.click(screen.getByRole("menuitem", { name: "Delete account" }));

  expect(
    await screen.findByRole("alertdialog", { name: 'Delete "Acme Studio"?' }),
  ).toBeInTheDocument();
  expect(router.delete).not.toHaveBeenCalled();
});

it("deletes the account from the menu once confirmed", async () => {
  const user = userEvent.setup();

  renderAccounts();

  await openMenu(user);
  await user.click(screen.getByRole("menuitem", { name: "Delete account" }));
  await user.click(await screen.findByRole("button", { name: "Delete" }));

  expect(router.delete).toHaveBeenCalledWith("/spaces/3/accounts/7");
});

it("offers a reconnect on every card, broken or not", () => {
  renderAccounts();

  expect(screen.getByTitle("Reconnect")).toHaveAttribute(
    "href",
    "/oauth/redirect?social=facebook&reconnect=7",
  );
});

/**
 * The capability names decide whether the reader cares enough to reconnect, so
 * they stay on the card rather than going behind a hover no touch device has.
 */
it("names the features a degraded connection lost", () => {
  renderAccounts([{ unavailable_capabilities: ["first_comment", "inbox"] }]);

  expect(screen.getByText("Follow-up comments, Inbox")).toBeInTheDocument();
});

/**
 * Amber and a warning mark are what say "unavailable" to someone looking at the
 * card. The line has no room to spell it out, so it is spoken instead.
 */
it("spells out what the colour means for a reader who cannot see it", () => {
  renderAccounts([{ unavailable_capabilities: ["inbox"] }]);

  expect(screen.getByText(/Unavailable:/)).toHaveClass("sr-only");
});

it("keeps the status on the handle's line so every card is the same height", () => {
  renderAccounts([
    { handler: "acme.broken", unavailable_capabilities: ["inbox"] },
    { handler: "acme.healthy" },
  ]);

  // The broken card trades its handle for the status; the healthy one keeps it.
  expect(screen.queryByText("acme.broken")).not.toBeInTheDocument();
  expect(screen.getByText("Inbox")).toBeInTheDocument();
  expect(screen.getByText("acme.healthy")).toBeInTheDocument();
});

it("says what a dead connection costs, now that no banner does", () => {
  renderAccounts([{ disconnected_at: "2026-08-01T00:00:00+00:00" }]);

  expect(screen.getByText("Reconnect required")).toBeInTheDocument();
  // The visible line has no room for the consequence, so it rides the tooltip
  // rather than being cut short.
  expect(
    screen.getByTitle(/Publishing is paused until this account is reconnected/),
  ).toBeInTheDocument();
});

/**
 * Reconnecting repairs the permission on the way past, so listing what a dead
 * connection cannot do would be a second prompt for the same one action.
 */
it("does not list lost features on top of a dead connection", () => {
  renderAccounts([
    {
      disconnected_at: "2026-08-01T00:00:00+00:00",
      unavailable_capabilities: ["first_comment", "inbox"],
    },
  ]);

  expect(screen.getByText("Reconnect required")).toBeInTheDocument();
  expect(screen.queryByText("Follow-up comments, Inbox")).not.toBeInTheDocument();
});

it("leaves a healthy card with nothing to say", () => {
  const { container } = renderAccounts();

  expect(screen.queryByText(/Unavailable:/)).not.toBeInTheDocument();
  expect(screen.queryByText(/Reconnect required/)).not.toBeInTheDocument();
  expect(screen.getByText("Acme Studio", { selector: "p.text-xs" })).toBeInTheDocument();
  expect(container.querySelector(".grid")).toHaveClass("sm:grid-cols-2");
});

it("offers the connect grid instead of a roster when nothing is connected", () => {
  renderAccounts([]);

  expect(screen.getByText("Connect your first account")).toBeInTheDocument();
  expect(screen.queryByText("Add an account")).not.toBeInTheDocument();
});

it("shows the error half of an OAuth round-trip, since success is a toast", () => {
  setPageProps({
    flash: {
      oauth_error: { title: "LinkedIn authorized the wrong account.", description: "Try again." },
    },
  });

  renderAccounts();

  const alert = screen.getByText("LinkedIn authorized the wrong account.").closest("div")!;

  expect(within(alert).getByText("Try again.")).toBeInTheDocument();
});

/**
 * Parked and disconnected are different causes wanting different fixes, and the
 * parked one leads: reconnecting an account the plan stopped covering leaves it
 * just as silent, so naming the reconnect first would send the reader after the
 * wrong repair.
 */
it("explains a plan-parked account in the plan's terms, not a reconnect's", () => {
  renderAccounts([
    {
      is_active: false,
      quota_parked_at: "2026-08-20T00:00:00+00:00",
      disconnected_at: "2026-08-01T00:00:00+00:00",
    },
  ]);

  expect(screen.getByText("Paused — plan limit")).toBeInTheDocument();
  expect(screen.queryByText("Reconnect required")).not.toBeInTheDocument();
  expect(screen.getByTitle(/Upgrade, or pause another account/)).toBeInTheDocument();
});

/** A switch the user threw themselves is a fact, not a fault: stated, never explained away. */
it("states a pause the user chose without alarming about it", () => {
  const { container } = renderAccounts([{ is_active: false }]);

  expect(screen.getByText("Paused")).toBeInTheDocument();
  expect(screen.getByTitle(/stays connected but publishes nothing/)).toBeInTheDocument();
  expect(container.querySelector(".bg-primary\\/5")).toBeNull();
  expect(container.querySelector(".bg-destructive\\/5")).toBeNull();
});

it("pauses an active account from its card", async () => {
  const user = userEvent.setup();

  renderAccounts();

  await user.click(screen.getByRole("button", { name: "Pause Acme Studio" }));

  expect(router.patch).toHaveBeenCalledWith(
    "/spaces/3/accounts/7",
    { is_active: false },
    expect.objectContaining({ preserveScroll: true }),
  );
});

it("activates a parked account from its card", async () => {
  const user = userEvent.setup();

  setPageProps({ quota: quotaCapping(2) });
  renderAccounts([{ is_active: false, quota_parked_at: "2026-08-20T00:00:00+00:00" }]);

  await user.click(screen.getByRole("button", { name: "Activate Acme Studio" }));

  expect(router.patch).toHaveBeenCalledWith(
    "/spaces/3/accounts/7",
    { is_active: true },
    expect.objectContaining({ preserveScroll: true }),
  );
});

/**
 * Counted off the active accounts on the roster, never `accounts_used` — that
 * counts parked rows too, so a lapsed customer would sit over their cap forever
 * and every switch on the page would be dead.
 */
it("blocks an activation the plan has no room for, and says why", () => {
  setPageProps({ quota: quotaCapping(1) });
  renderAccounts([{ display_name: "Kept" }, { display_name: "Parked", is_active: false }]);

  expect(screen.getByRole("button", { name: "Pause Kept" })).toBeEnabled();
  // Nothing reads the wrapper's tooltip aloud, so the reason is in the name too.
  expect(
    screen.getByRole("button", { name: /^Activate Parked — Your plan has no room/ }),
  ).toBeDisabled();
  expect(screen.getByTitle(/Pause one to make space/)).toBeInTheDocument();
});

/** A gifted plan is uncapped, so nothing on the roster is ever held back. */
it("holds nothing back on an uncapped plan", () => {
  setPageProps({ quota: { ...quotaCapping(1), is_gifted: true } });
  renderAccounts([{ display_name: "Kept" }, { display_name: "Parked", is_active: false }]);

  expect(screen.getByRole("button", { name: "Activate Parked" })).toBeEnabled();
  expect(screen.queryByTitle(/Pause one to make space/)).not.toBeInTheDocument();
});

/**
 * The web path answers an over-cap activation with a redirect carrying a flash,
 * not a validation bag, so the refusal arrives on the next render rather than
 * on the visit that caused it.
 */
it("shows a refusal the server flashed back rather than swallowing it", () => {
  setPageProps({ flash: { error: "Your plan covers 2 active accounts." } });

  renderAccounts([{ is_active: false }]);

  expect(screen.getByText("Your plan covers 2 active accounts.")).toBeInTheDocument();
});

/**
 * The roster only sees one space, so its gate is a lower bound and a page left
 * open goes stale besides. The server's refusal still has to surface.
 */
it("reports a refusal the page was too stale to predict", async () => {
  const user = userEvent.setup();

  setRouterErrors({ is_active: "Your plan covers 2 active accounts." });
  renderAccounts([{ is_active: false }]);

  await user.click(screen.getByRole("button", { name: "Activate Acme Studio" }));

  expect(toast.error).toHaveBeenCalledWith("Couldn't activate that account", {
    description: "Your plan covers 2 active accounts.",
  });
});

it("offers a client link on a paid plan", () => {
  renderAccounts([{}], { available: true, can_upgrade: true, active: null });

  expect(screen.getByRole("button", { name: "Create client link" })).toBeInTheDocument();
});

it("shows the active link inline, ready to copy, replace or revoke", () => {
  const inAWhile = new Date(Date.now() + 30 * 3600 * 1000).toISOString();
  const url = "https://zilfu.test/connect/abc";

  renderAccounts([{}], {
    available: true,
    can_upgrade: true,
    active: { id: 5, url, expires_at: inAWhile },
  });

  expect(screen.getByRole("textbox", { name: "Client link" })).toHaveValue(url);
  expect(screen.getByRole("button", { name: "Copy" })).toBeInTheDocument();
  expect(screen.getByText(/expires in 30h/)).toBeInTheDocument();

  expect(screen.getByRole("button", { name: "Replace link" })).toBeInTheDocument();
  expect(screen.getByRole("button", { name: "Revoke link" })).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: "Create client link" })).not.toBeInTheDocument();
});

it("marks an account the client holds and points a broken one at the client link", () => {
  renderAccounts(
    [{ disconnected_at: "2026-11-01T00:00:00Z" }],
    { available: true, can_upgrade: true, active: null },
    [7],
  );

  expect(screen.getByText("Client")).toBeInTheDocument();
  expect(screen.getByTitle(/send them your client link/)).toBeInTheDocument();
});

it("points an unpaid plan at upgrading instead of minting links", () => {
  renderAccounts([{}], { available: false, can_upgrade: true, active: null });

  expect(screen.queryByRole("button", { name: "Create client link" })).not.toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Upgrade" })).toHaveAttribute(
    "href",
    "/settings/subscription",
  );
});

it("tells a member to ask the owner rather than sending them to their own billing", () => {
  renderAccounts([{}], { available: false, can_upgrade: false, active: null });

  expect(screen.queryByRole("link", { name: "Upgrade" })).not.toBeInTheDocument();
  expect(screen.getByText(/Ask the workspace owner to upgrade/)).toBeInTheDocument();
});
