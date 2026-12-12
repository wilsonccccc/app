import { router, usePage } from "@inertiajs/react";
import {
  BarChart3Icon,
  ClipboardCheckIcon,
  FileTextIcon,
  LinkIcon,
  MessagesSquareIcon,
  SparklesIcon,
  TriangleAlertIcon,
} from "lucide-react";
import { useEffect, useMemo } from "react";
import { NavCreatePost } from "@/components/sidebar/nav-create-post";
import { NavFeedback } from "@/components/sidebar/nav-feedback";
import { NavMain } from "@/components/sidebar/nav-main";
import type { NavGroup, NavItem } from "@/components/sidebar/nav-main";
import { NavSettings } from "@/components/sidebar/nav-settings";
import { NavSupport } from "@/components/sidebar/nav-support";
import { NavUser } from "@/components/sidebar/nav-user";
import { SidebarAccountsPanel } from "@/components/sidebar/sidebar-accounts-panel";
import { SidebarTrialCard } from "@/components/sidebar/sidebar-trial-card";
import { SpaceSwitcher } from "@/components/sidebar/space-switcher";
import { Sidebar, SidebarFooter, SidebarMenu, useSidebar } from "@/components/ui/sidebar";
import { usePermissions } from "@/shared/hooks/use-permissions";
import { useStorage } from "@/shared/hooks/use-storage";
import { cn } from "@/shared/lib/utils";

export function AppSidebar({ className, ...props }: React.ComponentProps<typeof Sidebar>) {
  const page = usePage();

  const { approval_waiting, failed_posts, features, inbox_unanswered, sidebar_accounts } =
    page.props;

  const { setOpenMobile } = useSidebar();
  const { isReadOnly, canManageAccounts, canApprove, canEdit, canManageContent } = usePermissions();

  useEffect(() => {
    return router.on("navigate", () => {
      return setOpenMobile(false);
    });
  }, [setOpenMobile]);

  // The calendar wants every post, not just the queue: link straight to the All
  // tab so the page loads there instead of remounting from Queue after the fact.
  const [postsView] = useStorage<string>("posts:view", "calendar");
  // A reviewer can only approve, so the approvals page is their whole job — send
  // them there rather than to a queue they cannot act on.
  const isReviewer = canApprove && !canManageContent;
  const postsUrl = postsView === "calendar" ? "/posts?tab=all" : "/posts";

  const groups = useMemo<NavGroup[]>(() => {
    // A failed post is the one thing in this sidebar worth interrupting for, and
    // the row itself cannot say so — it goes to the calendar, where an error is
    // just another tile. Hence a button of its own, pointed at the Errors tab of
    // the table view: the one place the failures are listed and retryable.
    const postsAction: NavItem["action"] = failed_posts
      ? {
          url: "/posts?tab=errors&view=table",
          icon: TriangleAlertIcon,
          label: "Review posts that failed to publish",
        }
      : undefined;

    if (isReadOnly) {
      return [
        {
          items: [
            {
              title: "Posts",
              url: postsUrl,
              icon: FileTextIcon,
              action: postsAction,
              tour: "nav-posts",
            },
            { title: "Analytics", url: "/analytics", icon: BarChart3Icon, tour: "nav-analytics" },
          ],
        },
      ];
    }

    // Ordered as the week runs: what you do daily first, what you set up once last.
    const loopItems: NavItem[] = [
      ...(!isReviewer
        ? [
            {
              title: "Posts",
              url: postsUrl,
              icon: FileTextIcon,
              action: postsAction,
              tour: "nav-posts",
            },
          ]
        : []),
      ...(canApprove || canManageContent
        ? [
            {
              title: "Approvals",
              url: "/approvals",
              icon: ClipboardCheckIcon,
              count: approval_waiting,
              countNoun: "waiting for approval",
              matchPrefix: true,
            },
          ]
        : []),
      ...(canEdit
        ? [
            {
              title: "Inbox",
              url: "/inbox",
              icon: MessagesSquareIcon,
              // The badge counts what needs a reply, not what is in the inbox: the
              // number is there to be driven to zero, and total conversations never
              // would be. It links to the default tab, which is that same set.
              count: inbox_unanswered,
              countNoun: "waiting on a reply",
              tour: "nav-inbox",
            },
          ]
        : []),
      { title: "Analytics", url: "/analytics", icon: BarChart3Icon, tour: "nav-analytics" },
      ...(canEdit ? [{ title: "Link in Bio", url: "/bio", icon: LinkIcon }] : []),
      // Behind a feature flag while it is tried out. Once the flag is on it is
      // listed even where the server has no AI key: the page then says what
      // turns it on.
      ...(features?.assistant
        ? [{ title: "Assistant", url: "/assistant", icon: SparklesIcon }]
        : []),
    ];

    // Accounts and the developer tools now live together in the Settings panel
    // rather than competing with the daily workspace loop in this primary
    // navigation. The roster is already in the column below, so a nav item
    // pointing at a second copy of it was the duplicate worth cutting.
    // Backoffice is owner-only and reached by URL — it never earned a group here.
    return [{ items: loopItems }];
  }, [
    approval_waiting,
    canApprove,
    canEdit,
    canManageContent,
    failed_posts,
    features?.assistant,
    inbox_unanswered,
    isReadOnly,
    isReviewer,
    postsUrl,
  ]);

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
        <SidebarAccountsPanel
          accounts={sidebar_accounts}
          canManageAccounts={canManageAccounts}
          header={<SpaceSwitcher />}
          navigation={
            <>
              <NavCreatePost />
              <nav aria-label="Workspace menu" className="flex flex-col gap-0.5">
                <NavMain groups={groups} layout="panel" />
                <SidebarMenu className="px-2">
                  <NavSettings layout="panel" />
                </SidebarMenu>
              </nav>
            </>
          }
          postsUrl={postsUrl}
        />
        <SidebarFooter className="shrink-0 p-2 pt-2">
          <SidebarTrialCard />
          <nav aria-label="Contextual support">
            <SidebarMenu className="gap-0.5">
              <NavSupport layout="panel" />
              <NavFeedback layout="panel" />
            </SidebarMenu>
          </nav>
          <NavUser />
        </SidebarFooter>
      </div>
    </Sidebar>
  );
}
