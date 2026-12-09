import { X } from "lucide-react";
import { VideoPreview } from "@/components/video-preview";
import type { SessionItem } from "../types";

interface Props {
  items: SessionItem[];
  locked: boolean;
  onRemove: (url: string) => void;
}

export function UploadItemGrid({ items, locked, onRemove }: Props) {
  return (
    <div className="grid grid-cols-3 gap-3">
      {items.map((item, i) => {
        return (
          <div
            key={`${item.url}-${i}`}
            className="group relative overflow-hidden rounded-lg border border-neutral-200 bg-neutral-100 dark:border-neutral-800 dark:bg-neutral-900"
          >
            {item.type === "image" ? (
              <img src={item.url} alt="" className="aspect-square size-full object-cover" />
            ) : (
              <VideoPreview src={item.url} className="aspect-square" />
            )}
            {!locked && (
              <button
                type="button"
                onClick={() => {
                  return onRemove(item.url);
                }}
                aria-label="Remove"
                className="absolute top-1.5 right-1.5 inline-flex size-6 items-center justify-center rounded-full bg-black/70 text-white opacity-0 transition-opacity group-hover:opacity-100 hover:bg-black/85 focus:opacity-100"
              >
                <X className="size-3.5" />
              </button>
            )}
          </div>
        );
      })}
    </div>
  );
}
