import { useForm } from "@inertiajs/react";
import { useMemo, useRef } from "react";
import type { Account } from "@/shared/types";
import {
  type ComposerErrors,
  composerErrorsFromForm,
  type ComposerRefusalKey,
} from "../domain/composer-errors";
import type { ComposerDraft } from "../domain/post-composer";

/**
 * The form's own shape, which is only ever the skeleton: `transform` builds the
 * payload that actually goes out. Per-account `metadata` and the follow-up
 * `comment` are deliberately absent — Inertia types form data down to values it
 * can serialize, and an open `Record<string, unknown>` is not one of them.
 */
type CreatePostForm = {
  space_id: number | string;
  is_draft: boolean;
  at: number | undefined;
  items: {
    account_id: string;
    social: string;
    main: { content: string; media: { url: string; type: string }[] };
  }[];
};

/**
 * Creating a post: one Inertia submit that fans the draft out across every
 * selected account.
 *
 * The form's own `data` stays a bare skeleton — the composer holds the text and
 * the selection, and `transform` assembles the payload at submit time. That
 * keeps the shared content one piece of state instead of a value threaded
 * through an items array that only exists to be rebuilt anyway.
 */
export function useCreatePost({
  spaceId,
  onDone,
}: {
  spaceId: number | string;
  onDone: () => void;
}) {
  const form = useForm<CreatePostForm>({
    space_id: spaceId,
    is_draft: false,
    at: undefined,
    items: [],
  });

  /**
   * The roster the payload in flight was built from, in payload order.
   *
   * Laravel keys a fan-out refusal by position, so reading those positions
   * against the *current* selection is what let a refusal about one account
   * re-attach itself to another the moment the writer changed their mind.
   * Kept in a ref because it is not state anything renders — it is a record of
   * what was sent, and it is written before the request goes out.
   */
  const submitted = useRef<Account[]>([]);

  const raw = form.errors as Record<string, string>;

  /**
   * Memoised on the bag itself, because the composer memoises on *this*.
   * Re-deriving it every render handed PostComposer a new `issues` array each
   * time, so its `visibleComposerIssues` and `composerMarks` memos never hit
   * and every keystroke re-derived the marks and re-rendered the account column
   * and every network settings section behind them.
   *
   * `submitted` is a ref on purpose — it is written before the request goes out
   * and is not state anything renders — so the bag changing is the only thing
   * that can change the result.
   */
  const errors = useMemo(() => {
    return composerErrorsFromForm(raw, submitted.current, "create");
  }, [raw]);

  /**
   * Take the whole banner down.
   *
   * Whole, rather than the keys the edit is thought to touch: `clearErrors`
   * matches field names exactly, so the narrow version missed
   * App\Rules\YouTubePostShape's `items.N.social` messages entirely and the
   * banner stood there insisting the post had no video while the writer looked
   * at the video they had just attached. Guarded so an empty bag does not set
   * state on every keystroke.
   */
  const clearErrors = () => {
    if (Object.keys(raw).length > 0) {
      form.clearErrors();
    }
  };

  const submit = (draft: ComposerDraft) => {
    submitted.current = draft.items.map(({ account }) => {
      return account;
    });

    form.transform(() => {
      return {
        space_id: spaceId,
        is_draft: draft.mode === "draft",
        at: draft.at,
        ...(draft.comment ? { comment: draft.comment } : {}),
        items: draft.items.map(({ account, content, metadata }) => {
          return {
            account_id: String(account.id),
            social: account.social,
            main: { content, media: draft.media },
            ...(Object.keys(metadata).length > 0 && { metadata }),
          };
        }),
      };
    });

    form.post(`/spaces/${spaceId}/posts`, {
      onSuccess: () => {
        form.reset();
        onDone();
      },
    });
  };

  return {
    errors: errors satisfies ComposerErrors,
    processing: form.processing,
    clearErrors,
    reset: () => {
      return form.reset();
    },
    /**
     * A refusal the composer makes itself, keyed like the server's so it lands
     * in the same banner and marks the same control.
     */
    refuse: (message: string, key: ComposerRefusalKey = "items") => {
      return form.setError(key, message);
    },
    submit,
  };
}
