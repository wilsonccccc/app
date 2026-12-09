import { Alert, AlertDescription } from "@zilfu/ui/alert";
import { Button } from "@zilfu/ui/button";
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@zilfu/ui/empty";
import {
  Sheet,
  SheetClose,
  SheetContent,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from "@zilfu/ui/sheet";
import { Skeleton } from "@zilfu/ui/skeleton";
import {
  AlertTriangleIcon,
  CheckIcon,
  ImageIcon,
  Loader2Icon,
  PlayIcon,
  Trash2Icon,
  UploadIcon,
  XIcon,
} from "lucide-react";
import { memo, useCallback, useEffect, useRef, useState } from "react";
import { VideoPreview } from "@/components/video-preview";
import { useConfirmation } from "@/shared/hooks/use-confirmation";
import { useMediaImage } from "@/shared/hooks/use-media-image";
import { useMediaLimits } from "@/shared/hooks/use-media-issues";
import { presignAndUpload } from "@/shared/hooks/use-media-upload";
import { $fetch } from "@/shared/lib/api";
import { uploadIssue } from "@/shared/lib/media-limits";
import { cn } from "@/shared/lib/utils";
import type { Media } from "@/shared/types";

const ACCEPT = "image/jpeg,image/png,image/webp,video/mp4,video/quicktime";
const ACCEPT_TYPES = ACCEPT.split(",");

/**
 * A rejected upload answers with Laravel's validation shape, whose `message`
 * is already the sentence we wrote server-side. Anything else was a transport
 * failure and gets a plain retry prompt.
 */
function uploadErrorMessage(error: unknown): string {
  const message = (error as { data?: { message?: string } })?.data?.message;

  return typeof message === "string" && message !== ""
    ? message
    : "That upload didn't go through. Please try again.";
}

function deleteErrorMessage(error: unknown): string {
  const message = (error as { data?: { message?: string } })?.data?.message;

  return typeof message === "string" && message !== ""
    ? message
    : "That media couldn't be deleted. Please try again.";
}

type Paginated<T> = { data: T[]; links: { next: string | null } };

function fileNameFromUrl(url: string): string {
  return decodeURIComponent(url.split("/").pop()?.split("?")[0] ?? "");
}

function splitFileName(name: string): { base: string; ext: string } {
  const dot = name.lastIndexOf(".");

  if (dot <= 0) {
    return { base: name, ext: "" };
  }

  return { base: name.slice(0, dot), ext: name.slice(dot + 1).toUpperCase() };
}

interface Props {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  spaceId: number | string;
  /** Media already chosen on the post, pre-selected when the picker opens. */
  value: Media[];
  /** URLs already backed by a saved post, which must survive library deletion. */
  persistedMediaUrls?: string[];
  onSelect: (media: Media[]) => void;
}

const MediaTile = memo(function MediaTile({
  item,
  isSelected,
  isDeleting,
  deleteDisabled,
  onToggle,
  onDelete,
}: {
  item: Media;
  isSelected: boolean;
  isDeleting: boolean;
  deleteDisabled: boolean;
  onToggle: (item: Media) => void;
  onDelete: (item: Media) => void;
}) {
  const img = useMediaImage();
  const name = item.name || fileNameFromUrl(item.url);
  const { base, ext } = splitFileName(name);
  const dimensions = item.width && item.height ? `${item.width}×${item.height}` : "";
  const meta = [ext, dimensions].filter(Boolean).join(" · ");

  return (
    <div className="group relative aspect-square w-full">
      <button
        type="button"
        aria-pressed={isSelected}
        disabled={isDeleting}
        onClick={() => {
          return onToggle(item);
        }}
        title={name}
        className="relative block h-full w-full overflow-hidden rounded-lg bg-muted text-left outline-none focus-visible:z-10 focus-visible:ring-3 focus-visible:ring-ring/50 disabled:opacity-60"
      >
        {item.type === "video" ? (
          <VideoPreview src={item.url} showBadge={false} />
        ) : (
          <img
            src={img(item.url, { width: 400 })}
            alt={item.alt ?? ""}
            loading="lazy"
            decoding="async"
            draggable={false}
            onError={(e) => {
              if (e.currentTarget.src !== item.url) {
                e.currentTarget.src = item.url;
              }
            }}
            className="h-full w-full object-cover"
          />
        )}

        {/* The name rides the picture rather than sitting under it, so a row reads
          as squares of the same size. The scrim is what keeps it legible over a
          light image. */}
        <span className="pointer-events-none absolute inset-x-0 bottom-0 block bg-gradient-to-t from-black/80 via-black/40 to-transparent px-2 pt-8 pb-1.5">
          <span className="block truncate text-[11px] font-medium text-white">{base}</span>
          {meta && (
            <span className="block truncate text-[10px] text-white/70 tabular-nums">{meta}</span>
          )}
        </span>

        {item.type === "video" && (
          <span className="absolute top-1.5 right-10 flex h-5 w-5 items-center justify-center rounded-full bg-black/60 text-white">
            <PlayIcon className="h-2.5 w-2.5 fill-current" />
          </span>
        )}

        <span
          className={cn(
            "absolute top-1.5 left-1.5 flex h-5 w-5 items-center justify-center rounded-full transition-opacity",
            isSelected
              ? "bg-primary text-primary-foreground shadow-sm"
              : "border-[1.5px] border-white/90 bg-black/20 opacity-0 shadow-sm group-hover:opacity-100 group-focus-within:opacity-100",
          )}
        >
          {isSelected && <CheckIcon className="h-3 w-3" strokeWidth={3} />}
        </span>

        {isSelected && (
          <span className="pointer-events-none absolute inset-0 rounded-[inherit] bg-primary/20 ring-3 ring-primary ring-inset" />
        )}
      </button>

      <button
        type="button"
        disabled={deleteDisabled}
        onClick={() => {
          return onDelete(item);
        }}
        title={`Delete ${name}`}
        className="absolute top-1.5 right-1.5 z-20 flex size-7 items-center justify-center rounded-full bg-black/65 text-white shadow-sm transition-colors hover:bg-destructive focus-visible:bg-destructive focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
      >
        {isDeleting ? (
          <Loader2Icon className="size-3.5 animate-spin" />
        ) : (
          <Trash2Icon className="size-3.5" />
        )}
        <span className="sr-only">Delete {name}</span>
      </button>
    </div>
  );
});

export function MediaPickerDialog({
  open,
  onOpenChange,
  spaceId,
  value,
  persistedMediaUrls = [],
  onSelect,
}: Props) {
  const fileInputRef = useRef<HTMLInputElement>(null);
  const { confirm: confirmDelete } = useConfirmation();
  const [library, setLibrary] = useState<Media[]>([]);
  const [nextPage, setNextPage] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [uploading, setUploading] = useState(false);
  const [deletingId, setDeletingId] = useState<number | null>(null);
  const [dragging, setDragging] = useState(false);
  const [selected, setSelected] = useState<Record<string, Media>>({});
  const [error, setError] = useState<string | null>(null);
  const limits = useMediaLimits();

  const loadPage = useCallback(async (url: string, append: boolean) => {
    setLoading(true);
    try {
      const res = await $fetch<Paginated<Media>>(url);

      setLibrary((prev) => {
        return append ? [...prev, ...res.data] : res.data;
      });
      setNextPage(res.links.next);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (!open) {
      return;
    }

    setSelected(
      Object.fromEntries(
        value.map((m) => {
          return [m.url, m];
        }),
      ),
    );
    setLibrary([]);
    setNextPage(null);
    setDragging(false);
    loadPage(`/spaces/${spaceId}/media`, false);
    // `value` is read as the initial selection on open only; re-running on
    // every parent media change would wipe in-picker edits.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, spaceId, loadPage]);

  const toggle = useCallback((item: Media) => {
    setSelected((prev) => {
      const next = { ...prev };

      if (next[item.url]) {
        delete next[item.url];
      } else {
        next[item.url] = item;
      }

      return next;
    });
  }, []);

  const deleteMedia = async (item: Media) => {
    if (deletingId !== null) {
      return;
    }

    const isUnsavedSelection =
      Boolean(selected[item.url]) && !persistedMediaUrls.includes(item.url);

    const confirmed = await confirmDelete({
      message: "Delete this media?",
      description: isUnsavedSelection
        ? "It will be removed from your library and the current draft. Existing posts using it won't be changed."
        : "It will be removed from your library. Existing posts using it won't be changed.",
      confirmLabel: "Delete",
      destructive: true,
    });

    if (!confirmed) {
      return;
    }

    setError(null);
    setDeletingId(item.id);

    try {
      await $fetch(`/spaces/${spaceId}/media/${item.id}`, { method: "DELETE" });
      setLibrary((prev) => {
        return prev.filter((media) => {
          return media.id !== item.id;
        });
      });

      if (isUnsavedSelection) {
        setSelected((prev) => {
          const next = { ...prev };

          delete next[item.url];

          return next;
        });

        if (
          value.some((media) => {
            return media.url === item.url;
          })
        ) {
          onSelect(
            value.filter((media) => {
              return media.url !== item.url;
            }),
          );
        }
      }
    } catch (deleteError) {
      setError(deleteErrorMessage(deleteError));
    } finally {
      setDeletingId(null);
    }
  };

  const uploadFiles = async (files: File[]) => {
    if (files.length === 0) {
      return;
    }

    // Refused here rather than after the transfer. The sign endpoint refuses the
    // same file for the same reason, off the same shared limits, so this only
    // saves the round trip — and the upload behind it.
    const tooLarge = files
      .map((file) => {
        return uploadIssue(file, limits);
      })
      .find(Boolean);

    if (tooLarge) {
      setError(tooLarge);

      return;
    }

    setError(null);
    setUploading(true);
    try {
      const ingested = await Promise.all(
        files.map(async (file) => {
          const mime = file.type;
          const sign = await presignAndUpload(file, "/media/sign");

          return $fetch<{ data: Media }>(`/spaces/${spaceId}/media`, {
            method: "POST",
            body: {
              url: sign.url,
              mime,
              type: mime.startsWith("video/") ? "video" : "image",
              name: file.name,
            },
          }).then((r) => {
            return r.data;
          });
        }),
      );

      setLibrary((prev) => {
        return [...ingested, ...prev];
      });
      setSelected((prev) => {
        const next = { ...prev };

        for (const item of ingested) {
          next[item.url] = item;
        }

        return next;
      });
    } catch (e) {
      // Without this the upload fails in silence: the spinner stops and the file
      // simply never appears, which reads as the app losing it.
      setError(uploadErrorMessage(e));
    } finally {
      setUploading(false);
    }
  };

  const onFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const files = Array.from(e.target.files ?? []);

    e.target.value = "";
    uploadFiles(files);
  };

  const onDrop = (e: React.DragEvent) => {
    e.preventDefault();
    setDragging(false);
    if (uploading) {
      return;
    }

    uploadFiles(
      Array.from(e.dataTransfer.files).filter((f) => {
        return ACCEPT_TYPES.includes(f.type);
      }),
    );
  };

  const selectedList = Object.values(selected);

  const confirm = () => {
    onSelect(selectedList);
    onOpenChange(false);
  };

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent
        side="left"
        showCloseButton={false}
        aria-describedby={undefined}
        className="flex flex-col gap-0 p-0 data-[side=left]:w-full data-[side=left]:sm:max-w-2xl"
      >
        <SheetHeader className="flex-row items-center justify-between border-b px-6 py-2.5">
          <SheetTitle>Add media</SheetTitle>
          <SheetClose asChild>
            <Button type="button" variant="ghost" size="icon-sm" className="-mr-2">
              <XIcon />
              <span className="sr-only">Close</span>
            </Button>
          </SheetClose>
        </SheetHeader>

        <div className="min-h-0 flex-1 overflow-y-auto px-6 py-4">
          {loading && library.length === 0 ? (
            <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
              {Array.from({ length: 12 }).map((_, i) => {
                return <Skeleton key={i} className="aspect-square rounded-lg" />;
              })}
            </div>
          ) : library.length === 0 ? (
            <Empty className="py-10">
              <EmptyHeader>
                <EmptyMedia variant="icon">
                  <ImageIcon />
                </EmptyMedia>
                <EmptyTitle>No media yet</EmptyTitle>
                <EmptyDescription>
                  Upload an image or video below to start building your workspace library.
                </EmptyDescription>
              </EmptyHeader>
            </Empty>
          ) : (
            <>
              <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                {library.map((item) => {
                  return (
                    <MediaTile
                      key={item.url}
                      item={item}
                      isSelected={Boolean(selected[item.url])}
                      isDeleting={deletingId === item.id}
                      deleteDisabled={deletingId !== null}
                      onToggle={toggle}
                      onDelete={deleteMedia}
                    />
                  );
                })}
              </div>
              {nextPage && (
                <div className="mt-4 flex justify-center">
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={loading}
                    onClick={() => {
                      return loadPage(nextPage, true);
                    }}
                  >
                    {loading && <Loader2Icon className="animate-spin" />}
                    Load more
                  </Button>
                </div>
              )}
            </>
          )}
        </div>

        <div className="border-t px-6 pt-4">
          <input
            ref={fileInputRef}
            type="file"
            accept={ACCEPT}
            multiple
            className="hidden"
            onChange={onFileChange}
          />
          <button
            type="button"
            disabled={uploading}
            onClick={() => {
              return fileInputRef.current?.click();
            }}
            onDragOver={(e) => {
              e.preventDefault();
              if (!uploading) {
                setDragging(true);
              }
            }}
            onDragLeave={() => {
              return setDragging(false);
            }}
            onDrop={onDrop}
            className={cn(
              "flex h-24 w-full flex-col items-center justify-center gap-1.5 rounded-lg border border-dashed text-muted-foreground transition-colors hover:border-muted-foreground/50 hover:text-foreground disabled:opacity-60",
              dragging && "border-primary bg-primary/5 text-foreground",
            )}
          >
            {uploading ? (
              <Loader2Icon className="h-5 w-5 animate-spin" />
            ) : (
              <UploadIcon className="h-5 w-5" />
            )}
            <span className="text-sm font-medium">
              {uploading ? "Uploading…" : "Drag & drop or click to upload"}
            </span>
            <span className="text-xs">JPEG, PNG, WebP, MP4, or MOV</span>
          </button>
          {error && (
            <Alert variant="destructive" className="mt-3">
              <AlertTriangleIcon />
              <AlertDescription>{error}</AlertDescription>
            </Alert>
          )}
        </div>

        <SheetFooter className="px-6 py-4">
          <Button type="button" onClick={confirm} disabled={selectedList.length === 0}>
            {selectedList.length === 0
              ? "Select media"
              : `Add ${selectedList.length} ${selectedList.length === 1 ? "item" : "items"}`}
          </Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}
