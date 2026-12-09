import { Button } from "@zilfu/ui/button";
import { Field, FieldLabel } from "@zilfu/ui/field";
import {
  AlertTriangleIcon,
  CheckCheckIcon,
  CheckIcon,
  CircleCheckIcon,
  LayersIcon,
  PencilLineIcon,
  XIcon,
} from "lucide-react";
import type { ReactNode } from "react";
import { AccountAvatar, type AccountAvatarSize } from "@/components/account-avatar";
import { cn } from "@/shared/lib/utils";
import { PLATFORMS } from "@/shared/platforms/registry";
import type { Account, Media } from "@/shared/types";
import type { ComposerMarks } from "../domain/composer-errors";
import { ComposerPreview } from "./composer-preview";

/** The avatar plus its network badge, at the size the surface calls for. */
export function ComposerAccountAvatar({
  account,
  size = "md",
}: {
  account: Account;
  size?: AccountAvatarSize;
}) {
  return (
    <AccountAvatar
      social={account.social}
      src={account.avatar}
      name={account.display_name}
      size={size}
    />
  );
}

/**
 * Who the post goes to.
 *
 * The avatar and its network badge already say which account this is, so the
 * row is just those: a name and a handle beside every one turned a six-account
 * space into a wall of boxes. Selection is carried by the avatar itself —
 * dimmed and desaturated until picked — rather than by a frame around it,
 * which is what made the list read as a form rather than a set of faces. The
 * name still reaches assistive tech, and the hover title puts it back for
 * anyone who needs it.
 */
export function ComposerAccountPicker({
  accounts,
  selectedIds,
  onToggle,
  onSelect,
  marks,
}: {
  accounts: Account[];
  selectedIds: string[];
  onToggle: (id: string) => void;
  /** Replace the whole selection: "Select all" and "Select none". */
  onSelect: (ids: string[]) => void;
  /**
   * The selection refusals, keyed by account id — a refusal about one account
   * marks that avatar and no other. Merging them into a single mark lit all six
   * as invalid over one bad item, which is the opposite of what the marks are
   * for. `shared` belongs to the selection as a whole and marks every one.
   */
  marks: { shared: ComposerMarks; byAccount: Record<string, ComposerMarks> };
}) {
  const markFor = (account: Account) => {
    return marks.byAccount[String(account.id)]?.account ?? marks.shared.account;
  };

  /** What the group itself points at: the shared refusal, or the first specific one. */
  const groupMark =
    marks.shared.account ??
    accounts.map(markFor).find((m) => {
      return m !== undefined;
    });

  const allSelected = accounts.every((account) => {
    return selectedIds.includes(String(account.id));
  });

  const selectAll = () => {
    onSelect(
      allSelected
        ? []
        : accounts.map((account) => {
            return String(account.id);
          }),
    );
  };

  return (
    // Just the faces: the avatars say who it goes to, so the row needs no
    // heading (it stays for assistive tech) and no count — the checks are the
    // count.
    <Field data-invalid={groupMark !== undefined}>
      <FieldLabel className="sr-only">Post to</FieldLabel>
      {/*
       * role="group" so the refusal reaches assistive tech at all: on a bare
       * div both ARIA attributes below are ignored, and the ring would be the
       * only sign the selection was refused. aria-describedby is global and so
       * belongs here; aria-invalid is honoured on the checkboxes, and is set on
       * each of them instead.
       */}
      <div
        role="group"
        aria-label="Post to"
        aria-describedby={groupMark}
        className={cn(
          // The refusal is an offset outline, so it has room around the
          // avatars without padding the row — padding cancelled by a negative
          // margin pulled the row's right end, and the button on it, inward.
          "flex flex-wrap items-center gap-3 rounded-lg",
          groupMark !== undefined && "outline-2 outline-offset-[6px] outline-destructive/70",
        )}
      >
        {accounts.map((account) => {
          const selected = selectedIds.includes(String(account.id));
          const label = `${account.display_name} (@${account.handler})`;
          const mark = markFor(account);

          return (
            <button
              key={account.id}
              type="button"
              role="checkbox"
              aria-checked={selected}
              aria-invalid={mark !== undefined}
              aria-describedby={mark}
              aria-label={label}
              title={label}
              onClick={() => {
                return onToggle(String(account.id));
              }}
              className={cn(
                // `flex`, not the default inline-block: an inline box grows by
                // the line's descender, which stretched the ring into an oval.
                "relative flex cursor-pointer rounded-full transition-all outline-none focus-visible:ring-3 focus-visible:ring-ring/50",
                selected
                  ? // The network badge straddles the ring, so cut it out with
                    // a background gap like the check, rather than letting the
                    // ring slip half-under its corner.
                    "opacity-100 ring-2 ring-primary ring-offset-2 ring-offset-background grayscale-0 [&_[data-slot=account-avatar-badge]]:ring-2 [&_[data-slot=account-avatar-badge]]:ring-background"
                  : "opacity-40 grayscale hover:opacity-75 hover:grayscale-0",
              )}
            >
              <ComposerAccountAvatar account={account} size="md" />
              {/* A check opposite the network badge: the ring says "on", the
                  check says it to anyone who cannot tell blue from grey. */}
              {selected && (
                <span
                  aria-hidden
                  className="absolute -top-1 -right-1 flex size-4 items-center justify-center rounded-full bg-primary text-primary-foreground ring-2 ring-background"
                >
                  <CheckIcon className="size-2.5" strokeWidth={3} />
                </span>
              )}
            </button>
          );
        })}
        {/* A control, not a face: text on the far right, so it never reads
            as one more account in the row. */}
        {accounts.length > 1 && (
          <Button
            type="button"
            variant="outline"
            size="sm"
            className="ml-auto h-7 gap-1.5 px-2.5 text-xs"
            onClick={selectAll}
          >
            {allSelected ? <XIcon className="size-3" /> : <CheckCheckIcon className="size-3" />}
            {allSelected ? "Clear" : "Select all"}
          </Button>
        )}
      </div>
    </Field>
  );
}

/**
 * The account a single post belongs to — fixed, so it reads rather than
 * picks: one line in the same place the picker sits when creating, with no
 * box or heading around it.
 */
export function ComposerAccountCard({ account }: { account: Account }) {
  return (
    <div className="flex items-center gap-3">
      <ComposerAccountAvatar account={account} />
      <div className="flex min-w-0 flex-col">
        <span className="truncate text-sm leading-tight font-medium">{account.display_name}</span>
        <span className="truncate text-xs text-muted-foreground">@{account.handler}</span>
      </div>
    </div>
  );
}

/** The tab key for the shared body every account starts from. */
export const ALL_CHANNELS = "all";

/** What an account's version needs the writer to know, most urgent first. */
export type ChannelState = "refused" | "long" | "setup" | "custom" | "ok";

/** One selected account's readiness: its state and the line explaining it. */
export type ChannelCheck = { account: Account; state: ChannelState; detail: string };

function networkName(social: string): string {
  return (
    PLATFORMS.find((platform) => {
      return platform.id === social;
    })?.name ?? social
  );
}

/**
 * The open row is filled and marked by an accent bar on its leading edge; the
 * rest recede to muted text until hovered — the same quiet language as the
 * sidebar's nav, instead of an outlined box around the selection.
 */
function rowClass(selected: boolean): string {
  return cn(
    "relative flex w-full cursor-pointer items-center gap-3 rounded-lg px-2 py-2 text-left transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
    "before:absolute before:inset-y-2.5 before:left-0 before:w-0.5 before:rounded-full before:transition-colors",
    selected
      ? "bg-muted text-foreground before:bg-primary"
      : "text-muted-foreground before:bg-transparent hover:bg-muted/40 hover:text-foreground",
  );
}

const STATE_ICON: Record<ChannelState, { icon: typeof CheckIcon; className: string }> = {
  refused: { icon: AlertTriangleIcon, className: "text-destructive" },
  long: { icon: AlertTriangleIcon, className: "text-destructive" },
  setup: { icon: AlertTriangleIcon, className: "text-amber-500" },
  custom: { icon: PencilLineIcon, className: "text-primary" },
  ok: { icon: CircleCheckIcon, className: "text-emerald-500" },
};

/**
 * The column beside the editor: a live preview of the open version, and under
 * it a checklist of every selected account — what is ready, what is too long,
 * what still needs a setting. The problems show before Schedule does, and a
 * row opens that account's tab to fix it.
 *
 * Always there while creating, so picking accounts never resizes the sheet.
 */
export function ComposerPreviewColumn({
  checks,
  active,
  onChange,
  sharedContent,
  overrides,
  media,
  onSelectAll,
  details,
  showAccounts = true,
}: {
  checks: ChannelCheck[];
  /** The open tab; on "All accounts" the preview shows the first account. */
  active: string;
  onChange: (key: string) => void;
  sharedContent: string;
  overrides: Record<string, string>;
  media: Media[];
  /** Offered while nothing is selected: the empty state's one-click way out. */
  onSelectAll?: () => void;
  /** Facts about an existing post, under its preview. */
  details?: ReactNode;
  /** Off for a single existing post: its account is already named on the left. */
  showAccounts?: boolean;
}) {
  const shown =
    checks.find((check) => {
      return String(check.account.id) === active;
    })?.account ?? checks[0]?.account;

  const ready = checks.filter((check) => {
    return check.state === "ok" || check.state === "custom";
  }).length;

  return (
    <div className="flex flex-col gap-6 lg:w-[400px] lg:shrink-0 lg:overflow-y-auto lg:border-l lg:bg-muted/10 lg:p-6">
      {shown ? (
        <>
          <section className="flex flex-col gap-3">
            <ComposerPreview
              account={shown}
              content={overrides[String(shown.id)] ?? sharedContent}
              media={media}
            />
          </section>

          {details}

          {showAccounts && (
            <section className="flex flex-col gap-3">
              {/* The rows bleed past the column by their own padding, so their
                avatars and icons sit on the column edge — the same edge as this
                heading and the preview card above. */}
              <div className="flex items-baseline justify-between gap-2">
                <h3 className="text-sm font-semibold">Accounts</h3>
                <span className="text-xs text-muted-foreground tabular-nums">
                  {ready} of {checks.length} ready
                </span>
              </div>
              {/* Also the selector for the editor: a row opens that account's
                version on the left, and "All accounts" goes back to the main
                post. One list says both what is ready and what is open. */}
              <ul className="-mx-2 flex flex-col gap-1">
                {checks.length > 1 && (
                  <li>
                    <button
                      type="button"
                      aria-pressed={active === ALL_CHANNELS}
                      onClick={() => {
                        return onChange(ALL_CHANNELS);
                      }}
                      className={rowClass(active === ALL_CHANNELS)}
                    >
                      <span className="flex size-8 shrink-0 items-center justify-center rounded-full border bg-background">
                        <LayersIcon className="size-3.5 text-muted-foreground" />
                      </span>
                      <span className="flex min-w-0 flex-1 flex-col">
                        <span className="truncate text-sm leading-tight font-medium">
                          All accounts
                        </span>
                        <span className="truncate text-xs text-muted-foreground">
                          The main post everyone uses
                        </span>
                      </span>
                    </button>
                  </li>
                )}
                {checks.map(({ account, state, detail }) => {
                  const id = String(account.id);
                  const { icon: Icon, className } = STATE_ICON[state];

                  return (
                    <li key={id}>
                      <button
                        type="button"
                        aria-pressed={active === id}
                        aria-label={`Edit for ${account.display_name} (@${account.handler}): ${detail}`}
                        onClick={() => {
                          return onChange(id);
                        }}
                        className={rowClass(active === id)}
                      >
                        <ComposerAccountAvatar account={account} size="sm" />
                        <span className="flex min-w-0 flex-1 flex-col">
                          <span className="truncate text-sm leading-tight font-medium">
                            {networkName(account.social)}
                            <span className="font-normal text-muted-foreground">
                              {" "}
                              · @{account.handler}
                            </span>
                          </span>
                          <span className="truncate text-xs text-muted-foreground">{detail}</span>
                        </span>
                        <Icon className={cn("size-4 shrink-0", className)} />
                      </button>
                    </li>
                  );
                })}
              </ul>
            </section>
          )}
        </>
      ) : (
        // Fills the column rather than sitting in a dashed box at its top: a
        // faded sketch of the card that will appear, what to do, and the
        // shortcut that does it.
        <div className="flex flex-1 flex-col items-center justify-center gap-5 px-4 text-center">
          <div
            aria-hidden
            className="flex w-full max-w-64 flex-col gap-3 rounded-xl border bg-background [mask-image:linear-gradient(to_bottom,black_40%,transparent)] p-4 opacity-60"
          >
            <div className="flex items-center gap-2.5">
              <span className="size-8 rounded-full bg-muted" />
              <span className="flex flex-1 flex-col gap-1.5">
                <span className="h-2 w-24 rounded-full bg-muted" />
                <span className="h-2 w-16 rounded-full bg-muted/70" />
              </span>
            </div>
            <span className="h-2 w-full rounded-full bg-muted" />
            <span className="h-2 w-4/5 rounded-full bg-muted" />
            <span className="h-20 w-full rounded-lg bg-muted/60" />
          </div>
          <div className="flex flex-col gap-1">
            <p className="text-sm font-medium">Pick who this goes to</p>
            <p className="max-w-64 text-xs text-muted-foreground">
              Choose accounts on the left and the post previews here as you write.
            </p>
          </div>
          {onSelectAll && (
            <Button type="button" variant="outline" size="sm" onClick={onSelectAll}>
              <CheckCheckIcon className="size-3.5" />
              Select all accounts
            </Button>
          )}
        </div>
      )}
    </div>
  );
}
