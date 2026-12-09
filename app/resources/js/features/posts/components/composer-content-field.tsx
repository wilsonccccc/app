import { Field, FieldLabel } from "@zilfu/ui/field";
import {
  InputGroup,
  InputGroupAddon,
  InputGroupButton,
  InputGroupText,
  InputGroupTextarea,
} from "@zilfu/ui/input-group";
import { ImageIcon, MessageSquarePlusIcon, RotateCcwIcon } from "lucide-react";
import type { ReactNode } from "react";
import { cn } from "@/shared/lib/utils";
import { characterCountForSocial } from "@/shared/platforms/capabilities";
import type { Media } from "@/shared/types";
import type { LinkPreview } from "../use-cases/use-link-preview";
import { ComposerMedia, MediaIssueAlert, MediaWarningAlert } from "./composer-media";
import { LinkPreviewCard, LinkPreviewSkeleton } from "./link-preview-card";

/**
 * The body of the post: the text, whatever is attached to it, and the card the
 * first link in it unfurls into.
 *
 * The link preview only shows while nothing is attached — the platforms drop
 * the unfurl the moment a post carries its own media, so showing both would
 * promise a card that never appears.
 */
export function ComposerContentField({
  label,
  value,
  onChange,
  placeholder = "What's on your mind?",
  rows = 4,
  autoFocus = false,
  readOnly = false,
  media,
  mediaIssues,
  mediaError,
  mediaWarnings,
  mediaWarning,
  onRemoveMedia,
  onReorderMedia,
  onAddMedia,
  uploading = false,
  linkPreview,
  mark,
  hint,
  social,
  limit,
  limitLabel,
  onAddComment,
  ariaLabel,
  header,
  onReset,
  grow = false,
}: {
  /** Omitted when something above (the version tabs) already heads the box. */
  label?: string;
  value: string;
  onChange: (value: string) => void;
  placeholder?: string;
  rows?: number;
  autoFocus?: boolean;
  readOnly?: boolean;
  media: Media[];
  /** Why an attachment cannot be published, keyed by URL — marks its tile. */
  mediaIssues?: Record<string, string>;
  /**
   * The client's own refusal about an attachment, printed under the strip.
   *
   * Deliberately not the server's `media` refusal, which goes to the banner
   * with everything else: this one is a pre-submit check that also disables the
   * submit button, so it has to be readable before there is anything to submit.
   */
  mediaError?: string;
  /** Why an attachment will not publish to some of the selected networks, keyed by URL. */
  mediaWarnings?: Record<string, string>;
  /**
   * The same, printed once under the strip. Unlike `mediaError` it leaves the
   * submit button alone — the post is sendable, it just goes out one network
   * short of what was selected.
   */
  mediaWarning?: string;
  onRemoveMedia?: (url: string) => void;
  onReorderMedia?: (from: number, to: number) => void;
  /** Omitted on a post that can no longer be edited; no Add media button then. */
  onAddMedia?: () => void;
  uploading?: boolean;
  linkPreview?: { loading: boolean; preview: LinkPreview | null };
  /** The banner line refusing this body, when one does — marks the box. */
  mark?: string;
  hint?: string;
  social?: string;
  /** The tightest limit the text has to fit, and the network it belongs to. */
  limit?: number;
  limitLabel?: string;
  /** Offered while no follow-up comment is open: starts one under the post. */
  onAddComment?: () => void;
  ariaLabel?: string;
  /** A row inside the box's top edge — the version tabs — heading the text. */
  header?: ReactNode;
  /** Offered on a customized account: back to the main post. */
  onReset?: () => void;
  /** Fill the height the form leaves: writing is the main job here. */
  grow?: boolean;
}) {
  const characterCount = characterCountForSocial(value, social);
  const overLimit = limit !== undefined && characterCount > limit;

  return (
    <Field data-invalid={mark !== undefined} className={cn(grow && "flex-1")}>
      {label && <FieldLabel>{label}</FieldLabel>}
      <InputGroup className={cn(grow && "flex-1")}>
        {header && (
          <InputGroupAddon align="block-start" className="gap-2 border-b pb-2">
            {header}
          </InputGroupAddon>
        )}
        <InputGroupTextarea
          value={value}
          onChange={(e) => {
            return onChange(e.target.value);
          }}
          placeholder={placeholder}
          rows={rows}
          className={cn(grow && "min-h-40 flex-1 resize-none")}
          readOnly={readOnly}
          autoFocus={autoFocus}
          aria-label={ariaLabel ?? (label ? undefined : "Main post")}
          aria-invalid={mark !== undefined}
          aria-describedby={mark}
        />
        {media.length === 0 && linkPreview?.loading && <LinkPreviewSkeleton />}
        {media.length === 0 && linkPreview?.preview && (
          <LinkPreviewCard preview={linkPreview.preview} />
        )}
        {media.length > 0 && (
          <InputGroupAddon align="block-end" className="cursor-default pt-3 pb-0">
            <ComposerMedia
              media={media}
              issues={mediaIssues}
              warnings={mediaWarnings}
              onRemove={onRemoveMedia}
              onReorder={onReorderMedia}
            />
          </InputGroupAddon>
        )}
        <InputGroupAddon align="block-end">
          {/* One look for every action in the strip — same ghost button,
              icon and one short word — with the full name kept for
              assistive tech, so the count always fits beside them. */}
          {onAddMedia && (
            <InputGroupButton
              type="button"
              variant="ghost"
              size="xs"
              aria-label="Add media"
              disabled={uploading}
              onClick={onAddMedia}
            >
              <ImageIcon />
              {uploading ? "Uploading…" : "Media"}
            </InputGroupButton>
          )}
          {onAddComment && (
            <InputGroupButton
              type="button"
              variant="ghost"
              size="xs"
              aria-label="Add follow-up comment"
              onClick={onAddComment}
            >
              <MessageSquarePlusIcon />
              Comment
            </InputGroupButton>
          )}
          {onReset && (
            <InputGroupButton
              type="button"
              variant="ghost"
              size="xs"
              aria-label="Reset to main post"
              title="Reset to main post"
              onClick={onReset}
            >
              <RotateCcwIcon />
              Reset
            </InputGroupButton>
          )}
          <InputGroupText
            className={cn(
              "ml-auto shrink-0 whitespace-nowrap tabular-nums",
              overLimit && "text-destructive",
            )}
            title={
              limitLabel
                ? `The tightest limit among the selected accounts: ${limitLabel}`
                : undefined
            }
          >
            {limit !== undefined
              ? `${characterCount} / ${limit}${limitLabel ? ` · ${limitLabel}` : ""}`
              : `${characterCount} characters`}
          </InputGroupText>
        </InputGroupAddon>
      </InputGroup>
      {mediaError && <MediaIssueAlert issue={mediaError} />}
      {/* Only when nothing is outright refused: a refusal is the more urgent
          of the two and already names an attachment, so stacking both would
          give the strip two alerts about the same media. */}
      {!mediaError && mediaWarning && <MediaWarningAlert warning={mediaWarning} />}
      {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
    </Field>
  );
}
