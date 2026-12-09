import { usePage } from "@inertiajs/react";
import { Alert, AlertDescription, AlertTitle } from "@zilfu/ui/alert";
import { Button } from "@zilfu/ui/button";
import { SheetFooter } from "@zilfu/ui/sheet";
import { AlertTriangleIcon, Trash2Icon } from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import { useFormSubmission } from "@/shared/hooks/use-form-submission";
import { useMediaIssues } from "@/shared/hooks/use-media-issues";
import { useMediaUpload } from "@/shared/hooks/use-media-upload";
import { formatDateTime } from "@/shared/lib/dates";
import {
  characterCountForSocial,
  characterLimitForSocial,
  commentLimitAcrossSocials,
  supportsScheduledComment,
} from "@/shared/platforms/capabilities";
import { useSocials } from "@/shared/platforms/use-socials";
import type { Account, Post, Slot, Space } from "@/shared/types";
import { composerMarks, visibleComposerIssues } from "../domain/composer-errors";
import {
  type ComposerDraft,
  composerSubmitLabel,
  DEFAULT_METADATA,
  isScheduledCommentEditable,
  metadataForAccount,
  metadataFromPost,
  ownsMetadata,
} from "../domain/post-composer";
import { useComposerAccounts } from "../hooks/use-composer-accounts";
import { useComposerComment } from "../hooks/use-composer-comment";
import { type ScheduleSeed, useComposerSchedule } from "../hooks/use-composer-schedule";
import { useCreatePost } from "../use-cases/use-create-post";
import { useLinkPreview } from "../use-cases/use-link-preview";
import { useUpdatePost } from "../use-cases/use-update-post";
import {
  ALL_CHANNELS,
  type ChannelCheck,
  ComposerAccountCard,
  ComposerAccountPicker,
  ComposerPreviewColumn,
} from "./composer-accounts";
import { ComposerCommentField } from "./composer-comment-field";
import { ComposerContentField } from "./composer-content-field";
import { ComposerDetails } from "./composer-details";
import { ComposerRequestedChanges } from "./composer-review";
import { ComposerSendButton } from "./composer-schedule-fields";
import { ComposerIssues, ComposerSheet, ComposerSheetPlaceholder } from "./composer-sheet";
import { MediaPickerDialog } from "./media-picker-dialog";
import { NetworkSettings } from "./post-network-settings";

type ComposerCommon = {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  space: Space;
  canPublish?: boolean;
  onSuccess?: () => void;
};

/**
 * The two intents take different props, and the `?: never` arms are what say
 * so out loud: a creation has no post to read back, and an editor has no
 * roster to fan out to. Without them `intent` would be a label the type system
 * ignored, and passing an editor a list of accounts would compile.
 */
export type PostComposerProps = ComposerCommon &
  (
    | {
        intent: "create";
        /** The roster the account picker lists. */
        accounts: Account[];
        /** The calendar cell the composer was opened from. */
        initialSlot?: { slot: Slot; date: Date } | null;
        post?: never;
        readOnly?: never;
        canDelete?: never;
        onDelete?: never;
      }
    | {
        intent: "edit";
        /** The post being worked on, or null while none is selected. */
        post: Post | null;
        /** Read the post back — and review it — without changing it. */
        readOnly?: boolean;
        /** Whether the current member may permanently delete this post. */
        canDelete?: boolean;
        /** Runs the shared confirmed-delete flow for this post. */
        onDelete?: (post: Post) => void;
        accounts?: never;
        initialSlot?: never;
      }
  );

/**
 * The post composer, in all three of its shapes: writing a new post across
 * several accounts, editing one that exists, and reading one back with its
 * approval thread.
 *
 * They are one component because they are one form — the same body, the same
 * attachments, the same follow-up comment, the same schedule. What genuinely
 * differs is narrow: creating a post picks its accounts and fans out, editing
 * one is fixed to the account it already belongs to, and only an existing post
 * can carry a review. Everything else below is shared, and the pieces it is
 * built from live in their own files so each stays readable on its own.
 */
export function PostComposer({
  intent,
  open,
  onOpenChange,
  space,
  canPublish = true,
  onSuccess,
  accounts,
  initialSlot,
  post = null,
  readOnly = false,
  canDelete = false,
  onDelete,
}: PostComposerProps) {
  const creating = intent === "create";

  const { auth } = usePage().props;
  const isAppOwner = Boolean(auth.user?.is_app_owner);
  const { socials } = useSocials();
  const [mediaPickerOpen, setMediaPickerOpen] = useState(false);
  const [content, setContent] = useState("");
  const [channel, setChannel] = useState<string>(ALL_CHANNELS);

  const account = post?.account ?? null;

  /** Everyone this composer can address: a whole roster, or the one post's account. */
  const roster = useMemo(() => {
    return creating ? (accounts ?? []) : account ? [account] : [];
  }, [creating, accounts, account]);

  // Everything the picker lists.
  const activeAccounts = useMemo(() => {
    return roster.filter((a) => {
      return a.is_active;
    });
  }, [roster]);

  // Posting to every connected account is the common case, so the composer
  // opens with all of them on and unwanted ones get switched off — the reverse
  // of picking them one by one on every post.
  //
  // Only the ones that can actually publish, though: `is_active` does not mean
  // connected. A revoked account still carries `is_active: true` — only
  // `disconnected_at` marks it dead — so defaulting on the flag alone would aim
  // every new post at connections that fail at publish, silently. They stay
  // listed and pickable by hand: the roster is where a reconnection gets
  // explained, and hiding them here would only puzzle.
  //
  // The reverse no longer holds either. `is_active: false` now means parked —
  // either the plan lapsed and AccountParker took the account back, or the owner
  // switched it off in the roster — and `activeAccounts` above already drops
  // those from the picker entirely, because there is nothing to fix per-post.
  const publishableAccounts = useMemo(() => {
    return activeAccounts.filter((a) => {
      return !a.disconnected_at;
    });
  }, [activeAccounts]);

  // A member without publish rights still schedules their own drafts; saving
  // then routes the post into approval instead of going live.
  const editingDraft = post ? String(post.status) === "3" : false;
  const canChooseSchedule = creating || canPublish || editingDraft;

  /** The moment a fresh composer aims at: the slot it was opened from, or now. */
  const openedAt = () => {
    if (!initialSlot) {
      return new Date();
    }

    const target = new Date(initialSlot.date);
    const [hours, minutes] = initialSlot.slot.time.split(":").map(Number);

    target.setHours(hours, minutes, 0, 0);

    return target;
  };

  /** How the schedule reads for whatever this composer was opened on. */
  const scheduleSeed = (): ScheduleSeed => {
    return creating
      ? { mode: "schedule", at: openedAt() }
      : {
          mode: editingDraft || !canChooseSchedule ? "draft" : "schedule",
          at: post?.scheduled_at ? new Date(post.scheduled_at) : undefined,
        };
  };

  const media = useMediaUpload();
  const schedule = useComposerSchedule(space.id, scheduleSeed);
  const comment = useComposerComment();

  const perAccount = useComposerAccounts(space.id, roster, () => {
    return creating
      ? publishableAccounts.map((a) => {
          return String(a.id);
        })
      : account
        ? [String(account.id)]
        : [];
  });

  const finish = () => {
    onOpenChange(false);
    media.reset();

    // A post that went out leaves nothing behind it. The seeding effect would
    // clear this on the next open anyway, but only if the sheet actually
    // closes — and a composer still showing text it has already published is
    // the one state worth never being one ignored callback away from.
    if (creating) {
      setContent("");
    }

    onSuccess?.();
  };

  const create = useCreatePost({ spaceId: space.id, onDone: finish });
  const update = useUpdatePost({ spaceId: space.id, onDone: finish });

  const submission = creating ? create : update;

  /**
   * A refusal about an account the writer has since deselected is no longer
   * about anything — the payload it was keyed to is not the payload the next
   * submit will send. Filtering here rather than clearing on toggle is what
   * makes that self-healing: issues belonging to no account in particular,
   * including every key the composer did not anticipate, always stand.
   */
  const issues = useMemo(() => {
    return visibleComposerIssues(submission.errors.issues, perAccount.selectedIds);
  }, [submission.errors.issues, perAccount.selectedIds]);

  /** Which control each refusal marks. The sentences stay in the banner. */
  const marks = useMemo(() => {
    return composerMarks(issues);
  }, [issues]);

  /**
   * A refusal about the follow-up comment opens the section holding it, so the
   * control the banner is pointing at is on screen.
   *
   * Opened rather than held open: deriving the disclosure's `open` from the
   * mark meant the writer's click closed it and the next render reopened it,
   * with no way to put the section away until the banner cleared. The mark's
   * id is stable while the refusal stands, so this fires once per refusal.
   */
  const commentMark = marks.any.comment;
  const openComment = comment.setOpen;

  useEffect(() => {
    if (commentMark !== undefined) {
      openComment(true);
    }
  }, [commentMark, openComment]);

  /**
   * Take the banner down when the writer starts answering it.
   *
   * The list describes a payload that no longer exists the moment anything in
   * it changes, and a banner still insisting the post has no title while the
   * title sits in the field above it is worse than no banner at all. The next
   * submit brings back whatever is still true.
   */
  const clearIssues = submission.clearErrors;

  const linkPreview = useLinkPreview(content);

  const selectedAccounts = perAccount.selectedIds
    .map((id) => {
      return roster.find((a) => {
        return String(a.id) === id;
      });
    })
    .filter((a): a is Account => {
      return Boolean(a);
    });

  const selectedSocials = new Set(
    selectedAccounts.map((a) => {
      return a.social;
    }),
  );

  const contentSocial = selectedSocials.has("x") ? "x" : account?.social;

  /**
   * The tightest character limit among the selected accounts, so the one box
   * everyone shares warns where the text will actually break — a bare count
   * said nothing until an override further right turned red.
   */
  const strictest = selectedAccounts
    .map((selected) => {
      return {
        social: selected.social,
        limit: characterLimitForSocial(selected.social, media.media),
      };
    })
    .filter((entry): entry is { social: string; limit: number } => {
      return entry.limit !== undefined;
    })
    .toSorted((left, right) => {
      return left.limit - right.limit;
    })[0];

  const strictestName = strictest
    ? (socials.find((platform) => {
        return platform.id === strictest.social;
      })?.name ?? strictest.social)
    : undefined;

  // Judged against the networks actually selected: the video ceilings differ,
  // and the strictest of the selection is what one shared file has to clear.
  // Shape is the one rule not every network applies, so it can come back as a
  // warning instead — refused by Instagram alone, the post still goes out to
  // the rest, and only a selection that is entirely Instagram blocks submit.
  const {
    issues: mediaIssues,
    firstIssue: mediaIssue,
    warnings: mediaWarnings,
    firstWarning: mediaWarning,
  } = useMediaIssues(media.media, [...selectedSocials]);

  // A non-publisher saving anything other than a draft routes the post into approval.
  const goesToApproval = !canPublish && canChooseSchedule && schedule.mode !== "draft";

  // Gated on the platform only, deliberately. A connection can be missing the
  // comment permission, but that is a transient state cured by reconnecting,
  // and explaining it here means maintaining the same message on every surface
  // that touches comments. The Accounts panel and the sidebar carry that signal
  // instead; a comment scheduled on a connection that has lost it fails at
  // publish, and the failure records itself so those surfaces light up.
  const commentEligible = selectedAccounts.filter((a) => {
    return supportsScheduledComment(a.social, { isAppOwner });
  });

  const canScheduleComment =
    commentEligible.length > 0 && (creating || comment.existing !== null || !readOnly);

  /**
   * Which version the editor shows. Tabs only exist for a fan-out; a tab whose
   * account was deselected falls back to the main post rather than editing
   * text that will never be sent.
   */
  const fanOut = creating && selectedAccounts.length > 1;
  const activeChannel = fanOut && perAccount.selectedIds.includes(channel) ? channel : ALL_CHANNELS;

  const channelAccount =
    activeChannel === ALL_CHANNELS
      ? null
      : (selectedAccounts.find((selected) => {
          return String(selected.id) === activeChannel;
        }) ?? null);

  const channelId = channelAccount ? String(channelAccount.id) : null;
  const channelCustomized = channelId !== null && channelId in perAccount.overrides;

  /**
   * Whose platform settings sit under the editor while creating: the open
   * tab's account, or the only one selected. Asked of the domain, and
   * load-bearing — a required setting (a YouTube title) with no control on
   * screen would leave the writer no way past the refusal.
   */
  const settingsAccount = creating
    ? fanOut
      ? channelAccount
      : (selectedAccounts[0] ?? null)
    : null;

  /**
   * Every selected account's readiness, worked out once for the tab dots and
   * the checklist beside the preview: a refusal first, then text over the
   * limit, then a required setting still empty, then customized, then fine.
   */
  const checks: ChannelCheck[] = selectedAccounts.map((selected) => {
    const id = String(selected.id);
    const text = perAccount.overrides[id] ?? content;
    const limit = characterLimitForSocial(selected.social, media.media);
    const count = characterCountForSocial(text, selected.social);
    const meta = perAccount.metaFor(id);
    const usage = limit !== undefined ? `${count} / ${limit}` : `${count} characters`;

    const refused = Object.values(marks.byAccount[id] ?? {}).some((entry) => {
      return entry !== undefined;
    });

    const missing =
      selected.social === "pinterest" && meta.board_id === ""
        ? "Needs a board"
        : selected.social === "youtube" && meta.title.trim() === ""
          ? "Needs a video title"
          : null;

    if (refused) {
      return {
        account: selected,
        state: "refused",
        detail: "Has a problem — see the banner above",
      };
    }

    if (limit !== undefined && count > limit) {
      return { account: selected, state: "long", detail: `Too long · ${usage}` };
    }

    if (missing) {
      return { account: selected, state: "setup", detail: missing };
    }

    if (id in perAccount.overrides) {
      return { account: selected, state: "custom", detail: `Customized · ${usage}` };
    }

    return { account: selected, state: "ok", detail: `Main post · ${usage}` };
  });

  /** Mounted only with something to show: opened, drafted, or already on the post. */
  const showComment = comment.open || comment.existing !== null || comment.content.trim() !== "";

  // One body fans out to every selected account, so it must fit the tightest limit.
  const commentLimit = commentLimitAcrossSocials(
    commentEligible.map((a) => {
      return a.social;
    }),
  );

  /**
   * The live preview beside the editor, in every shape of the composer — a
   * new post, an edit, a read-back — so the three are one layout. Never keyed
   * to the selection: keyed to it, ticking an account widened the whole sheet
   * under the cursor. An empty selection gets a placeholder instead.
   */
  const showColumn = true;

  const onPickMedia = (next: Parameters<typeof media.initialize>[0]) => {
    clearIssues();
    media.initialize(next);
  };

  /**
   * Adding an account can only invalidate the refusals on screen — they were
   * judged against a roster this is not. Removing one needs no clearing: its
   * refusals filter themselves out above, and the ones about the accounts that
   * stayed are still true.
   */
  const onToggleAccount = (id: string) => {
    const { removed } = perAccount.toggle(id);

    if (!removed) {
      clearIssues();
    }
  };

  useEffect(() => {
    if (!open || (!creating && !post)) {
      return;
    }

    create.clearErrors();
    create.reset();
    update.clearErrors();

    setContent(creating ? "" : (post?.content ?? ""));
    setChannel(ALL_CHANNELS);
    media.initialize(creating ? [] : (post?.media ?? []));
    comment.reset(creating ? null : (post?.scheduled_comments?.[0] ?? null));

    if (creating) {
      perAccount.reset({
        selectedIds: publishableAccounts.map((a) => {
          return String(a.id);
        }),
      });

      schedule.reset(scheduleSeed());

      return;
    }

    if (!post || !post.account) {
      return;
    }

    perAccount.reset({
      selectedIds: [String(post.account.id)],
      metadata: { [String(post.account.id)]: metadataFromPost(post.metadata) },
    });

    schedule.reset(scheduleSeed());
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, post?.id]);

  const draft = (): ComposerDraft => {
    return {
      mode: schedule.mode,
      at: schedule.computeAt(),
      media: media.media.map((m) => {
        return { url: m.url, type: m.type };
      }),
      /**
       * A comment already on the post is always carried, even when the composer
       * would not offer to write one — an owner-only network opened by someone
       * else hides the whole section, and sending null there would read as "the
       * writer cleared it" and delete a comment nobody touched.
       */
      comment: canScheduleComment || comment.existing !== null ? comment.draft() : null,
      items: selectedAccounts.map((selected) => {
        const id = String(selected.id);

        return {
          account: selected,
          content: perAccount.overrides[id] ?? content,
          metadata: metadataForAccount(selected, perAccount.metaFor(id), media.media),
        };
      }),
    };
  };

  const submit = async () => {
    const mode = schedule.mode;

    // Read-only inputs still trigger form submit on Enter; never persist from view mode.
    if (readOnly) {
      return;
    }

    // A new save answers to what it sends now; refusals about the last
    // attempt no longer apply.
    clearIssues();

    /**
     * A "when" that was asked for and never answered. The server cannot refuse
     * this — a non-draft with no `at` is publish-now by definition — so leaving
     * it to the server means the post goes out to every selected account
     * immediately, under a button that said "Schedule".
     */
    if (mode !== "draft" && schedule.issue) {
      submission.refuse(schedule.issue, "at");

      return;
    }

    if (creating) {
      if (perAccount.selectedIds.length === 0) {
        create.refuse("Select at least one account.");

        return;
      }

      create.submit(draft());

      return;
    }

    if (!post || !account) {
      return;
    }

    await update.submit({
      post,
      draft: draft(),
      canPublish,
      goesToApproval: !canPublish && canChooseSchedule && mode !== "draft",
      existingComment: comment.existing,
    });
  };

  const onSubmit = useFormSubmission(() => {
    return void submit();
  });

  if (!creating && (!post || !account)) {
    return <ComposerSheetPlaceholder open={open} onOpenChange={onOpenChange} />;
  }

  // Editing a returned draft needs the latest feedback beside the work. The
  // full conversation and all review actions stay in the dedicated Approvals
  // panel, including when a post is opened read-only from Posts.
  const requestedChanges =
    !readOnly && post?.review?.decision === "changes_requested" ? post.review : null;

  const isError = !creating && String(post?.status) === "2";
  const errorMessage = typeof post?.metadata?.error === "string" ? post.metadata.error : undefined;
  const failedAt = typeof post?.metadata?.failed_at === "string" ? post.metadata.failed_at : null;

  const cancelComment = async () => {
    if (!comment.existing) {
      return;
    }

    // A refused cancel leaves the sheet open with the reason in the banner:
    // the comment may have started publishing since the sheet opened, and
    // closing on it would hide both the comment and the explanation.
    if (!(await update.cancelComment(comment.existing.id))) {
      return;
    }

    // Deliberately not `finish()`: the sheet is still on screen while it
    // animates shut, and clearing the attachments would empty the strip in
    // front of the writer for no reason. Nothing was published here.
    onOpenChange(false);
    onSuccess?.();
  };

  const singleAccountId = account ? String(account.id) : "";

  const main = (
    <>
      {isError && (
        <Alert variant="destructive">
          <AlertTriangleIcon />
          <AlertTitle>This post failed to publish</AlertTitle>
          <AlertDescription>
            <p>{errorMessage ?? "An unknown error occurred while publishing."}</p>
            <p className="text-xs">
              {failedAt ? `Failed ${formatDateTime(failedAt)}. ` : ""}
              Update the schedule to try again, or use Retry from the posts list.
            </p>
          </AlertDescription>
        </Alert>
      )}

      {creating ? (
        <ComposerAccountPicker
          accounts={activeAccounts}
          selectedIds={perAccount.selectedIds}
          onToggle={onToggleAccount}
          onSelect={(ids) => {
            // Same rule as a single toggle: only adding can stale the refusals.
            if (perAccount.select(ids).added) {
              clearIssues();
            }
          }}
          marks={marks}
        />
      ) : (
        account && <ComposerAccountCard account={account} />
      )}

      {requestedChanges && <ComposerRequestedChanges review={requestedChanges} />}

      <ComposerContentField
        // No heading while creating: the box is the page's main job, and the
        // open version is named in its toolbar instead.
        grow
        onReset={
          channelCustomized
            ? () => {
                return perAccount.resetOverride(channelId!);
              }
            : undefined
        }
        value={channelId ? (perAccount.overrides[channelId] ?? content) : content}
        onChange={(next) => {
          clearIssues();

          if (channelId) {
            perAccount.setOverride(channelId, next);
          } else {
            setContent(next);
          }
        }}
        ariaLabel={
          channelAccount
            ? `Text for ${channelAccount.display_name} (@${channelAccount.handler})`
            : undefined
        }
        readOnly={readOnly}
        autoFocus={!readOnly}
        media={media.media}
        mediaIssues={mediaIssues}
        mediaError={mediaIssue ?? undefined}
        mediaWarnings={mediaWarnings}
        mediaWarning={mediaWarning ?? undefined}
        onRemoveMedia={readOnly ? undefined : media.remove}
        onReorderMedia={readOnly ? undefined : media.reorder}
        onAddMedia={
          readOnly
            ? undefined
            : () => {
                return setMediaPickerOpen(true);
              }
        }
        uploading={media.uploading}
        linkPreview={linkPreview}
        // A refusal about one account's body marks that account's tab and its
        // editor; on the main tab only the shared refusal applies.
        mark={
          channelId
            ? marks.byAccount[channelId]?.content
            : fanOut
              ? marks.shared.content
              : marks.any.content
        }
        social={channelAccount?.social ?? strictest?.social ?? contentSocial}
        limit={
          channelAccount
            ? characterLimitForSocial(channelAccount.social, media.media)
            : strictest?.limit
        }
        limitLabel={channelAccount ? undefined : strictestName}
        onAddComment={
          canScheduleComment && !showComment && !readOnly
            ? () => {
                return comment.setOpen(true);
              }
            : undefined
        }
      />

      {settingsAccount && ownsMetadata(settingsAccount) && (
        <NetworkSettings
          account={settingsAccount}
          meta={perAccount.metadata[String(settingsAccount.id)] ?? DEFAULT_METADATA}
          onPatch={(patch) => {
            clearIssues();
            perAccount.patchMeta(String(settingsAccount.id), patch);
          }}
          onUpdate={(fn) => {
            return perAccount.updateMeta(String(settingsAccount.id), fn);
          }}
          boards={perAccount.boards[String(settingsAccount.id)] ?? []}
          media={media.media}
          disclosure={perAccount.disclosure[String(settingsAccount.id)] ?? false}
          onDisclosureChange={(checked) => {
            return perAccount.setDisclosure(String(settingsAccount.id), checked);
          }}
          topicTagMark={marks.byAccount[String(settingsAccount.id)]?.topicTag}
          titleMark={marks.byAccount[String(settingsAccount.id)]?.title}
          linkMark={marks.byAccount[String(settingsAccount.id)]?.link}
        />
      )}

      {canScheduleComment && showComment && (
        <ComposerCommentField
          onOpenChange={comment.setOpen}
          content={comment.content}
          onContentChange={comment.setContent}
          delayMinutes={comment.delayMinutes}
          onDelayChange={comment.setDelayMinutes}
          limit={commentLimit}
          existing={comment.existing}
          readOnly={readOnly}
          isAppOwner={isAppOwner}
          showNetworksNote={creating}
          mark={marks.any.comment}
          onCancel={
            comment.existing && isScheduledCommentEditable(comment.existing.status)
              ? cancelComment
              : undefined
          }
        />
      )}

      {!creating && account && (
        <NetworkSettings
          account={account}
          meta={perAccount.metadata[singleAccountId] ?? DEFAULT_METADATA}
          onPatch={(patch) => {
            clearIssues();
            perAccount.patchMeta(singleAccountId, patch);
          }}
          onUpdate={(fn) => {
            return perAccount.updateMeta(singleAccountId, fn);
          }}
          boards={perAccount.boards[singleAccountId] ?? []}
          media={media.media}
          readOnly={readOnly}
          disclosure={perAccount.disclosure[singleAccountId] ?? false}
          onDisclosureChange={(checked) => {
            return perAccount.setDisclosure(singleAccountId, checked);
          }}
          topicTagMark={marks.any.topicTag}
          titleMark={marks.any.title}
          linkMark={marks.any.link}
        />
      )}
    </>
  );

  return (
    <ComposerSheet
      open={open}
      onOpenChange={onOpenChange}
      title={creating ? "Create Post" : readOnly ? "View Post" : "Edit Post"}
      // One width for every shape: the editor and the preview column.
      widthClassName="data-[side=right]:sm:max-w-4xl"
      onSubmit={onSubmit}
      overlays={
        mediaPickerOpen ? (
          <MediaPickerDialog
            open
            onOpenChange={setMediaPickerOpen}
            spaceId={space.id}
            value={media.media}
            persistedMediaUrls={post?.media.map((item) => {
              return item.url;
            })}
            onSelect={onPickMedia}
          />
        ) : undefined
      }
    >
      <ComposerIssues
        title={
          readOnly
            ? // Nothing is being saved here — the refusal is about the review
              // action the reader just took.
              "That didn't go through"
            : creating
              ? "This post can't be published"
              : "This post can't be saved"
        }
        issues={issues}
      />

      {showColumn ? (
        <div className="min-h-0 flex-1 space-y-6 overflow-y-auto p-6 lg:flex lg:space-y-0 lg:overflow-hidden lg:p-0">
          <div className="flex flex-col gap-4 lg:flex-1 lg:overflow-y-auto lg:p-6">{main}</div>
          {showColumn && (
            <ComposerPreviewColumn
              checks={checks}
              active={activeChannel}
              onChange={setChannel}
              sharedContent={content}
              overrides={perAccount.overrides}
              media={media.media}
              details={post ? <ComposerDetails post={post} /> : undefined}
              showAccounts={creating}
              onSelectAll={
                creating && activeAccounts.length > 0
                  ? () => {
                      perAccount.select(
                        activeAccounts.map((a) => {
                          return String(a.id);
                        }),
                      );
                      clearIssues();
                    }
                  : undefined
              }
            />
          )}
        </div>
      ) : (
        <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-6">{main}</div>
      )}

      {!readOnly && (
        // The timing and the button that acts on it, side by side: the bar
        // says when, the button says what, so neither needs a heading.
        // One button that says what happens and when, with an arrow to change
        // it — publish now, a slot, a date, or a draft.
        <SheetFooter className="flex-row items-center gap-2 border-t px-6 py-4">
          {!creating && canDelete && onDelete && (
            <Button
              type="button"
              variant="ghost"
              size="icon"
              aria-label="Delete post"
              title="Delete post"
              className="text-muted-foreground hover:text-destructive"
              disabled={submission.processing || media.uploading}
              onClick={() => {
                if (post) {
                  onDelete(post);
                }
              }}
            >
              <Trash2Icon />
            </Button>
          )}
          <div className="ml-auto">
            <ComposerSendButton
              label={composerSubmitLabel(intent, schedule.mode, goesToApproval)}
              mode={schedule.mode}
              onModeChange={(next) => {
                clearIssues();
                schedule.onModeChange(next);
              }}
              scheduledAt={schedule.scheduledAt}
              onScheduledAtChange={(next) => {
                clearIssues();
                schedule.setScheduledAt(next);
              }}
              availableSlots={schedule.availableSlots}
              selectedSlotMs={schedule.selectedSlotMs}
              onSlotChange={(next) => {
                clearIssues();
                schedule.setSelectedSlotMs(next);
              }}
              canChoose={canChooseSchedule}
              disabled={submission.processing || media.uploading || mediaIssue !== null}
              atMark={marks.any.at}
              onOpen={schedule.loadSlots}
            />
          </div>
        </SheetFooter>
      )}
    </ComposerSheet>
  );
}
