import type { Account, AccountCapability } from "@/shared/types";
import { platformNetworkName, type PlatformId } from "./registry";
import { xCharacterCount } from "./x-character-count";

/** Platforms that can post a delayed follow-up comment to their own published post. */
export const REPLY_CAPABLE_SOCIALS = [
  "threads",
  "instagram",
  "facebook",
] as const satisfies readonly PlatformId[];

/**
 * Owner-only while platform approvals are pending: LinkedIn Community
 * Management API access.
 */
export const OWNER_ONLY_REPLY_SOCIALS = ["linkedin"] as const satisfies readonly PlatformId[];

/**
 * The connect gate, as the server answers it. Read straight off the
 * `connect_socials` page prop rather than restated here — a hand-kept
 * frontend copy drifts silently in both directions, and OAuthController is
 * what actually decides. `useConnectableSocials` is the component-facing way
 * in.
 *
 * `supported` is every social available for a new owner connection, including
 * drivers still in rollout (YouTube today, until the YouTube API
 * Services compliance audit clears — until then every video uploaded through
 * the API is locked to private by YouTube, silently and with no appeal, so a
 * customer connecting a channel would be promised a publish nobody can watch).
 * `enabled` is what everyone else may connect. Reconnect-only socials are in
 * neither list. The owner carve-out is inert once a platform lands in `enabled`.
 */
export interface ConnectSocials {
  supported: readonly string[];
  enabled: readonly string[];
}

export function supportsConnect(
  social: string,
  connect: ConnectSocials,
  opts?: { isAppOwner?: boolean },
): boolean {
  if (!connect.supported.includes(social)) {
    return false;
  }

  return connect.enabled.includes(social) || Boolean(opts?.isAppOwner);
}

export function supportsScheduledComment(social: string, opts?: { isAppOwner?: boolean }): boolean {
  if ((REPLY_CAPABLE_SOCIALS as readonly string[]).includes(social)) {
    return true;
  }

  return (
    Boolean(opts?.isAppOwner) && (OWNER_ONLY_REPLY_SOCIALS as readonly string[]).includes(social)
  );
}

/**
 * Whether this specific connection can post a follow-up comment right now.
 *
 * The platform supporting it is not enough: a token authorized before the
 * comment permission existed will be refused.
 *
 * Only a *known* loss returns false. An account we know nothing about — every
 * Threads account, since Threads reports no grants — reads as usable, because
 * treating uncertainty as failure would break the feature for the people it
 * already works for.
 *
 * Not currently consumed by the composer: a missing permission is transient
 * (it disappears on reconnect, and never applies to a new signup), so the
 * signal is carried by the Accounts panel and the sidebar rather than repeated
 * on every surface that touches comments.
 */
export function accountSupportsScheduledComment(
  account: Pick<Account, "social" | "unavailable_capabilities">,
  opts?: { isAppOwner?: boolean },
): boolean {
  if (!supportsScheduledComment(account.social, opts)) {
    return false;
  }

  return !(account.unavailable_capabilities ?? []).includes("first_comment");
}

/** Short wording for a lost capability. Mirrors App\Enums\AccountCapability::label(). */
export const CAPABILITY_LABELS: Record<AccountCapability, string> = {
  first_comment: "Follow-up comments",
  inbox: "Inbox",
  post_import: "Post import",
  post_insights: "Post insights",
};

export function capabilityLabel(capability: AccountCapability): string {
  return CAPABILITY_LABELS[capability] ?? capability;
}

/**
 * The networks that accept a follow-up comment, as a sentence fragment
 * ("Threads, Instagram, and Facebook") — derived so the composer copy can never
 * drift from the capability lists above.
 */
export function replyCapableSocialsSentence(opts?: { isAppOwner?: boolean }): string {
  const ids: readonly string[] = opts?.isAppOwner
    ? [...REPLY_CAPABLE_SOCIALS, ...OWNER_ONLY_REPLY_SOCIALS]
    : REPLY_CAPABLE_SOCIALS;

  const names = ids.map(platformNetworkName);

  return new Intl.ListFormat("en", { style: "long", type: "conjunction" }).format(names);
}

/** Platforms that surface comments into the Inbox (read axis). */
export const INBOX_CAPABLE_SOCIALS = [
  "threads",
  "instagram",
  "facebook",
] as const satisfies readonly PlatformId[];

export function supportsInbox(social: string): boolean {
  return (INBOX_CAPABLE_SOCIALS as readonly string[]).includes(social);
}

/**
 * Maximum content length per platform.
 * Mirrors App\Rules\PlatformContentLength::LIMITS — keep in sync.
 */
export const CHARACTER_LIMITS: Partial<Record<PlatformId, number>> = {
  threads: 500,
  x: 280,
  instagram: 2200,
  linkedin: 3000,
  tiktok: 2200,
  facebook: 63206,
  pinterest: 500,
  youtube: 5000,
};

export function characterLimitForSocial(
  social: string,
  media: { type: string }[] = [],
): number | undefined {
  if (social === "tiktok" && media[0]?.type === "image") {
    return 4000;
  }

  return CHARACTER_LIMITS[social as PlatformId];
}

export function characterCountForSocial(value: string, social?: string): number {
  return social === "x" ? xCharacterCount(value) : value.length;
}

/**
 * Maximum comment length per platform — distinct from the post limits above
 * (a Facebook post allows 63206 characters, a Facebook comment 8000).
 * Mirrors App\Rules\CommentContentLength::LIMITS — keep in sync.
 */
export const COMMENT_LIMITS: Partial<Record<PlatformId, number>> = {
  threads: 500,
  instagram: 2200,
  facebook: 8000,
  linkedin: 1250,
};

/** Threads, the first platform to ship the capability, has the tightest limit. */
export const COMMENT_LIMIT_FALLBACK = 500;

export function commentLimitForSocial(social: string): number {
  return COMMENT_LIMITS[social as PlatformId] ?? COMMENT_LIMIT_FALLBACK;
}

/**
 * The strictest limit across a set of socials. The composer sends one follow-up
 * body that fans out to every selected account, so it has to fit the tightest
 * of them. Socials with no comment capability are ignored — they never get a
 * scheduled comment attached.
 */
export function commentLimitAcrossSocials(socials: Iterable<string>): number {
  const limits = [...socials]
    .map((social) => {
      return COMMENT_LIMITS[social as PlatformId];
    })
    .filter((limit): limit is number => {
      return limit !== undefined;
    });

  return limits.length === 0 ? COMMENT_LIMIT_FALLBACK : Math.min(...limits);
}
