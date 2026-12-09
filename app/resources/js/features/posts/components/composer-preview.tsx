import { HeartIcon, MessageCircleIcon, Repeat2Icon, SendIcon } from "lucide-react";
import { AccountAvatar } from "@/components/account-avatar";
import { PLATFORMS } from "@/shared/platforms/registry";
import type { Account, Media } from "@/shared/types";

/**
 * Roughly how the post will read on one account: who it is from, the text as
 * that account will send it, and the attachments in order.
 *
 * Deliberately a generic social card rather than a copy of any network's UI —
 * each one renders a little differently, and imitating them pixel for pixel
 * would promise a precision this cannot keep.
 */
export function ComposerPreview({
  account,
  content,
  media,
}: {
  account: Account;
  content: string;
  media: Media[];
}) {
  const network =
    PLATFORMS.find((platform) => {
      return platform.id === account.social;
    })?.name ?? account.social;

  const shown = media.slice(0, 4);

  return (
    <div className="flex flex-col gap-2">
      <article
        aria-label={`Preview on ${network}`}
        className="flex flex-col gap-3 rounded-xl border bg-background p-4 shadow-xs"
      >
        <header className="flex items-center gap-2.5">
          <AccountAvatar
            social={account.social}
            src={account.avatar}
            name={account.display_name}
            size="md"
          />
          <div className="grid min-w-0 flex-1 leading-tight">
            <span className="truncate text-sm font-semibold">{account.display_name}</span>
            <span className="truncate text-xs text-muted-foreground">@{account.handler}</span>
          </div>
          <span className="text-xs text-muted-foreground">now</span>
        </header>

        {content.trim() === "" ? (
          <p className="text-sm text-muted-foreground italic">Your text will show here.</p>
        ) : (
          <p className="line-clamp-[14] text-sm whitespace-pre-wrap">{content}</p>
        )}

        {shown.length > 0 && (
          <div
            className={
              shown.length === 1
                ? "overflow-hidden rounded-lg border"
                : "grid grid-cols-2 gap-1 overflow-hidden rounded-lg border"
            }
          >
            {shown.map((item, index) => {
              return (
                <div
                  key={item.url}
                  className={
                    shown.length === 1
                      ? "relative aspect-[4/5] bg-muted"
                      : "relative aspect-square bg-muted"
                  }
                >
                  {item.type === "video" ? (
                    <video src={item.url} muted className="size-full object-cover" />
                  ) : (
                    <img src={item.url} alt="" className="size-full object-cover" />
                  )}
                  {index === shown.length - 1 && media.length > shown.length && (
                    <span className="absolute inset-0 flex items-center justify-center bg-black/50 text-lg font-semibold text-white">
                      +{media.length - shown.length}
                    </span>
                  )}
                </div>
              );
            })}
          </div>
        )}

        <footer aria-hidden className="flex items-center gap-5 text-muted-foreground">
          <HeartIcon className="size-4" />
          <MessageCircleIcon className="size-4" />
          <Repeat2Icon className="size-4" />
          <SendIcon className="ml-auto size-4" />
        </footer>
      </article>
    </div>
  );
}
