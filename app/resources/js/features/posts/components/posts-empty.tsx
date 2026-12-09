import { Button } from "@zilfu/ui/button";
import {
  Empty,
  EmptyContent,
  EmptyDescription,
  EmptyHeader,
  EmptyMedia,
  EmptyTitle,
} from "@zilfu/ui/empty";
import {
  CircleCheckIcon,
  ClockIcon,
  FilePenIcon,
  Plus,
  SendIcon,
  type LucideIcon,
} from "lucide-react";
import { cn } from "@/shared/lib/utils";
import type { StatusTab } from "../types";

const EMPTY_COPY: Record<StatusTab, { title: string; description: string; icon: LucideIcon }> = {
  errors: {
    title: "Nothing failed",
    description: "Posts that could not be published will wait here for a retry.",
    icon: CircleCheckIcon,
  },
  queue: {
    title: "Nothing in the queue",
    description: "Scheduled posts line up here in the order they will go out.",
    icon: ClockIcon,
  },
  drafts: {
    title: "No drafts",
    description: "Save a post as a draft to come back and finish it later.",
    icon: FilePenIcon,
  },
  sent: {
    title: "Nothing published yet",
    description: "Published posts collect here, each with a link to where it went live.",
    icon: SendIcon,
  },
};

/** The feed and table share one empty state: what is missing is the tab's posts, not a view. */
export function PostsEmpty({
  tab,
  className,
  onCreate,
}: {
  tab: StatusTab;
  className?: string;
  onCreate?: () => void;
}) {
  const copy = EMPTY_COPY[tab];

  return (
    <Empty className={cn("border bg-muted/50", className)}>
      <EmptyHeader>
        <EmptyMedia variant="icon">
          <copy.icon />
        </EmptyMedia>
        <EmptyTitle>{copy.title}</EmptyTitle>
        <EmptyDescription>{copy.description}</EmptyDescription>
      </EmptyHeader>
      {onCreate && tab !== "errors" && (
        <EmptyContent>
          <Button size="sm" onClick={onCreate}>
            <Plus className="size-3.5" />
            New post
          </Button>
        </EmptyContent>
      )}
    </Empty>
  );
}
