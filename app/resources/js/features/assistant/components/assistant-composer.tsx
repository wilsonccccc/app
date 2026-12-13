import { Button } from "@zilfu/ui/button";
import { Textarea } from "@zilfu/ui/textarea";
import { ArrowUpIcon, PaperclipIcon, SquareIcon, XIcon } from "lucide-react";
import { useRef, useState } from "react";
import { toast } from "sonner";
import { useMediaUpload } from "@/shared/hooks/use-media-upload";
import type { ChatMedia } from "../types";

/** The same files the post composer takes, since these end up on a post. */
const ACCEPT = "image/jpeg,image/png,image/webp,video/mp4,video/quicktime";

/** The server takes no more on one message. */
export const MAX_ATTACHMENTS = 10;

export function AssistantComposer({
  pending,
  onSend,
  onStop,
}: {
  pending: boolean;
  onSend: (content: string, media: ChatMedia[]) => void;
  onStop: () => void;
}) {
  const [content, setContent] = useState("");
  const { media, uploading, upload, remove, reset } = useMediaUpload();
  const input = useRef<HTMLInputElement>(null);

  const canSend = content.trim() !== "" && !pending && !uploading;

  const submit = () => {
    if (!canSend) {
      return;
    }

    onSend(
      content.trim(),
      media.map((item) => {
        return { url: item.url, type: item.type === "video" ? "video" : "image", name: item.name };
      }),
    );
    setContent("");
    reset();
  };

  const attach = async (files: FileList | null) => {
    if (!files || files.length === 0) {
      return;
    }

    if (media.length + files.length > MAX_ATTACHMENTS) {
      toast.error(`You can attach up to ${MAX_ATTACHMENTS} files to a message`);

      return;
    }

    try {
      await upload(files);
    } catch {
      toast.error("Couldn't upload that file", {
        description: "Check that it is an image or a video and try again.",
      });
    }
  };

  return (
    <form
      className="flex flex-col gap-2 rounded-2xl border bg-background p-2 shadow-xs"
      onSubmit={(event) => {
        event.preventDefault();
        submit();
      }}
    >
      {media.length > 0 && (
        <ul className="flex flex-wrap gap-2 px-1 pt-1">
          {media.map((item) => {
            return (
              <li
                key={item.url}
                className="flex items-center gap-1 rounded-lg border py-1 pr-1 pl-2 text-xs"
              >
                <span className="max-w-40 truncate">{item.name ?? item.type}</span>
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  className="size-5"
                  aria-label={`Remove ${item.name ?? item.type}`}
                  onClick={() => {
                    return remove(item.url);
                  }}
                >
                  <XIcon className="size-3" />
                </Button>
              </li>
            );
          })}
        </ul>
      )}

      <Textarea
        value={content}
        rows={1}
        maxLength={4000}
        aria-label="Message"
        placeholder="Ask for a post, a schedule or your numbers…"
        className="max-h-48 min-h-10 resize-none border-0 shadow-none focus-visible:ring-0 dark:bg-transparent"
        onChange={(event) => {
          return setContent(event.target.value);
        }}
        onKeyDown={(event) => {
          // Enter sends, as in every chat; Shift+Enter is the new line.
          if (event.key === "Enter" && !event.shiftKey && !event.nativeEvent.isComposing) {
            event.preventDefault();
            submit();
          }
        }}
      />

      <div className="flex items-center justify-between">
        <input
          ref={input}
          type="file"
          hidden
          multiple
          accept={ACCEPT}
          onChange={(event) => {
            void attach(event.target.files);
            event.target.value = "";
          }}
        />
        <Button
          type="button"
          variant="ghost"
          size="sm"
          disabled={uploading || media.length >= MAX_ATTACHMENTS}
          onClick={() => {
            return input.current?.click();
          }}
        >
          <PaperclipIcon className="size-4" />
          {uploading ? "Uploading…" : "Attach"}
        </Button>

        {pending ? (
          <Button type="button" size="icon" aria-label="Stop" onClick={onStop}>
            <SquareIcon className="size-3.5" />
          </Button>
        ) : (
          <Button type="submit" size="icon" aria-label="Send" disabled={!canSend}>
            <ArrowUpIcon className="size-4" />
          </Button>
        )}
      </div>
    </form>
  );
}
