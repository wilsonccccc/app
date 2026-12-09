import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@zilfu/ui/empty";
import { Skeleton } from "@zilfu/ui/skeleton";
import { MessagesSquareIcon } from "lucide-react";
import { useSocials } from "@/shared/platforms/use-socials";
import type { InboxTab } from "../types";

const EMPTY_COPY: Record<InboxTab, { title: string; description: string }> = {
  unanswered: {
    title: "You're all caught up",
    description: "Nothing needs a reply right now.",
  },
  open: {
    title: "Nothing open",
    description: "New comments on your posts will show up here.",
  },
  archived: {
    title: "Nothing ignored yet",
    description: "Conversations you ignore will be kept here.",
  },
};

/** Copy is driven by the server's `supported` list so it can never drift. */
export function NoAccounts({ supported }: { supported: string[] }) {
  const { socials } = useSocials();

  const names = supported
    .map((id) => {
      return (
        socials.find((s) => {
          return s.id === id;
        })?.name ?? id
      );
    })
    .filter(Boolean);

  const list =
    names.length > 1
      ? `${names.slice(0, -1).join(", ")} or ${names.at(-1)}`
      : (names[0] ?? "a social");

  return (
    <Empty className="mt-2 flex-1 border bg-muted/50">
      <EmptyHeader>
        <EmptyMedia variant="icon">
          <MessagesSquareIcon />
        </EmptyMedia>
        <EmptyTitle>Reply to comments without leaving Zilfu</EmptyTitle>
        <EmptyDescription>
          Comments on your posts arrive here as whole conversations, so you can catch up and reply
          in one place. Connect a {list} account to get started.
        </EmptyDescription>
      </EmptyHeader>
    </Empty>
  );
}

export function EmptyList({ tab }: { tab: InboxTab }) {
  const copy = EMPTY_COPY[tab] ?? EMPTY_COPY.open;

  return (
    <Empty className="mt-2 flex-1 border bg-muted/50">
      <EmptyHeader>
        <EmptyMedia variant="icon">
          <MessagesSquareIcon />
        </EmptyMedia>
        <EmptyTitle>{copy.title}</EmptyTitle>
        <EmptyDescription>{copy.description}</EmptyDescription>
      </EmptyHeader>
    </Empty>
  );
}

export function InboxSkeleton({ rows = 5 }: { rows?: number }) {
  return (
    <div className="flex flex-col" role="status" aria-busy="true">
      <span className="sr-only">Loading conversations…</span>
      {Array.from({ length: rows }, (_, i) => {
        return (
          <div key={i} className="flex items-center gap-3 border-b px-3 py-2.5">
            <Skeleton className="size-4 shrink-0 rounded" />
            <Skeleton className="size-9 shrink-0 rounded-full" />
            <div className="flex flex-1 flex-col gap-2">
              <Skeleton className="h-3 w-28" />
              <Skeleton className="h-3 w-3/4" />
            </div>
          </div>
        );
      })}
    </div>
  );
}
