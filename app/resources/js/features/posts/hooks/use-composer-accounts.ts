import { useCallback, useEffect, useRef, useState } from "react";
import { $fetch } from "@/shared/lib/api";
import type { Account } from "@/shared/types";
import { DEFAULT_METADATA, type PostMetadata } from "../domain/post-composer";

export type Board = { id: string; name: string };

/** How a composer seeds its per-account state when the sheet opens. */
export type AccountsSeed = {
  selectedIds: string[];
  /** Platform settings already on the post, keyed by account id. */
  metadata?: Record<string, PostMetadata>;
};

/**
 * Everything the composer tracks *per account*: which are selected, the
 * content each one overrides, its platform settings, whether its TikTok
 * disclosure is open, and the Pinterest boards it can pin to.
 *
 * All of it is keyed by account id even when there is only ever one account —
 * editing a single post is then just the one-key case of the same state, which
 * is what lets one composer serve both.
 */
export function useComposerAccounts(
  spaceId: number | string,
  accounts: Account[],
  /**
   * The selection to paint on the very first frame. The open-effect seeds it
   * again, but a composer mounted already open would otherwise paint one frame
   * with nothing selected before that effect runs.
   */
  initialSelectedIds: () => string[],
) {
  const [selectedIds, setSelectedIds] = useState<string[]>(initialSelectedIds);
  const [overrides, setOverrides] = useState<Record<string, string>>({});
  const [metadata, setMetadata] = useState<Record<string, PostMetadata>>({});
  const [disclosure, setDisclosure] = useState<Record<string, boolean>>({});
  const [boards, setBoards] = useState<Record<string, Board[]>>({});

  /**
   * The Pinterest accounts whose boards have already been asked for. Held in a
   * ref rather than read off `boards`, which would put the effect's own writes
   * in its dependencies.
   */
  const boardsRequested = useRef<Set<string>>(new Set());

  const reset = useCallback((seed: AccountsSeed) => {
    setSelectedIds(seed.selectedIds);
    setOverrides({});
    setMetadata(seed.metadata ?? {});
    setDisclosure(
      Object.fromEntries(
        Object.entries(seed.metadata ?? {}).map(([id, meta]) => {
          return [id, meta.branded_content || meta.brand_organic];
        }),
      ),
    );
    setBoards({});
    boardsRequested.current = new Set();
  }, []);

  const resetOverride = useCallback((id: string) => {
    return setOverrides((current) => {
      const next = { ...current };

      delete next[id];

      return next;
    });
  }, []);

  /**
   * Flip one account in or out of the post, reporting which way it went so the
   * caller can react — the composer takes its shape-refusal banner down when
   * an account is added, since the refusal was about a selection that no
   * longer stands.
   *
   * A deselected account's override goes with it: re-selecting starts from the
   * shared content again rather than resurrecting an edit already thrown away.
   */
  const toggle = useCallback(
    (id: string) => {
      const removed = selectedIds.includes(id);

      setSelectedIds(
        removed
          ? selectedIds.filter((value) => {
              return value !== id;
            })
          : [...selectedIds, id],
      );

      if (removed) {
        resetOverride(id);
      }

      return { removed };
    },
    [selectedIds, resetOverride],
  );

  /**
   * Replace the whole selection at once — "Select all" and "Select none".
   * One state write rather than a loop of toggles, which would each read the
   * same stale selection and overwrite one another. Dropped accounts lose
   * their overrides, as a single toggle-off does.
   */
  const select = useCallback(
    (ids: string[]) => {
      for (const id of selectedIds) {
        if (!ids.includes(id)) {
          resetOverride(id);
        }
      }

      setSelectedIds(ids);

      return {
        added: ids.some((id) => {
          return !selectedIds.includes(id);
        }),
      };
    },
    [selectedIds, resetOverride],
  );

  const setOverride = useCallback((id: string, value: string) => {
    return setOverrides((current) => {
      return { ...current, [id]: value };
    });
  }, []);

  const updateMeta = useCallback((id: string, fn: (previous: PostMetadata) => PostMetadata) => {
    return setMetadata((current) => {
      return { ...current, [id]: fn(current[id] ?? DEFAULT_METADATA) };
    });
  }, []);

  const patchMeta = useCallback(
    (id: string, patch: Partial<PostMetadata>) => {
      return updateMeta(id, (previous) => {
        return { ...previous, ...patch };
      });
    },
    [updateMeta],
  );

  const setDisclosureFor = useCallback(
    (id: string, checked: boolean) => {
      setDisclosure((current) => {
        return { ...current, [id]: checked };
      });

      // Closing the disclosure retracts what it declared; leaving the flags set
      // would send a paid-partnership post nobody ticked.
      if (!checked) {
        patchMeta(id, { branded_content: false, brand_organic: false });
      }
    },
    [patchMeta],
  );

  /**
   * Pinterest cannot pin without a board, so every selected Pinterest account
   * fetches its own and seeds the first one — a board the writer never chose
   * beats a save refused for a field they never saw.
   *
   * Once each. The effect runs on every selection change, and asking for the
   * whole selection each time re-issued requests already answered — in a space
   * with three Pinterest accounts, switching an unrelated account off cost
   * three more calls whose responses then raced the writer's own board choice
   * back through `setMetadata`. A failure forgets the account again, so the
   * next selection change is still free to retry it.
   */
  useEffect(() => {
    selectedIds
      .map((id) => {
        return accounts.find((account) => {
          return String(account.id) === id;
        });
      })
      .filter((account): account is Account => {
        return !!account && account.social === "pinterest";
      })
      .filter((account) => {
        return !boardsRequested.current.has(String(account.id));
      })
      .forEach((account) => {
        const id = String(account.id);

        boardsRequested.current.add(id);

        $fetch<{ data: Board[] }>(`/spaces/${spaceId}/accounts/${account.id}/boards`)
          .then((json) => {
            setBoards((current) => {
              return { ...current, [id]: json.data };
            });

            if (json.data.length === 0) {
              return;
            }

            setMetadata((current) => {
              const meta = current[id] ?? DEFAULT_METADATA;

              return meta.board_id
                ? current
                : { ...current, [id]: { ...meta, board_id: json.data[0].id } };
            });
          })
          .catch(() => {
            boardsRequested.current.delete(id);
            setBoards((current) => {
              return { ...current, [id]: [] };
            });
          });
      });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [selectedIds]);

  return {
    selectedIds,
    overrides,
    metadata,
    disclosure,
    boards,
    reset,
    toggle,
    select,
    setOverride,
    resetOverride,
    updateMeta,
    patchMeta,
    setDisclosure: setDisclosureFor,
    metaFor: (id: string) => {
      return metadata[id] ?? DEFAULT_METADATA;
    },
  };
}
