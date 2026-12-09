import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import {
  InputGroup,
  InputGroupAddon,
  InputGroupText,
  InputGroupTextarea,
} from "@zilfu/ui/input-group";
import { Select } from "@zilfu/ui/select";
import { ClockIcon, MessageSquareIcon, XIcon } from "lucide-react";
import { formatDateTime } from "@/shared/lib/dates";
import { replyCapableSocialsSentence } from "@/shared/platforms/capabilities";
import type { ScheduledComment } from "@/shared/types";
import {
  COMMENT_DELAY_OPTIONS,
  COMMENT_STATUS_LABEL,
  isScheduledCommentEditable,
} from "../domain/post-composer";

/**
 * The follow-up comment drafted alongside the post — the link that would have
 * cost the post its reach if it went in the body.
 *
 * The composer mounts this only once there is a comment to show — opened from
 * the post box's toolbar, drafted, or already on the post — so a post without
 * one carries no empty panel. A comment that has started publishing can no
 * longer be changed, so it renders as prose instead of a form.
 */
export function ComposerCommentField({
  onOpenChange,
  content,
  onContentChange,
  delayMinutes,
  onDelayChange,
  limit,
  existing = null,
  readOnly = false,
  isAppOwner = false,
  showNetworksNote = false,
  mark,
  onCancel,
}: {
  onOpenChange: (open: boolean) => void;
  content: string;
  onContentChange: (value: string) => void;
  delayMinutes: number;
  onDelayChange: (minutes: number) => void;
  /** The strictest limit across the networks this comment fans out to. */
  limit: number;
  existing?: ScheduledComment | null;
  readOnly?: boolean;
  isAppOwner?: boolean;
  /**
   * Whether to name the networks that take a follow-up comment. Worth saying
   * when the post fans out to a mixed selection and some of them will not get
   * one; noise when the post targets a single account that will.
   */
  showNetworksNote?: boolean;
  /** The banner line refusing this comment, when one does — marks the box. */
  mark?: string;
  /** Offered only while the existing comment can still be called back. */
  onCancel?: () => void;
}) {
  const locked = readOnly || (existing !== null && !isScheduledCommentEditable(existing.status));

  const delay = (
    <Select
      size="sm"
      align="end"
      aria-label="Publish the comment"
      value={String(delayMinutes)}
      onValueChange={(value) => {
        return onDelayChange(Number(value));
      }}
      className="h-7 px-2 text-xs"
      renderValue={(option) => {
        return (
          <>
            <ClockIcon className="size-3" />
            {option.label}
          </>
        );
      }}
      options={COMMENT_DELAY_OPTIONS.map((option) => {
        return { value: String(option.value), label: option.label };
      })}
    />
  );

  /**
   * A reply hanging off the post rather than a panel beside it: the connector
   * and indent say "this goes under your post", which is what a follow-up
   * comment is. It opens from the post box's own toolbar, so there is nothing
   * to find further down the form.
   */
  return (
    <div className="relative pl-7">
      <span
        aria-hidden
        // Reaches up through the form gap to the post box above it.
        className="absolute -top-4 left-3 h-[2.6rem] w-3 rounded-bl-md border-b border-l border-border"
      />
      <div className="flex flex-col gap-2 rounded-lg border bg-muted/20 p-3">
        <div className="flex items-center gap-2">
          <MessageSquareIcon className="size-3.5 text-muted-foreground" />
          <span className="text-sm font-medium">Follow-up comment</span>
          {existing && <Badge variant="secondary">{COMMENT_STATUS_LABEL[existing.status]}</Badge>}
          <div className="ml-auto flex items-center gap-1">
            {!locked && delay}
            {!locked && !existing && (
              <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                className="size-7 text-muted-foreground"
                aria-label="Remove follow-up comment"
                title="Remove follow-up comment"
                onClick={() => {
                  onContentChange("");
                  onOpenChange(false);
                }}
              >
                <XIcon className="size-3.5" />
              </Button>
            )}
          </div>
        </div>
        {locked ? (
          existing && (
            <>
              <p className="text-sm whitespace-pre-wrap text-muted-foreground">
                {existing.content}
              </p>
              <p className="text-xs text-muted-foreground">
                {existing.published_at
                  ? `Posted ${formatDateTime(existing.published_at)}`
                  : existing.scheduled_at
                    ? `Scheduled for ${formatDateTime(existing.scheduled_at)}`
                    : `Posts ${existing.delay_minutes} minutes after the post goes live`}
              </p>
            </>
          )
        ) : (
          <>
            <InputGroup className="bg-background">
              <InputGroupTextarea
                value={content}
                onChange={(e) => {
                  return onContentChange(e.target.value);
                }}
                placeholder="Add a comment with your link…"
                rows={2}
                maxLength={limit}
                autoFocus={!existing && content === ""}
                aria-invalid={mark !== undefined}
                aria-describedby={mark}
              />
              <InputGroupAddon align="block-end">
                <InputGroupText className="ml-auto tabular-nums">
                  {content.length} / {limit}
                </InputGroupText>
              </InputGroupAddon>
            </InputGroup>
            <p className="text-xs text-muted-foreground">
              Posted as a reply once your post is live.
              {showNetworksNote &&
                ` Only on ${replyCapableSocialsSentence({ isAppOwner })}; other accounts skip it.`}
            </p>
          </>
        )}
        {onCancel && (
          <Button
            type="button"
            variant="ghost"
            size="sm"
            className="self-start text-destructive hover:text-destructive"
            onClick={onCancel}
          >
            Cancel follow-up comment
          </Button>
        )}
      </div>
    </div>
  );
}
