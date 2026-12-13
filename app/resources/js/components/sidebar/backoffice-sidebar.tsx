import { Link, router } from "@inertiajs/react";
import {
  ArrowLeftIcon,
  FileTextIcon,
  FlagIcon,
  ShieldIcon,
  UsersIcon,
  WebhookIcon,
} from "lucide-react";
import { useEffect } from "react";
import { NavMain } from "@/components/sidebar/nav-main";
import type { NavGroup } from "@/components/sidebar/nav-main";
import {
  Sidebar,
  SidebarFooter,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebar,
} from "@/components/ui/sidebar";
import { cn } from "@/shared/lib/utils";

/**
 * Every backoffice page that is a destination of its own.
 *
 * Users is the one list of accounts: an organization is its owner's (one per
 * owner), so organization and space detail pages are reached from a user and
 * keep the Users row lit.
 */
const groups: NavGroup[] = [
  {
    items: [
      {
        title: "Users",
        url: "/backoffice/users",
        icon: UsersIcon,
        matchPrefix: true,
        alsoActiveUnder: ["/backoffice/organizations", "/backoffice/spaces"],
      },
      { title: "Posts", url: "/backoffice/posts", icon: FileTextIcon },
      { title: "Webhooks", url: "/backoffice/webhooks", icon: WebhookIcon },
      { title: "Feature flags", url: "/backoffice/flags", icon: FlagIcon },
    ],
  },
];

/**
 * The backoffice shell's navigation.
 *
 * Deliberately not AppSidebar with an extra group bolted on: everything that
 * sidebar is built around — the space switcher, the account roster, the failed
 * post alerts — is scoped to one workspace, and none of it means anything on
 * pages that read across every organization in the product. What is shared is
 * the chrome (the floating panel and row styling), so that is what gets reused.
 */
export function BackofficeSidebar({ className, ...props }: React.ComponentProps<typeof Sidebar>) {
  const { setOpenMobile } = useSidebar();

  useEffect(() => {
    return router.on("navigate", () => {
      return setOpenMobile(false);
    });
  }, [setOpenMobile]);

  // Same frame as AppSidebar — the floating panel flush with the content, the
  // switcher-sized header, the panel-sized rows — so leaving the app for the
  // backoffice changes the menu, not the chrome.
  return (
    <Sidebar
      collapsible="offcanvas"
      variant="floating"
      className={cn(
        "p-0 [&_[data-slot=sidebar-inner]]:overflow-visible [&_[data-slot=sidebar-inner]]:bg-transparent [&_[data-slot=sidebar-inner]]:shadow-none [&_[data-slot=sidebar-inner]]:ring-0",
        className,
      )}
      {...props}
    >
      <div className="flex size-full min-h-0 flex-col overflow-hidden bg-sidebar py-2 shadow-lg ring-1 ring-sidebar-border">
        {/* `min-h-0` + the scroll live on this column so a short window
            scrolls the pages rather than painting them over the footer. */}
        <div className="flex min-h-0 flex-1 flex-col overflow-y-auto">
          <header className="flex h-12 shrink-0 items-center px-2 py-2">
            {/* The workspace switcher's shape, minus the menu: there is only
                one backoffice to be in. */}
            <div className="flex h-12 w-full min-w-0 items-center gap-2.5 rounded-lg pr-2 pl-1.5">
              <span
                aria-hidden="true"
                className="flex size-8 shrink-0 items-center justify-center rounded-lg border bg-sidebar-accent text-sidebar-foreground/80"
              >
                <ShieldIcon className="size-4" />
              </span>
              <span className="flex min-w-0 flex-1 flex-col text-left">
                <span className="truncate text-[10px] leading-4 font-medium tracking-[0.06em] text-muted-foreground uppercase">
                  Zilfu
                </span>
                <span className="truncate text-sm leading-5 font-semibold">Backoffice</span>
              </span>
            </div>
          </header>
          <section className="shrink-0 border-b border-sidebar-border pt-2 pb-4">
            <nav aria-label="Backoffice" className="flex flex-col gap-0.5">
              <NavMain groups={groups} layout="panel" />
            </nav>
          </section>
        </div>
        <SidebarFooter className="shrink-0 p-2 pt-2">
          {/* The one row that leaves the section, sized like the app's
              footer rows: a way out, not another destination. */}
          <SidebarMenu className="gap-0.5">
            <SidebarMenuItem>
              <SidebarMenuButton
                asChild
                tooltip="Back to app"
                className="h-8 gap-2 rounded-lg px-2 text-sidebar-foreground/60"
              >
                <Link href="/posts">
                  <ArrowLeftIcon />
                  <span>Back to app</span>
                </Link>
              </SidebarMenuButton>
            </SidebarMenuItem>
          </SidebarMenu>
        </SidebarFooter>
      </div>
    </Sidebar>
  );
}
