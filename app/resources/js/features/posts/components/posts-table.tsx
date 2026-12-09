import { router } from "@inertiajs/react";
import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import { ExternalLinkIcon, EyeIcon, PencilIcon, RotateCcwIcon, Trash2Icon } from "lucide-react";
import { AccountAvatar } from "@/components/account-avatar";
import {
  DATA_TABLE_CLASS,
  DATA_TABLE_HEADER_CLASS,
  TablePagination,
} from "@/components/data-table";
import { formatCalendarDateTime } from "@/shared/lib/dates";
import { cn } from "@/shared/lib/utils";
import type { Paginated, Post } from "@/shared/types";
import { isImported } from "../domain/post-import";
import {
  DELETABLE_STATUSES,
  EDITABLE_STATUSES,
  RETRYABLE_STATUSES,
  VIEWABLE_STATUSES,
  statusLabel,
  statusVariant,
} from "../domain/post-status";

/**
 * Page the table, replacing the rows rather than adding to them.
 *
 * `posts` is a scroll prop: the feed's "Load more" leans on that, and the
 * client appends each response to what it already holds. The table shows one
 * page at a time against a `Page N of M` counter, so it has to opt out —
 * without `reset` a second page would land under the first while the counter
 * moved on, and the two would disagree about what is on screen. `Link` takes
 * no `reset`, which is why this is a visit rather than an anchor.
 */
function goToPage(url: string): void {
  router.visit(url, {
    only: ["posts"],
    reset: ["posts"],
    preserveState: true,
    preserveScroll: false,
  });
}

function PostsTable({
  posts,
  canEdit,
  canDelete,
  canPublish,
  onEdit,
  onView,
  onDelete,
  onRetry,
  pendingRetries,
}: {
  posts: Paginated<Post>;
  canEdit: boolean;
  canDelete: boolean;
  canPublish: boolean;
  onEdit: (post: Post) => void;
  onView: (post: Post) => void;
  onDelete: (post: Post) => void;
  onRetry: (post: Post) => void;
  pendingRetries: Set<number>;
}) {
  const { prev: prevPage, next: nextPage } = posts.links;

  return (
    <div className="min-w-0">
      {/**
       * The table wrapper owns horizontal overflow. Letting this fixed-width
       * table escape into the shared page scroller makes its intrinsic width
       * participate in the page shell's flex sizing and destabilizes the whole
       * layout when switching to Table view.
       */}
      <Table className={cn("min-w-[56rem]", DATA_TABLE_CLASS)}>
        <TableHeader className={DATA_TABLE_HEADER_CLASS}>
          <TableRow>
            {/* Wide enough for the tracked-out label, which outruns the avatar. */}
            <TableHead className="w-20">Social</TableHead>
            <TableHead>Content</TableHead>
            <TableHead className="w-24">Type</TableHead>
            <TableHead className="w-32">Status</TableHead>
            <TableHead className="w-44">Scheduled at</TableHead>
            <TableHead className="w-44">Published at</TableHead>
            <TableHead className="w-40 text-right">Actions</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {posts.data.map((post) => {
            const status = String(post.status);
            const label = statusLabel[status] ?? status;
            const variant = statusVariant[label.toLowerCase()] ?? "secondary";
            const editable = canEdit && EDITABLE_STATUSES.has(status);
            const viewable = VIEWABLE_STATUSES.has(status) || Boolean(post.review);
            const deletable = canDelete && DELETABLE_STATUSES.has(status);

            const canRetry =
              canPublish && RETRYABLE_STATUSES.has(status) && post.account?.disconnected_at == null;

            const isRetrying = pendingRetries.has(post.id);

            return (
              <TableRow key={post.id}>
                <TableCell>
                  {/* The cell holds nothing but the mark, so it is the only
                      thing that can name the account here. */}
                  <AccountAvatar
                    social={post.account?.social}
                    src={post.account?.avatar}
                    name={post.account?.display_name}
                    size="xs"
                    announceNetwork
                  />
                </TableCell>
                <TableCell className="truncate" title={post.content ?? undefined}>
                  {post.content ?? ""}
                </TableCell>
                <TableCell className="text-sm text-muted-foreground capitalize">
                  {post.type ?? "text"}
                </TableCell>
                <TableCell>
                  <Badge variant={variant}>{label}</Badge>
                </TableCell>
                <TableCell className="text-sm text-muted-foreground">
                  {post.scheduled_at == null && isImported(post) ? (
                    <Badge variant="secondary" className="shrink-0 text-[10px]">
                      Imported
                    </Badge>
                  ) : (
                    formatCalendarDateTime(post.scheduled_at)
                  )}
                </TableCell>
                <TableCell className="text-sm text-muted-foreground">
                  {formatCalendarDateTime(post.published_at)}
                </TableCell>
                <TableCell>
                  <div className="flex items-center justify-end gap-1">
                    {viewable && (
                      <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label="View"
                        onClick={() => {
                          return onView(post);
                        }}
                      >
                        <EyeIcon />
                      </Button>
                    )}
                    {editable && (
                      <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label="Edit"
                        onClick={() => {
                          return onEdit(post);
                        }}
                      >
                        <PencilIcon />
                      </Button>
                    )}
                    {deletable && (
                      <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label="Delete"
                        onClick={() => {
                          return onDelete(post);
                        }}
                      >
                        <Trash2Icon />
                      </Button>
                    )}
                    {canRetry && (
                      <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label="Retry"
                        disabled={isRetrying}
                        onClick={() => {
                          return onRetry(post);
                        }}
                      >
                        <RotateCcwIcon className={cn(isRetrying && "animate-spin")} />
                      </Button>
                    )}
                    {Boolean(post.metadata?.permalink) && (
                      <Button variant="ghost" size="icon-sm" asChild>
                        <a
                          href={post.metadata!.permalink as string}
                          target="_blank"
                          rel="noopener noreferrer"
                          aria-label="Open on the platform"
                        >
                          <ExternalLinkIcon />
                        </a>
                      </Button>
                    )}
                  </div>
                </TableCell>
              </TableRow>
            );
          })}
        </TableBody>
      </Table>

      <TablePagination
        page={posts.meta.current_page}
        lastPage={posts.meta.last_page}
        onPage={(page) => {
          const url = page < posts.meta.current_page ? prevPage : nextPage;

          if (url) {
            goToPage(url);
          }
        }}
      />
    </div>
  );
}

export { PostsTable };
