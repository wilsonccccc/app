import { useCallback, useState } from "react";
import type { ScheduledComment } from "@/shared/types";
import { DEFAULT_COMMENT_DELAY_MINUTES } from "../domain/post-composer";

/**
 * The follow-up comment drafted alongside the post.
 *
 * Creating one starts blank and collapsed; editing a post that already carries
 * one starts seeded and expanded, so it is visible rather than hidden behind a
 * disclosure the reader has no reason to open.
 */
export function useComposerComment() {
  const [existing, setExisting] = useState<ScheduledComment | null>(null);
  const [content, setContent] = useState("");
  const [delayMinutes, setDelayMinutes] = useState<number>(DEFAULT_COMMENT_DELAY_MINUTES);
  const [open, setOpen] = useState(false);

  const reset = useCallback((comment: ScheduledComment | null) => {
    setExisting(comment);
    setContent(comment?.content ?? "");
    setDelayMinutes(comment?.delay_minutes ?? DEFAULT_COMMENT_DELAY_MINUTES);
    setOpen(Boolean(comment));
  }, []);

  return {
    existing,
    content,
    setContent,
    delayMinutes,
    setDelayMinutes,
    open,
    setOpen,
    reset,
    /** The trimmed body, or null when nothing was written. */
    draft: () => {
      const trimmed = content.trim();

      return trimmed === "" ? null : { content: trimmed, delay_minutes: delayMinutes };
    },
  };
}
