import { UploadCloud } from "lucide-react";
import { useRef, useState } from "react";
import { cn } from "@/shared/lib/utils";

const ACCEPT = "image/jpeg,image/png,image/webp,video/mp4,video/quicktime";

interface Props {
  locked: boolean;
  uploading: boolean;
  onFiles: (files: FileList | null) => void;
}

export function UploadDropzone({ locked, uploading, onFiles }: Props) {
  const inputRef = useRef<HTMLInputElement>(null);
  const [dragOver, setDragOver] = useState(false);

  return (
    <>
      {!locked && (
        <button
          type="button"
          disabled={uploading}
          onClick={() => {
            return inputRef.current?.click();
          }}
          onDragOver={(e) => {
            e.preventDefault();
            setDragOver(true);
          }}
          onDragLeave={() => {
            return setDragOver(false);
          }}
          onDrop={(e) => {
            e.preventDefault();
            setDragOver(false);
            onFiles(e.dataTransfer.files);
          }}
          className={cn(
            "flex flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-neutral-300 bg-white p-12 text-center text-sm text-neutral-600 transition-colors hover:border-neutral-400 hover:bg-neutral-50 disabled:cursor-not-allowed disabled:opacity-60 dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-400 dark:hover:bg-neutral-800",
            dragOver &&
              "border-neutral-900 bg-neutral-100 dark:border-neutral-200 dark:bg-neutral-800",
          )}
        >
          <UploadCloud className="size-8" />
          <span className="font-medium text-neutral-900 dark:text-neutral-100">
            {uploading ? "Uploading…" : "Drop files or click to browse"}
          </span>
          <span className="text-xs">JPEG, PNG, WebP, MP4, MOV</span>
        </button>
      )}

      <input
        ref={inputRef}
        type="file"
        multiple
        accept={ACCEPT}
        className="hidden"
        onChange={(e) => {
          return onFiles(e.target.files);
        }}
      />
    </>
  );
}
