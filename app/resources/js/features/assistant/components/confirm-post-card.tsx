import { Button } from "@zilfu/ui/button";
import { DateTime } from "luxon";
import type { Account } from "@/shared/types";
import type { PostToolInput } from "../types";

type MediaItem = { url: string; type: string };

/** The settings worth a plain name. Any other is shown under its own key. */
const SETTING_LABELS: Record<string, string> = {
  title: "Title",
  link: "Link",
  privacy_status: "Who can see it",
  privacy_level: "Who can see it",
  made_for_kids: "Made for kids",
  allow_comments: "Comments",
  allow_duet: "Duets",
  allow_stitch: "Stitches",
  branded_content: "Branded content",
  brand_organic: "Promotes your own brand",
  topic_tag: "Topic",
  post_type: "Post type",
  board_id: "Board",
  category_id: "Category",
  cover_image_url: "Cover image",
};

function settingValue(value: string | number | boolean | null): string {
  if (typeof value === "boolean") {
    return value ? "Yes" : "No";
  }

  return String(value).replaceAll("_", " ").toLowerCase();
}

function MediaList({ media }: { media: MediaItem[] }) {
  if (media.length === 0) {
    return null;
  }

  return (
    <ul className="flex flex-wrap gap-2">
      {media.map((file) => {
        return (
          <li key={file.url}>
            {file.type === "image" ? (
              <img
                src={file.url}
                alt="Attached image"
                className="size-16 rounded-md border object-cover"
              />
            ) : (
              <span className="flex h-16 items-center rounded-md border px-3 text-xs text-muted-foreground">
                Video
              </span>
            )}
          </li>
        );
      })}
    </ul>
  );
}

/**
 * The post the assistant wants to send, for the person to confirm.
 *
 * It is drawn from the tool call's own arguments, not from what the assistant
 * said about them, and it leaves nothing out: every reply in a thread, every
 * file and every setting is shown, because confirming is agreeing to all of it.
 */
export function ConfirmPostCard({
  input,
  accounts,
  timezone,
  spaceId,
  onDecide,
}: {
  input: PostToolInput;
  accounts: Account[];
  timezone: string;
  spaceId: number | null;
  onDecide: (approved: boolean) => void;
}) {
  const scheduled = typeof input.at === "number";

  const when = scheduled
    ? `${DateTime.fromMillis(input.at as number, { zone: timezone }).toLocaleString(DateTime.DATETIME_MED)} (${timezone})`
    : null;

  const elsewhere = input.space_id !== undefined && input.space_id !== spaceId;

  return (
    <section
      aria-label={scheduled ? "Confirm scheduling" : "Confirm publishing"}
      className="flex w-full max-w-[85%] flex-col gap-3 rounded-2xl border bg-background p-4"
    >
      <header className="flex flex-col gap-0.5">
        <h2 className="text-sm font-medium">
          {scheduled ? "Schedule this post?" : "Publish this post now?"}
        </h2>
        {when && <p className="text-xs text-muted-foreground">Goes out {when}</p>}
        {elsewhere && (
          <p className="text-xs font-medium text-destructive">
            This is for another space than the one you have open.
          </p>
        )}
      </header>

      <ul className="flex flex-col gap-3">
        {(input.items ?? []).map((item, index) => {
          const account = accounts.find((a) => {
            return a.id === item.account_id;
          });

          const settings = Object.entries(item.metadata ?? {}).filter(([, value]) => {
            return value !== null && value !== "";
          });

          return (
            <li key={index} className="flex flex-col gap-1.5 rounded-lg bg-muted p-3">
              <p className="text-xs font-medium text-muted-foreground">
                {account
                  ? `${account.display_name} · ${account.social}`
                  : `Account ${item.account_id} · ${item.social}`}
              </p>
              {item.main?.content && (
                <p className="text-sm break-words whitespace-pre-wrap">{item.main.content}</p>
              )}
              <MediaList media={item.main?.media ?? []} />

              {(item.children ?? []).length > 0 && (
                <ol
                  aria-label="Replies in the thread"
                  className="flex flex-col gap-2 border-l pl-3"
                >
                  {(item.children ?? []).map((reply, replyIndex) => {
                    return (
                      <li key={replyIndex} className="flex flex-col gap-1.5">
                        <p className="text-xs text-muted-foreground">Reply {replyIndex + 1}</p>
                        {reply.content && (
                          <p className="text-sm break-words whitespace-pre-wrap">{reply.content}</p>
                        )}
                        <MediaList media={reply.media ?? []} />
                      </li>
                    );
                  })}
                </ol>
              )}

              {settings.length > 0 && (
                <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 text-xs">
                  {settings.map(([key, value]) => {
                    return (
                      <div key={key} className="contents">
                        <dt className="text-muted-foreground">{SETTING_LABELS[key] ?? key}</dt>
                        <dd className="break-all">{settingValue(value)}</dd>
                      </div>
                    );
                  })}
                </dl>
              )}
            </li>
          );
        })}
      </ul>

      <div className="flex gap-2">
        <Button
          size="sm"
          onClick={() => {
            return onDecide(true);
          }}
        >
          {scheduled ? "Schedule" : "Publish"}
        </Button>
        <Button
          size="sm"
          variant="outline"
          onClick={() => {
            return onDecide(false);
          }}
        >
          Cancel
        </Button>
      </div>
    </section>
  );
}
