import { Deferred, router } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { Checkbox } from "@zilfu/ui/checkbox";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@zilfu/ui/sheet";
import { Table, TableBody, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import { EyeOffIcon, InboxIcon, RefreshCwIcon } from "lucide-react";
import { useEffect, useMemo, useRef, useState } from "react";
import { toast } from "sonner";
import {
  DATA_TABLE_CLASS,
  EDGE_TO_EDGE,
  DATA_TABLE_HEADER_CLASS,
  TablePagination,
} from "@/components/data-table";
import { MultiSelectFilter, type MultiSelectOption } from "@/components/multi-select-filter";
import { PAGE_SHELL_FLUSH_SCROLLER, PageShell } from "@/components/page-shell";
import {
  CommentRow,
  Conversation,
  COUNT_PROPS,
  EmptyList,
  InboxSkeleton,
  InboxStatusTabs,
  NoAccounts,
  UNDO_DURATION_MS,
  useBulkArchive,
  useConversationNavigation,
} from "@/features/inbox";
import type { InboxComment, InboxFilters } from "@/features/inbox";
import { AppLayout } from "@/layouts/app-layout";
import { usePermissions } from "@/shared/hooks/use-permissions";
import { cn } from "@/shared/lib/utils";
import type { Account, Paginated } from "@/shared/types";

interface Props {
  space: { id: number; name: string; timezone: string };
  accounts: { data: Account[] };
  supported: string[];
  has_capable_account: boolean;
  filters: InboxFilters;
  counts: Record<string, number>;
  selected?: InboxComment | null;
  comments?: Paginated<InboxComment>;
}

function Inbox({
  space,
  accounts,
  supported,
  has_capable_account: hasCapableAccount,
  filters,
  counts,
  selected: selectedProp,
  comments,
}: Props) {
  const { canEdit } = usePermissions();
  const [checked, setChecked] = useState<Set<number>>(new Set());
  const [reloading, setReloading] = useState(false);
  const drafts = useRef<Map<number, string>>(new Map());

  const rows = comments?.data ?? [];
  const total = comments?.meta.total ?? rows.length;
  const currentPage = comments?.meta.current_page ?? 1;
  const lastPage = comments?.meta.last_page ?? 1;

  const selected = selectedProp ?? null;

  const allChecked =
    rows.length > 0 &&
    rows.every((r) => {
      return checked.has(r.id);
    });

  const isArchivedTab = filters.tab === "archived";

  // One account shouldn't pay for two: the handler only earns a line when the
  // space has more than one account to tell apart.
  const showAccount = accounts.data.length > 1;

  // Only "All open" mixes statuses. In the other tabs every row carries the
  // tab's own status, so a badge on each would repeat the tab back at you.
  const showStatus = filters.tab === "open";

  // Ignored has no count by design (see InboxStatusTabs), so it gets no number.
  const unanswered = counts.unanswered ?? 0;
  const openCount = counts.open ?? 0;

  const headline = {
    unanswered: (
      <>
        <span className="tabular-nums">{unanswered}</span>{" "}
        <span className="text-muted-foreground">
          {unanswered === 1 ? "needs a reply" : "need a reply"}
        </span>
      </>
    ),
    open: (
      <>
        <span className="tabular-nums">{openCount}</span>{" "}
        <span className="text-muted-foreground">
          open {openCount === 1 ? "conversation" : "conversations"}
        </span>
      </>
    ),
    archived: <span className="text-muted-foreground">Ignored conversations</span>,
  }[filters.tab];

  const { openConversation, closeConversation, applyFilters, goToPage } = useConversationNavigation(
    filters,
    currentPage,
  );

  // Archiving the last row on the last page can
  // strand you on a page that no longer exists — an empty page over a full
  // list. Snap back to the last real page rather than show a false empty state.
  useEffect(() => {
    if (comments && currentPage > lastPage) {
      goToPage(lastPage);
    }
  }, [comments, currentPage, lastPage, goToPage]);
  const { bulkArchive, bulkReopen } = useBulkArchive(space.id);

  const accountOptions = useMemo<MultiSelectOption[]>(() => {
    return accounts.data.map((a) => {
      return {
        value: String(a.id),
        label: a.display_name,
        account: { avatar: a.avatar, name: a.display_name, social: a.social },
      };
    });
  }, [accounts.data]);

  const onChangeTab = (tab: InboxFilters["tab"]) => {
    setChecked(new Set());
    applyFilters({ tab });
  };

  const toggleCheck = (id: number) => {
    setChecked((prev) => {
      const next = new Set(prev);

      if (next.has(id)) {
        next.delete(id);
      } else {
        next.add(id);
      }

      return next;
    });
  };

  const toggleAll = () => {
    setChecked(
      allChecked
        ? new Set()
        : new Set(
            rows.map((r) => {
              return r.id;
            }),
          ),
    );
  };

  const onBulkUpdate = () => {
    const closesSelected = selected !== null && checked.has(selected.id);
    const apply = isArchivedTab ? bulkReopen : bulkArchive;

    apply([...checked], {
      onSuccess: () => {
        setChecked(new Set());
        if (closesSelected) {
          closeConversation();
        }
      },
    });
  };

  const refresh = () => {
    return router.reload({
      // Refresh the list, counts and open conversation together.
      only: ["comments", "selected", ...COUNT_PROPS],
      reset: ["comments"],
      onStart: () => {
        return setReloading(true);
      },
      onFinish: () => {
        return setReloading(false);
      },
    });
  };

  const list = (
    <div className="flex min-w-0 flex-1 flex-col">
      {allChecked && total > rows.length && (
        <div className="mx-6 mb-2 rounded-md bg-muted/40 px-3 py-1.5 text-xs text-muted-foreground">
          All {rows.length} on this page selected · {total - rows.length} more on other pages
        </div>
      )}

      <Deferred data="comments" fallback={<InboxSkeleton />}>
        {rows.length === 0 ? (
          <EmptyList tab={filters.tab} />
        ) : (
          <>
            <Table aria-label="Conversations" className={cn("min-w-[48rem]", DATA_TABLE_CLASS)}>
              <TableHeader className={DATA_TABLE_HEADER_CLASS}>
                <TableRow>
                  <TableHead className="w-11">
                    <Checkbox
                      checked={checked.size === 0 ? false : allChecked ? true : "indeterminate"}
                      onCheckedChange={toggleAll}
                      aria-label="Select all loaded conversations"
                    />
                  </TableHead>
                  <TableHead className="w-64">From</TableHead>
                  <TableHead>Comment</TableHead>
                  {showStatus && <TableHead className="w-32">Status</TableHead>}
                  <TableHead className="w-28 text-right">Activity</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {rows.map((comment) => {
                  return (
                    <CommentRow
                      key={comment.id}
                      comment={comment}
                      active={comment.id === selected?.id}
                      checked={checked.has(comment.id)}
                      showAccount={showAccount}
                      showStatus={showStatus}
                      onOpen={() => {
                        return openConversation(comment.id);
                      }}
                      onToggle={() => {
                        return toggleCheck(comment.id);
                      }}
                    />
                  );
                })}
              </TableBody>
            </Table>

            <TablePagination
              page={currentPage}
              lastPage={lastPage}
              onPage={(p) => {
                setChecked(new Set());
                goToPage(p);
              }}
            />
          </>
        )}
      </Deferred>
    </div>
  );

  const onArchived = (id: number) => {
    return toast("Conversation ignored.", {
      duration: UNDO_DURATION_MS,
      action: {
        label: "Undo",
        onClick: () => {
          return bulkReopen([id]);
        },
      },
    });
  };

  const thread = (
    <Sheet
      open={selected !== null}
      onOpenChange={(open) => {
        return !open && closeConversation();
      }}
    >
      <SheetContent
        side="right"
        showCloseButton={false}
        // The variant-prefixed base (`data-[side=right]:w-3/4` + `sm:max-w-sm`)
        // outranks any plain w-*/max-w-* on specificity, so the override has to
        // carry the same variant to win.
        //
        // xl (576px) ≈ a 60-character measure once chrome is off — inside the
        // ideal reading range — and leaves the list behind readable. Wider only
        // stretched the lines and hid the queue.
        className="gap-0 p-0 data-[side=right]:w-full data-[side=right]:sm:max-w-xl"
      >
        {selected && (
          <>
            <SheetHeader className="sr-only">
              <SheetTitle>
                {selected.post?.preview
                  ? `Comments on your post: ${selected.post.preview}`
                  : "Conversation"}
              </SheetTitle>
              <SheetDescription>
                The public comment thread, and a box to reply publicly.
              </SheetDescription>
            </SheetHeader>
            <Conversation
              key={selected.id}
              comment={selected}
              spaceId={space.id}
              canEdit={canEdit}
              showStatus={showStatus}
              draft={drafts.current.get(selected.id) ?? ""}
              // Drafts outlive the sheet: Esc is a reflex, and losing a
              // half-typed public reply to one is not recoverable.
              onDraftChange={(content) => {
                return drafts.current.set(selected.id, content);
              }}
              onClose={closeConversation}
              onArchived={onArchived}
            />
          </>
        )}
      </SheetContent>
    </Sheet>
  );

  return (
    <PageShell variant="card">
      <header className="flex shrink-0 flex-col gap-4 px-6 pt-5 pb-4">
        <div className="flex min-w-0 flex-col gap-1">
          {/* Below md the layout's bar already names the page. */}
          <h1 className="hidden text-xs font-medium tracking-[0.12em] text-muted-foreground uppercase md:block">
            Inbox
          </h1>
          <p className="text-2xl font-semibold tracking-tight">{headline}</p>
        </div>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <InboxStatusTabs value={filters.tab} counts={counts} onChange={onChangeTab} />
          <div className="flex shrink-0 items-center gap-2">
            {checked.size > 0 ? (
              <>
                <span className="px-2 text-xs font-medium tabular-nums">
                  {checked.size} selected
                </span>
                <Button variant="outline" size="sm" className="h-8 text-xs" onClick={onBulkUpdate}>
                  {isArchivedTab ? (
                    <>
                      <InboxIcon className="size-3.5" /> Reopen
                    </>
                  ) : (
                    <>
                      <EyeOffIcon className="size-3.5" /> Ignore
                    </>
                  )}
                </Button>
                <Button
                  variant="outline"
                  size="sm"
                  className="h-8 text-xs"
                  onClick={() => {
                    return setChecked(new Set());
                  }}
                >
                  Clear
                </Button>
              </>
            ) : (
              <>
                <MultiSelectFilter
                  options={accountOptions}
                  selected={filters.account_ids}
                  onChange={(account_ids) => {
                    return applyFilters({ account_ids });
                  }}
                  allLabel="All accounts"
                  noun="accounts"
                  className="mr-0"
                />
                <Button
                  variant="ghost"
                  size="icon"
                  className="size-8"
                  aria-label="Refresh conversations"
                  onClick={refresh}
                >
                  <RefreshCwIcon className={cn("size-3.5", reloading && "animate-spin")} />
                </Button>
              </>
            )}
          </div>
        </div>
      </header>

      <p aria-live="polite" className="sr-only">
        {counts.unanswered ?? 0} conversations need a reply
      </p>

      <div className={cn(PAGE_SHELL_FLUSH_SCROLLER, EDGE_TO_EDGE, "flex flex-col pb-6")}>
        {hasCapableAccount ? list : <NoAccounts supported={supported} />}
      </div>
      {thread}
    </PageShell>
  );
}

Inbox.layout = (page: React.ReactNode) => {
  return <AppLayout title="Inbox">{page}</AppLayout>;
};

export default Inbox;
