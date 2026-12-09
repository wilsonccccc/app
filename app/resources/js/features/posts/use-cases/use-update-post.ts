import { router } from "@inertiajs/react";
import * as Sentry from "@sentry/react";
import { useCallback, useState } from "react";
import { $fetch } from "@/shared/lib/api";
import type { Post, ScheduledComment } from "@/shared/types";
import {
  type ComposerErrors,
  composerErrorsFromForm,
  composerErrorsFromResponse,
  composerIssueId,
  composerIssuesFromMessages,
  type ComposerRefusalKey,
  type ComposerStage,
  NO_COMPOSER_ERRORS,
} from "../domain/composer-errors";
import { type ComposerDraft, ownsMetadata, scheduledCommentAction } from "../domain/post-composer";

/**
 * Updating a single post.
 *
 * Unlike creating one this goes out over `$fetch` rather than through Inertia,
 * because a save is really up to four calls — the post, the approval it may
 * need, and the follow-up comment it may gain, change or lose — and only the
 * first of them can carry a form.
 */
export function useUpdatePost({
  spaceId,
  onDone,
}: {
  spaceId: number | string;
  onDone: () => void;
}) {
  const [processing, setProcessing] = useState(false);
  const [errors, setErrors] = useState<ComposerErrors>(NO_COMPOSER_ERRORS);

  const clearErrors = useCallback(() => {
    return setErrors((current) => {
      return current.issues.length === 0 ? current : NO_COMPOSER_ERRORS;
    });
  }, []);

  /**
   * A refusal the composer makes itself. Keyed like the server's and sorted by
   * the same normaliser, so it reads and marks identically whichever path the
   * writer is on.
   */
  const refuse = useCallback((message: string, key: ComposerRefusalKey = "items") => {
    return setErrors(composerErrorsFromForm({ [key]: message }, [], "edit"));
  }, []);

  /**
   * Refusals from a surface that submits on its own — the approval thread —
   * gathered into the same banner. They carry no field: the controls they are
   * about belong to the review panel, and one of their keys collides with the
   * post's own follow-up comment.
   */
  const report = useCallback((messages: string[]) => {
    return setErrors(composerIssuesFromMessages(messages, "edit"));
  }, []);

  const submit = async ({
    post,
    draft,
    canPublish,
    goesToApproval,
    existingComment,
  }: {
    post: Post;
    draft: ComposerDraft;
    canPublish: boolean;
    goesToApproval: boolean;
    existingComment: ScheduledComment | null;
  }) => {
    const item = draft.items[0];

    if (!item) {
      return;
    }

    setProcessing(true);
    setErrors(NO_COMPOSER_ERRORS);

    /**
     * Which call is in flight. The post endpoint and the comment endpoint both
     * call the body `content`, so without this a rejected follow-up comment
     * would mark the post body and leave the comment box looking fine.
     */
    let stage: ComposerStage = "post";

    /**
     * Whether the post itself already landed. Nothing here rolls back, so a
     * refusal from the approval or the comment leaves an edit that is live
     * while the sheet still reads like the save failed — and without this the
     * list and the calendar behind it would keep rendering the old content
     * until something else happened to reload them.
     */
    let saved = false;

    try {
      const body: Record<string, unknown> = { content: item.content, media: draft.media };

      // Non-publishers edit content only: omitting is_draft/at leaves the post's
      // draft/scheduled state untouched, so a scheduled post stays scheduled.
      if (canPublish) {
        body.is_draft = draft.mode === "draft";
        body.at = draft.at;
      }

      /**
       * Sent whenever the platform has a settings surface, empty bag included.
       *
       * Api\PostController replaces the settings when the key is present and
       * leaves them alone when it is absent, so omitting an empty one made the
       * last setting on a network unclearable: blank a Threads topic tag and
       * the stored one survived the save and came back when the sheet reopened.
       * An empty bag clears them.
       *
       * Only the settings. What publishing wrote in the same column — the error
       * the sheet reads back on a failed post, the permalink, the platform id —
       * is kept by the controller, since nothing here has any business blanking
       * it. Still omitted for a platform with no settings at all, where the bag
       * would only ever be empty.
       */
      if (ownsMetadata(item.account)) {
        body.metadata = item.metadata;
      }

      await $fetch(`/spaces/${spaceId}/posts/${post.id}`, { method: "PUT", body });

      saved = true;

      if (goesToApproval) {
        await $fetch(`/spaces/${spaceId}/reviews/submit`, {
          method: "POST",
          body: { post_id: post.id, at: draft.at ?? null },
        });
      }

      stage = "comment";

      await syncComment({ spaceId, postId: post.id, existingComment, draft });

      onDone();
    } catch (error) {
      const parsed = composerErrorsFromResponse(error, {
        submitted: [item.account],
        stage,
        scope: "edit",
      });

      // A network drop, a 500, or a 422 whose bag came back empty: nothing here
      // can explain it, so it goes to Sentry and the writer gets a plain
      // sentence. Letting it escape left them looking at a dialog that had
      // quietly done nothing.
      if (parsed === null) {
        Sentry.captureException(error);
        setErrors({
          issues: [
            {
              id: composerIssueId("edit", 0),
              message: "Something went wrong saving this post. Try again in a moment.",
              accountIds: [],
            },
          ],
        });

        return;
      }

      setErrors(parsed);
    } finally {
      if (saved) {
        router.reload({ only: ["posts", "counts"] });
      }

      setProcessing(false);
    }
  };

  /**
   * Call back a follow-up comment on its own, without touching the post.
   *
   * Offered inside the comment box rather than as a save: someone deleting the
   * comment they scheduled has not necessarily finished editing the post, and
   * making them save to drop it would publish edits they were not done with.
   *
   * Answers whether it went through. A cancel can be refused — the comment may
   * have started publishing between the sheet opening and the click, and the
   * button is offered on a teammate's comment too — and an unhandled rejection
   * there left the sheet frozen open with the comment still listed and nothing
   * said.
   */
  const cancelComment = useCallback(
    async (commentId: number) => {
      try {
        await $fetch(`/spaces/${spaceId}/comments/${commentId}`, { method: "DELETE" });
      } catch (error) {
        const parsed = composerErrorsFromResponse(error, { stage: "comment", scope: "edit" });

        if (parsed === null) {
          Sentry.captureException(error);
          setErrors({
            issues: [
              {
                id: composerIssueId("edit", 0),
                message: "Something went wrong cancelling this comment. Try again in a moment.",
                field: "comment",
                accountIds: [],
              },
            ],
          });

          return false;
        }

        setErrors(parsed);

        return false;
      }

      router.reload({ only: ["posts", "counts"] });

      return true;
    },
    [spaceId],
  );

  return { errors, processing, clearErrors, refuse, report, submit, cancelComment };
}

/** Issue whatever request the comment ladder decided on, if any. */
async function syncComment({
  spaceId,
  postId,
  existingComment,
  draft,
}: {
  spaceId: number | string;
  postId: number;
  existingComment: ScheduledComment | null;
  draft: ComposerDraft;
}) {
  const action = scheduledCommentAction(existingComment, draft.comment);

  if (action === "none") {
    return;
  }

  if (action === "create") {
    await $fetch(`/spaces/${spaceId}/posts/${postId}/comment`, {
      method: "POST",
      body: draft.comment,
    });

    return;
  }

  const url = `/spaces/${spaceId}/comments/${existingComment!.id}`;

  if (action === "delete") {
    await $fetch(url, { method: "DELETE" });

    return;
  }

  await $fetch(url, { method: "PUT", body: draft.comment });
}
