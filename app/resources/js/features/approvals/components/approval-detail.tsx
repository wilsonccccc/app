import { router } from "@inertiajs/react";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
  AlertDialogTrigger,
} from "@zilfu/ui/alert-dialog";
import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import { Textarea } from "@zilfu/ui/textarea";
import {
  ArrowLeftIcon,
  CheckCircle2Icon,
  Clock3Icon,
  FileTextIcon,
  HistoryIcon,
  MessageSquareIcon,
  RotateCcwIcon,
  SendIcon,
} from "lucide-react";
import { useState } from "react";
import { AccountAvatar } from "@/components/account-avatar";
import { useMediaImage } from "@/shared/hooks/use-media-image";
import { formatDateTime, relativeTime } from "@/shared/lib/dates";
import { platformNetworkName } from "@/shared/platforms/registry";
import type { Media, Post, PostReview } from "@/shared/types";

function ReviewStatus({ review }: { review: PostReview }) {
  if (review.decision === "approved") {
    return <Badge>Approved</Badge>;
  }

  if (review.decision === "changes_requested") {
    return <Badge variant="destructive">Sent back</Badge>;
  }

  return <Badge variant="secondary">Waiting for approval</Badge>;
}

function MediaPreview({ media }: { media: Media }) {
  const imageUrl = useMediaImage();

  if (media.type === "image") {
    return (
      <img
        src={imageUrl(media.url, { width: 900 })}
        alt={media.alt ?? ""}
        className="size-full object-cover"
      />
    );
  }

  if (media.type === "video") {
    return <video src={media.url} controls preload="metadata" className="size-full object-cover" />;
  }

  return (
    <div className="flex size-full items-center justify-center bg-muted">
      <FileTextIcon className="size-6 text-muted-foreground" />
    </div>
  );
}

function PostPreview({ post }: { post: Post }) {
  const account = post.account;
  const media = post.media ?? [];

  return (
    <section
      className="overflow-hidden rounded-xl border bg-card shadow-xs"
      aria-label="Post preview"
    >
      <div className="flex items-center gap-3 border-b px-4 py-3">
        <AccountAvatar
          social={account?.social}
          src={account?.avatar}
          name={account?.display_name}
        />
        <div className="min-w-0">
          <p className="truncate text-sm font-medium">{account?.display_name}</p>
          <p className="truncate text-xs text-muted-foreground">
            {account?.handler ? `@${account.handler} · ` : ""}
            {account?.social ? platformNetworkName(account.social) : "Social account"}
          </p>
        </div>
        <Badge variant="outline" className="ml-auto capitalize">
          {post.type ?? (media.length > 0 ? "media" : "text")}
        </Badge>
      </div>

      <div className="flex flex-col gap-4 p-4">
        <p className="text-[15px] leading-relaxed whitespace-pre-wrap">
          {post.content?.trim() || (
            <span className="text-muted-foreground italic">No text content</span>
          )}
        </p>

        {media.length > 0 && (
          <div className={media.length === 1 ? "grid" : "grid grid-cols-2 gap-2"}>
            {media.map((item) => {
              return (
                <div
                  key={item.id}
                  className="aspect-square overflow-hidden rounded-lg border bg-muted"
                >
                  <MediaPreview media={item} />
                </div>
              );
            })}
          </div>
        )}

        {(post.children?.length ?? 0) > 0 && (
          <div className="flex flex-col gap-2 border-t pt-4">
            <p className="text-xs font-medium text-muted-foreground">Thread replies</p>
            {post.children.map((child, index) => {
              return (
                <div
                  key={child.id}
                  className="flex items-baseline gap-3 rounded-lg bg-muted/40 px-3 py-2.5"
                >
                  <span className="w-4 shrink-0 text-center text-xs font-semibold text-muted-foreground tabular-nums">
                    {index + 2}
                  </span>
                  <p className="text-sm whitespace-pre-wrap">{child.content}</p>
                </div>
              );
            })}
          </div>
        )}

        {(post.scheduled_comments?.length ?? 0) > 0 && (
          <div className="flex items-start gap-3 rounded-lg border border-dashed px-3 py-2.5">
            <MessageSquareIcon className="mt-0.5 size-4 text-muted-foreground" />
            <div className="min-w-0">
              <p className="text-xs font-medium">Follow-up comment</p>
              <p className="mt-1 text-sm whitespace-pre-wrap text-muted-foreground">
                {post.scheduled_comments?.[0]?.content}
              </p>
            </div>
          </div>
        )}
      </div>
    </section>
  );
}

function PublishingIntent({ review }: { review: PostReview }) {
  return (
    <div className="flex items-start gap-3 rounded-xl border border-primary/20 bg-primary/5 px-4 py-3">
      {review.publish_now ? (
        <SendIcon className="mt-0.5 size-4 shrink-0 text-primary" />
      ) : (
        <Clock3Icon className="mt-0.5 size-4 shrink-0 text-primary" />
      )}
      <div className="flex flex-col gap-0.5">
        <p className="text-sm font-medium">
          {review.publish_now
            ? "Publishes immediately after approval"
            : `Scheduled for ${formatDateTime(review.scheduled_at)}`}
        </p>
        <p className="text-xs text-muted-foreground">
          {review.publish_now
            ? "Approval starts publishing to the connected account."
            : "The post keeps this publishing time while it waits for a decision."}
        </p>
      </div>
    </div>
  );
}

function Activity({ review }: { review: PostReview }) {
  const comments = review.comments ?? [];
  const rounds = review.rounds ?? [];

  return (
    <section className="flex flex-col gap-4" aria-labelledby="approval-activity-title">
      <div className="flex items-center gap-2">
        <HistoryIcon className="size-4 text-muted-foreground" />
        <h2 id="approval-activity-title" className="text-sm font-medium">
          Activity
        </h2>
        <span className="text-xs text-muted-foreground">Round {rounds.length + 1}</span>
      </div>

      <div role="list" aria-label="Approval activity" className="ml-4 border-l border-border/80">
        <div role="listitem" className="relative pb-7 pl-7 last:pb-0">
          <span
            className="absolute top-1.5 -left-[5px] size-2.5 rounded-full bg-primary ring-4 ring-background"
            aria-hidden
          />
          <div className="min-w-0">
            <p className="text-sm leading-5">
              <span className="font-medium">{review.requested_by?.name ?? "Someone"}</span>{" "}
              submitted this for approval
            </p>
            <p className="mt-1 text-xs text-muted-foreground">
              {formatDateTime(review.requested_at)}
            </p>
          </div>
        </div>

        {comments.map((comment) => {
          return (
            <div key={comment.id} role="listitem" className="relative pb-7 pl-7 last:pb-0">
              <span
                className="absolute top-0 -left-4 flex size-8 items-center justify-center rounded-full bg-muted text-xs font-medium ring-4 ring-background"
                aria-hidden
              >
                {(comment.author.name ?? "?").charAt(0).toUpperCase()}
              </span>
              <div className="min-w-0 pt-0.5">
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                  <p className="text-sm font-medium">{comment.author.name ?? "Unknown"}</p>
                  <span className="ml-auto shrink-0 text-xs text-muted-foreground">
                    {relativeTime(comment.created_at)}
                  </span>
                </div>
                <p className="mt-2.5 max-w-prose text-sm leading-6 whitespace-pre-wrap text-foreground/80">
                  {comment.body}
                </p>
              </div>
            </div>
          );
        })}

        {review.decision && (
          <div role="listitem" className="relative pb-7 pl-7 last:pb-0">
            <span
              className="absolute top-0.5 -left-3 flex size-6 items-center justify-center rounded-full bg-background ring-4 ring-background"
              aria-hidden
            >
              {review.decision === "approved" ? (
                <CheckCircle2Icon className="size-5 text-emerald-600" />
              ) : (
                <RotateCcwIcon className="size-5 text-destructive" />
              )}
            </span>
            <div>
              <p className="text-sm font-medium">
                {review.decided_by?.name ?? "A reviewer"}{" "}
                {review.decision === "approved" ? "approved this post" : "sent this post back"}
              </p>
              <p className="mt-1 text-xs text-muted-foreground">
                {formatDateTime(review.decided_at)}
              </p>
            </div>
          </div>
        )}
      </div>

      {rounds.length > 0 && (
        <div className="rounded-xl border bg-muted/20 px-4 py-3">
          <p className="text-xs font-medium">Previous decisions</p>
          <div className="mt-2 flex flex-col gap-2">
            {[...rounds].toReversed().map((round, index) => {
              return (
                <div
                  key={round.id}
                  className="flex items-center gap-2 text-xs text-muted-foreground"
                >
                  <span>Round {rounds.length - index}</span>
                  <span aria-hidden>·</span>
                  <span>{round.decision === "approved" ? "Approved" : "Sent back"}</span>
                  <span aria-hidden>·</span>
                  <span>{formatDateTime(round.decided_at)}</span>
                </div>
              );
            })}
          </div>
        </div>
      )}
    </section>
  );
}

export function ApprovalDetail({
  review,
  spaceId,
  canApprove,
  canComment,
  canEdit,
  canPublish,
  isRequester,
  onClose,
  onDecision,
  onEdit,
}: {
  review: PostReview;
  spaceId: number | string;
  canApprove: boolean;
  canComment: boolean;
  canEdit: boolean;
  canPublish: boolean;
  isRequester: boolean;
  onClose: () => void;
  onDecision: () => void;
  onEdit: (post: Post) => void;
}) {
  const post = review.post;
  const [feedback, setFeedback] = useState("");
  const [processing, setProcessing] = useState(false);
  const [issues, setIssues] = useState<string[]>([]);
  const pending = review.decision === null;
  const base = `/spaces/${spaceId}/reviews/${post?.id}`;

  const visit = (url: string, data: Record<string, string>, done?: () => void) => {
    return router.post(url, data, {
      preserveScroll: true,
      preserveState: true,
      only: ["selected", "reviews", "counts", "approval_waiting"],
      onStart: () => {
        setProcessing(true);
        setIssues([]);
      },
      onError: (errors) => {
        return setIssues(Object.values(errors));
      },
      onSuccess: () => {
        setFeedback("");
        done?.();
      },
      onFinish: () => {
        return setProcessing(false);
      },
    });
  };

  const approve = () => {
    return visit(`${base}/approve`, {}, onDecision);
  };

  const requestChanges = () => {
    return visit(`${base}/request-changes`, { comment: feedback }, onDecision);
  };

  const addNote = () => {
    return visit(`${base}/comments`, { body: feedback }, () => {
      return undefined;
    });
  };

  const withdraw = () => {
    return visit(`${base}/withdraw`, {}, onDecision);
  };

  if (!post) {
    return null;
  }

  const approveLabel = review.publish_now ? "Approve & publish now" : "Approve & schedule";

  return (
    <div className="flex h-full w-full flex-col bg-background">
      <header className="flex shrink-0 items-center gap-3 border-b px-4 py-3 sm:px-6">
        <Button
          variant="ghost"
          size="icon"
          className="size-8 shrink-0"
          aria-label="Back to approvals"
          onClick={onClose}
        >
          <ArrowLeftIcon className="size-4" />
        </Button>
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-2">
            <h1 className="text-base font-medium">Review submission</h1>
            <ReviewStatus review={review} />
          </div>
          <p className="mt-0.5 text-xs text-muted-foreground">
            Submitted by {review.requested_by?.name ?? "Unknown"}{" "}
            {relativeTime(review.requested_at)}
          </p>
        </div>
      </header>

      <div className="min-h-0 flex-1 overflow-y-auto">
        <div className="mx-auto flex w-full max-w-2xl flex-col gap-5 px-4 py-5 sm:px-6 sm:py-6">
          <PublishingIntent review={review} />
          <PostPreview post={post} />
          <Activity review={review} />
        </div>
      </div>

      <div className="shrink-0 border-t bg-background px-4 py-4 sm:px-6">
        <div className="mx-auto flex w-full max-w-2xl flex-col gap-3">
          {issues.length > 0 && (
            <div className="rounded-lg bg-destructive/10 px-3 py-2 text-sm text-destructive">
              {issues.join(" ")}
            </div>
          )}

          {pending && canComment && (
            <>
              <div className="flex flex-col gap-2">
                <div className="flex items-baseline gap-2 text-xs">
                  <label htmlFor="approval-comment" className="font-medium">
                    Comment
                  </label>
                  {canApprove && (
                    <span className="text-muted-foreground">Required to request changes</span>
                  )}
                </div>
                <Textarea
                  id="approval-comment"
                  value={feedback}
                  onChange={(event) => {
                    return setFeedback(event.target.value);
                  }}
                  placeholder="Write a comment…"
                  rows={3}
                  className="min-h-20 resize-y"
                />
              </div>
              <div className="flex items-center gap-2">
                <Button
                  variant="secondary"
                  size="sm"
                  className="ml-auto"
                  disabled={processing || feedback.trim() === ""}
                  onClick={addNote}
                >
                  <MessageSquareIcon /> Post comment
                </Button>
              </div>
            </>
          )}

          <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            {pending && canApprove && (
              <>
                <Button
                  variant="outline"
                  disabled={processing || feedback.trim() === ""}
                  onClick={requestChanges}
                >
                  <RotateCcwIcon /> Request changes
                </Button>

                {review.publish_now ? (
                  <AlertDialog>
                    <AlertDialogTrigger asChild>
                      <Button disabled={processing}>
                        <CheckCircle2Icon /> {approveLabel}
                      </Button>
                    </AlertDialogTrigger>
                    <AlertDialogContent>
                      <AlertDialogHeader>
                        <AlertDialogTitle>Publish this post now?</AlertDialogTitle>
                        <AlertDialogDescription>
                          Approving starts publishing to {post.account?.display_name}. This cannot
                          be recalled from Zilfu after the network accepts it.
                        </AlertDialogDescription>
                      </AlertDialogHeader>
                      <AlertDialogFooter>
                        <AlertDialogCancel>Keep reviewing</AlertDialogCancel>
                        <AlertDialogAction onClick={approve}>
                          Approve &amp; publish
                        </AlertDialogAction>
                      </AlertDialogFooter>
                    </AlertDialogContent>
                  </AlertDialog>
                ) : (
                  <Button disabled={processing} onClick={approve}>
                    <CheckCircle2Icon /> {approveLabel}
                  </Button>
                )}
              </>
            )}

            {pending && !canApprove && isRequester && (
              <Button variant="outline" disabled={processing} onClick={withdraw}>
                Withdraw to edit
              </Button>
            )}

            {review.decision === "changes_requested" && canEdit && (
              <Button
                onClick={() => {
                  return onEdit(post);
                }}
              >
                <RotateCcwIcon /> {canPublish ? "Edit post" : "Edit and resubmit"}
              </Button>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
