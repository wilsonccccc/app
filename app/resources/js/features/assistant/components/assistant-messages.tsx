import { getToolName, isToolUIPart } from "ai";
import { BanIcon, CheckIcon, LoaderCircleIcon, XIcon } from "lucide-react";
import { useEffect, useRef } from "react";
import { cn } from "@/shared/lib/utils";
import type { Account } from "@/shared/types";
import type { ChatMessage, PostToolInput } from "../types";
import { ConfirmPostCard } from "./confirm-post-card";

/** What each tool is doing, in the person's words rather than the tool's name. */
const TOOL_LABELS: Record<string, string> = {
  "list-spaces-tool": "Looking up your spaces",
  "list-accounts-tool": "Looking up your accounts",
  "list-slots-tool": "Checking your posting slots",
  "create-slots-tool": "Adding posting slots",
  "delete-slot-tool": "Removing a posting slot",
  "list-posts-tool": "Looking through your posts",
  "get-post-tool": "Opening a post",
  "create-posts-tool": "Creating posts",
  "list-account-analytics-tool": "Reading your analytics",
  "get-account-analytics-tool": "Reading your analytics",
  "list-account-posts-tool": "Reading how your posts performed",
};

type ToolPart = Extract<ChatMessage["parts"][number], { toolCallId: string }>;

function ToolRow({ part, settled }: { part: ToolPart; settled: boolean }) {
  const label = TOOL_LABELS[getToolName(part)] ?? "Working";
  const waiting = part.state === "approval-requested" || part.state === "approval-responded";

  const { Icon, text, tone } =
    part.state === "output-available"
      ? { Icon: CheckIcon, text: label, tone: "" }
      : part.state === "output-error"
        ? { Icon: XIcon, text: `${label} did not work`, tone: "text-destructive" }
        : part.state === "output-denied" || (settled && part.state === "approval-requested")
          ? { Icon: BanIcon, text: "Cancelled, nothing was posted", tone: "" }
          : settled && waiting
            ? // Confirmed, but the answer never came back: it may or may not exist.
              {
                Icon: XIcon,
                text: "Interrupted. Check your posts to see if it was created.",
                tone: "",
              }
            : settled
              ? { Icon: XIcon, text: `${label} was interrupted`, tone: "" }
              : { Icon: LoaderCircleIcon, text: label, tone: "animate-spin" };

  return (
    <p className="flex items-center gap-2 text-xs text-muted-foreground">
      <Icon aria-hidden className={cn("size-3.5 shrink-0", tone)} />
      <span>{text}</span>
    </p>
  );
}

function Media({ message }: { message: ChatMessage }) {
  const media = message.metadata?.media ?? [];

  if (media.length === 0) {
    return null;
  }

  return (
    <ul className="flex flex-wrap justify-end gap-2">
      {media.map((item) => {
        return (
          <li key={item.url}>
            {item.type === "image" ? (
              <img
                src={item.url}
                alt={item.name ?? "Attached image"}
                className="size-20 rounded-lg border object-cover"
              />
            ) : (
              <span className="flex h-20 items-center rounded-lg border px-3 text-xs text-muted-foreground">
                {item.name ?? "Attached video"}
              </span>
            )}
          </li>
        );
      })}
    </ul>
  );
}

function Message({
  message,
  latest,
  pending,
  accounts,
  timezone,
  spaceId,
  onDecide,
}: {
  message: ChatMessage;
  /** Whether this is the newest message: only there is a question still open. */
  latest: boolean;
  pending: boolean;
  accounts: Account[];
  timezone: string;
  spaceId: number | null;
  onDecide: (id: string, approved: boolean) => void;
}) {
  const mine = message.role === "user";

  return (
    <li className={cn("flex flex-col gap-2", mine ? "items-end" : "items-start")}>
      <Media message={message} />

      {message.parts.map((part, index) => {
        if (part.type === "text") {
          return (
            part.text !== "" && (
              <p
                key={index}
                className={cn(
                  "max-w-[85%] rounded-2xl px-4 py-2.5 text-sm break-words whitespace-pre-wrap",
                  mine ? "bg-primary text-primary-foreground" : "bg-muted",
                )}
              >
                {part.text}
              </p>
            )
          );
        }

        if (!isToolUIPart(part)) {
          return null;
        }

        // A card further up belongs to a turn the conversation has left behind:
        // answering it would send nothing, so it is shown as what it became.
        if (part.state === "approval-requested" && latest) {
          const approvalId = part.approval.id;

          return (
            <ConfirmPostCard
              key={part.toolCallId}
              input={part.input as PostToolInput}
              accounts={accounts}
              timezone={timezone}
              spaceId={spaceId}
              onDecide={(approved) => {
                return onDecide(approvalId, approved);
              }}
            />
          );
        }

        return <ToolRow key={part.toolCallId} part={part} settled={!latest || !pending} />;
      })}
    </li>
  );
}

export function AssistantMessages({
  messages,
  pending,
  error,
  accounts,
  timezone,
  spaceId,
  onDecide,
}: {
  messages: ChatMessage[];
  pending: boolean;
  error: string | null;
  accounts: Account[];
  timezone: string;
  spaceId: number | null;
  onDecide: (id: string, approved: boolean) => void;
}) {
  const end = useRef<HTMLDivElement>(null);

  // Follow the answer down the page as it is written.
  useEffect(() => {
    end.current?.scrollIntoView?.({ block: "end" });
  }, [messages, pending, error]);

  // Until the first part of the answer arrives there is nothing of it to show.
  const waiting = pending && messages[messages.length - 1]?.role === "user";

  return (
    <>
      <ul aria-live="polite" className="flex flex-col gap-5">
        {messages.map((message, index) => {
          return (
            <Message
              key={message.id}
              message={message}
              latest={index === messages.length - 1}
              pending={pending}
              accounts={accounts}
              timezone={timezone}
              spaceId={spaceId}
              onDecide={onDecide}
            />
          );
        })}
      </ul>
      {waiting && <p className="mt-5 text-sm text-muted-foreground">Thinking…</p>}
      {error && (
        <p role="alert" className="mt-5 text-sm text-destructive">
          {error}
        </p>
      )}
      <div ref={end} />
    </>
  );
}
