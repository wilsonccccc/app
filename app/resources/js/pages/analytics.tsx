import { Deferred, Link, usePage } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import {
  Empty,
  EmptyContent,
  EmptyDescription,
  EmptyHeader,
  EmptyMedia,
  EmptyTitle,
} from "@zilfu/ui/empty";
import { DownloadIcon, LineChartIcon } from "lucide-react";
import { PAGE_SHELL_FLUSH_SCROLLER, PageShell } from "@/components/page-shell";
import {
  AccountPicker,
  AudienceStats,
  CollectionBanner,
  DateRangePicker,
  exportUrl,
  KpiRow,
  PostsTable,
  PostsTableSkeleton,
  ReportSkeleton,
  ShareReportSheet,
} from "@/features/analytics";
import type { AccountPosts, AccountReport, SharedReport } from "@/features/analytics";
import { AppLayout } from "@/layouts/app-layout";
import { formatShortDateTime } from "@/shared/lib/dates";
import { SETTINGS_PANEL_PROPS, settingsPanelSectionUrl } from "@/shared/lib/settings-panel-url";
import type { Account } from "@/shared/types";

interface Props {
  accounts?: { data: Account[] };
  account_id: number | null;
  from: string;
  to: string;
  timezone: string;
  report?: AccountReport | null;
  posts?: AccountPosts | null;
  space_name: string;
  can_share: boolean;
  shared_reports?: SharedReport[];
}

/**
 * How fresh the numbers are, as the page's subtitle.
 *
 * It replaces a standing sentence about what the page is — a description of the
 * screen the reader is already looking at — with the one fact about it that
 * changes. The timezone it used to sit beside is gone rather than moved: every
 * date on the page is already rendered in it, and naming it a third time under
 * a header that shows the range said nothing the dates were not saying.
 *
 * Undefined until the deferred report lands, and on the empty state, where
 * there is no account to have synced.
 */
function syncedNote(report: AccountReport | null | undefined): string | undefined {
  if (!report) {
    return undefined;
  }

  const { collection } = report;

  return collection.last_collected_at
    ? `Synced ${formatShortDateTime(collection.last_collected_at)} - Sync is every ${collection.cadence_hours}h`
    : "Not synced yet";
}

/**
 * A titled band of the report.
 *
 * The page used to be an undifferentiated stack of cards, so the audience
 * figures sat inside the audience chart and the post totals floated above the
 * performance chart with nothing saying the two belonged together. Naming the
 * bands is what lets each one hold its own stats next to its own chart.
 */
function Section({
  title,
  description,
  children,
}: {
  title: string;
  description?: string;
  children: React.ReactNode;
}) {
  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-col gap-1">
        <h2 className="text-base font-medium">{title}</h2>
        {description && <p className="text-sm text-muted-foreground">{description}</p>}
      </div>
      {children}
    </section>
  );
}

function Report({ report }: { report: AccountReport }) {
  const cohortNote = report.series?.note ?? report.basis?.note;

  return (
    <div className="flex flex-col gap-10">
      <CollectionBanner collection={report.collection} />

      <Section
        title="Performance"
        description={cohortNote ?? "How the posts published in this range have performed."}
      >
        <KpiRow report={report} />
      </Section>

      <Section
        title="Audience"
        description="Daily snapshots of this account’s standing figures over the selected range."
      >
        <AudienceStats report={report} />
      </Section>
    </div>
  );
}

function NoAccounts() {
  const { url } = usePage();

  return (
    <Empty className="flex-1 border bg-muted/50">
      <EmptyHeader>
        <EmptyMedia variant="icon">
          <LineChartIcon />
        </EmptyMedia>
        <EmptyTitle>No accounts to report on</EmptyTitle>
        <EmptyDescription>
          Connect a social account and its analytics start collecting within a few hours of the
          first published post.
        </EmptyDescription>
      </EmptyHeader>
      <EmptyContent>
        <Button asChild>
          <Link
            href={settingsPanelSectionUrl(url, "accounts")}
            only={SETTINGS_PANEL_PROPS}
            preserveScroll
            preserveState
          >
            Connect an account
          </Link>
        </Button>
      </EmptyContent>
    </Empty>
  );
}

function Analytics({
  accounts,
  account_id,
  from,
  to,
  timezone,
  report,
  posts,
  space_name,
  can_share,
  shared_reports,
}: Props) {
  const options = accounts?.data ?? [];
  const hasAccount = account_id !== null;

  const accountName = options.find((account) => {
    return account.id === account_id;
  })?.display_name;

  return (
    <PageShell variant="card">
      <header className="flex shrink-0 flex-col gap-4 px-6 pt-5 pb-4">
        <div className="flex min-w-0 flex-col gap-1">
          {/* Below md the layout's bar already names the page. */}
          <h1 className="hidden text-xs font-medium tracking-[0.12em] text-muted-foreground uppercase md:block">
            Analytics
          </h1>
          {/* The report's subject, with how fresh its numbers are beside it. */}
          <div className="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-1">
            <p className="truncate text-2xl font-semibold tracking-tight">
              {hasAccount ? (accountName ?? "\u00A0") : "Nothing to report yet"}
            </p>
            {/**
             * A non-breaking space holds the line while the report is still
             * deferred, so nothing jumps when it arrives. There is nothing
             * truthful to print in the meantime: "Not synced yet" is a real
             * state this account may not be in.
             */}
            {hasAccount && (
              <span className="text-sm text-muted-foreground">
                {syncedNote(report) ?? "\u00A0"}
              </span>
            )}
          </div>
        </div>
        {hasAccount && (
          <div className="flex flex-wrap items-center gap-3">
            {/* What scopes the report reads left to right; the two ways of
                taking it elsewhere sit apart on the right wherever the width
                allows, and drop under the pickers when it does not. */}
            <div className="flex flex-wrap items-center gap-2">
              <AccountPicker accounts={options} accountId={account_id} from={from} to={to} />
              <DateRangePicker from={from} to={to} accountId={account_id} timezone={timezone} />
            </div>
            <div className="flex shrink-0 items-center gap-2 sm:ml-auto">
              {can_share && (
                <ShareReportSheet
                  reports={shared_reports ?? []}
                  accounts={options}
                  accountId={account_id}
                  from={from}
                  to={to}
                  spaceName={space_name}
                />
              )}
              <Button variant="outline" size="sm" asChild>
                <a href={exportUrl(from, to, account_id)}>
                  <DownloadIcon className="size-3.5" />
                  Export CSV
                </a>
              </Button>
            </div>
          </div>
        )}
      </header>

      {/**
       * The one scroll region on the page: the card owns the height the app
       * shell left it, so the report scrolls inside it rather than moving the
       * page. Full width like Posts, Approvals and Inbox, with `px-6` lining
       * it up with the header; the spacing top and bottom lives in here so it
       * scrolls away instead of leaving a dead band under the header.
       */}
      <div className={`${PAGE_SHELL_FLUSH_SCROLLER} flex flex-col px-6`}>
        <div className="flex w-full min-w-0 flex-1 flex-col gap-8 pt-2 pb-6">
          {!hasAccount ? (
            <NoAccounts />
          ) : (
            <>
              <Deferred data="report" fallback={<ReportSkeleton />}>
                {report ? <Report report={report} /> : <ReportSkeleton />}
              </Deferred>

              {/**
               * The posts stay their own deferred prop, and now their own section:
               * sorting and paging reload this prop alone, so the report above it
               * never flickers when a reader is only rearranging the table.
               */}
              <Section
                title="Posts"
                description="Every post published in the selected range. Sort by any metric this account reports to find the ones that earned it."
              >
                <Deferred data="posts" fallback={<PostsTableSkeleton />}>
                  {posts ? <PostsTable posts={posts} /> : <PostsTableSkeleton />}
                </Deferred>
              </Section>
            </>
          )}
        </div>
      </div>
    </PageShell>
  );
}

Analytics.layout = (page: React.ReactNode) => {
  return <AppLayout title="Analytics">{page}</AppLayout>;
};

export default Analytics;
