import { Link, router, usePage } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { DateRangePicker } from "@zilfu/ui/date-range-picker";
import { MultiSelectFilter } from "@/components/multi-select-filter";
import { PAGE_SHELL_FLUSH_SCROLLER, PageShell } from "@/components/page-shell";
import { PublishedPostsChart, SocialPostKpis } from "@/features/backoffice";
import type { PostActivityProps } from "@/features/backoffice";
import { BackofficeLayout } from "@/layouts/backoffice-layout";

const URL = "/backoffice/posts";

function Posts({
  posts_by_social,
  published_per_day,
  published_posts,
  filters,
  status_options,
}: PostActivityProps) {
  const filtered = usePage().url.includes("?");
  const total = published_posts.meta.total;
  const everyStatus = filters.statuses.length === status_options.length;

  /** Every status is the server default, so "all" leaves the param off. */
  function visit(changes: Partial<Pick<typeof filters, "from" | "to" | "statuses">>) {
    const next = { ...filters, ...changes };
    const all = next.statuses.length === 0 || next.statuses.length === status_options.length;

    router.get(
      URL,
      { from: next.from, to: next.to, ...(all ? {} : { statuses: next.statuses }) },
      { preserveScroll: true, preserveState: true },
    );
  }

  return (
    <PageShell variant="card">
      <header className="flex shrink-0 flex-col gap-4 px-6 pt-5 pb-4">
        <div className="flex min-w-0 flex-col gap-1">
          {/* Below md the layout's bar already names the page. */}
          <h1 className="hidden text-xs font-medium tracking-[0.12em] text-muted-foreground uppercase md:block">
            Posts
          </h1>
          <p className="text-2xl font-semibold tracking-tight">
            <span className="tabular-nums">{total.toLocaleString()}</span>{" "}
            <span className="text-muted-foreground">{total === 1 ? "post" : "posts"}</span>
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <DateRangePicker
            from={filters.from}
            to={filters.to}
            timezone="UTC"
            size="sm"
            includeFuturePresets
            onChange={(range) => {
              return visit(range);
            }}
          />
          <MultiSelectFilter
            options={status_options.map((status) => {
              return { value: String(status.value), label: status.label };
            })}
            selected={everyStatus ? [] : filters.statuses.map(String)}
            onChange={(next) => {
              return visit({ statuses: next.map(Number) });
            }}
            allLabel="All statuses"
            noun="statuses"
            className="mr-0"
          />
          {filtered && (
            <Button variant="ghost" size="sm" className="font-normal sm:ml-auto" asChild>
              <Link href={URL}>Reset</Link>
            </Button>
          )}
        </div>
      </header>

      <div className={`${PAGE_SHELL_FLUSH_SCROLLER} flex flex-col px-6`}>
        <div className="flex w-full min-w-0 flex-1 flex-col gap-4 pt-2 pb-6">
          <SocialPostKpis stats={posts_by_social} statuses={filters.statuses} />
          <PublishedPostsChart days={published_per_day} statuses={filters.statuses} />
          <p className="text-xs text-muted-foreground">
            Days are UTC. Published posts count on their publish date, the rest on their scheduled
            date, or creation date when unscheduled. Thread replies and imported posts are excluded.
          </p>
        </div>
      </div>
    </PageShell>
  );
}

Posts.layout = (page: React.ReactNode) => {
  return <BackofficeLayout title="Posts">{page}</BackofficeLayout>;
};

export default Posts;
