import { Link, usePage } from "@inertiajs/react";
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from "@zilfu/ui/collapsible";
import type { LucideIcon } from "lucide-react";
import { ChevronRightIcon } from "lucide-react";
import {
  SidebarGroup,
  SidebarGroupLabel,
  SidebarMenu,
  SidebarMenuAction,
  SidebarMenuBadge,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebar,
} from "@/components/ui/sidebar";
import { useStorage } from "@/shared/hooks/use-storage";
import { cn } from "@/shared/lib/utils";

export interface NavItem {
  title: string;
  url: string;
  icon: LucideIcon;
  external?: boolean;
  /**
   * Something wrong on this page, offered as a trailing button that links
   * straight to it. It sits outside the row's own link — nesting one anchor in
   * another is not valid — so `label` is its whole accessible name.
   */
  action?: { url: string; icon: LucideIcon; label: string };
  /** Outstanding work on this page, shown as a badge. Omitted or 0 renders nothing. */
  count?: number;
  /** Reads as "<title> — <n> <countNoun>" to assistive tech and in the tooltip. */
  countNoun?: string;
  /**
   * Keep the row lit on everything below its URL, not just the URL itself.
   * For sections whose detail pages nest under the index — a backoffice
   * organization at /backoffice/organizations/12 — where exact matching drops
   * the highlight the moment you follow a row into the thing it lists.
   */
  matchPrefix?: boolean;
  /**
   * Other URL trees this row owns, lit the same way as `matchPrefix`. For
   * detail pages reached from this row's list without nesting under its URL —
   * a backoffice organization, opened from a user, under /backoffice/organizations.
   */
  alsoActiveUnder?: string[];
  /** The row's `data-tour` id, for the product tour to point at and click. */
  tour?: string;
}

export interface NavGroup {
  label?: string;
  items: NavItem[];
}

interface Props {
  groups: NavGroup[];
  layout?: "default" | "panel";
}

function NavIcon({ item, layout }: { item: NavItem; layout: Props["layout"] }) {
  const count = item.count ?? 0;

  return (
    <span
      className={cn(
        "relative flex size-7 shrink-0 items-center justify-center",
        layout !== "panel" &&
          "rounded-lg transition-colors group-data-[active=true]/menu-button:bg-sidebar-primary group-data-[active=true]/menu-button:text-sidebar-primary-foreground",
        layout === "default" && "group-data-[collapsible=icon]:size-8",
        layout === "panel" && "size-4",
      )}
    >
      <item.icon />
      {/* A count has a badge of its own out on the row, so the glyph only needs
          to carry it where that badge is hidden: the icon rail. */}
      {count > 0 && (
        <span
          aria-hidden
          className="absolute -top-0.5 -right-0.5 hidden size-2 rounded-full bg-primary ring-2 ring-sidebar group-data-[collapsible=icon]:block"
        />
      )}
    </span>
  );
}

/** Whether `path` is the page this row points at. */
function isItemActive(item: NavItem, path: string): boolean {
  if (item.external) {
    return false;
  }

  const url = item.url.split("?")[0];

  // The boundary matters: without it /backoffice/organizations would also claim
  // a hypothetical /backoffice/organizations-archive.
  const under = (prefix: string) => {
    return path === prefix || path.startsWith(`${prefix}/`);
  };

  return (item.matchPrefix ? under(url) : path === url) || (item.alsoActiveUnder ?? []).some(under);
}

function NavMenu({
  items,
  path,
  layout = "default",
}: {
  items: NavItem[];
  path: string;
  layout?: Props["layout"];
}) {
  return (
    <SidebarMenu className={layout === "panel" ? "gap-0.5" : "gap-1.5"}>
      {items.map((item) => {
        const count = item.count ?? 0;

        // The badge is aria-hidden, so the count reaches assistive tech by name.
        // Spelling it out beats an sr-only sibling: name concatenation trims
        // each text node, which would run the title into the number.
        const suffix = count > 0 ? `${count} ${item.countNoun}` : undefined;
        const label = suffix ? `${item.title} — ${suffix}` : item.title;

        const contents = (
          <>
            <NavIcon item={item} layout={layout} />
            <span>{item.title}</span>
          </>
        );

        return (
          <SidebarMenuItem key={`${item.title}-${item.url}`}>
            <SidebarMenuButton
              asChild
              isActive={isItemActive(item, path)}
              tooltip={label}
              className={cn(
                "transition-[width,height,padding,color,background-color] duration-150",
                layout === "panel"
                  ? "h-8 gap-2 rounded-lg px-2 text-sidebar-foreground/60 data-active:text-sidebar-foreground"
                  : "h-11 rounded-xl px-3 data-active:shadow-sm",
              )}
            >
              {item.external ? (
                <a
                  href={item.url}
                  target="_blank"
                  rel="noopener noreferrer"
                  aria-label={suffix ? label : undefined}
                >
                  {contents}
                </a>
              ) : (
                <Link href={item.url} aria-label={suffix ? label : undefined} data-tour={item.tour}>
                  {contents}
                </Link>
              )}
            </SidebarMenuButton>
            {/* Its own link rather than a decoration on the row: the row goes
                where the row goes, and this goes straight to the problem. */}
            {item.action && (
              <SidebarMenuAction
                asChild
                className={cn(
                  "top-1/2 size-7 -translate-y-1/2 rounded-lg text-destructive peer-data-[size=default]/menu-button:top-1/2 peer-hover/menu-button:text-destructive hover:bg-destructive/10 hover:text-destructive [&>svg]:size-4",
                  layout === "panel" ? "right-0" : "right-2.5",
                )}
              >
                <Link
                  href={item.action.url}
                  aria-label={item.action.label}
                  title={item.action.label}
                >
                  <item.action.icon />
                </Link>
              </SidebarMenuAction>
            )}
            {/* Sits outside the button so it is not part of the link's own
                name — the aria-label above already says the number. Capped at
                99+: past that the exact figure stops meaning anything and the
                badge starts pushing the title around. */}
            {count > 0 && (
              <SidebarMenuBadge
                aria-hidden
                className={cn(
                  "-translate-y-1/2 peer-data-[size=default]/menu-button:top-1/2",
                  layout === "panel"
                    ? "right-3 justify-end bg-transparent px-0 font-normal text-sidebar-foreground/60 peer-hover/menu-button:text-sidebar-foreground peer-data-active/menu-button:text-sidebar-foreground"
                    : "bg-primary/10 text-primary peer-hover/menu-button:text-primary peer-data-active/menu-button:text-primary",
                )}
              >
                {count > 99 ? "99+" : count}
              </SidebarMenuBadge>
            )}
          </SidebarMenuItem>
        );
      })}
    </SidebarMenu>
  );
}

export function NavMain({ groups, layout = "default" }: Props) {
  const { url } = usePage();
  const { state, isMobile } = useSidebar();
  const [openGroups, setOpenGroups] = useStorage<Record<string, boolean>>("sidebar:groups", {});

  const path = url.split("?")[0];

  if (layout === "panel") {
    return (
      <SidebarGroup className="px-2 py-0">
        <NavMenu
          items={groups.flatMap((group) => {
            return group.items;
          })}
          path={path}
          layout="panel"
        />
      </SidebarGroup>
    );
  }

  return (
    <>
      {groups
        .filter((group) => {
          return group.items.length > 0;
        })
        .map((group, i) => {
          const label = group.label;

          if (!label) {
            return (
              <SidebarGroup key={i} className="px-3 py-2 group-data-[collapsible=icon]:px-2">
                <NavMenu items={group.items} path={path} />
              </SidebarGroup>
            );
          }

          const hasActiveItem = group.items.some((item) => {
            return isItemActive(item, path);
          });

          // In icon mode the label (and thus the trigger) is hidden, so a folded
          // group would be unreachable — force it open there.
          const open = (state === "collapsed" && !isMobile) || (openGroups[label] ?? hasActiveItem);

          return (
            <Collapsible
              key={label}
              open={open}
              onOpenChange={(next) => {
                return setOpenGroups({ ...openGroups, [label]: next });
              }}
              className="group/collapsible"
            >
              <SidebarGroup className="px-3 py-0 group-data-[collapsible=icon]:px-2 group-data-[state=open]/collapsible:pb-2">
                <SidebarGroupLabel asChild>
                  <CollapsibleTrigger className="px-3 text-[11px] font-semibold tracking-[0.12em] uppercase">
                    {label}
                    <ChevronRightIcon className="ml-auto transition-transform group-data-[state=open]/collapsible:rotate-90" />
                  </CollapsibleTrigger>
                </SidebarGroupLabel>
                <CollapsibleContent className="overflow-hidden data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down">
                  <NavMenu items={group.items} path={path} />
                </CollapsibleContent>
              </SidebarGroup>
            </Collapsible>
          );
        })}
    </>
  );
}
