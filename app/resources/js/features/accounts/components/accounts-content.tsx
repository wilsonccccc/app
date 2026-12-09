import { Link, router, usePage } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@zilfu/ui/dropdown-menu";
import {
  AlertTriangleIcon,
  CircleAlertIcon,
  ExternalLinkIcon,
  LockIcon,
  MoreVerticalIcon,
  PowerIcon,
  PowerOffIcon,
  RefreshCwIcon,
  SparklesIcon,
  Trash2Icon,
} from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";
import { AccountAvatar } from "@/components/account-avatar";
import { useDeleteAccount } from "@/shared/hooks/use-delete-account";
import { isAtAccountCapacity } from "@/shared/lib/quota";
import { cn } from "@/shared/lib/utils";
import { capabilityLabel } from "@/shared/platforms/capabilities";
import type { Account, Space } from "@/shared/types";
import { useConnectLinks } from "../use-cases/use-connect-links";
import { ClientLinkSection, type ConnectLinksState } from "./client-link-section";
import { ConnectAccountsEmpty, ConnectSocials } from "./connect-socials";
import { OAuthFlash } from "./oauth-flash";

export interface AccountsContentProps {
  space: Pick<Space, "id" | "name">;
  accounts: { data: Account[] };
  connect_links?: ConnectLinksState;
  /** Accounts a client connected through a link: they, not the agency, hold the login. */
  client_account_ids?: number[];
}

/**
 * The account roster, connect grid and connection health for one space.
 *
 * This is the landing surface for the OAuth round-trip, which is why it lives
 * behind a URL (the Settings sheet's `?panel=settings&settings=accounts`)
 * rather than behind a piece of React state: coming back from LinkedIn is a
 * full page load, and a sheet opened by `useState` would be shut by the time
 * its error arrived.
 */
export function AccountsContent({
  space,
  accounts,
  connect_links,
  client_account_ids = [],
}: AccountsContentProps) {
  const { flash, quota } = usePage().props;
  const { remove } = useDeleteAccount(space.id);
  const links = useConnectLinks(space.id);

  const clientLink = connect_links && (
    <ClientLinkSection
      state={connect_links}
      pending={links.pending}
      onCreate={() => {
        return links.mint();
      }}
      onRevoke={links.revoke}
    />
  );

  // Which card is mid-request. The toggle renders the server's copy of
  // `is_active` and nothing else, so until the visit lands the control has not
  // moved — holding it is what says the click was heard, and what stops a
  // second one queueing behind the first.
  const [togglingId, setTogglingId] = useState<number | null>(null);

  const atCapacity = isAtAccountCapacity(quota);

  // A broken account still holds its slot, so repairing it needs no upgrade.
  // Without this the capacity notice sits directly above a "Reconnect
  // required" badge and reads as if that were blocked too.
  const hasDisconnected = accounts.data.some((account) => {
    return !!account.disconnected_at;
  });

  /**
   * Whether one more account can be switched on without breaking the plan.
   *
   * Counted off the roster rather than `quota.accounts_used`, which counts
   * every row — parked and disconnected alike — precisely so that parking
   * frees no slot. Read as an activation gate it says the wrong thing
   * entirely: the lapsed Scale customer sits at 300 used against a cap of 2
   * forever, and every switch on the page would be dead. What the cap governs
   * once the accounts exist is how many are *active*.
   *
   * The roster is one space and the plan is the owner's, whose other spaces
   * are not on this page, so this is a lower bound. An owner spending their
   * cap elsewhere can still click into a 422 — which the request handles.
   * Under-blocking is the right way to be wrong here: a switch the server
   * would have allowed, greyed out with no way to argue, has no recourse at
   * all.
   */
  const activeLimit = quota && !quota.is_gifted ? quota.max_connectable_accounts : null;

  const activeCount = accounts.data.filter((account) => {
    return account.is_active;
  }).length;

  const noSlotToActivateInto = activeLimit !== null && activeCount >= activeLimit;

  const toggleActive = (account: Account) => {
    setTogglingId(account.id);

    router.patch(
      `/spaces/${space.id}/accounts/${account.id}`,
      { is_active: !account.is_active },
      {
        preserveScroll: true,
        // The gate above is a lower bound and the page can be stale besides —
        // another tab, or a lapse that landed while this one sat open — so the
        // server's refusal still has to arrive somewhere. A toast rather than
        // a line on the card: the cards are two lines each by design, and the
        // grid only stays flush while they all agree on that.
        onError: (errors) => {
          return toast.error(
            account.is_active ? "Couldn't pause that account" : "Couldn't activate that account",
            {
              description:
                Object.values(errors)[0] ??
                "Reload the page and try again — your plan may have changed since it was opened.",
            },
          );
        },
        onFinish: () => {
          return setTogglingId(null);
        },
      },
    );
  };

  return (
    <div className="flex w-full flex-col gap-6">
      {/* Success now arrives as a toast on whatever page you left from, so what
          reaches this panel is the half that has something to be done about. */}
      {flash.oauth_error && <OAuthFlash message={flash.oauth_error} variant="error" />}

      {/* A refusal from the roster's own actions. The server answers an
          over-cap activation by redirecting back with a flash rather than a
          validation bag, so it lands here rather than on the visit's
          `onError` — which still handles the bag, since that is what the API
          path returns and what a genuinely malformed request would produce.
          One error region in the panel either way: two red boxes of different
          shapes stacked above the grid would read as two separate failures. */}
      {flash.error && <OAuthFlash message={flash.error} variant="error" />}

      {atCapacity && (
        <div className="flex items-start gap-3 rounded-xl border border-primary/30 bg-primary/5 p-4 text-sm">
          <SparklesIcon className="mt-0.5 size-4 shrink-0 text-primary" />
          <div className="flex-1">
            <p className="font-medium">
              You've hit the {quota?.plan_label} plan limit of {quota?.max_connectable_accounts}{" "}
              connected accounts.
            </p>
            <p className="mt-0.5 text-muted-foreground">
              Upgrade your plan to connect more accounts.
              {hasDisconnected && " Reconnecting an account you already have is free."}
            </p>
          </div>
          <Button asChild size="sm">
            <Link href="/settings/subscription">
              {quota?.subscribed ? "Upgrade plan" : "Choose plan"}
            </Link>
          </Button>
        </div>
      )}

      {accounts.data.length === 0 ? (
        <>
          <ConnectAccountsEmpty />
          {clientLink && <div className="rounded-xl border border-input p-4">{clientLink}</div>}
        </>
      ) : (
        <>
          {/* Two across, because an account is a name and a handle — neither of
              which needs the panel's full width — and a stack of full-width
              rows spent six screens' worth of height saying very little.

              Every card is exactly two lines, which is what makes the grid sit
              flush. Giving a broken connection a third line of its own left the
              healthy card beside it either short with a hole underneath or
              stretched with the hole inside: a grid cannot hide a row whose
              cards disagree about their height, it can only choose where to put
              the gap. So the status takes the handle's line rather than adding
              one, and there is no gap to place. */}
          <section className="grid gap-3 sm:grid-cols-2">
            {accounts.data.map((account) => {
              return (
                <AccountCard
                  key={account.id}
                  account={account}
                  onDelete={() => {
                    return remove(account);
                  }}
                  onToggleActive={() => {
                    return toggleActive(account);
                  }}
                  pending={togglingId === account.id}
                  activationBlocked={!account.is_active && noSlotToActivateInto}
                  clientHeld={client_account_ids.includes(account.id)}
                />
              );
            })}
          </section>

          <section className="flex flex-col gap-4">
            <div>
              <h3 className="font-semibold">Add an account</h3>
              <p className="text-sm text-muted-foreground">
                Connect one you can log in to, or ask a client to connect theirs.
              </p>
            </div>
            <div className="overflow-hidden rounded-xl border border-input">
              <div className="p-4">
                <ConnectSocials />
              </div>
              {clientLink && (
                <div className="border-t border-input bg-muted/30 p-4">{clientLink}</div>
              )}
            </div>
          </section>
        </>
      )}
    </div>
  );
}

/**
 * What is wrong with one connection, in the line the card gives it.
 *
 * That line is the handle's, so everything here has to fit where a handle fits
 * — roughly 220px. `lead` carries what is visible, and `detail` the sentence
 * that would not: it rides the card's `title` rather than being cut, since a
 * truncated explanation is worse than a demoted one.
 *
 * Only one status can be true at a time, and a dead connection outranks a
 * missing permission: it stops publishing outright, and reconnecting it repairs
 * the permission on the way past — so listing what a disconnected account
 * cannot do would be two prompts for one action.
 *
 * Switched off outranks both, for the same reason and harder: an inactive
 * account is out of the composer entirely and publishes nothing whatever else
 * is wrong with it, so "Reconnect required" on a paused card would name a
 * problem that fixing changes nothing — the reconnect leaves `is_active` alone
 * and the account comes back just as silent.
 *
 * Its two causes are told apart by `quota_parked_at`, and they want opposite
 * things said. The server parked it, which upgrading or freeing a slot undoes
 * and which nobody asked for, so it is announced in the plan's own colour and
 * explained. Or the user switched it off, which wants no explaining at all —
 * only the fact, stated quietly, so the roster still scans.
 */
function statusFor(account: Account, clientHeld: boolean) {
  if (account.quota_parked_at) {
    return {
      icon: LockIcon,
      lead: "Paused — plan limit",
      // Primary, not destructive: nothing here is broken and nothing needs
      // repairing. It is the same colour as the capacity notice above the
      // grid, which is where the fix is.
      detail:
        "Your plan covers fewer accounts than you have connected, so this one was paused. Upgrade, or pause another account to make room for it.",
      card: "border-primary/40 bg-primary/5",
      text: "text-primary",
    };
  }

  if (!account.is_active) {
    return {
      icon: PowerOffIcon,
      lead: "Paused",
      // Every other state here is something the reader would want repaired, so
      // the sr-only lead calls it unavailable. This one they chose, and
      // announcing their own switch as "Unavailable" would be the screen-reader
      // copy contradicting the untinted, deliberately calm card beside it.
      announce: "Paused: ",
      // Untinted and grey, because this is not a problem — it is what the user
      // asked for, and a card that alarms about a switch they threw themselves
      // is just noise.
      detail: "You switched this account off. It stays connected but publishes nothing.",
      card: "border-input",
      text: "text-muted-foreground",
    };
  }

  if (account.disconnected_at) {
    return {
      icon: CircleAlertIcon,
      lead: "Reconnect required",
      // The app-wide banner used to say this out loud. It is gone, and the
      // visible line has no room for it, so it survives on the tooltip.
      detail: clientHeld
        ? "Publishing is paused until this account is reconnected. Your client holds this login, so send them your client link."
        : "Publishing is paused until this account is reconnected.",
      card: "border-destructive/40 bg-destructive/5",
      text: "text-destructive",
    };
  }

  const unavailable = account.unavailable_capabilities ?? [];

  if (unavailable.length === 0) {
    return null;
  }

  const named = unavailable.map(capabilityLabel).join(", ");

  return {
    icon: AlertTriangleIcon,
    // Named rather than summarised as "Limited": which features are off decides
    // whether the reader cares enough to reconnect, and a tooltip would put
    // that behind a hover no touch device has. The amber mark and colour supply
    // the "unavailable" the words no longer have room to say — but only to
    // someone who can see them, hence the spoken prefix below.
    lead: named,
    detail: `Unavailable on this connection: ${named}.`,
    card: "border-amber-500/40 bg-amber-500/5",
    text: "text-amber-700 dark:text-amber-500",
  };
}

function AccountCard({
  account,
  onDelete,
  onToggleActive,
  pending,
  activationBlocked,
  clientHeld,
}: {
  account: Account;
  onDelete: () => void;
  onToggleActive: () => void;
  pending: boolean;
  activationBlocked: boolean;
  /** A client connected it through a link, so they hold the login. */
  clientHeld: boolean;
}) {
  const status = statusFor(account, clientHeld);
  const StatusIcon = status?.icon;
  // State, not action, matching the eye on a hidden bio block: the roster is
  // read far more often than it is clicked, and a row of icons that all showed
  // what would happen next would say nothing about what is true now.
  const ToggleIcon = account.is_active ? PowerIcon : PowerOffIcon;
  const toggleAction = `${account.is_active ? "Pause" : "Activate"} ${account.display_name}`;

  const blockedReason =
    "Your plan has no room for another active account. Pause one to make space.";

  return (
    <div
      // The handle is what the status displaces, so it is the first thing the
      // tooltip puts back.
      title={status ? `${account.handler} — ${status.detail}` : undefined}
      className={cn("rounded-xl border p-3", status ? status.card : "border-input")}
    >
      <div className="flex items-center gap-3">
        <AccountAvatar
          social={account.social}
          src={account.avatar}
          name={account.display_name}
          announceNetwork
        />
        <div className="min-w-0 flex-1">
          <p className="flex min-w-0 items-center gap-1.5">
            <span className="truncate text-sm font-medium">{account.display_name}</span>
            {clientHeld && (
              <span
                title="Your client connected this through a link and holds its login."
                className="shrink-0 rounded-full border border-input px-1.5 py-px text-[10px] leading-4 font-medium text-muted-foreground"
              >
                Client
              </span>
            )}
          </p>
          {status && StatusIcon ? (
            <p className={cn("flex items-center gap-1 text-xs", status.text)}>
              <StatusIcon className="size-3.5 shrink-0" />
              {/* Colour and the mark beside it are what say "unavailable" to
                  someone looking at this. Said here for everyone else. */}
              <span className="sr-only">{status.announce ?? "Unavailable: "}</span>
              <span className="truncate">{status.lead}</span>
            </p>
          ) : (
            <p className="truncate text-xs text-muted-foreground">{account.handler}</p>
          )}
        </div>
        <div className="flex shrink-0 items-center">
          {/* `disabled:pointer-events-none` means a blocked button never sees a
              hover, so the reason rides a wrapper that can — otherwise the one
              state with something to explain is the one that cannot be hovered
              for the explanation. It is repeated into the label rather than
              left there, since nothing reads a span's title aloud. */}
          <span className="flex" title={activationBlocked ? blockedReason : toggleAction}>
            <Button
              variant="ghost"
              size="icon"
              className="size-8"
              onClick={onToggleActive}
              disabled={pending || activationBlocked}
              // The state is carried by the icon, which a screen reader cannot
              // see, so the label names the account and what the click does to
              // it — and changes when it does.
              aria-label={activationBlocked ? `${toggleAction} — ${blockedReason}` : toggleAction}
            >
              <ToggleIcon
                className={cn("size-3.5", status ? status.text : "text-muted-foreground")}
              />
            </Button>
          </span>
          <Button variant="ghost" size="icon" className="size-8" asChild>
            <a
              href={`/oauth/redirect?social=${account.social}&reconnect=${account.id}`}
              title="Reconnect"
            >
              <RefreshCwIcon
                className={cn("size-3.5", status ? status.text : "text-muted-foreground")}
              />
            </a>
          </Button>
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button
                variant="ghost"
                size="icon"
                className="size-8 text-muted-foreground"
                aria-label={`Actions for ${account.display_name}`}
              >
                <MoreVerticalIcon className="size-3.5" />
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-44">
              {/* Platforms that give us no addressable profile (a LinkedIn
                personal profile, a TikTok account with no username) offer
                nothing to open, so the item is left out rather than dead. */}
              {account.profile_url && (
                <DropdownMenuItem asChild>
                  <a href={account.profile_url} target="_blank" rel="noopener noreferrer">
                    <ExternalLinkIcon />
                    View account
                  </a>
                </DropdownMenuItem>
              )}
              <DropdownMenuItem variant="destructive" onClick={onDelete}>
                <Trash2Icon />
                Delete account
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </div>
    </div>
  );
}
