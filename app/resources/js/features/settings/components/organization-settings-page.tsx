import { Link, usePage } from "@inertiajs/react";
import { Building2Icon, type LucideIcon, UsersIcon } from "lucide-react";
import type { ReactNode } from "react";
import { PageShell, PageShellBody } from "@/components/page-shell";
import { cn } from "@/shared/lib/utils";

export type OrganizationSettingsTab = "details" | "team";

const TABS: {
  key: OrganizationSettingsTab;
  label: string;
  href: string;
  icon: LucideIcon;
}[] = [
  { key: "details", label: "Details", href: "/settings/organization", icon: Building2Icon },
  { key: "team", label: "Team", href: "/settings/organization/team", icon: UsersIcon },
];

/**
 * The frame both organization tabs render inside: the shared page header, one
 * strip of tabs, then the tab's own content.
 *
 * The team used to be a page of its own, which put a team under the account's
 * preferences and a brand under the organization's — two headings for two
 * things scoped identically. The tabs are links rather than local state so each
 * one keeps its own URL: the sidebar deep-links straight to the team, and the
 * server sends only the tab being viewed.
 */
export function OrganizationSettingsPage({
  active,
  description,
  actions,
  canManageOrganization,
  canViewMembers,
  children,
}: {
  active: OrganizationSettingsTab;
  description: string;
  actions?: ReactNode;
  canManageOrganization: boolean;
  canViewMembers: boolean;
  children: ReactNode;
}) {
  const { organization } = usePage().props;

  const visible = TABS.filter((tab) => {
    return tab.key === "details" ? canManageOrganization : canViewMembers;
  });

  return (
    <PageShell
      title="Organization"
      description={description}
      actions={actions}
      tabs={
        // The same strip the posts page uses — icon, label, count, underline —
        // so a tab reads the same wherever it appears.
        <nav className="-mb-px flex items-center gap-4 overflow-x-auto pb-px sm:gap-6">
          {visible.map((tab) => {
            const isActive = tab.key === active;
            const count = tab.key === "team" ? organization?.people.length : undefined;

            return (
              <Link
                key={tab.key}
                href={tab.href}
                aria-current={isActive ? "page" : undefined}
                className={cn(
                  "group relative flex shrink-0 items-center gap-2 pt-1 pb-3 text-sm transition-colors",
                  isActive ? "text-primary" : "text-foreground",
                )}
              >
                <tab.icon
                  className={cn(
                    "size-3.5",
                    !isActive && "text-muted-foreground group-hover:text-foreground",
                  )}
                />
                {tab.label}
                {count !== undefined && (
                  <span
                    className={cn(
                      "rounded-full px-1.5 text-xs font-medium tabular-nums transition-colors",
                      isActive ? "bg-primary/10 text-primary" : "bg-muted text-muted-foreground",
                    )}
                  >
                    {count}
                  </span>
                )}
                {isActive && (
                  <span className="absolute inset-x-0 -bottom-px mx-auto h-0.5 w-8 rounded-full bg-primary" />
                )}
              </Link>
            );
          })}
        </nav>
      }
    >
      <PageShellBody>{children}</PageShellBody>
    </PageShell>
  );
}

/**
 * One panel, used by both tabs so a box of settings and a box of people read as
 * the same kind of thing.
 */
export function SettingsPanel({
  title,
  description,
  actions,
  children,
}: {
  title: string;
  description?: string;
  actions?: ReactNode;
  children: ReactNode;
}) {
  return (
    <section className="flex flex-col gap-4 rounded-xl border bg-card p-5">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex min-w-0 flex-col gap-1">
          <h2 className="text-base font-medium">{title}</h2>
          {description && <p className="text-sm text-muted-foreground">{description}</p>}
        </div>
        {actions}
      </div>
      {children}
    </section>
  );
}
