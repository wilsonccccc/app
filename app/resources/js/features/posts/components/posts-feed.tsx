import { InfiniteScroll } from "@inertiajs/react";
import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import { Card, CardAction, CardContent, CardFooter, CardHeader, CardTitle } from "@zilfu/ui/card";
import { Tooltip, TooltipContent, TooltipTrigger } from "@zilfu/ui/tooltip";
import { format, isToday, isTomorrow, isYesterday } from "date-fns";
import {
  ClockIcon,
  ExternalLinkIcon,
  EyeIcon,
  FileTextIcon,
  Loader2Icon,
  PencilIcon,
  RotateCcwIcon,
  Trash2Icon,
} from "lucide-react";
import type { ComponentProps } from "react";
import { AccountAvatar } from "@/components/account-avatar";
import { VideoPreview } from "@/components/video-preview";
import { useMediaImage } from "@/shared/hooks/use-media-image";
import { cn } from "@/shared/lib/utils";
import { formatMetricValue, metricIcon } from "@/shared/platforms/metrics";
import type { Media, Paginated, Post } from "@/shared/types";
import {
  DELETABLE_STATUSES,
  EDITABLE_STATUSES,
  RETRYABLE_STATUSES,
  statusLabel,
  statusVariant,
  VIEWABLE_STATUSES,
} from "../domain/post-status";

interface FeedActions {
  canEdit: boolean;
  canDelete: boolean;
  canPublish: boolean;
  onEdit: (post: Post) => void;
  onView: (post: Post) => void;
  onDelete: (post: Post) => void;
  onRetry: (post: Post) => void;
  pendingRetries: Set<number>;
}

interface FeedProps extends FeedActions {
  posts: Paginated<Post>;
}

const UNSCHEDULED_KEY = "unscheduled";

function dayKey(iso: string | null): string {
  return iso ? format(new Date(iso), "yyyy-MM-dd") : UNSCHEDULED_KEY;
}

function dayLabel(iso: string | null): string {
  if (!iso) {
    return "Unscheduled";
  }

  const date = new Date(iso);

  if (isToday(date)) {
    return "Today";
  }

  if (isTomorrow(date)) {
    return "Tomorrow";
  }

  if (isYesterday(date)) {
    return "Yesterday";
  }

  return format(date, "EEEE, MMMM d, yyyy");
}

function MediaTile({ media }: { media: Media }) {
  const img = useMediaImage();

  if (media.type === "image") {
    return (
      <img
        src={img(media.url, { width: 400 })}
        alt={media.alt ?? ""}
        loading="lazy"
        decoding="async"
        onError={(e) => {
          if (e.currentTarget.src !== media.url) {
            e.currentTarget.src = media.url;
          }
        }}
        className="size-full object-cover"
      />
    );
  }

  if (media.type === "video") {
    return <VideoPreview src={media.url} />;
  }

  return (
    <div className="flex size-full items-center justify-center">
      <FileTextIcon className="size-6 text-muted-foreground" />
    </div>
  );
}

function MediaGrid({ media }: { media: Media[] }) {
  const visible = media.slice(0, 4);
  const hidden = media.length - visible.length;

  return (
    <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
      {visible.map((m, i) => {
        return (
          <div
            key={m.id}
            className="relative aspect-square overflow-hidden rounded-md border bg-muted"
          >
            <MediaTile media={m} />
            {i === visible.length - 1 && hidden > 0 && (
              <div className="absolute inset-0 flex items-center justify-center bg-foreground/60 text-sm font-semibold text-background">
                +{hidden}
              </div>
            )}
          </div>
        );
      })}
    </div>
  );
}

function FeedAction({
  label,
  icon: Icon,
  iconClassName,
  ...props
}: ComponentProps<typeof Button> & {
  label: string;
  icon: typeof EyeIcon;
  iconClassName?: string;
}) {
  return (
    <Tooltip>
      <TooltipTrigger asChild>
        <Button variant="ghost" size="icon-sm" aria-label={label} {...props}>
          <Icon className={iconClassName} />
        </Button>
      </TooltipTrigger>
      <TooltipContent>{label}</TooltipContent>
    </Tooltip>
  );
}

function FeedPostCard({
  post,
  canEdit,
  canDelete,
  canPublish,
  onEdit,
  onView,
  onDelete,
  onRetry,
  pendingRetries,
}: FeedActions & { post: Post }) {
  const status = String(post.status);
  const label = statusLabel[status] ?? status;
  const styleKey = label.toLowerCase();
  const variant = statusVariant[styleKey] ?? "secondary";
  const editable = canEdit && EDITABLE_STATUSES.has(status);
  const viewable = VIEWABLE_STATUSES.has(status) || Boolean(post.review);
  const deletable = canDelete && DELETABLE_STATUSES.has(status);

  const canRetry =
    canPublish && RETRYABLE_STATUSES.has(status) && post.account?.disconnected_at == null;

  const isRetrying = pendingRetries.has(post.id);

  const iso = post.scheduled_at ?? post.published_at;
  const time = iso ? format(new Date(iso), "h:mm a") : null;

  const permalink =
    typeof post.metadata?.permalink === "string" ? (post.metadata.permalink as string) : null;

  const media = post.media ?? [];
  const hasActions = viewable || editable || canRetry || deletable || Boolean(permalink);

  // Analytics only exist for published posts that have been synced, so this row
  // is naturally hidden for drafts/scheduled posts (their `analytics` is null).
  // The metric names come from the account's server-side catalogue rather than
  // a second copy of it in the browser.
  const analytics = (post.analytics_metrics ?? []).filter((m) => {
    return m.value !== null;
  });

  return (
    <Card size="sm" className="gap-3 transition-shadow hover:shadow-md">
      <CardHeader className="items-center gap-2.5">
        <div className="flex min-w-0 items-center gap-2.5">
          <AccountAvatar
            social={post.account?.social}
            src={post.account?.avatar}
            name={post.account?.display_name}
          />
          <div className="flex min-w-0 flex-col gap-0.5">
            <CardTitle className="truncate">{post.account?.display_name ?? "Unknown"}</CardTitle>
            <div className="flex min-w-0 items-center gap-1.5 text-xs text-muted-foreground">
              {post.account?.handler && <span className="truncate">@{post.account.handler}</span>}
              {post.account?.handler && time && <span aria-hidden>·</span>}
              {time && (
                <span className="flex shrink-0 items-center gap-1 whitespace-nowrap tabular-nums">
                  <ClockIcon className="size-3" />
                  {time}
                </span>
              )}
            </div>
          </div>
        </div>
        <CardAction>
          <Badge variant={variant}>{label}</Badge>
        </CardAction>
      </CardHeader>

      <CardContent className="flex flex-col gap-3">
        <p className="line-clamp-6 text-sm leading-relaxed whitespace-pre-wrap text-foreground/90">
          {post.content?.trim() ? (
            post.content
          ) : (
            <span className="text-muted-foreground italic">No text content</span>
          )}
        </p>
        {media.length > 0 && <MediaGrid media={media} />}
      </CardContent>

      {(hasActions || analytics.length > 0) && (
        <CardFooter className="gap-2 border-t pt-3">
          {analytics.length > 0 ? (
            <div className="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1">
              {analytics.map((m) => {
                const Icon = metricIcon(m.key);

                return (
                  <div
                    key={m.key}
                    className="flex items-center gap-1.5"
                    title={`${m.label}: ${m.value !== null ? m.value.toLocaleString() : "—"}`}
                  >
                    <Icon
                      className="size-3.5 shrink-0 text-muted-foreground"
                      aria-label={m.label}
                    />
                    <span className="font-mono text-sm font-semibold tabular-nums">
                      {formatMetricValue(m.value)}
                    </span>
                  </div>
                );
              })}
            </div>
          ) : (
            <div className="flex-1" />
          )}
          {hasActions && (
            <div className="flex shrink-0 items-center gap-0.5">
              {viewable && (
                <FeedAction
                  label="View"
                  icon={EyeIcon}
                  onClick={() => {
                    return onView(post);
                  }}
                />
              )}
              {editable && (
                <FeedAction
                  label="Edit"
                  icon={PencilIcon}
                  onClick={() => {
                    return onEdit(post);
                  }}
                />
              )}
              {canRetry && (
                <FeedAction
                  label="Retry"
                  icon={RotateCcwIcon}
                  iconClassName={cn(isRetrying && "animate-spin")}
                  disabled={isRetrying}
                  onClick={() => {
                    return onRetry(post);
                  }}
                />
              )}
              {permalink && (
                <Tooltip>
                  <TooltipTrigger asChild>
                    <Button variant="ghost" size="icon-sm" aria-label="Open" asChild>
                      <a href={permalink} target="_blank" rel="noopener noreferrer">
                        <ExternalLinkIcon />
                      </a>
                    </Button>
                  </TooltipTrigger>
                  <TooltipContent>Open</TooltipContent>
                </Tooltip>
              )}
              {deletable && (
                <FeedAction
                  label="Delete"
                  icon={Trash2Icon}
                  onClick={() => {
                    return onDelete(post);
                  }}
                />
              )}
            </div>
          )}
        </CardFooter>
      )}
    </Card>
  );
}

function PostsFeed({ posts, ...actions }: FeedProps) {
  // Bucket the flat (merged) list into contiguous day groups. Rendering each day
  // as its own <section> bounds that day's sticky pill to its group, so the next
  // day's pill pushes it out on scroll instead of every pill piling up at the top.
  const groups: { key: string; iso: string | null; posts: Post[] }[] = [];

  for (const post of posts.data) {
    const iso = post.scheduled_at ?? post.published_at;
    const key = dayKey(iso);
    const last = groups[groups.length - 1];

    if (last && last.key === key) {
      last.posts.push(post);
    } else {
      groups.push({ key, iso, posts: [post] });
    }
  }

  return (
    <InfiniteScroll
      data="posts"
      onlyNext
      manual
      className="flex flex-col gap-3"
      next={({ fetch, hasMore, loading }) => {
        return hasMore ? (
          <div className="flex justify-center py-4">
            <Button variant="outline" size="sm" disabled={loading} onClick={fetch}>
              {loading && <Loader2Icon className="size-3.5 animate-spin" />}
              Load more
            </Button>
          </div>
        ) : null;
      }}
    >
      {groups.map((group) => {
        return (
          <section key={group.key} className="flex flex-col gap-3">
            {/* `top-0` is the top of the page's scroll region — the header above
              it does not move, so there is nothing left to offset against. */}
            <div className="sticky top-0 z-10 flex justify-center py-2">
              <span className="inline-flex items-center gap-2 rounded-full border bg-background px-3 py-1 text-xs font-medium shadow-sm">
                <span>{dayLabel(group.iso)}</span>
                <span className="text-muted-foreground tabular-nums">
                  {group.posts.length} {group.posts.length === 1 ? "post" : "posts"}
                </span>
              </span>
            </div>
            {group.posts.map((post) => {
              return <FeedPostCard key={post.id} post={post} {...actions} />;
            })}
          </section>
        );
      })}
    </InfiniteScroll>
  );
}

export { MediaTile, PostsFeed };
