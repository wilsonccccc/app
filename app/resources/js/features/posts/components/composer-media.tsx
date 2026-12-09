import {
  closestCenter,
  DndContext,
  type DragEndEvent,
  KeyboardSensor,
  PointerSensor,
  useSensor,
  useSensors,
} from "@dnd-kit/core";
import {
  rectSortingStrategy,
  SortableContext,
  sortableKeyboardCoordinates,
  useSortable,
} from "@dnd-kit/sortable";
import { CSS } from "@dnd-kit/utilities";
import { Alert, AlertDescription, AlertTitle } from "@zilfu/ui/alert";
import { AlertTriangleIcon, GripHorizontalIcon, XIcon } from "lucide-react";
import { VideoPreview } from "@/components/video-preview";
import { useMediaImage } from "@/shared/hooks/use-media-image";
import { cn } from "@/shared/lib/utils";
import type { Media } from "@/shared/types";

/**
 * The attachments of the post being composed, laid out as a strip of thumbnails
 * inside the content box so the text and what ships with it read as one field.
 *
 * Their order is the order they publish in, so the strip is the control for it:
 * drag a thumbnail to move it. The whole tile is the handle — a grip on a 64px
 * square would cost more room than it earns — which is why the remove button
 * stops its own pointer and key events from reaching the drag listeners.
 */
export function ComposerMedia({
  media,
  issues,
  warnings,
  onRemove,
  onReorder,
}: {
  media: Media[];
  /** Why an attachment cannot be published, keyed by URL. Marks the tile it belongs to. */
  issues?: Record<string, string>;
  /**
   * Why an attachment will not publish to *some* of the selected networks,
   * keyed by URL. Marks its tile more gently: the post still goes out.
   */
  warnings?: Record<string, string>;
  /** Omitted on a post that can no longer be edited; the strip is then read-only. */
  onRemove?: (url: string) => void;
  onReorder?: (from: number, to: number) => void;
}) {
  const sortable = Boolean(onReorder) && media.length > 1;

  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
    useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
  );

  const onDragEnd = (event: DragEndEvent) => {
    const { active, over } = event;

    if (!over || active.id === over.id) {
      return;
    }

    const from = media.findIndex((m) => {
      return m.url === active.id;
    });

    const to = media.findIndex((m) => {
      return m.url === over.id;
    });

    if (from === -1 || to === -1) {
      return;
    }

    onReorder?.(from, to);
  };

  const thumbnails = media.map((m) => {
    return (
      <Thumbnail
        key={m.url}
        media={m}
        issue={issues?.[m.url]}
        warning={warnings?.[m.url]}
        sortable={sortable}
        onRemove={onRemove}
      />
    );
  });

  if (!sortable) {
    return <div className="flex flex-wrap gap-2">{thumbnails}</div>;
  }

  return (
    <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={onDragEnd}>
      <SortableContext
        items={media.map((m) => {
          return m.url;
        })}
        strategy={rectSortingStrategy}
      >
        <div className="flex flex-wrap gap-2">{thumbnails}</div>
      </SortableContext>
    </DndContext>
  );
}

/**
 * The reason an attachment cannot be published, said once for the whole strip.
 *
 * Deliberately an alert rather than a field error: it is not a correction to
 * something typed, it is the post being unsendable, and the submit button stays
 * disabled for as long as it shows.
 */
export function MediaIssueAlert({ issue }: { issue: string }) {
  return (
    <Alert variant="destructive">
      <AlertTriangleIcon />
      <AlertTitle>This media can't be published</AlertTitle>
      <AlertDescription>{issue}</AlertDescription>
    </Alert>
  );
}

/**
 * The same thing said about only some of the selected networks, and so said
 * quietly: the post is sendable, it will just go out one network short.
 *
 * Deliberately not the destructive alert above, which reads as a refusal and
 * sits over a disabled submit — this one leaves the button alone, so looking
 * like it does not would be a lie about what happens next.
 */
export function MediaWarningAlert({ warning }: { warning: string }) {
  return (
    <Alert>
      <AlertTriangleIcon />
      <AlertTitle>This media won't publish everywhere</AlertTitle>
      <AlertDescription>{warning}</AlertDescription>
    </Alert>
  );
}

function Thumbnail({
  media,
  issue,
  warning,
  sortable,
  onRemove,
}: {
  media: Media;
  issue?: string;
  warning?: string;
  sortable: boolean;
  onRemove?: (url: string) => void;
}) {
  const img = useMediaImage();

  const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({
    id: media.url,
    disabled: !sortable,
  });

  return (
    <div
      ref={setNodeRef}
      style={{ transform: CSS.Transform.toString(transform), transition }}
      className={cn(
        "group relative size-20 shrink-0 select-none",
        sortable && "cursor-grab touch-none active:cursor-grabbing",
        isDragging && "z-10 opacity-80",
      )}
      {...(sortable ? attributes : {})}
      {...(sortable ? listeners : {})}
      // The strip sits inside the content field, so a press here must not take
      // the caret out of it: dnd-kit's sensor works off pointerdown, while it is
      // mousedown's default that moves focus and starts a text selection. Left
      // in, the tile takes the keyboard — and the next space typed lifts the
      // thumbnail instead of reaching the post. Tab still reaches the tile, so
      // keyboard reordering is unaffected.
      onMouseDown={(e) => {
        if (!(e.target as HTMLElement).closest("button")) {
          e.preventDefault();
        }
      }}
      // Hovering anywhere on the tile explains it, rather than a target the size
      // of the badge — and the overlay below stays untouchable so the drag still
      // starts from the middle of the tile.
      title={issue ?? warning}
      aria-label={sortable ? `Drag to reorder ${media.name ?? "media"}` : undefined}
    >
      {/* Clips the media, not the tile: the grip below straddles the top edge. */}
      <div
        className={cn(
          "size-full overflow-hidden rounded-md border bg-muted",
          issue && "border-destructive ring-1 ring-destructive",
          // Marked, but not struck out: the attachment publishes everywhere
          // else, so it does not get the refusal's colours or its dimming.
          !issue && warning && "border-amber-500 ring-1 ring-amber-500",
        )}
      >
        {media.type === "video" ? (
          <VideoPreview src={media.url} className={cn(issue && "opacity-25")} />
        ) : (
          <img
            src={img(media.url, { width: 200 })}
            alt={media.alt ?? ""}
            loading="lazy"
            decoding="async"
            draggable={false}
            onError={(e) => {
              if (e.currentTarget.src !== media.url) {
                e.currentTarget.src = media.url;
              }
            }}
            className={cn("h-full w-full object-cover", issue && "opacity-25")}
          />
        )}
      </div>
      {sortable && (
        // Says the tile can be moved, in the tooltip's own colours since that is
        // what it is: a hint, shown on hover. Centred on the top edge, half over
        // the image and half over the gap, so it reads as a tab on the tile
        // rather than as something sitting on the picture. Decoration only —
        // the tile itself is the handle.
        <span
          aria-hidden
          className="pointer-events-none absolute top-0 left-1/2 z-10 flex -translate-x-1/2 -translate-y-1/2 items-center rounded-sm bg-foreground px-1 text-background opacity-0 transition-opacity group-hover:opacity-100"
        >
          <GripHorizontalIcon className="size-3" />
        </span>
      )}
      {issue && (
        // Over the middle of a faded thumbnail rather than tucked in a corner:
        // the reason is spelled out under the strip, so all this has to do is
        // make it obvious at a glance which tile is the problem. Untouchable, so
        // the tile underneath is still the drag handle.
        <span className="pointer-events-none absolute inset-0 z-10 flex items-center justify-center text-destructive">
          <AlertTriangleIcon className="size-8" strokeWidth={2.5} />
          <span className="sr-only">{issue}</span>
        </span>
      )}
      {onRemove && (
        <button
          type="button"
          onClick={() => {
            return onRemove(media.url);
          }}
          // The tile above carries the drag listeners; without these the button's
          // own pointer and key presses would start a drag instead of removing.
          onPointerDown={(e) => {
            return e.stopPropagation();
          }}
          onKeyDown={(e) => {
            return e.stopPropagation();
          }}
          className="absolute top-0.5 right-0.5 rounded-full bg-black/60 p-0.5 text-white opacity-0 transition-opacity group-hover:opacity-100 focus-visible:opacity-100"
        >
          <XIcon className="size-3" />
          <span className="sr-only">Remove {media.name ?? "media"}</span>
        </button>
      )}
    </div>
  );
}
