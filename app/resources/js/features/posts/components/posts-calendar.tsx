import {
  DndContext,
  DragOverlay,
  KeyboardSensor,
  PointerSensor,
  pointerWithin,
  rectIntersection,
  useDraggable,
  useDroppable,
  useSensor,
  useSensors,
  type DragEndEvent,
  type DragStartEvent,
  type CollisionDetection,
} from "@dnd-kit/core";
import { Button } from "@zilfu/ui/button";
import { Skeleton } from "@zilfu/ui/skeleton";
import {
  startOfMonth,
  endOfMonth,
  startOfWeek,
  endOfWeek,
  eachDayOfInterval,
  format,
  isBefore,
  startOfDay,
  getDay,
} from "date-fns";
import { Clock, Plus, TriangleAlertIcon } from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import { toast } from "sonner";
import { $fetch } from "@/shared/lib/api";
import { cn } from "@/shared/lib/utils";
import { platformNetworkName } from "@/shared/platforms/registry";
import { useSocials } from "@/shared/platforms/use-socials";
import type { Post, Slot, Space } from "@/shared/types";
import { EDITABLE_STATUSES, statusLabel } from "../domain/post-status";

function jsToDbDow(d: number): number {
  return d === 0 ? 7 : d;
}

function buildDateMap(posts: Post[]): Map<string, Post[]> {
  const map = new Map<string, Post[]>();

  for (const post of posts) {
    const iso = post.scheduled_at ?? post.published_at;

    if (!iso) {
      continue;
    }

    const key = format(new Date(iso), "yyyy-MM-dd");
    const existing = map.get(key) ?? [];

    existing.push(post);
    map.set(key, existing);
  }

  for (const dayPosts of map.values()) {
    dayPosts.sort((a, b) => {
      const aTime = new Date(a.scheduled_at ?? a.published_at!).getTime();
      const bTime = new Date(b.scheduled_at ?? b.published_at!).getTime();

      return aTime - bTime || a.id - b.id;
    });
  }

  return map;
}

function buildSlotsByDow(slots: Slot[]): Map<number, Slot[]> {
  const map = new Map<number, Slot[]>();

  for (const slot of slots) {
    const existing = map.get(slot.day_of_week) ?? [];

    existing.push(slot);
    map.set(slot.day_of_week, existing);
  }

  return map;
}

function isSlotOccupied(slot: Slot, dayKey: string, posts: Post[]): boolean {
  const slotTime = slot.time.slice(0, 5); // "HH:mm"

  for (const post of posts) {
    const iso = post.scheduled_at ?? post.published_at;

    if (!iso) {
      continue;
    }

    const postDate = new Date(iso);

    if (format(postDate, "yyyy-MM-dd") !== dayKey) {
      continue;
    }

    if (format(postDate, "HH:mm") === slotTime) {
      return true;
    }
  }

  return false;
}

const WEEKDAYS = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];

// Status lives in the left border alone; the card itself takes the panel
// surface rather than a tint of its status colour, so a dense day reads as a
// stack of cards instead of a block of competing washes.
const STATUS_STYLE: Record<string, string> = {
  published: "border-l-emerald-500",
  scheduled: "border-l-blue-500",
  draft: "border-l-muted-foreground",
  processing: "border-l-amber-500",
  error: "border-l-destructive",
};

const calendarCollisionDetection: CollisionDetection = (args) => {
  const pointerCollisions = pointerWithin(args);

  return pointerCollisions.length > 0 ? pointerCollisions : rectIntersection(args);
};

function scheduledAtOnDay(scheduledAt: string | null, day: Date): Date | null {
  if (!scheduledAt) {
    return null;
  }

  const original = new Date(scheduledAt);

  if (Number.isNaN(original.getTime())) {
    return null;
  }

  const next = new Date(day);

  next.setHours(
    original.getHours(),
    original.getMinutes(),
    original.getSeconds(),
    original.getMilliseconds(),
  );

  return next;
}

/**
 * One post as it reads on the calendar.
 *
 * The meta row used to carry a bare platform glyph, which answered "which
 * network" but not "which account" — and a space can hold several accounts on
 * the same network, where the glyph is identical for all of them. It carries
 * the account's avatar with the platform badged onto it instead, the same mark
 * used in the sidebar and the roster.
 *
 * The content gives up its second line to pay for the room: a truncated first
 * line and a face identify a post faster than two lines of copy and a glyph
 * that could be any of three accounts.
 */
function CalendarPostContent({ post }: { post: Post }) {
  const status = String(post.status);
  const { socials } = useSocials();
  const account = post.account;

  const social = socials.find((s) => {
    return s.id === account?.social;
  });

  const Icon = social?.icon;
  const iso = post.scheduled_at ?? post.published_at;

  return (
    <>
      <span className="truncate text-[12px] leading-4">{post.content || "No content"}</span>
      <span className="flex min-w-0 items-center justify-between gap-2 text-[11px] text-muted-foreground">
        <span className="flex min-w-0 items-center gap-1.5">
          {status === "2" && (
            <TriangleAlertIcon className="size-3 shrink-0 text-destructive" aria-hidden />
          )}
          {account && (
            <>
              {/* The network as a glyph, the account as its name. A face was
                  the wrong instrument at this size: a photo scaled to 20px
                  identifies nothing, and the platform marks are discs
                  themselves, so the two competed as a pair of blobs with the
                  network — the part that was never in doubt — winning. A name
                  also degrades well: truncated it still reads, a truncated
                  face does not. */}
              {/* The glyph keeps its brand colour while the name beside it
                  stays muted: the network is then readable at a glance without
                  the row raising its voice. */}
              {Icon && <Icon className={cn("hidden size-3.5 shrink-0 sm:block", social?.color)} />}
              <span className="truncate">{account.display_name}</span>
              <span className="sr-only">on {platformNetworkName(account.social)}</span>
            </>
          )}
        </span>
        {iso && (
          <span className="shrink-0 font-medium tabular-nums">
            {format(new Date(iso), "HH:mm")}
          </span>
        )}
      </span>
    </>
  );
}

/** Whether this post can be opened for editing at all. */
export function isPostEditable(post: Pick<Post, "status">, canEdit: boolean): boolean {
  return canEdit && EDITABLE_STATUSES.has(String(post.status));
}

/**
 * Whether a calendar card can be picked up and dropped on another day.
 *
 * A past day refuses every drop, so a card sitting on one has nowhere to go: it
 * would lift, show a grab cursor, and fall back where it started. Being
 * undraggable does not make it unopenable — reading a past post is still fair.
 */
export function isPostDraggable(
  post: Pick<Post, "status" | "scheduled_at">,
  { canEdit, inPast, moving }: { canEdit: boolean; inPast: boolean; moving: boolean },
): boolean {
  return isPostEditable(post, canEdit) && !inPast && post.scheduled_at !== null && !moving;
}

function CalendarPostCard({
  post,
  canEdit,
  inPast,
  moving,
  onEdit,
}: {
  post: Post;
  canEdit: boolean;
  /** Its day has been and gone, so there is nowhere it could be dropped. */
  inPast: boolean;
  moving: boolean;
  onEdit: (post: Post) => void;
}) {
  const status = String(post.status);
  const label = statusLabel[status] ?? status;
  const styleKey = label.toLowerCase();
  const editable = isPostEditable(post, canEdit);
  const draggable = isPostDraggable(post, { canEdit, inPast, moving });

  const { attributes, isDragging, listeners, setNodeRef } = useDraggable({
    id: `calendar-post:${post.id}`,
    data: { postId: post.id },
    disabled: !draggable,
  });

  /**
   * Applied only when the card really drags. dnd-kit's attributes carry
   * `aria-disabled` and a "draggable" role description, and a card can be
   * undraggable while still being editable — a draft, or one on a past day —
   * so applying them unconditionally announces an openable card as a disabled
   * one. What is left of the set (role, tabIndex) a button already has.
   */
  const dragProps = draggable ? { ...attributes, ...listeners } : {};

  return (
    <button
      ref={setNodeRef}
      type="button"
      onClick={
        editable
          ? () => {
              return onEdit(post);
            }
          : undefined
      }
      className={cn(
        "flex w-full flex-col items-stretch gap-1 rounded-sm border-l-3 bg-card px-1.5 py-1 text-left text-xs ring-1 ring-border/60",
        STATUS_STYLE[styleKey] ?? STATUS_STYLE.draft,
        editable && "hover:brightness-95 cursor-pointer",
        draggable && "cursor-grab touch-none active:cursor-grabbing",
        (isDragging || moving) && "opacity-40",
      )}
      {...dragProps}
    >
      <CalendarPostContent post={post} />
    </button>
  );
}

function CalendarPostDragPreview({ post }: { post: Post }) {
  const status = String(post.status);
  const label = statusLabel[status] ?? status;

  return (
    <div
      className={cn(
        "flex w-56 cursor-grabbing flex-col items-stretch gap-1 rounded-sm border-l-3 px-1.5 py-1 text-left text-xs shadow-xl ring-1 ring-border",
        STATUS_STYLE[label.toLowerCase()] ?? STATUS_STYLE.draft,
      )}
    >
      <CalendarPostContent post={post} />
    </div>
  );
}

function SlotIndicator({ slot, onClick }: { slot: Slot; onClick: () => void }) {
  return (
    <button
      type="button"
      onClick={onClick}
      className={cn(
        "flex items-center gap-1 rounded-sm border border-dashed px-1.5 py-0.5 text-xs",
        "border-muted-foreground/30 text-muted-foreground/60 hover:border-primary/50 hover:text-primary cursor-pointer",
      )}
    >
      <Clock className="hidden h-3 w-3 shrink-0 sm:block" />
      <span>{slot.time.slice(0, 5)}</span>
    </button>
  );
}

function DayCell({
  day,
  posts,
  slots,
  allPosts,
  canCreate,
  canEdit,
  movingPostIds,
  onEdit,
  onSlotClick,
  onPlusClick,
}: {
  day: Date;
  posts: Post[];
  slots: Slot[];
  allPosts: Post[];
  canCreate: boolean;
  canEdit: boolean;
  movingPostIds: Set<number>;
  onEdit: (post: Post) => void;
  onSlotClick: (slot: Slot, date: Date) => void;
  onPlusClick: (date: Date) => void;
}) {
  const now = new Date();
  const isPastDay = isBefore(day, startOfDay(now));
  const dayKey = format(day, "yyyy-MM-dd");

  const { isOver, setNodeRef } = useDroppable({
    id: `calendar-day:${dayKey}`,
    data: { dayMs: day.getTime() },
    disabled: isPastDay,
  });

  // Hide slots whose time has already passed — they aren't actionable and only
  // add noise on past days (and earlier today).
  const availableSlots = slots.filter((slot) => {
    if (isSlotOccupied(slot, dayKey, allPosts)) {
      return false;
    }

    const [hours, minutes] = slot.time.split(":").map(Number);
    const slotDate = new Date(day);

    slotDate.setHours(hours, minutes, 0, 0);

    return slotDate >= now;
  });

  /**
   * A tile shows six items, then says how many it is holding back. Expanding
   * is per-day and per-render: the counter is the only affordance on the tile
   * that means "show me the rest", so it has to be the thing that does it.
   */
  const [expanded, setExpanded] = useState(false);
  const maxVisible = expanded ? Infinity : 6;
  const totalItems = posts.length + availableSlots.length;
  const overflow = totalItems - maxVisible;

  /**
   * Bare tile space composes for that day.
   *
   * The posts, the slot chips and the add button are all buttons of their own
   * and keep their actions — the guard is what stops a click on one of them
   * bubbling up and opening the composer behind it. Deliberately not given a
   * button role: it is a pointer shortcut, and the add button is the same
   * action reachable by keyboard.
   */
  const composeOnBareSpace =
    canCreate && !isPastDay
      ? (event: React.MouseEvent<HTMLDivElement>) => {
          if ((event.target as HTMLElement).closest("button, a")) {
            return;
          }

          onPlusClick(day);
        }
      : undefined;

  return (
    <div
      ref={setNodeRef}
      onClick={composeOnBareSpace}
      className={cn(
        "group relative min-h-32 min-w-0 overflow-hidden rounded-sm border bg-background/30 p-1 transition-[background-color,box-shadow]",
        composeOnBareSpace && "cursor-pointer",
        // Hatched rather than merely tinted: with the cards on the panel
        // surface now, a flat wash behind them barely registered. The stripes
        // are a background-image on the tile, so cards paint over them cleanly
        // instead of being striped themselves.
        isPastDay &&
          "bg-muted/30 text-muted-foreground/50 [background-image:repeating-linear-gradient(45deg,var(--color-border)_0px,var(--color-border)_1px,transparent_1px,transparent_8px)]",
        isOver && !isPastDay && "bg-primary/5 ring-2 ring-primary/70",
      )}
    >
      <div className="mb-1 flex items-center justify-between">
        <span className="inline-flex size-6 items-center justify-center text-xs font-medium">
          {format(day, "d")}
        </span>
        {canCreate && !isPastDay && (
          <Button
            size="icon-sm"
            className="size-6 cursor-pointer opacity-0 transition-opacity group-hover:opacity-100"
            onClick={() => {
              return onPlusClick(day);
            }}
          >
            <Plus className="h-3.5 w-3.5" />
          </Button>
        )}
      </div>
      {/* A past day simply has no add button, which leaves the reader to infer
          why. Whoever could otherwise have added something here gets the
          reason across the middle of the tile — this also covers the drop that
          will not take, since dragging onto a past day is disabled by the same
          rule. Held back when the day already has posts: there it would lie
          across them, and a tile with content in it does not read as
          mysteriously empty in the first place. */}
      {canCreate && isPastDay && posts.length === 0 && (
        <span className="pointer-events-none absolute inset-0 flex items-center justify-center text-sm text-muted-foreground/60 opacity-0 transition-opacity group-hover:opacity-100">
          Date has passed
        </span>
      )}
      <div className="flex flex-col gap-0.5">
        {posts.slice(0, maxVisible).map((post) => {
          return (
            <CalendarPostCard
              key={post.id}
              post={post}
              canEdit={canEdit}
              inPast={isPastDay}
              moving={movingPostIds.has(post.id)}
              onEdit={onEdit}
            />
          );
        })}
        {posts.length < maxVisible &&
          availableSlots.slice(0, maxVisible - posts.length).map((slot) => {
            return (
              <SlotIndicator
                key={slot.id}
                slot={slot}
                onClick={() => {
                  return onSlotClick(slot, day);
                }}
              />
            );
          })}
        {(overflow > 0 || expanded) && (
          // A button, so the day cell's compose-on-bare-space guard lets the
          // click through to this instead of opening the composer behind it.
          <button
            type="button"
            onClick={() => {
              return setExpanded((open) => {
                return !open;
              });
            }}
            className="cursor-pointer px-1 text-left text-xs text-muted-foreground hover:text-foreground"
          >
            {expanded ? "Show less" : `+${overflow} more`}
          </button>
        )}
      </div>
    </div>
  );
}

function CalendarGridSkeleton() {
  return (
    <div className="grid grid-cols-7 gap-1">
      {Array.from({ length: 7 }).map((_, i) => {
        return <Skeleton key={i} className="h-6" />;
      })}
      {Array.from({ length: 35 }).map((_, i) => {
        return <Skeleton key={i} className="h-32" />;
      })}
    </div>
  );
}

function PostsCalendar({
  space,
  currentMonth,
  filters,
  refreshKey,
  canCreate,
  canEdit,
  onEdit,
  onSlotClick,
  onPlusClick,
}: {
  space: Space;
  currentMonth: Date;
  filters: { statuses: string[]; account_ids: string[] };
  refreshKey?: number;
  canCreate: boolean;
  canEdit: boolean;
  onEdit: (post: Post) => void;
  onSlotClick: (slot: Slot, date: Date) => void;
  onPlusClick: (date: Date) => void;
}) {
  const [posts, setPosts] = useState<Post[]>([]);
  const [slots, setSlots] = useState<Slot[]>([]);
  const [loadingPosts, setLoadingPosts] = useState(true);
  const [loadingSlots, setLoadingSlots] = useState(true);
  const [activePostId, setActivePostId] = useState<number | null>(null);

  const [movingPostIds, setMovingPostIds] = useState<Set<number>>(() => {
    return new Set();
  });

  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
    useSensor(KeyboardSensor),
  );

  const monthStart = startOfMonth(currentMonth);
  const monthEnd = endOfMonth(currentMonth);
  const calendarStart = startOfWeek(monthStart, { weekStartsOn: 1 });
  const calendarEnd = endOfWeek(monthEnd, { weekStartsOn: 1 });
  const days = eachDayOfInterval({ start: calendarStart, end: calendarEnd });

  // Key the effect on filter values, not array identity: every Inertia visit
  // (including failed form submissions redirecting back) rebuilds the filter
  // arrays, and reference-based deps would refetch the month for no reason.
  const statusesKey = filters.statuses.join(",");
  const accountIdsKey = filters.account_ids.join(",");

  useEffect(() => {
    setLoadingPosts(true);
    const from = format(calendarStart, "yyyy-MM-dd 00:00:00");
    const to = format(calendarEnd, "yyyy-MM-dd 23:59:59");

    // Build the query by hand so array filters use PHP's `key[]=` bracket syntax;
    // ofetch's serializer emits repeated bare keys, which Laravel collapses to one.
    const params = new URLSearchParams({ from, to, per_page: "200" });

    for (const status of filters.statuses) {
      params.append("statuses[]", status);
    }

    for (const id of filters.account_ids) {
      params.append("account_ids[]", id);
    }

    $fetch<{ data: Post[] }>(`/spaces/${space.id}/posts?${params.toString()}`)
      .then((json) => {
        return setPosts(json.data ?? []);
      })
      .catch((e) => {
        return console.error("Failed to fetch posts", e);
      })
      .finally(() => {
        return setLoadingPosts(false);
      });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [space.id, currentMonth, statusesKey, accountIdsKey, refreshKey]);

  useEffect(() => {
    if (!canCreate) {
      setSlots([]);
      setLoadingSlots(false);

      return;
    }

    setLoadingSlots(true);
    $fetch<{ data: Slot[] }>(`/spaces/${space.id}/slots`)
      .then((json) => {
        return setSlots(json.data ?? []);
      })
      .catch((e) => {
        return console.error("Failed to fetch slots", e);
      })
      .finally(() => {
        return setLoadingSlots(false);
      });
  }, [space.id, canCreate]);

  const dateMap = useMemo(() => {
    return buildDateMap(posts);
  }, [posts]);

  const slotsByDow = useMemo(() => {
    return buildSlotsByDow(slots);
  }, [slots]);

  const loading = loadingPosts || loadingSlots;

  const activePost =
    activePostId === null
      ? null
      : posts.find((post) => {
          return post.id === activePostId;
        });

  const onDragStart = ({ active }: DragStartEvent) => {
    const postId = active.data.current?.postId;

    setActivePostId(typeof postId === "number" ? postId : null);
  };

  const onDragEnd = async ({ active, over }: DragEndEvent) => {
    setActivePostId(null);

    const postId = active.data.current?.postId;
    const dayMs = over?.data.current?.dayMs;

    if (typeof postId !== "number" || typeof dayMs !== "number") {
      return;
    }

    const post = posts.find((candidate) => {
      return candidate.id === postId;
    });

    if (!post?.scheduled_at) {
      return;
    }

    const targetDay = new Date(dayMs);
    const nextScheduledAt = scheduledAtOnDay(post.scheduled_at, targetDay);

    if (!nextScheduledAt) {
      return;
    }

    if (format(new Date(post.scheduled_at), "yyyy-MM-dd") === format(targetDay, "yyyy-MM-dd")) {
      return;
    }

    if (nextScheduledAt <= new Date()) {
      toast.error("That time has already passed", {
        description: "Move the post to a future day or choose a later time first.",
      });

      return;
    }

    const previousScheduledAt = post.scheduled_at;
    const optimisticScheduledAt = nextScheduledAt.toISOString();

    setMovingPostIds((current) => {
      return new Set(current).add(post.id);
    });
    setPosts((current) => {
      return current.map((candidate) => {
        return candidate.id === post.id
          ? { ...candidate, scheduled_at: optimisticScheduledAt }
          : candidate;
      });
    });

    try {
      const response = await $fetch<{ data: Post }>(`/spaces/${space.id}/posts/${post.id}`, {
        method: "PUT",
        body: { at: nextScheduledAt.getTime() },
      });

      if (response.data) {
        setPosts((current) => {
          return current.map((candidate) => {
            return candidate.id === post.id ? response.data : candidate;
          });
        });
      }
    } catch {
      setPosts((current) => {
        return current.map((candidate) => {
          return candidate.id === post.id
            ? { ...candidate, scheduled_at: previousScheduledAt }
            : candidate;
        });
      });
      toast.error("Couldn't move the post", {
        description: "Its original schedule has been restored. Please try again.",
      });
    } finally {
      setMovingPostIds((current) => {
        const next = new Set(current);

        next.delete(post.id);

        return next;
      });
    }
  };

  return (
    <div>
      {/**
       * Pinned to the top of the page's scroll region so the columns stay
       * labelled once the grid has scrolled past them. The weekday strip stays
       * separate from the day tiles so it can remain pinned while their rows
       * scroll underneath it.
       *
       * `-mt-2 pt-2` takes the gap the page leaves above the view and re-spends
       * it as this bar's own padding. Padding on a scroll region does not hold
       * a sticky child off its top edge, so left where it was the bar pinned
       * flush against the header the moment the gap scrolled away.
       */}
      <div className="sticky top-0 z-10 -mt-2 bg-sidebar pt-2">
        {!loading && (
          <div className="grid grid-cols-7 gap-1 bg-sidebar pb-1">
            {WEEKDAYS.map((d) => {
              return (
                <div
                  key={d}
                  className="px-2 py-1.5 text-center text-xs font-medium text-muted-foreground"
                >
                  {d}
                </div>
              );
            })}
          </div>
        )}
      </div>
      {loading ? (
        <CalendarGridSkeleton />
      ) : (
        <DndContext
          sensors={sensors}
          collisionDetection={calendarCollisionDetection}
          onDragStart={onDragStart}
          onDragCancel={() => {
            return setActivePostId(null);
          }}
          onDragEnd={onDragEnd}
        >
          <div className="grid grid-cols-7 gap-1">
            {days.map((day) => {
              const key = format(day, "yyyy-MM-dd");
              const dow = jsToDbDow(getDay(day));

              return (
                <DayCell
                  key={key}
                  day={day}
                  posts={dateMap.get(key) ?? []}
                  slots={slotsByDow.get(dow) ?? []}
                  allPosts={posts}
                  canCreate={canCreate}
                  canEdit={canEdit}
                  movingPostIds={movingPostIds}
                  onEdit={onEdit}
                  onSlotClick={onSlotClick}
                  onPlusClick={onPlusClick}
                />
              );
            })}
          </div>
          <DragOverlay>
            {activePost ? <CalendarPostDragPreview post={activePost} /> : null}
          </DragOverlay>
        </DndContext>
      )}
    </div>
  );
}

export { PostsCalendar, scheduledAtOnDay };
