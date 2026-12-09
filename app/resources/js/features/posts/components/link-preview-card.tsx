import { Skeleton } from "@zilfu/ui/skeleton";
import { LinkIcon } from "lucide-react";
import { useState } from "react";
import { cn } from "@/shared/lib/utils";
import type { LinkPreview } from "../use-cases/use-link-preview";

/**
 * Both cards sit inside the composer's InputGroup, between the textarea and the
 * block-end addon, so they read as part of the field rather than as a sibling
 * of it. Three classes are load-bearing there: `self-stretch` because the group
 * centres its items once it flips to a column, `shrink-0` because
 * `overflow-hidden` zeroes a flex item's automatic minimum size — without it the
 * card collapses to its own border as soon as the column overflows — and `h-20`
 * because a card sized by its own text lets a long title or description outgrow
 * the thumbnail beside it.
 */
const SHELL =
  "mx-2.5 mb-1.5 flex h-20 shrink-0 self-stretch gap-3 overflow-hidden rounded-md border";

/** Fills the card's fixed height, so the crop never depends on the text. */
const THUMBNAIL = "h-full w-20 shrink-0";

export function LinkPreviewSkeleton() {
  return (
    <div className={SHELL}>
      <Skeleton className={cn(THUMBNAIL, "rounded-none")} />
      <div className="flex-1 space-y-2 self-center py-2 pr-3">
        <Skeleton className="h-3 w-20" />
        <Skeleton className="h-3.5 w-3/4" />
      </div>
    </div>
  );
}

/**
 * Read-only: the card mirrors what the platform will unfurl from the body, and
 * nothing here can change that. A control to remove it would have to suppress
 * the card on the published post to mean anything, which needs the metadata to
 * be sent at publish time first.
 */
export function LinkPreviewCard({ preview }: { preview: LinkPreview }) {
  const [imageBroken, setImageBroken] = useState(false);
  const showImage = preview.image !== null && !imageBroken;

  return (
    <div className={SHELL}>
      {showImage ? (
        <img
          src={preview.image ?? ""}
          alt=""
          loading="lazy"
          decoding="async"
          onError={() => {
            return setImageBroken(true);
          }}
          className={cn(THUMBNAIL, "object-cover")}
        />
      ) : (
        <div className={cn(THUMBNAIL, "flex items-center justify-center bg-muted")}>
          <LinkIcon className="size-4 text-muted-foreground" />
        </div>
      )}

      {/* Every line truncates: three fixed-height rows are what keep the card at h-20. */}
      <div className="min-w-0 flex-1 self-center py-2 pr-3">
        {preview.site_name && (
          <p className="truncate text-xs text-muted-foreground">{preview.site_name}</p>
        )}
        <p className="truncate text-sm font-medium">{preview.title ?? preview.url}</p>
        {preview.description && (
          <p className="truncate text-xs text-muted-foreground">{preview.description}</p>
        )}
      </div>
    </div>
  );
}
