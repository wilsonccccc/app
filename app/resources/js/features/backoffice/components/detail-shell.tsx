import { Link } from "@inertiajs/react";
import { ChevronRightIcon } from "lucide-react";
import { Fragment, type ReactNode } from "react";
import { PAGE_SHELL_FLUSH_SCROLLER, PageShell } from "@/components/page-shell";
import { cn } from "@/shared/lib/utils";

/**
 * The frame of a backoffice record page — a user, an organization — in the
 * same header language as the listings: the kind of record as a breadcrumb back
 * to its listing, the record's identity as the headline, a tab rail under it.
 *
 * The body is two columns from `lg`: the open tab, and an `aside` of facts
 * that stays put across tabs, so the identity details never need a tab of
 * their own.
 */
export function DetailShell({
  crumbs,
  avatar,
  title,
  meta,
  actions,
  tabs,
  aside,
  children,
}: {
  /** The way back up, outermost first; the page's own title closes the trail. */
  crumbs: { href: string; label: string }[];
  avatar: ReactNode;
  title: string;
  /** Badges and a subtitle, on one wrapping line under the title. */
  meta: ReactNode;
  actions?: ReactNode;
  tabs: ReactNode;
  aside: ReactNode;
  children: ReactNode;
}) {
  return (
    <PageShell variant="card">
      <header className="flex shrink-0 flex-col gap-4 px-6 pt-5 pb-4">
        <nav
          aria-label="Breadcrumb"
          className="hidden items-center gap-1 text-xs font-medium tracking-[0.12em] text-muted-foreground uppercase md:flex"
        >
          {crumbs.map((crumb) => {
            return (
              <Fragment key={crumb.href}>
                <Link href={crumb.href} className="hover:text-foreground">
                  {crumb.label}
                </Link>
                <ChevronRightIcon className="size-3" />
              </Fragment>
            );
          })}
          <span className="truncate">{title}</span>
        </nav>
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div className="flex min-w-0 items-center gap-3">
            {avatar}
            <div className="flex min-w-0 flex-col gap-1">
              <h1 className="truncate text-2xl font-semibold tracking-tight">{title}</h1>
              <div className="flex flex-wrap items-center gap-1.5 text-sm text-muted-foreground">
                {meta}
              </div>
            </div>
          </div>
          {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </div>
        {tabs}
      </header>
      <div className={cn(PAGE_SHELL_FLUSH_SCROLLER, "px-6")}>
        <div className="grid gap-6 pt-2 pb-6 lg:grid-cols-[minmax(0,1fr)_17rem]">
          <div className="flex min-w-0 flex-col gap-8">{children}</div>
          <aside className="flex flex-col gap-6 lg:sticky lg:top-2 lg:self-start">{aside}</aside>
        </div>
      </div>
    </PageShell>
  );
}
