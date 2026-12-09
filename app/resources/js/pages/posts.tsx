import { Deferred } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { addMonths, format, subMonths } from "date-fns";
import { CalendarDays, ChevronLeft, ChevronRight, LayoutList, Plus, TableIcon } from "lucide-react";
import { useMemo, useState } from "react";
import { EDGE_TO_EDGE } from "@/components/data-table";
import { MultiSelectFilter, type MultiSelectOption } from "@/components/multi-select-filter";
import { PAGE_SHELL_FLUSH_SCROLLER, PAGE_SHELL_SCROLLER, PageShell } from "@/components/page-shell";
import {
  PostComposer,
  PostsCalendar,
  PostsEmpty,
  PostsFeed,
  PostsSkeleton,
  PostsSortFilter,
  PostsStatusTabs,
  PostsTable,
  useChangeView,
  useDeletePost,
  usePostFilters,
  usePostsView,
  useRetryPost,
} from "@/features/posts";
import type { SortOption, StatusTab, ViewMode } from "@/features/posts";
import { AppLayout } from "@/layouts/app-layout";
import { useCreatePostDialog } from "@/shared/hooks/use-create-post-dialog";
import { usePermissions } from "@/shared/hooks/use-permissions";
import { cn } from "@/shared/lib/utils";
import type { Account, Paginated, Post, Slot, Space } from "@/shared/types";

/** Completes the headline after the active tab's count. */
const HEADLINE: Record<StatusTab, string> = {
  errors: "failed to publish",
  queue: "in the queue",
  drafts: "in drafts",
  sent: "published",
};

const BODY_LAYOUT: Record<ViewMode, string> = {
  table: EDGE_TO_EDGE,
  calendar: "px-6",
  feed: "px-6",
};

const COLUMN_LAYOUT: Record<ViewMode, string> = {
  table: "",
  calendar: "pt-2",
  feed: "mx-auto max-w-2xl pt-2",
};

interface Props {
  space: Space;
  accounts: { data: Account[] };
  filters: { tab: StatusTab; statuses: string[]; account_ids: string[]; sort: SortOption };
  counts: Record<StatusTab, number>;
  posts?: Paginated<Post>;
}

function Posts({ space, accounts, filters, counts, posts }: Props) {
  const [dialogOpen, setDialogOpen] = useCreatePostDialog();
  const [editPost, setEditPost] = useState<Post | null>(null);
  const [viewPostId, setViewPostId] = useState<number | null>(null);
  const [pendingSlot, setPendingSlot] = useState<{ slot: Slot; date: Date } | null>(null);
  const [refreshKey, setRefreshKey] = useState(0);
  const [view, setView] = usePostsView();

  const [calendarMonth, setCalendarMonth] = useState(() => {
    return new Date();
  });

  const { deletePost } = useDeletePost(space.id);
  const { retryPost, pendingRetries } = useRetryPost(space.id);
  const { applyFilters } = usePostFilters(filters);
  const changeView = useChangeView(view, setView);
  const { canCreate, canEdit, canPublish, canDelete } = usePermissions();

  // Resolve the viewed post from the flat list each render so the dialog (and its
  // approval thread) stays in sync as posts reload after a comment or decision.
  const viewPost = useMemo<Post | null>(() => {
    if (viewPostId === null || !posts) {
      return null;
    }

    return (
      posts.data.find((p) => {
        return p.id === viewPostId;
      }) ?? null
    );
  }, [viewPostId, posts]);

  // Still loading counts as not empty: the skeleton holds the view's own shape.
  const isEmpty = view !== "calendar" && posts?.data.length === 0;

  const accountOptions = useMemo<MultiSelectOption[]>(() => {
    return accounts.data.map((a) => {
      return {
        value: String(a.id),
        label: a.display_name,
        account: { avatar: a.avatar, name: a.display_name, social: a.social },
      };
    });
  }, [accounts.data]);

  const closeCreate = (open: boolean) => {
    if (!open) {
      setDialogOpen(false);
      setPendingSlot(null);
    }
  };

  const closeSingle = (open: boolean) => {
    if (!open) {
      setEditPost(null);
      setViewPostId(null);
    }
  };

  const handleSlotClick = (slot: Slot, date: Date) => {
    setPendingSlot({ slot, date });
    setDialogOpen(true);
  };

  const handlePlusClick = (date: Date) => {
    setPendingSlot({ slot: { id: 0, day_of_week: 0, time: "08:00:00" }, date });
    setDialogOpen(true);
  };

  const deleteFromComposer = (post: Post) => {
    void deletePost(post, {
      onSuccess: () => {
        setEditPost(null);
        setViewPostId(null);
        setRefreshKey((key) => {
          return key + 1;
        });
      },
    });
  };

  return (
    <PageShell variant="card">
      <header className="flex shrink-0 flex-col gap-4 px-6 pt-5 pb-4">
        <div className="flex min-w-0 flex-col gap-1">
          {/* Below md the layout's bar already names the page. */}
          <h1 className="hidden text-xs font-medium tracking-[0.12em] text-muted-foreground uppercase md:block">
            Posts
          </h1>
          <p className="text-2xl font-semibold tracking-tight">
            {view === "calendar" ? (
              format(calendarMonth, "MMMM yyyy")
            ) : (
              <>
                <span className="tabular-nums">{counts[filters.tab] ?? 0}</span>{" "}
                <span className="text-muted-foreground">{HEADLINE[filters.tab]}</span>
              </>
            )}
          </p>
        </div>
        {/* Wrapping, not scrolling: below `sm` the left controls and the
            filter-and-view cluster together are wider than a phone, and a row
            that cannot wrap pushes the view switcher past the card's edge. */}
        <div className="flex flex-wrap items-center gap-3">
          {view === "calendar" ? (
            <div className="flex items-center gap-2">
              {/* The month itself is the headline above, so the stepper
                  carries only the arrows. */}
              <div className="flex items-center gap-0.5 rounded-lg border bg-muted/30 p-0.5">
                <Button
                  variant="ghost"
                  size="icon-sm"
                  aria-label="Previous month"
                  className="size-7 rounded-md p-0"
                  onClick={() => {
                    return setCalendarMonth((month) => {
                      return subMonths(month, 1);
                    });
                  }}
                >
                  <ChevronLeft className="size-3.5" />
                </Button>
                <Button
                  variant="ghost"
                  size="icon-sm"
                  aria-label="Next month"
                  className="size-7 rounded-md p-0"
                  onClick={() => {
                    return setCalendarMonth((month) => {
                      return addMonths(month, 1);
                    });
                  }}
                >
                  <ChevronRight className="size-3.5" />
                </Button>
              </div>
              <Button
                variant="outline"
                size="sm"
                className="text-xs"
                onClick={() => {
                  return setCalendarMonth(new Date());
                }}
              >
                Today
              </Button>
            </div>
          ) : (
            <PostsStatusTabs
              value={filters.tab}
              counts={counts}
              onChange={(tab) => {
                return applyFilters({ tab });
              }}
            />
          )}
          {/* `sm:ml-auto` keeps this cluster against the right edge even when
              Calendar's stepper is narrower than the tabs. Below that the row
              has wrapped and the cluster stays on the left rail. */}
          <div className="flex shrink-0 items-center gap-2 sm:ml-auto">
            {/* The calendar lays posts out by date, so there is no order left for
                a sort to change — only the list views get the control. */}
            {view !== "calendar" && (
              <PostsSortFilter
                value={filters.sort}
                tab={filters.tab}
                onChange={(sort) => {
                  return applyFilters({ sort });
                }}
              />
            )}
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
            <div
              role="tablist"
              aria-label="Post view"
              data-tour="posts-view"
              className="flex items-center gap-0.5 rounded-lg border bg-muted/30 p-0.5"
            >
              <Button
                type="button"
                role="tab"
                variant="ghost"
                size="icon-sm"
                aria-label="Calendar view"
                title="Calendar"
                aria-selected={view === "calendar"}
                onClick={() => {
                  return changeView("calendar");
                }}
                className={cn("size-7 rounded-md p-0", view === "calendar" && "text-primary")}
              >
                <CalendarDays className="size-3.5" />
              </Button>
              <Button
                type="button"
                role="tab"
                variant="ghost"
                size="icon-sm"
                aria-label="Feed view"
                title="Feed"
                aria-selected={view === "feed"}
                onClick={() => {
                  return changeView("feed");
                }}
                className={cn("size-7 rounded-md p-0", view === "feed" && "text-primary")}
              >
                <LayoutList className="size-3.5" />
              </Button>
              <Button
                type="button"
                role="tab"
                variant="ghost"
                size="icon-sm"
                aria-label="Table view"
                title="Table"
                aria-selected={view === "table"}
                onClick={() => {
                  return changeView("table");
                }}
                className={cn("size-7 rounded-md p-0", view === "table" && "text-primary")}
              >
                <TableIcon className="size-3.5" />
              </Button>
            </div>
            {canCreate && (
              <Button
                size="sm"
                onClick={() => {
                  return setDialogOpen(true);
                }}
              >
                <Plus className="size-3.5" />
                New post
              </Button>
            )}
          </div>
        </div>
      </header>

      {/**
       * The one scroll region on the page. Every view lives in here, which is
       * what lets each of them pin its own furniture — the calendar's weekday
       * strip, the feed's day pills, the table's column headers — against a
       * top edge that is the same for all three.
       *
       * The table runs edge to edge like Approvals and Inbox; the calendar
       * takes the full width inside the header's gutter; the feed keeps a
       * reading column.
       */}
      <div
        className={cn(
          // The feed centres a reading column; the table and calendar run
          // flush-left under the header. See PAGE_SHELL_FLUSH_SCROLLER.
          view === "feed" && !isEmpty ? PAGE_SHELL_SCROLLER : PAGE_SHELL_FLUSH_SCROLLER,
          "flex flex-col",
          !isEmpty && BODY_LAYOUT[view],
        )}
      >
        <div
          className={cn(
            "flex w-full min-w-0 flex-1 flex-col gap-6 pb-6",
            // An empty list fills the body instead of the view's column.
            isEmpty ? "px-6 pt-2" : COLUMN_LAYOUT[view],
          )}
        >
          {view === "calendar" ? (
            <PostsCalendar
              space={space}
              currentMonth={calendarMonth}
              // Calendar is the complete timeline. A status tab selected in a
              // list view must not silently carry over and hide the other posts.
              filters={{ statuses: [], account_ids: filters.account_ids }}
              refreshKey={refreshKey}
              canCreate={canCreate}
              canEdit={canEdit}
              onEdit={setEditPost}
              onSlotClick={handleSlotClick}
              onPlusClick={handlePlusClick}
            />
          ) : (
            <Deferred
              data="posts"
              fallback={
                // The table view's column has no gutter of its own.
                <div className={cn(view === "table" && "px-6")}>
                  <PostsSkeleton />
                </div>
              }
            >
              {isEmpty ? (
                <PostsEmpty
                  tab={filters.tab}
                  className="flex-1"
                  onCreate={
                    canCreate
                      ? () => {
                          return setDialogOpen(true);
                        }
                      : undefined
                  }
                />
              ) : view === "feed" ? (
                <PostsFeed
                  posts={posts as Paginated<Post>}
                  canEdit={canEdit}
                  canDelete={canDelete}
                  canPublish={canPublish}
                  onEdit={(post) => {
                    return setEditPost(post);
                  }}
                  onView={(post) => {
                    return setViewPostId(post.id);
                  }}
                  onDelete={deletePost}
                  onRetry={retryPost}
                  pendingRetries={pendingRetries}
                />
              ) : (
                <PostsTable
                  posts={posts as Paginated<Post>}
                  canEdit={canEdit}
                  canDelete={canDelete}
                  canPublish={canPublish}
                  onEdit={(post) => {
                    return setEditPost(post);
                  }}
                  onView={(post) => {
                    return setViewPostId(post.id);
                  }}
                  onDelete={deletePost}
                  onRetry={retryPost}
                  pendingRetries={pendingRetries}
                />
              )}
            </Deferred>
          )}
        </div>
      </div>
      <PostComposer
        intent="create"
        open={dialogOpen}
        onOpenChange={closeCreate}
        space={space}
        accounts={accounts.data}
        initialSlot={pendingSlot}
        canPublish={canPublish}
        onSuccess={() => {
          return setRefreshKey((k) => {
            return k + 1;
          });
        }}
      />

      <PostComposer
        intent="edit"
        open={editPost !== null || viewPostId !== null}
        onOpenChange={closeSingle}
        space={space}
        post={editPost ?? viewPost}
        canPublish={canPublish}
        canDelete={canDelete}
        onDelete={deleteFromComposer}
        readOnly={editPost === null}
        onSuccess={() => {
          return setRefreshKey((k) => {
            return k + 1;
          });
        }}
      />
    </PageShell>
  );
}

Posts.layout = (page: React.ReactNode) => {
  return <AppLayout title="Posts">{page}</AppLayout>;
};

export default Posts;
