import type {
  AccountResource,
  GetSpacesBySpacePostsData,
  PostResource,
  PostStatus,
  StorePostRequest,
} from "@zilfu/sdk";
import { defineCommand } from "citty";
import { mediaTypeForUrl } from "../mime";
import { print } from "../output";
import {
  clientFor,
  globalArgs,
  guard,
  toDate,
  toEpochMs,
  toId,
  toList,
  toOptionalBool,
  toSpaceId,
  wantsJson,
} from "./_shared";

type Args = Record<string, unknown>;

const STATUS_LABELS: Record<number, string> = {
  0: "scheduled",
  1: "published",
  2: "error",
  3: "draft",
  4: "processing",
  5: "pending_approval",
};

/**
 * Per-platform content ceilings, mirroring the PlatformContentLength rule. The
 * API measures characters, not UTF-16 units, so `charCount` counts code points.
 */
const CONTENT_LIMITS: Record<string, number> = {
  threads: 500,
  x: 280,
  instagram: 2200,
  linkedin: 3000,
  tiktok: 2200,
  facebook: 63206,
  pinterest: 500,
};

/**
 * CommentContentLength limits. A platform missing from this map has no comment
 * limit of its own — see `commentLimitAcross` for how the API treats it.
 */
const COMMENT_LIMITS: Record<string, number> = {
  threads: 500,
  instagram: 2200,
  facebook: 8000,
  linkedin: 1250,
};

const COMMENT_FALLBACK_LIMIT = 500;

/** Platforms currently on the reply rollout (config `publishing.reply_enabled`). */
const REPLY_ENABLED = new Set(["threads", "instagram", "facebook"]);

/**
 * Platforms whose driver can reply at all. LinkedIn declares the capability but
 * sits off the rollout list, so its comment is dropped for everyone except the
 * app owner's own spaces — worth a softer warning than "never works".
 */
const REPLY_CAPABLE = new Set([...REPLY_ENABLED, "linkedin"]);

/** Platforms whose publish driver throws when the post carries no media. */
const MEDIA_REQUIRED = new Set(["instagram", "tiktok", "pinterest"]);

const PRIVACY_LEVELS = [
  "PUBLIC_TO_EVERYONE",
  "MUTUAL_FOLLOW_FRIENDS",
  "FOLLOWER_OF_CREATOR",
  "SELF_ONLY",
] as const;

/** `comment.delay_minutes` is capped at 7 days server-side. */
const MAX_COMMENT_DELAY = 10080;
/** `metadata.title` (the Pinterest pin title) is capped at 100 characters. */
const PIN_TITLE_MAX = 100;
/** `per_page` is silently clamped server-side; reject it loudly instead. */
const MAX_PER_PAGE = 200;

function statusLabel(status: number): string {
  return STATUS_LABELS[status] ?? String(status);
}

/** Counts characters the way the API's mb_strlen does, so emoji count once. */
function charCount(value: string): number {
  return [...value].length;
}

function readString(value: unknown): string | undefined {
  if (value === undefined || value === null) {
    return undefined;
  }

  const raw = String(value);

  return raw.length > 0 ? raw : undefined;
}

function readUrl(value: unknown, flag: string): string | undefined {
  const raw = readString(value);

  if (raw !== undefined && !/^https?:\/\//i.test(raw)) {
    throw new Error(`--${flag} must be an http(s) URL: ${raw}`);
  }

  return raw;
}

function camelize(name: string): string {
  return name.replace(/-([a-z])/g, (_, letter: string) => {
    return letter.toUpperCase();
  });
}

/**
 * Recovers every occurrence of a repeatable flag from the raw argv. citty parses
 * declared string args through `node:util.parseArgs` without `multiple`, so it
 * keeps only the last value — `--media a.png --media b.png` would silently drop
 * the first. argv is the only place the repeats survive. Falls back to the
 * parsed value when argv carried at most one, so defaults still apply.
 */
function repeatedValues(args: Args, rawArgs: string[], name: string): string[] {
  const names = new Set([name, camelize(name)]);
  const values: string[] = [];

  for (let index = 0; index < rawArgs.length; index += 1) {
    const token = rawArgs[index]!;

    if (token === "--") {
      break;
    }

    if (!token.startsWith("--")) {
      continue;
    }

    const separator = token.indexOf("=");
    const flag = separator === -1 ? token.slice(2) : token.slice(2, separator);

    if (!names.has(flag)) {
      continue;
    }

    if (separator !== -1) {
      values.push(token.slice(separator + 1));
      continue;
    }

    const next = rawArgs[index + 1];

    if (next !== undefined && !next.startsWith("--")) {
      values.push(next);
      index += 1;
    }
  }

  return values.length > 1
    ? values.filter((value) => {
        return value.length > 0;
      })
    : toList(args[name]);
}

/**
 * Splits a repeatable `<key>=<value>` flag on its first `=` only, so the value
 * half may contain `=` (post copy regularly does).
 */
function parsePairs(entries: string[], flag: string, example: string): Array<[string, string]> {
  return entries.map((entry) => {
    const separator = entry.indexOf("=");

    if (separator <= 0) {
      throw new Error(
        `Invalid --${flag} value: ${entry}\n` +
          `Use --${flag} <key>=<value>, for example ${example}`,
      );
    }

    return [entry.slice(0, separator), entry.slice(separator + 1)];
  });
}

/**
 * Resolves `--status` to the numeric PostStatus the API validates against. It
 * only accepts numbers, so a name like `scheduled` would 422; translate here.
 */
function toStatus(value: string): PostStatus {
  const raw = value.trim().toLowerCase().replace(/-/g, "_");

  const match = Object.entries(STATUS_LABELS).find(([number, label]) => {
    return label === raw || number === raw;
  });

  if (!match) {
    throw new Error(
      `Invalid --status value: ${value}\n` +
        `Use one of: ${Object.entries(STATUS_LABELS)
          .map(([number, label]) => {
            return `${label} (${number})`;
          })
          .join(", ")}.`,
    );
  }

  return Number(match[0]) as PostStatus;
}

type ListQuery = NonNullable<GetSpacesBySpacePostsData["query"]>;

/**
 * `page` is missing from the spec — and so from the generated query type — but
 * Laravel's paginator reads it straight off the request, so it works.
 */
type ListQueryWithPage = ListQuery & { page?: number };

/** Validates a whole-number flag, used for the two paging arguments. */
function toCount(value: unknown, flag: string, max?: number): number {
  const count = Number(value);

  if (!Number.isInteger(count) || count < 1 || (max !== undefined && count > max)) {
    throw new Error(
      `Invalid --${flag} value: ${String(value)}\n` +
        `Pass a whole number ${max === undefined ? "of 1 or more" : `between 1 and ${max}`}.`,
    );
  }

  return count;
}

const list = defineCommand({
  meta: { name: "list", description: "List posts in a space" },
  args: {
    ...globalArgs,
    space: { type: "string", required: true, description: "The space id" },
    status: {
      type: "string",
      description:
        "Filter by status — name or number (scheduled, published, error, draft, processing, pending_approval). Repeat to match any of several",
    },
    account: {
      type: "string",
      description: "Filter by account id (repeat to match any of several)",
    },
    from: {
      type: "string",
      description: "Only posts scheduled or published on/after this date",
    },
    to: {
      type: "string",
      description: "Only posts scheduled or published on/before this date",
    },
    "per-page": {
      type: "string",
      description: `Results per page, 1-${MAX_PER_PAGE} (default 15)`,
    },
    page: {
      type: "string",
      description: "Page of results to fetch (default 1)",
    },
  },
  run: ({ args, rawArgs }) => {
    return guard(async () => {
      const space = toSpaceId(args["space"]);

      const statuses = repeatedValues(args, rawArgs, "status").map(toStatus);

      const accountIds = repeatedValues(args, rawArgs, "account").map((id) => {
        return toId(id, "account");
      });

      const query: ListQueryWithPage = {};

      // `status` and `statuses[]` are separate WHERE clauses server-side, so
      // sending both ANDs them into an empty result. Same for the account
      // pair — pick exactly one form per filter.
      if (statuses.length === 1) {
        query.status = statuses[0];
      } else if (statuses.length > 1) {
        query["statuses[]"] = statuses;
      }

      if (accountIds.length === 1) {
        query.account_id = accountIds[0];
      } else if (accountIds.length > 1) {
        query["account_ids[]"] = accountIds;
      }

      if (args["from"] !== undefined) {
        query.from = toDate(args["from"], "from");
      }

      if (args["to"] !== undefined) {
        query.to = toDate(args["to"], "to");
      }

      if (args["per-page"] !== undefined) {
        query.per_page = toCount(args["per-page"], "per-page", MAX_PER_PAGE);
      }

      if (args["page"] !== undefined) {
        query.page = toCount(args["page"], "page");
      }

      const api = clientFor(args);
      const res = await api.posts.list({ path: { space }, query });
      const posts: PostResource[] = res.data?.data ?? [];

      if (wantsJson(args)) {
        // The whole envelope, not just the rows: this endpoint paginates, and
        // without `meta` a consumer cannot tell a full page from the last one.
        print(res.data ?? { data: [] }, { json: true });

        return;
      }

      const rows = posts.map((post) => {
        return {
          id: post.id,
          account_id: post.account_id,
          status: statusLabel(post.status),
          scheduled_at: post.scheduled_at,
          published_at: post.published_at,
        };
      });

      print(rows, {
        columns: ["id", "account_id", "status", "scheduled_at", "published_at"],
      });

      const meta = res.data?.meta;

      if (meta && meta.total > 0) {
        const shown =
          meta.from !== null && meta.to !== null ? `${meta.from}-${meta.to}` : String(posts.length);

        const more =
          meta.current_page < meta.last_page
            ? `. Pass --page ${meta.current_page + 1} for the next page`
            : "";

        process.stdout.write(`Showing ${shown} of ${meta.total}${more}.\n`);
      }
    });
  },
});

type PostItem = StorePostRequest["items"][number];
type PostMedia = NonNullable<NonNullable<PostItem["main"]>["media"]>;
type PostChildren = NonNullable<PostItem["children"]>;
type PostMetadata = NonNullable<PostItem["metadata"]>;

/**
 * The generated `comment` type marks both fields optional, but the API makes
 * each `required_with` the other — so model it as all-or-nothing here.
 */
interface FirstComment {
  content: string;
  delay_minutes: number;
}

/**
 * The API wants the platform alongside each account id, but the caller only
 * knows the id. Resolving it here keeps `--account 7` as the whole interface
 * and turns a wrong id into a useful error instead of a 422 — the create
 * endpoint never checks that an account belongs to the space.
 */
async function resolveAccounts(
  api: ReturnType<typeof clientFor>,
  space: number,
  accountIds: number[],
): Promise<Map<number, AccountResource>> {
  const res = await api.accounts.list({ path: { space } });
  const accounts: AccountResource[] = res.data?.data ?? [];

  const accountById = new Map(
    accounts.map((a) => {
      return [a.id, a];
    }),
  );

  for (const accountId of accountIds) {
    if (!accountById.has(accountId)) {
      const known = accounts
        .map((a) => {
          return a.id;
        })
        .join(", ");

      throw new Error(
        `Account ${accountId} is not in space ${space}.\n` +
          (known ? `Accounts in this space: ${known}` : "This space has no connected accounts."),
      );
    }
  }

  // The space's account list is unfiltered, so a revoked connection resolves
  // happily here and only fails once the publish job runs. Warn on stderr
  // rather than refuse: a draft or a far-out schedule is still worth creating.
  const stale = accountIds
    .map((id) => {
      return accountById.get(id)!;
    })
    .filter((a) => {
      return !a.is_active || Boolean(a.disconnected_at);
    });

  if (stale.length > 0) {
    const many = stale.length > 1;

    process.stderr.write(
      `Note: account${many ? "s" : ""} ${stale
        .map((a) => {
          return `${a.id} (${a.social})`;
        })
        .join(
          ", ",
        )} ${many ? "are" : "is"} disconnected; publishing will fail until reconnected.\n`,
    );
  }

  return accountById;
}

/** Parses `--account-text <accountId>=<text>` into per-account overrides. */
function parseAccountTexts(entries: string[], accountIds: number[]): Map<number, string> {
  const texts = new Map<number, string>();

  for (const [rawId, text] of parsePairs(
    entries,
    "account-text",
    '--account-text 7="Shorter copy for X"',
  )) {
    const accountId = toId(rawId, "account");

    if (!accountIds.includes(accountId)) {
      throw new Error(
        `--account-text targets account ${accountId}, which was not passed with --account.\n` +
          `Accounts in this call: ${accountIds.join(", ")}`,
      );
    }

    if (texts.has(accountId)) {
      throw new Error(`--account-text was given twice for account ${accountId}.`);
    }

    if (text.length === 0) {
      throw new Error(`--account-text for account ${accountId} is empty.`);
    }

    texts.set(accountId, text);
  }

  return texts;
}

/**
 * Parses `--reply-media <n>=<url>` where n is the 1-based position of the
 * `--reply` the file belongs to. Position beats order-of-appearance here: it is
 * the only rule that stays unambiguous when several replies carry media and
 * some carry none.
 */
function parseReplyMedia(entries: string[], replyCount: number): Map<number, PostMedia> {
  const byReply = new Map<number, PostMedia>();

  for (const [rawIndex, url] of parsePairs(
    entries,
    "reply-media",
    "--reply-media 1=https://…/clip.mp4",
  )) {
    const index = Number(rawIndex);

    if (!Number.isInteger(index) || index < 1 || index > replyCount) {
      throw new Error(
        `--reply-media ${rawIndex}=… does not match a reply.\n` +
          (replyCount === 0
            ? "Pass --reply first — --reply-media attaches media to a reply by its 1-based position."
            : `Use 1-${replyCount}: the position of the --reply this media belongs to.`),
      );
    }

    const media = byReply.get(index) ?? [];

    media.push({ url, type: mediaTypeForUrl(url) });
    byReply.set(index, media);
  }

  return byReply;
}

const BOOLEAN_METADATA = [
  ["allow-comments", "allow_comments"],
  ["allow-duet", "allow_duet"],
  ["allow-stitch", "allow_stitch"],
  ["branded-content", "branded_content"],
  ["brand-organic", "brand_organic"],
] as const;

/**
 * Collects the platform metadata flags. Absent flags must stay absent: the API
 * strips null/empty values and a stray `false` would silently turn a TikTok
 * toggle off, so booleans are read tri-state from the raw argv.
 */
function buildMetadata(args: Args, rawArgs: string[]): PostMetadata | undefined {
  const metadata: PostMetadata = {};

  const topicTag = readString(args["topic-tag"]);

  if (topicTag !== undefined) {
    metadata.topic_tag = topicTag;
  }

  const postType = readString(args["post-type"]);

  if (postType !== undefined) {
    metadata.post_type = postType;
  }

  const link = readUrl(args["link"], "link");

  if (link !== undefined) {
    metadata.link = link;
  }

  const boardId = readString(args["board-id"]);

  if (boardId !== undefined) {
    metadata.board_id = boardId;
  }

  const title = readString(args["title"]);

  if (title !== undefined) {
    if (charCount(title) > PIN_TITLE_MAX) {
      throw new Error(`--title is ${charCount(title)} characters; the limit is ${PIN_TITLE_MAX}.`);
    }

    metadata.title = title;
  }

  const coverImageUrl = readUrl(args["cover-image-url"], "cover-image-url");

  if (coverImageUrl !== undefined) {
    metadata.cover_image_url = coverImageUrl;
  }

  const privacyLevel = readString(args["privacy-level"]);

  if (privacyLevel !== undefined) {
    const normalised = privacyLevel.trim().toUpperCase().replace(/-/g, "_");

    const match = PRIVACY_LEVELS.find((level) => {
      return level === normalised;
    });

    if (!match) {
      throw new Error(
        `Invalid --privacy-level value: ${privacyLevel}\n` +
          `Use one of: ${PRIVACY_LEVELS.join(", ")}.`,
      );
    }

    metadata.privacy_level = match;
  }

  for (const [flag, key] of BOOLEAN_METADATA) {
    const value = toOptionalBool(args, flag, rawArgs);

    if (value !== undefined) {
      metadata[key] = value;
    }
  }

  return Object.keys(metadata).length > 0 ? metadata : undefined;
}

/** Builds the scheduled first comment, which is all-or-nothing server-side. */
function buildComment(args: Args): FirstComment | undefined {
  const content = readString(args["comment"]);
  const rawDelay = args["comment-delay"];

  if (content === undefined) {
    if (rawDelay !== undefined) {
      throw new Error(
        "--comment-delay was passed without --comment. Add --comment <text>, or drop the delay.",
      );
    }

    return undefined;
  }

  if (rawDelay === undefined) {
    throw new Error(
      "--comment needs --comment-delay <minutes>: how long after publishing to post it.\n" +
        `Pass a whole number between 1 and ${MAX_COMMENT_DELAY} (7 days).`,
    );
  }

  const delayMinutes = Number(rawDelay);

  if (!Number.isInteger(delayMinutes) || delayMinutes < 1 || delayMinutes > MAX_COMMENT_DELAY) {
    throw new Error(
      `Invalid --comment-delay value: ${String(rawDelay)}\n` +
        `Pass a whole number of minutes between 1 and ${MAX_COMMENT_DELAY} (7 days).`,
    );
  }

  return { content, delay_minutes: delayMinutes };
}

/**
 * The strictest comment limit across the call's platforms, mirroring
 * CommentContentLength::across. Platforms with no entry of their own are
 * *ignored* rather than floored to the fallback — the fallback only applies
 * when not one platform in the call has a comment limit. Flooring them instead
 * would reject a 900-character Instagram comment merely because a TikTok
 * account (which never gets a comment) shared the call.
 */
function commentLimitAcross(socials: string[]): number {
  const limits = socials
    .map((social) => {
      return COMMENT_LIMITS[social];
    })
    .filter((limit): limit is number => {
      return limit !== undefined;
    });

  return limits.length > 0 ? Math.min(...limits) : COMMENT_FALLBACK_LIMIT;
}

/**
 * Per-platform rules the API only enforces at publish time, when the failure
 * surfaces as a post stuck in Error rather than as a response. Checking them
 * here turns a silent late failure into an immediate, fixable message.
 */
function preflight(
  accountId: number,
  social: string,
  content: string,
  children: PostChildren,
  media: PostMedia,
  metadata: PostMetadata | undefined,
): void {
  const limit = CONTENT_LIMITS[social];

  if (limit !== undefined) {
    const length = charCount(content);

    if (length > limit) {
      throw new Error(
        `Content for account ${accountId} (${social}) is ${length} characters; ${social} allows ${limit}.\n` +
          `Use --account-text ${accountId}=<text> to tailor the copy for this account.`,
      );
    }

    for (const [index, child] of children.entries()) {
      const replyLength = charCount(child.content);

      if (replyLength > limit) {
        throw new Error(
          `Reply ${index + 1} for account ${accountId} (${social}) is ${replyLength} characters; ${social} allows ${limit}.`,
        );
      }
    }
  }

  if (MEDIA_REQUIRED.has(social) && media.length === 0) {
    throw new Error(
      `Account ${accountId} (${social}) cannot publish a text-only post. Attach a file with --media.`,
    );
  }

  // Several files go out as a LinkedIn multi-image post, which the driver
  // builds from the images only and rejects when there are none.
  if (
    social === "linkedin" &&
    media.length > 1 &&
    !media.some((item) => {
      return item.type === "image";
    })
  ) {
    throw new Error(
      `Account ${accountId} (linkedin) has ${media.length} media files and no image; LinkedIn only takes several files as a multi-image post.\n` +
        "Attach a single video with --media, or include at least one image.",
    );
  }

  if (social === "pinterest") {
    if (!metadata?.board_id) {
      throw new Error(
        `Account ${accountId} (pinterest) needs --board-id: the board the pin is created on.`,
      );
    }

    const hasVideo = media.some((item) => {
      return item.type === "video";
    });

    const hasImage = media.some((item) => {
      return item.type === "image";
    });

    if (hasVideo && !hasImage && !metadata.cover_image_url) {
      throw new Error(
        `Account ${accountId} (pinterest) is publishing a video pin, which needs a cover image.\n` +
          "Add an image with --media, or point --cover-image-url at one.",
      );
    }
  }

  if (social === "tiktok") {
    // The driver defaults an absent privacy level to SELF_ONLY, so the post
    // publishes successfully and nobody can see it. Make the caller choose.
    const privacyLevel = metadata?.privacy_level;

    if (!privacyLevel) {
      throw new Error(
        `Account ${accountId} (tiktok) needs --privacy-level; TikTok defaults to SELF_ONLY (visible only to you).\n` +
          `Use one of: ${PRIVACY_LEVELS.join(", ")}.`,
      );
    }

    if (metadata?.branded_content === true && privacyLevel === "SELF_ONLY") {
      throw new Error(
        `Account ${accountId} (tiktok) cannot combine --branded-content with --privacy-level SELF_ONLY; TikTok rejects branded content on a private post.`,
      );
    }
  }
}

const create = defineCommand({
  meta: {
    name: "create",
    description: "Create a post — scheduled, draft, or published now",
  },
  args: {
    ...globalArgs,
    space: { type: "string", required: true, description: "The space id" },
    account: {
      type: "string",
      required: true,
      description: "Account id to post to (repeat for multiple accounts)",
    },
    text: {
      type: "string",
      description:
        "The post content, shared by every account. Optional when every account has --account-text",
    },
    "account-text": {
      type: "string",
      description:
        "Per-account copy as <accountId>=<text>, overriding --text for that account (repeat per account)",
    },
    at: {
      type: "string",
      description: "When to publish — ISO 8601 or epoch ms. Omit to publish immediately",
    },
    draft: { type: "boolean", description: "Save as a draft instead" },
    media: {
      type: "string",
      description: "Media URL to attach (repeat for multiple)",
    },
    reply: {
      type: "string",
      description: "Threaded reply content (repeat for a longer thread)",
    },
    "reply-media": {
      type: "string",
      description:
        "Media for a threaded reply as <n>=<url>, where <n> is the 1-based position of the --reply it belongs to (1 = first --reply). Repeat with the same <n> for several files",
    },
    comment: {
      type: "string",
      description:
        "First comment to post after publishing (threads, instagram and facebook only). Requires --comment-delay",
    },
    "comment-delay": {
      type: "string",
      description: `Minutes to wait after publishing before posting --comment, 1-${MAX_COMMENT_DELAY} (7 days)`,
    },
    "topic-tag": {
      type: "string",
      description: "Threads: topic tag for the post",
    },
    "board-id": {
      type: "string",
      description: "Pinterest: board the pin is created on (required)",
    },
    title: {
      type: "string",
      description: `Pinterest: pin title, max ${PIN_TITLE_MAX} characters`,
    },
    link: {
      type: "string",
      description: "Pinterest: destination URL the pin links to",
    },
    "cover-image-url": {
      type: "string",
      description: "Pinterest: cover image for a video pin, used when --media has no image",
    },
    "privacy-level": {
      type: "string",
      description: `TikTok: who can see the post — ${PRIVACY_LEVELS.join(" | ")} (required for TikTok; TikTok itself defaults to SELF_ONLY)`,
    },
    "allow-comments": {
      type: "boolean",
      description:
        "TikTok: allow comments (--no-allow-comments to disable; unset leaves TikTok's default)",
    },
    "allow-duet": {
      type: "boolean",
      description: "TikTok video: allow duets (--no-allow-duet to disable; ignored on photo posts)",
    },
    "allow-stitch": {
      type: "boolean",
      description:
        "TikTok video: allow stitches (--no-allow-stitch to disable; ignored on photo posts)",
    },
    "branded-content": {
      type: "boolean",
      description:
        "TikTok: mark as branded content (paid partnership); not allowed with --privacy-level SELF_ONLY",
    },
    "brand-organic": {
      type: "boolean",
      description: "TikTok: mark as promoting your own brand",
    },
    "post-type": {
      type: "string",
      description:
        "Stored on the post as metadata but not read by any platform — set it only if your own tooling reads it back",
    },
  },
  run: ({ args, rawArgs }) => {
    return guard(async () => {
      const space = toSpaceId(args["space"]);

      // De-duplicated: one item per entry becomes one post row per entry, so a
      // repeated id would publish the same copy twice to the same account and
      // charge the space's quota twice for it.
      const accountIds = [
        ...new Set(
          repeatedValues(args, rawArgs, "account").map((id) => {
            return toId(id, "account");
          }),
        ),
      ];

      if (accountIds.length === 0) {
        throw new Error("Pass at least one --account.");
      }

      const isDraft = args["draft"] === true;
      const rawAt = args["at"];

      if (isDraft && rawAt !== undefined) {
        throw new Error("--draft and --at are mutually exclusive.");
      }

      const at = rawAt === undefined ? null : toEpochMs(rawAt);

      if (at !== null) {
        // The API takes epoch milliseconds, has no min/max and no past-date
        // rule, so both classic mistakes below create a Scheduled post that no
        // scheduler will ever pick up. Catch them while they are still fixable.
        const raw = String(rawAt);

        if (/^\d+$/.test(raw) && at < 1e12) {
          throw new Error(
            `--at ${raw} looks like epoch seconds; the API reads epoch milliseconds, so this would schedule for ${new Date(at).toISOString()}.\n` +
              "Multiply by 1000, or pass an ISO 8601 timestamp like 2026-08-14T18:00:00Z.",
          );
        }

        if (at <= Date.now()) {
          throw new Error(
            `--at ${new Date(at).toISOString()} is in the past; the scheduler never picks up a post whose time has already passed.\n` +
              "Omit --at to publish immediately, or pass a future timestamp.",
          );
        }
      }

      const sharedText = readString(args["text"]);

      const accountTexts = parseAccountTexts(
        repeatedValues(args, rawArgs, "account-text"),
        accountIds,
      );

      if (sharedText === undefined) {
        const missing = accountIds.filter((id) => {
          return !accountTexts.has(id);
        });

        if (missing.length > 0) {
          throw new Error(
            `No content for account${missing.length > 1 ? "s" : ""} ${missing.join(", ")}.\n` +
              "Pass --text for copy shared by every account, or --account-text <accountId>=<text> for each one.",
          );
        }
      }

      const media = repeatedValues(args, rawArgs, "media").map((url) => {
        return {
          url,
          type: mediaTypeForUrl(url),
        };
      });

      const replies = repeatedValues(args, rawArgs, "reply");

      const replyMedia = parseReplyMedia(
        repeatedValues(args, rawArgs, "reply-media"),
        replies.length,
      );

      const children: PostChildren = replies.map((content, index) => {
        const attached = replyMedia.get(index + 1);

        return attached ? { content, media: attached } : { content };
      });

      const metadata = buildMetadata(args, rawArgs);
      const comment = buildComment(args);

      const api = clientFor(args);
      const accountById = await resolveAccounts(api, space, accountIds);

      const items: PostItem[] = accountIds.map((accountId) => {
        const social = accountById.get(accountId)!.social;
        const content = accountTexts.get(accountId) ?? sharedText!;

        preflight(accountId, social, content, children, media, metadata);

        return {
          account_id: accountId,
          social,
          main: { content, media: media.length > 0 ? media : null },
          ...(children.length > 0 ? { children } : {}),
          ...(metadata ? { metadata } : {}),
        };
      });

      if (comment) {
        const socials = accountIds.map((id) => {
          return accountById.get(id)!.social;
        });

        // The API applies the strictest platform limit to the single comment,
        // not a per-account one.
        const limit = commentLimitAcross(socials);
        const length = charCount(comment.content);

        if (length > limit) {
          throw new Error(
            `--comment is ${length} characters; ${limit} is the cap for this set of accounts (the strictest comment-capable platform in the call wins).`,
          );
        }

        // Not fatal: the API drops the comment for these accounts and posts the
        // rest. Warn on stderr so --json output stays pipeable.
        const unsupported = [
          ...new Set(
            socials.filter((social) => {
              return !REPLY_CAPABLE.has(social);
            }),
          ),
        ];

        if (unsupported.length > 0) {
          process.stderr.write(
            `Note: ${unsupported.join(", ")} cannot post a scheduled comment; --comment applies to the other accounts only.\n`,
          );
        }

        const gated = [
          ...new Set(
            socials.filter((social) => {
              return REPLY_CAPABLE.has(social) && !REPLY_ENABLED.has(social);
            }),
          ),
        ];

        if (gated.length > 0) {
          process.stderr.write(
            `Note: ${gated.join(", ")} is not on the follow-up comment rollout, so --comment is usually dropped for those accounts.\n`,
          );
        }
      }

      const res = await api.posts.create({
        path: { space: String(space) },
        body: {
          space_id: space,
          at,
          is_draft: isDraft,
          items,
          ...(comment ? { comment } : {}),
        },
      });

      // The spec types this response as an open map because the controller
      // returns an Inertia-or-JSON union; at runtime it is a resource
      // collection of the posts just created.
      const created = (res.data as { data?: PostResource[] } | undefined)?.data ?? [];

      if (wantsJson(args)) {
        print(created, { json: true });

        return;
      }

      const rows = created.map((post) => {
        return {
          id: post.id,
          account_id: post.account_id,
          status: statusLabel(post.status),
          scheduled_at: post.scheduled_at,
        };
      });

      print(rows, {
        columns: ["id", "account_id", "status", "scheduled_at"],
      });
    });
  },
});

const del = defineCommand({
  meta: {
    name: "delete",
    description:
      "Delete a post. The API answers 204 No Content, so --json prints a CLI-made acknowledgement rather than a server payload",
  },
  args: {
    ...globalArgs,
    space: { type: "string", required: true, description: "The space id" },
    post: { type: "string", required: true, description: "The post id" },
  },
  run: ({ args }) => {
    return guard(async () => {
      const space = toSpaceId(args["space"]);
      const post = toId(args["post"], "post");
      const api = clientFor(args);

      await api.posts.delete({ path: { space, post } });

      if (wantsJson(args)) {
        // Synthesized, not echoed: the endpoint returns no body at all.
        print({ deleted: true, id: post }, { json: true });

        return;
      }

      process.stdout.write(`Deleted post ${post}.\n`);
    });
  },
});

export const posts = defineCommand({
  meta: { name: "posts", description: "Manage posts" },
  subCommands: { list, create, delete: del },
});
