import type { Account } from "@/shared/types";

/**
 * One error shape for both composer submit paths, and one rule for where a
 * refusal goes: into the header banner, always, in full.
 *
 * Creating a post goes out through Inertia's `useForm`, so its refusals arrive
 * as a flat bag keyed by field path (`items.0.main.content`). Updating one goes
 * out over `$fetch`, so they arrive as a *thrown* error carrying Laravel's
 * validation body, keyed without the item prefix (`content`). Same server
 * rules, two wire shapes — normalising them here is what lets one composer
 * render either.
 *
 * Everything lands in the banner because the banner is the only error surface
 * in the sheet that sits outside a scroll container, and the only one that
 * needs no field to exist first. Routing to fields was an allowlist, and the
 * server can key a refusal on anything: `items.0.metadata.link` matched no
 * branch, so a mistyped Pinterest link was a submit that did nothing and said
 * nothing. A catch-all cannot have that failure mode — a key nobody
 * anticipated is still a sentence the writer can read.
 *
 * Fields no longer carry the text. They carry a mark — a destructive ring and
 * an `aria-describedby` pointing at the banner line — so a refusal says which
 * control it is about without being printed twice.
 */

/** The controls a refusal can point at. Anything else is banner-only. */
export type ComposerField =
  | "account"
  | "content"
  | "media"
  | "comment"
  | "at"
  | "title"
  | "topicTag"
  | "link";

/** One line in the banner, and the mark it lights. */
export type ComposerIssue = {
  /** Stable within a render, so a field can name this line in `aria-describedby`. */
  id: string;
  message: string;
  /** The control to mark, when the key named one. */
  field?: ComposerField;
  /**
   * Whose control to mark, as account ids rather than the submitted index.
   *
   * Laravel keys a fan-out refusal by its position in the payload, which is
   * only meaningful against the roster that was submitted — and the writer can
   * change the selection while the refusal is still on screen. Resolving the
   * index to an id at normalisation time is what stops a refusal about the X
   * account re-attaching itself to whichever account slid into that position.
   *
   * Empty means the refusal belongs to the post as a whole.
   */
  accountIds: string[];
};

export type ComposerErrors = { issues: ComposerIssue[] };

export const NO_COMPOSER_ERRORS: ComposerErrors = { issues: [] };

/**
 * Which composer a banner line belongs to, so its id is unique on the page.
 *
 * pages/posts.tsx mounts a create composer and an edit composer at once, and a
 * `?view=<id>` deep link with New post open has both on screen. Fields point at
 * their refusal with `aria-describedby`, so positional ids alone collided: both
 * banners emitted `composer-issue-0`, and a screen reader read out the other
 * sheet's sentence. The schedule radios are namespaced for the same reason.
 */
export type ComposerScope = "create" | "edit";

/** The id a field names in `aria-describedby`. Stable within a render. */
export function composerIssueId(scope: ComposerScope, position: number): string {
  return `${scope}-composer-issue-${position}`;
}

/**
 * Which call in the update ladder answered.
 *
 * A save is up to four requests and they do not share a key space: the post
 * endpoint calls the body `content`, and so does the comment endpoint. Without
 * knowing who replied, a rejected follow-up comment would mark the post body.
 */
export type ComposerStage = "post" | "comment";

/**
 * The keys the composer is allowed to refuse on its own behalf.
 *
 * Server keys, deliberately: a refusal the composer makes has to travel the
 * same road as one the server makes, or it would land somewhere else in the
 * banner and mark a different control.
 */
export type ComposerRefusalKey = "items" | "at";

/** Fields to mark, each pointing at the banner line that explains it. */
export type ComposerMarks = Partial<Record<ComposerField, string>>;

const ITEM_KEY = /^items\.(\d+)\.(.+)$/;
const MEDIA_KEY = /^(main\.)?media(\.|$)/;
const COMMENT_KEY = /^comment(\.|$)/;

/**
 * The one place a server key becomes a field, for both key spaces at once.
 *
 * The create path prefixes everything with `items.N.` and nests the body under
 * `main`; the update path submits a single post and does neither. Stripping
 * the prefix first is what collapses the two into one table — and one table is
 * what stops the same refusal rendering in different places depending on which
 * button the writer pressed.
 */
function fieldFor(rest: string, stage: ComposerStage): ComposerField | undefined {
  // The comment endpoint's whole key space belongs to the comment box.
  if (stage === "comment") {
    return "comment";
  }

  if (rest === "items" || rest === "account_id") {
    return "account";
  }

  if (rest === "content" || rest === "main.content") {
    return "content";
  }

  if (rest === "at") {
    return "at";
  }

  if (MEDIA_KEY.test(rest)) {
    return "media";
  }

  if (COMMENT_KEY.test(rest)) {
    return "comment";
  }

  if (rest === "metadata.title") {
    return "title";
  }

  if (rest === "metadata.topic_tag") {
    return "topicTag";
  }

  if (rest === "metadata.link") {
    return "link";
  }

  /**
   * Deliberately undefined, not a fallback field. `items.N.social` carries
   * App\Rules\YouTubePostShape's messages, which can be about the video, the
   * title or the description — marking any one of them would be a guess. The
   * remaining metadata keys (privacy, board, category, cover image) come from
   * selects the writer cannot put a bad value into, so they only ever appear
   * when something is genuinely unanticipated. Both still get a banner line.
   */
  return undefined;
}

type RawIssue = { message: string; field?: ComposerField; index?: number };

/** Split a server key into the item it belongs to and the field it names. */
function classify(key: string, stage: ComposerStage): { field?: ComposerField; index?: number } {
  const match = ITEM_KEY.exec(key);

  return {
    index: match ? Number(match[1]) : undefined,
    field: fieldFor(match ? match[2] : key, stage),
  };
}

/** `@alpha, @beta` — who a shared refusal is about, in submission order. */
function handles(accountIds: string[], submitted: Account[]): string {
  return accountIds
    .map((id) => {
      return submitted.find((account) => {
        return String(account.id) === id;
      });
    })
    .filter((account): account is Account => {
      return account !== undefined;
    })
    .map((account) => {
      return `@${account.handler}`;
    })
    .join(", ");
}

/**
 * Fold the raw bag into banner lines.
 *
 * Refusals are grouped by field and message, so one body that is too long for
 * three accounts is one line naming all three rather than the same sentence
 * three times. The names are only prefixed on a genuine fan-out: on a
 * single-account post there is nothing to disambiguate and `@brand — ` in
 * front of every line is noise.
 */
function toIssues(raw: RawIssue[], submitted: Account[], scope: ComposerScope): ComposerIssue[] {
  const groups = new Map<
    string,
    { message: string; field?: ComposerField; accountIds: string[] }
  >();

  raw.forEach(({ message, field, index }) => {
    const key = `${field ?? ""}::${message}`;
    const group = groups.get(key) ?? { message, field, accountIds: [] };
    const account = index === undefined ? undefined : submitted[index];

    if (account && !group.accountIds.includes(String(account.id))) {
      group.accountIds.push(String(account.id));
    }

    groups.set(key, group);
  });

  const fanOut = submitted.length > 1;

  return [...groups.values()].map((group, position) => {
    const named = fanOut ? handles(group.accountIds, submitted) : "";

    return {
      id: composerIssueId(scope, position),
      message: named === "" ? group.message : `${named} — ${group.message}`,
      field: group.field,
      accountIds: group.accountIds,
    };
  });
}

/**
 * Sort an Inertia error bag (creating a post) into banner lines.
 *
 * `submitted` is the roster the rejected payload was built from, in payload
 * order — not the roster on screen now. Passing the current selection here
 * would re-attribute every refusal the moment the writer changed it.
 */
export function composerErrorsFromForm(
  errors: Record<string, string>,
  submitted: Account[] = [],
  scope: ComposerScope = "create",
): ComposerErrors {
  const raw = Object.entries(errors).map(([key, message]) => {
    const { field, index } = classify(key, "post");

    return { message, field, index };
  });

  return { issues: toIssues(raw, submitted, scope) };
}

/**
 * Sort a rejected `$fetch` save (updating a post) into banner lines, or return
 * null when the failure was not one the server explained — a network drop, a
 * 500 — and the caller should report it as such instead.
 *
 * Two 422 shapes arrive here. `ValidationException` carries an `errors` bag.
 * `abort(422, 'message')` carries none at all, and the app raises it for every
 * refusal a rule object cannot express: the plan post quota, a comment on a
 * network that takes none, a post that already has one. Reading only the bag
 * turned all of those into "Something went wrong, try again" — advice that
 * could never work — and filed a Sentry issue for a business rule behaving
 * exactly as designed.
 *
 * A bag that is present but *empty* is still not a validation failure: nothing
 * here can explain it, and the `message` beside it is the bare HTTP reason
 * phrase rather than anything worth showing.
 */
export function composerErrorsFromResponse(
  error: unknown,
  {
    submitted = [],
    stage = "post",
    scope = "create",
  }: { submitted?: Account[]; stage?: ComposerStage; scope?: ComposerScope } = {},
): ComposerErrors | null {
  const failure = error as {
    status?: number;
    data?: { message?: string; errors?: Record<string, string[]> };
  } | null;

  const bag = failure?.data?.errors;

  if (bag) {
    if (Object.keys(bag).length === 0) {
      return null;
    }

    const raw = Object.entries(bag).flatMap(([key, messages]) => {
      return messages.map((message) => {
        return { message, ...classify(key, stage) };
      });
    });

    return { issues: toIssues(raw, submitted, scope) };
  }

  const message = failure?.data?.message;

  if (failure?.status === 422 && typeof message === "string" && message !== "") {
    return { issues: toIssues([{ message }], submitted, scope) };
  }

  return null;
}

/**
 * Banner lines for refusals that have no control in this composer at all.
 *
 * The approval thread is the case: its `body` and `comment` keys belong to
 * textareas the review panel owns, and one of them collides with the post's
 * own follow-up comment. Classifying them would mark the wrong box, so they
 * are carried as plain sentences instead. Identical ones still collapse.
 */
export function composerIssuesFromMessages(
  messages: string[],
  scope: ComposerScope = "create",
): ComposerErrors {
  return {
    issues: toIssues(
      messages.map((message) => {
        return { message };
      }),
      [],
      scope,
    ),
  };
}

/**
 * Drop the refusals that are no longer about anything.
 *
 * Deselecting an account after a failed submit is the writer answering the
 * refusal — the payload it was keyed to is not the payload the next submit
 * will send. Issues that belong to no account in particular always stand: an
 * unrecognised key resolves to no account, and filtering those would put the
 * silent-failure bug straight back.
 */
export function visibleComposerIssues(
  issues: ComposerIssue[],
  selectedIds: string[],
): ComposerIssue[] {
  const selected = new Set(selectedIds);

  return issues.flatMap((issue) => {
    if (issue.accountIds.length === 0) {
      return [issue];
    }

    const kept = issue.accountIds.filter((id) => {
      return selected.has(id);
    });

    if (kept.length === 0) {
      return [];
    }

    return [kept.length === issue.accountIds.length ? issue : { ...issue, accountIds: kept }];
  });
}

/**
 * Which control each issue marks.
 *
 * `byAccount` is what the customize column reads — one account per section, so
 * a refusal marks the editor it is actually about. `any` is what every other
 * layout reads: a single-post editor has one account, and a fan-out with the
 * column closed has nowhere else to put the mark.
 */
export function composerMarks(issues: ComposerIssue[]): {
  /** Marks belonging to the post rather than to any one account. */
  shared: ComposerMarks;
  byAccount: Record<string, ComposerMarks>;
  /** Every mark merged — `shared` plus all of `byAccount`. */
  any: ComposerMarks;
} {
  const shared: ComposerMarks = {};
  const byAccount: Record<string, ComposerMarks> = {};
  const any: ComposerMarks = {};

  issues.forEach(({ id, field, accountIds }) => {
    if (!field) {
      return;
    }

    any[field] ??= id;

    if (accountIds.length === 0) {
      shared[field] ??= id;

      return;
    }

    accountIds.forEach((accountId) => {
      byAccount[accountId] ??= {};
      byAccount[accountId][field] ??= id;
    });
  });

  return { shared, byAccount, any };
}
