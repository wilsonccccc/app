import { Link, usePage } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@zilfu/ui/dropdown-menu";
import {
  Empty,
  EmptyContent,
  EmptyDescription,
  EmptyHeader,
  EmptyMedia,
  EmptyTitle,
} from "@zilfu/ui/empty";
import {
  AtSignIcon,
  ExternalLinkIcon,
  MoreHorizontalIcon,
  PlusIcon,
  RefreshCwIcon,
  SettingsIcon,
  Trash2Icon,
} from "lucide-react";
import type { ReactNode } from "react";
import { AccountAvatar } from "@/components/account-avatar";
import { AccountsAlert } from "@/components/sidebar/accounts-alert";
import { useDeleteAccount } from "@/shared/hooks/use-delete-account";
import { useSpace } from "@/shared/hooks/use-space";
import { degradedCapabilitiesFor } from "@/shared/lib/account-alerts";
import { SETTINGS_PANEL_PROPS, settingsPanelSectionUrl } from "@/shared/lib/settings-panel-url";
import { cn } from "@/shared/lib/utils";
import { platformNetworkName } from "@/shared/platforms/registry";
import type { SidebarAccount } from "@/shared/types";

interface Props {
  accounts: SidebarAccount[];
  canManageAccounts: boolean;
  header: ReactNode;
  navigation?: ReactNode;
  postsUrl: string;
}

function accountPostsUrl(postsUrl: string, accountId: number): string {
  const [path, query = ""] = postsUrl.split("?");
  const params = new URLSearchParams(query);

  params.delete("account_ids[]");
  params.append("account_ids[]", String(accountId));

  return `${path}?${params.toString()}`;
}

export function SidebarAccountsPanel({
  accounts,
  canManageAccounts,
  header,
  navigation,
  postsUrl,
}: Props) {
  const { url, props } = usePage();
  const { space } = useSpace();
  const { remove } = useDeleteAccount(space?.id ?? 0);
  const selectedAccountIds = new URLSearchParams(url.split("?")[1] ?? "").getAll("account_ids[]");
  // The roster lives in the Settings sheet now, which is addressed by query
  // string — so every "take me to the accounts" affordance is this one link.
  const accountsPanelUrl = settingsPanelSectionUrl(url, "accounts");

  return (
    // `min-h-0` lets this column shrink past its content when the viewport is
    // short, so it has to own the overflow: without `overflow-y-auto` the rows
    // that cannot shrink (header, navigation) paint straight over the footer.
    <div className="flex min-h-0 flex-1 flex-col overflow-y-auto">
      <header aria-label="Workspace selector" className="flex h-12 shrink-0 items-center px-2 py-2">
        {header}
      </header>

      {navigation && (
        <section className="shrink-0 border-b border-sidebar-border pt-2 pb-4">
          {navigation}
        </section>
      )}

      {/* A floor on the list so a short window scrolls the panel rather than
          squeezing the accounts away to an unreachable zero-height box. */}
      <section className="flex min-h-32 flex-1 flex-col">
        {/* Keep the 16px text inset and align trailing controls with the nav's 8px edge. */}
        <div className="flex shrink-0 items-center justify-between gap-2 pt-4 pr-2 pb-3 pl-4">
          {/* Eyebrow and count, the page headers' label style. */}
          <h3 className="flex min-w-0 items-center gap-2 text-[10px] font-medium tracking-[0.12em] text-sidebar-foreground/45 uppercase">
            Accounts
            <span className="rounded-full bg-sidebar-accent px-1.5 text-[10px] leading-4 tracking-normal text-sidebar-foreground/70 tabular-nums">
              {accounts.length}
            </span>
          </h3>
          {/* Opens the Accounts panel rather than a connect sheet of its own:
              that panel already carries the same platform grid under "Add an
              account", and a second sheet holding a copy of it meant two places
              to keep the list of networks right. */}
          {canManageAccounts && (
            <Button
              variant="outline"
              size="sm"
              className="group/connect h-6 gap-1 rounded-full px-2 text-[11px]"
              asChild
            >
              <Link
                href={accountsPanelUrl}
                only={SETTINGS_PANEL_PROPS}
                preserveScroll
                preserveState
                aria-label="Connect account"
                title="Connect account"
                data-tour="connect"
              >
                <PlusIcon className="size-3 transition-transform duration-200 group-hover/connect:rotate-90" />
                Connect
              </Link>
            </Button>
          )}
        </div>

        {/* Caps the roster rather than sitting over the window: the rows below
            carry the same colours, so the summary belongs against them. */}
        <AccountsAlert className="mr-2 mb-3 ml-4 shrink-0" />

        {accounts.length === 0 ? (
          <div className="min-h-0 flex-1 overflow-y-auto pr-2 pb-4 pl-4">
            <Empty className="min-h-48 border border-sidebar-border p-5">
              <EmptyHeader>
                <EmptyMedia variant="icon">
                  <AtSignIcon />
                </EmptyMedia>
                <EmptyTitle className="text-sm text-sidebar-foreground">No accounts yet</EmptyTitle>
                <EmptyDescription className="text-xs text-sidebar-foreground/50">
                  {canManageAccounts
                    ? "Connect an account to start publishing from this workspace."
                    : "A workspace manager can connect an account for your team."}
                </EmptyDescription>
              </EmptyHeader>
              {canManageAccounts && (
                <EmptyContent>
                  <Button size="sm" asChild>
                    <Link
                      href={accountsPanelUrl}
                      only={SETTINGS_PANEL_PROPS}
                      preserveScroll
                      preserveState
                    >
                      Connect an account
                    </Link>
                  </Button>
                </EmptyContent>
              )}
            </Empty>
          </div>
        ) : (
          <nav aria-label="Accounts" className="min-h-0 flex-1 overflow-y-auto pr-2 pb-4 pl-4">
            <ul className="flex flex-col gap-0.5">
              {accounts.map((account) => {
                return (
                  <AccountRow
                    key={account.id}
                    account={account}
                    href={accountPostsUrl(postsUrl, account.id)}
                    isSelected={selectedAccountIds.includes(String(account.id))}
                    degraded={degradedCapabilitiesFor(props.account_alerts, account.id).length > 0}
                    canManageAccounts={canManageAccounts}
                    accountsPanelUrl={accountsPanelUrl}
                    onRemove={() => {
                      return remove(account);
                    }}
                  />
                );
              })}
            </ul>
          </nav>
        )}
      </section>
    </div>
  );
}

/**
 * One account: a filter link into the posts view, plus the repairs that used to
 * need a trip to a page of their own.
 *
 * The menu button is a sibling of the link rather than a child of it — a
 * dropdown trigger nested inside an anchor is neither, and clicking it would
 * navigate. On desktop the button appears on hover or focus; on touch-sized
 * screens it stays visible so account actions can be discovered.
 */
function AccountRow({
  account,
  href,
  isSelected,
  degraded,
  canManageAccounts,
  accountsPanelUrl,
  onRemove,
}: {
  account: SidebarAccount;
  href: string;
  isSelected: boolean;
  degraded: boolean;
  canManageAccounts: boolean;
  accountsPanelUrl: string;
  onRemove: () => void;
}) {
  const network = platformNetworkName(account.social);
  const disconnected = !!account.disconnected_at;
  const reconnectUrl = `/oauth/redirect?social=${account.social}&reconnect=${account.id}`;

  // A dead connection outranks a missing permission: it stops publishing
  // outright, and its reconnect repairs the permission on the way past.
  const status = disconnected
    ? { label: "Needs reconnect", className: "text-destructive" }
    : degraded
      ? { label: "Missing a permission", className: "text-amber-600 dark:text-amber-500" }
      : null;

  const ariaLabel = `${account.display_name} (${network})${status ? ` — ${status.label}` : ""}`;

  return (
    <li className="group/account relative">
      <Link
        href={href}
        aria-label={ariaLabel}
        className={cn(
          // No hover fill: the row is a filter, not a button, and six of them
          // lighting up under the pointer made the column read as a menu. What
          // hover is for here is revealing the actions button beside it.
          "-ml-2.5 flex items-center gap-3 rounded-xl py-1 pr-8 pl-2.5 text-sidebar-foreground/70 transition-colors hover:text-sidebar-foreground",
          isSelected && "bg-sidebar-accent text-sidebar-foreground",
        )}
      >
        <span className="flex w-8 shrink-0 justify-start">
          <AccountAvatar
            social={account.social}
            src={account.avatar}
            name={account.display_name}
            size="xs"
          >
            {/* Opposite corner from the platform mark so the two never collide,
                and aria-hidden because the row's name already says it. */}
            {status && (
              <span
                aria-hidden
                className={cn(
                  "absolute -top-0.5 -right-0.5 z-10 size-2 rounded-full ring-2 ring-sidebar",
                  disconnected ? "bg-destructive" : "bg-amber-500",
                )}
              />
            )}
          </AccountAvatar>
        </span>
        <span className="min-w-0 flex-1">
          <span className="block truncate text-xs font-medium">{account.display_name}</span>
          <span
            className={cn(
              "block truncate text-[11px] leading-4",
              status ? status.className : "text-sidebar-foreground/45",
            )}
          >
            {status ? status.label : `@${account.handler}`}
          </span>
        </span>
      </Link>

      {canManageAccounts && (
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button
              variant="ghost"
              size="icon-sm"
              aria-label={`Actions for ${account.display_name}`}
              className="absolute top-1/2 right-0 size-6 -translate-y-1/2 text-sidebar-foreground/50 opacity-100 transition-opacity focus-visible:opacity-100 data-[state=open]:opacity-100 md:opacity-0 md:group-hover/account:opacity-100"
            >
              <MoreHorizontalIcon className="size-3.5" />
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end" side="right" className="w-48">
            <DropdownMenuItem asChild>
              <a href={reconnectUrl}>
                <RefreshCwIcon className={cn(status && "text-destructive")} />
                Reconnect
              </a>
            </DropdownMenuItem>
            {/* Platforms that give us no addressable profile (a LinkedIn
                personal profile, a TikTok account with no username) offer
                nothing to open, so the item is left out rather than dead. */}
            {account.profile_url && (
              <DropdownMenuItem asChild>
                <a href={account.profile_url} target="_blank" rel="noopener noreferrer">
                  <ExternalLinkIcon />
                  View on {network}
                </a>
              </DropdownMenuItem>
            )}
            <DropdownMenuItem asChild>
              <Link
                href={accountsPanelUrl}
                only={SETTINGS_PANEL_PROPS}
                preserveScroll
                preserveState
              >
                <SettingsIcon />
                Manage accounts
              </Link>
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem variant="destructive" onClick={onRemove}>
              <Trash2Icon />
              Remove account
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
      )}
    </li>
  );
}
