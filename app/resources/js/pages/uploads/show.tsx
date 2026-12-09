import { Head } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import {
  UploadCompletedBanner,
  UploadDropzone,
  UploadExpiredNotice,
  UploadItemGrid,
  useUploadSession,
} from "@/features/uploads";
import type { UploadSession } from "@/features/uploads";

interface Props {
  session: UploadSession;
}

export default function UploadsShow({ session }: Props) {
  const { items, completed, completing, error, uploading, locked, addFiles, removeItem, complete } =
    useUploadSession(session);

  return (
    <>
      <Head title="Upload media" />
      <div className="min-h-screen bg-neutral-50 px-4 py-12 dark:bg-neutral-950">
        <div className="mx-auto flex max-w-2xl flex-col gap-6">
          <header className="flex flex-col gap-1">
            <h1 className="text-2xl font-semibold tracking-tight">Upload media</h1>
            <p className="text-sm text-neutral-600 dark:text-neutral-400">
              Drag and drop images or videos below. When you're done, click
              <span className="font-medium"> Done </span>
              and tell your assistant you've finished.
            </p>
          </header>

          {session.is_expired && !completed && <UploadExpiredNotice />}

          {completed && <UploadCompletedBanner />}

          <UploadDropzone locked={locked} uploading={uploading} onFiles={addFiles} />

          {error && (
            <div className="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
              {error}
            </div>
          )}

          {items.length > 0 && (
            <UploadItemGrid items={items} locked={locked} onRemove={removeItem} />
          )}

          {!locked && (
            <div className="flex justify-end">
              <Button
                type="button"
                onClick={complete}
                disabled={items.length === 0 || completing || uploading}
              >
                {completing ? "Saving…" : "Done"}
              </Button>
            </div>
          )}
        </div>
      </div>
    </>
  );
}
