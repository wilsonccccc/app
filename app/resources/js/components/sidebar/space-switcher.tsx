import { Link, router, usePage } from "@inertiajs/react";
import { Avatar, AvatarFallback, AvatarGroup, AvatarGroupCount } from "@zilfu/ui/avatar";
import { Button } from "@zilfu/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@zilfu/ui/dropdown-menu";
import {
  Building2Icon,
  CheckIcon,
  ChevronsUpDownIcon,
  LockKeyholeIcon,
  PlusIcon,
  SettingsIcon,
  UserPlusIcon,
} from "lucide-react";
import type { MouseEvent } from "react";
import { Fragment, useState } from "react";
import { SpaceFormDialog } from "@/components/sidebar/space-form-dialog";
import {
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebar,
} from "@/components/ui/sidebar";
import { usePermissions } from "@/shared/hooks/use-permissions";
import { useSpace } from "@/shared/hooks/use-space";
import { cn } from "@/shared/lib/utils";
import type { Space } from "@/shared/types";

/** Circles a row may show, the +N count included — not three avatars plus it. */
const MAX_CIRCLES = 3;

type SpaceGroup = { id: number | null; name: string | null; spaces: Space[] };

/**
 * The switcher lists every space the user can reach, and that can span several
 * organizations: someone who owns their own and sits on two agencies' teams
 * sees all three organizations' spaces in one list. Grouping says which is
 * which — switching row silently changes what the header, Manage, and Invite
 * Members above it refer to.
 *
 * Alphabetical throughout, organizations then spaces: the list has to sit still
 * between visits, and floating the current organization to the top moves every
 * row the moment someone switches.
 */
export function groupSpacesByOrganization(spaces: Space[]): SpaceGroup[] {
  const groups = new Map<number | null, SpaceGroup>();

  for (const space of spaces) {
    const id = space.organization_id ?? null;
    const group = groups.get(id) ?? { id, name: space.organization_name ?? null, spaces: [] };

    group.spaces.push(space);
    groups.set(id, group);
  }

  for (const group of groups.values()) {
    group.spaces = group.spaces.toSorted((a, b) => {
      return a.name.localeCompare(b.name);
    });
  }

  return [...groups.values()].toSorted((a, b) => {
    return (a.name ?? "").localeCompare(b.name ?? "");
  });
}

function initialsFor(person: { name?: string | null }): string {
  return (person.name?.trim().charAt(0) ?? "").toUpperCase() || "?";
}

function PeopleAvatars({ people }: { people: { id: number; name: string }[] }) {
  if (people.length === 0) {
    return null;
  }

  const overflows = people.length > MAX_CIRCLES;
  const visible = people.slice(0, overflows ? MAX_CIRCLES - 1 : MAX_CIRCLES);
  const overflow = people.length - visible.length;

  return (
    /**
     * No `size="sm"`: that prop's `data-[size=sm]:size-6` outranks a plain
     * `size-5` on specificity and tailwind-merge does not see the two as the
     * same class, so the avatars sat at 24px — as heavy as the gear beside
     * them — however small the override said they were. Sized off the base
     * class instead, which does merge, and toned down so a row reads name
     * first and its people second.
     */
    <AvatarGroup className="-space-x-1">
      {visible.map((person) => {
        return (
          <Avatar key={person.id} className="size-5 after:border-border/50">
            <AvatarFallback className="bg-muted/60 text-[10px]">
              {initialsFor(person)}
            </AvatarFallback>
          </Avatar>
        );
      })}
      {overflow > 0 && (
        <AvatarGroupCount className="size-5 border border-border/50 bg-muted/60 text-[10px]">
          +{overflow}
        </AvatarGroupCount>
      )}
    </AvatarGroup>
  );
}

export function SpaceSwitcher() {
  const { isMobile } = useSidebar();
  const { space, spaces, setSpace } = useSpace();
  const { organization, auth } = usePage().props;
  const pausedOrganizations = auth.paused_organizations ?? [];
  const { isOwner, canManageTeam } = usePermissions();
  const [dropdownOpen, setDropdownOpen] = useState(false);
  const [createOpen, setCreateOpen] = useState(false);

  /**
   * Settings are per-space and the page reads the space from the cookie, so the
   * gear has to switch first and navigate after — without a reload in between,
   * or the visit would race the reload it kicked off.
   */
  const openSpaceSettings = (event: MouseEvent<HTMLButtonElement>, id: number): void => {
    event.stopPropagation();
    setSpace(id, { reload: false });
    setDropdownOpen(false);
    router.visit("/settings/space");
  };

  const managesAnySpace = spaces.some((s) => {
    return s.is_owner || s.role === "manager";
  });

  const groups = groupSpacesByOrganization(spaces);
  /** One organization needs no headings — the block above already names it. */
  const showsOrganizationHeadings = groups.length > 1;

  if (!space) {
    return null;
  }

  return (
    <>
      <SidebarMenu>
        <SidebarMenuItem className="min-w-0">
          <DropdownMenu open={dropdownOpen} onOpenChange={setDropdownOpen}>
            <DropdownMenuTrigger asChild>
              <SidebarMenuButton
                className="h-12 cursor-pointer gap-2.5 rounded-lg py-0 pr-2 pl-1.5 text-sidebar-foreground transition-[width,height,padding,color,background-color] duration-150 data-[state=open]:bg-sidebar-accent"
                aria-label={`Switch workspace: ${space.name}`}
                aria-description={organization?.name}
                title={space.name}
              >
                {/* Neutral, not the brand fill the open space wears in the menu:
                    the sidebar's one blue belongs to New post right below. */}
                <span
                  aria-hidden="true"
                  className="flex size-8 shrink-0 items-center justify-center rounded-lg border bg-sidebar-accent text-sm font-semibold text-sidebar-foreground/80"
                >
                  {space.name.charAt(0).toUpperCase()}
                </span>
                {/* Organization over space, the eyebrow-over-headline order
                    the page headers use. */}
                <span className="flex min-w-0 flex-1 flex-col text-left">
                  {organization && (
                    <span
                      className="truncate text-[10px] leading-4 font-medium tracking-[0.06em] text-muted-foreground uppercase"
                      title={organization.name}
                    >
                      {organization.name}
                    </span>
                  )}
                  <span className="truncate text-sm leading-5 font-semibold">{space.name}</span>
                </span>
                <ChevronsUpDownIcon
                  aria-hidden="true"
                  className="size-3.5! shrink-0 self-center text-muted-foreground"
                />
              </SidebarMenuButton>
            </DropdownMenuTrigger>
            <DropdownMenuContent
              className="w-(--radix-dropdown-menu-trigger-width) min-w-80 rounded-xl p-1.5"
              align="start"
              side={isMobile ? "bottom" : "right"}
              sideOffset={4}
            >
              {/**
               * The organization heads the menu because it is what every space
               * below it belongs to, and because its settings had no reachable
               * home otherwise — the brand page was buried in the user menu,
               * which reads as a personal preference rather than as something
               * every client report is presented under.
               */}
              {organization && (
                <>
                  <div className="flex items-center gap-3 px-2 pt-2 pb-2.5">
                    <div className="flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-lg border bg-muted/40">
                      {organization.logo_url ? (
                        <img
                          src={organization.logo_url}
                          alt=""
                          className="size-full object-cover"
                        />
                      ) : (
                        <Building2Icon className="size-4 text-muted-foreground" />
                      )}
                    </div>
                    <div className="grid min-w-0 flex-1 leading-tight">
                      <span className="truncate text-sm font-semibold">{organization.name}</span>
                      <span className="truncate text-xs text-muted-foreground">
                        {organization.space_count}{" "}
                        {organization.space_count === 1 ? "space" : "spaces"}
                        {organization.people.length > 1 &&
                          ` · ${organization.people.length} people`}
                      </span>
                    </div>
                    {/**
                     * The team sits with the organization it belongs to, not on
                     * every space row. A roster of one is only you, so it earns
                     * no avatars.
                     */}
                    {organization.people.length > 1 && (
                      <PeopleAvatars people={organization.people} />
                    )}
                    {/**
                     * "Set it up" and "get people in" are the two things that
                     * matter right after an organization exists. Team lives on
                     * the organization, so inviting is not space-scoped.
                     */}
                    {(isOwner || canManageTeam) && (
                      <div className="flex shrink-0 items-center">
                        {isOwner && (
                          <Button
                            variant="ghost"
                            size="icon-sm"
                            className="text-muted-foreground hover:text-foreground"
                            title="Manage organization"
                            asChild
                          >
                            <Link href="/settings/organization" aria-label="Manage organization">
                              <SettingsIcon className="size-3.5" />
                            </Link>
                          </Button>
                        )}
                        {canManageTeam && (
                          <Button
                            variant="ghost"
                            size="icon-sm"
                            className="text-muted-foreground hover:text-foreground"
                            title="Invite members"
                            asChild
                          >
                            <Link href="/settings/organization/team" aria-label="Invite members">
                              <UserPlusIcon className="size-3.5" />
                            </Link>
                          </Button>
                        )}
                      </div>
                    )}
                  </div>
                  <DropdownMenuSeparator />
                </>
              )}
              {!showsOrganizationHeadings && (
                <DropdownMenuLabel className="px-2 pt-2 pb-1 text-[10px] font-medium tracking-[0.12em] text-muted-foreground uppercase">
                  Spaces
                </DropdownMenuLabel>
              )}
              {groups.map((group) => {
                return (
                  <Fragment key={group.id ?? "none"}>
                    {showsOrganizationHeadings && (
                      <DropdownMenuLabel className="px-2 pt-2 pb-1 text-[10px] font-medium tracking-[0.12em] text-muted-foreground uppercase">
                        {group.name ?? "Other spaces"}
                      </DropdownMenuLabel>
                    )}
                    {group.spaces.map((s) => {
                      return (
                        <DropdownMenuItem
                          key={s.id}
                          onClick={() => {
                            return setSpace(s.id);
                          }}
                          className="gap-2.5 rounded-md px-2 py-1.5"
                        >
                          {/**
                           * The same neutral initial the trigger shows, so a row
                           * and the button it will become read as the same thing.
                           * The open space is marked by a check rather than a
                           * brand fill: blue stays New post's alone.
                           */}
                          <div
                            className={cn(
                              "flex size-7 shrink-0 items-center justify-center rounded-md border text-xs font-semibold",
                              s.id === space.id
                                ? "bg-sidebar-accent text-sidebar-foreground/80"
                                : "bg-background text-muted-foreground",
                            )}
                          >
                            {s.name.charAt(0).toUpperCase()}
                          </div>
                          <span className="min-w-0 flex-1 truncate font-medium">{s.name}</span>
                          {s.id === space.id && (
                            <CheckIcon
                              aria-label="Current space"
                              className="size-3.5 shrink-0 text-muted-foreground"
                            />
                          )}
                          {/**
                           * The space's own settings, reachable from the space itself.
                           * They used to live in the user menu at the bottom of the
                           * sidebar, next to the account's own preferences, which read
                           * as though they belonged to the person rather than to the
                           * workspace they were about to switch away from.
                           *
                           * A member's row keeps the column empty rather than closing
                           * it up, so one un-owned space among owned ones does not drag
                           * every gear out of line.
                           */}
                          {s.is_owner || s.role === "manager" ? (
                            <Button
                              variant="ghost"
                              size="icon-xs"
                              className="text-muted-foreground hover:text-foreground"
                              aria-label={`Settings for ${s.name}`}
                              title="Workspace settings"
                              onClick={(event) => {
                                return openSpaceSettings(event, s.id);
                              }}
                            >
                              <SettingsIcon className="size-3.5" />
                            </Button>
                          ) : (
                            managesAnySpace && <span aria-hidden className="size-6 shrink-0" />
                          )}
                        </DropdownMenuItem>
                      );
                    })}
                  </Fragment>
                );
              })}
              {pausedOrganizations.length > 0 && (
                <>
                  <DropdownMenuSeparator />
                  <DropdownMenuLabel className="flex items-center gap-1.5 px-2 pt-2 pb-1 text-[10px] font-medium tracking-[0.12em] text-muted-foreground uppercase">
                    <LockKeyholeIcon className="size-3" />
                    Paused access
                  </DropdownMenuLabel>
                  {pausedOrganizations.map((pausedOrganization) => {
                    return (
                      <div key={pausedOrganization.id} className="py-1">
                        <div className="flex items-center justify-between gap-3 px-2 py-1">
                          <span className="min-w-0 truncate text-xs font-medium text-muted-foreground">
                            {pausedOrganization.name}
                          </span>
                          <span className="shrink-0 rounded-full border px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground">
                            Paused
                          </span>
                        </div>
                        {pausedOrganization.spaces.length > 0 ? (
                          pausedOrganization.spaces.map((pausedSpace) => {
                            return (
                              <DropdownMenuItem
                                key={pausedSpace.id}
                                disabled
                                className="gap-2 p-2 opacity-60"
                              >
                                <div className="flex size-6 shrink-0 items-center justify-center rounded-md border border-dashed bg-muted/40 text-[11px] font-medium">
                                  {pausedSpace.name.charAt(0).toUpperCase()}
                                </div>
                                <span className="min-w-0 flex-1 truncate font-medium">
                                  {pausedSpace.name}
                                </span>
                                <LockKeyholeIcon className="size-3.5 shrink-0" />
                              </DropdownMenuItem>
                            );
                          })
                        ) : (
                          <p className="px-2 py-1 text-xs text-muted-foreground/80">
                            No workspaces
                          </p>
                        )}
                      </div>
                    );
                  })}
                  <p className="px-2 pt-1 pb-2 text-[11px] leading-4 text-muted-foreground">
                    Access returns automatically when the owner restores their paid plan.
                  </p>
                </>
              )}
              <DropdownMenuSeparator />
              <DropdownMenuItem
                onClick={() => {
                  return setCreateOpen(true);
                }}
                className="gap-2.5 rounded-md px-2 py-1.5 text-muted-foreground"
              >
                <div className="flex size-7 items-center justify-center rounded-md border border-dashed">
                  <PlusIcon className="size-3.5" />
                </div>
                Add space
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </SidebarMenuItem>
      </SidebarMenu>

      <SpaceFormDialog open={createOpen} onOpenChange={setCreateOpen} />
    </>
  );
}
