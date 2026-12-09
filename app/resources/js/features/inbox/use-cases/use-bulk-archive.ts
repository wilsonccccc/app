import { router } from "@inertiajs/react";
import { toast } from "sonner";
import { COUNT_PROPS } from "../domain/reload";
import { INBOX_STATUS } from "../domain/status";

/** How long an archive stays undoable. */
export const UNDO_DURATION_MS = 10_000;

/**
 * Archive or reopen a set of conversations in one request. The stored status is
 * `Archived`; the UI calls the action **Ignore** — see {@link INBOX_STATUS}.
 *
 * It is the scariest control on the page — the row vanishes and the pane closes
 * — so every archive offers an Undo rather than a confirm.
 */
export function useBulkArchive(spaceId: number) {
  const setStatus = (ids: number[], status: number, opts?: { onSuccess?: () => void }) => {
    router.patch(
      `/spaces/${spaceId}/inbox/bulk`,
      { ids, status },
      {
        preserveScroll: true,
        preserveState: true,
        // Partial visit: the redirect-back must carry the fresh list itself.
        // A full response re-defers `comments` (skeleton), and the automatic
        // deferred reload gets aborted by closeConversation's visit below,
        // stranding the skeleton until a manual refresh.
        only: ["comments", ...COUNT_PROPS],
        reset: ["comments"],
        onSuccess: opts?.onSuccess,
      },
    );
  };

  const bulkReopen = (ids: number[], opts?: { onSuccess?: () => void }) => {
    return setStatus(ids, INBOX_STATUS.Open, opts);
  };

  const bulkArchive = (ids: number[], opts?: { onSuccess?: () => void }) => {
    setStatus(ids, INBOX_STATUS.Archived, {
      onSuccess: () => {
        opts?.onSuccess?.();
        toast(ids.length === 1 ? "Conversation ignored." : `${ids.length} conversations ignored.`, {
          // Longer than the 4s default: this is the undo for a queue the user is
          // triaging, and re-finding an ignored conversation is a chore.
          duration: UNDO_DURATION_MS,
          action: {
            label: "Undo",
            onClick: () => {
              return bulkReopen(ids);
            },
          },
        });
      },
    });
  };

  return { bulkArchive, bulkReopen };
}
