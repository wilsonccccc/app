export type BackofficeUserDetail = {
  id: number;
  name: string;
  email: string;
  auth_method: "google" | "email";
  is_admin: boolean;
  email_verified_at: string | null;
  onboarded_at: string | null;
  last_activity_at: string | null;
  created_at: string;
};

/** The pools plus the subscription lifecycle behind them. */
export type BackofficeBilling = BackofficeOrganizationQuota & {
  on_trial: boolean;
  trial_started_at: string | null;
  trial_ends_at: string | null;
  /** Set once a subscription is cancelled: the day access ends. */
  cancels_at: string | null;
  customer_since: string | null;
  payment_method: { brand: string; last_four: string | null } | null;
  legacy_free_plan_at: string | null;
};

/** Authored root posts in scope; imported posts count only in `imported`. */
export type BackofficePostTotals = {
  created: number;
  imported: number;
  scheduled: number;
  published_last_30_days: number;
  failed_last_30_days: number;
  last_published_at: string | null;
};

export type BackofficeRecentPost = {
  id: number;
  excerpt: string;
  status: number;
  status_label: string;
  error: string | null;
  date: string | null;
  author: { id: number; name: string } | null;
  account: { social: string; display_name: string; handler: string; avatar: string | null } | null;
  space: { id: number; name: string } | null;
};

export type BackofficeAccountStatus = "connected" | "parked" | "disconnected";

export type BackofficeAccountRow = {
  id: number;
  social: string;
  display_name: string;
  handler: string;
  avatar: string | null;
  space: { id: number; name: string };
  status: BackofficeAccountStatus;
  connected_at: string;
  disconnected_at: string | null;
  analytics_fetched_at: string | null;
  published_last_30_days: number;
};

export type BackofficeApiAccess = {
  keys: {
    id: number;
    name: string;
    user: { id: number; name: string | null };
    last_used_at: string | null;
    expires_at: string | null;
    created_at: string;
  }[];
  connections: {
    client: string;
    user: { id: number; name: string | null };
    last_issued_at: string | null;
  }[];
};

export type BackofficeIntegrations = {
  webhooks: {
    id: number;
    host: string;
    events: number;
    is_active: boolean;
    space: string | null;
  }[];
  bio_pages: { id: number; slug: string; url: string; is_enabled: boolean; space: string | null }[];
  shared_reports: { count: number; views: number };
};

export type BackofficeOwnedOrganization = {
  id: number;
  name: string;
  members_count: number;
  spaces_count: number;
  created_at: string;
};

export type BackofficeMembership = {
  organization: BackofficeOrganizationRef;
  owner: { id: number; name: string; email: string } | null;
  role: string;
  joined_at: string | null;
  suspended_at: string | null;
};

/** What deleting a user takes with it through the database cascades. */
export type BackofficeDeletionImpact = {
  posts: number;
  posts_in_other_organizations: number;
  organizations: number;
  members_losing_access: number;
  spaces: number;
  accounts: number;
};

export type BackofficeUserRow = {
  id: number;
  name: string;
  email: string;
  created_at: string;
  last_activity_at: string | null;
  plan_label: string;
  is_gifted: boolean;
  /** Stripe's status for the subscription, null without one. */
  subscription_status: string | null;
  /** On a paid plan: bulk delete skips these, so they cannot be selected. */
  subscribed: boolean;
  accounts_count: number;
  /** Null when the plan doesn't cap it. */
  max_connectable_accounts: number | null;
  posts_used_this_month: number;
  monthly_post_limit: number | null;
  created_posts_count: number;
};

export type BackofficeUserRole = "all" | "solo" | "owner" | "member";

export type BackofficeUserSortKey = "name" | "last_activity" | "joined" | "accounts" | "posts";

export type BackofficeUserFilters = {
  search: string;
  activity: string;
  plan: string;
  accounts: string;
  role: string;
};

/** Enough of an organization to link back to it. */
export type BackofficeOrganizationRef = {
  id: number;
  name: string;
};

export type BackofficeSpaceOwner = {
  id: number;
  name: string;
  email: string;
};

/**
 * The plan pools an organization runs on. Both are its owner's — that is who
 * the server enforces them against — and both are cumulative across every
 * space that owner owns. A null limit means the plan is uncapped there.
 */
export type BackofficeOrganizationQuota = {
  plan: string;
  plan_label: string;
  is_gifted: boolean;
  subscribed: boolean;
  subscription_status: string | null;
  accounts_used: number;
  max_connectable_accounts: number | null;
  posts_used_this_month: number;
  monthly_post_limit: number | null;
};

export type BackofficeOrganizationDetail = {
  id: number;
  name: string;
  timezone: string;
  logo_url: string | null;
  created_at: string;
  owner: BackofficeSpaceOwner & { last_activity_at: string | null };
};

export type BackofficeOrganizationStats = BackofficePostTotals & {
  spaces: number;
  members: number;
};

export type BackofficeInvitation = {
  id: number;
  email: string;
  invited_by: string | null;
  created_at: string;
  expires_at: string | null;
  expired: boolean;
};

export type BackofficeMediaStorage = {
  files_count: number;
  bytes: number;
  unknown_size_count: number;
};

export type BackofficeOrganizationSpace = {
  id: number;
  name: string;
  created_at: string;
  accounts_count: number;
  slots_count: number;
  /** Posts this space spent from the owner's monthly pool. */
  posts_this_month: number;
  last_published_at: string | null;
  owner: BackofficeSpaceOwner | null;
  /** False when this space bills to a pool other than the one on the page. */
  owned_by_organization_owner: boolean;
};

export type BackofficeSpace = {
  id: number;
  name: string;
  created_at: string;
  members_count: number;
  accounts_count: number;
  slots_count: number;
  created_posts_count: number;
  imported_posts_count: number;
  owner: BackofficeSpaceOwner | null;
  organization: BackofficeOrganizationRef | null;
};

export type BackofficeOrganizationMember = {
  id: number;
  name: string;
  email: string;
  role: string;
  created_posts_count: number;
  joined_at: string | null;
  last_activity_at: string | null;
  /** Set when a plan downgrade suspended the membership. */
  suspended_at: string | null;
};

export type BackofficePublishedSocialCount = {
  social: string;
  count: number;
};

export type BackofficePostSocialSummary = BackofficePublishedSocialCount & {
  statuses: Record<string, number>;
};

/** A post in the backoffice ledger. */
export type BackofficePublishedPost = {
  id: number;
  created_with: string | null;
  published_at: string | null;
  activity_at: string;
  status: number;
  /** The UTC activity day used by both the chart and the ledger. */
  date: string;
  user: { id: number; name: string; email: string } | null;
  account: {
    id: number;
    social: string;
    display_name: string;
    handler: string;
    avatar: string | null;
  } | null;
  space: { id: number; name: string } | null;
};

export type BackofficePublishedDay = {
  /** UTC day, `YYYY-MM-DD`. */
  date: string;
  count: number;
  statuses: Record<string, number>;
  /** That day's matching posts per platform, biggest first. */
  socials: BackofficePublishedSocialCount[];
};

export type BackofficeWebhookPlatform = {
  platform: string;
  status: "ok" | "warn" | "dead" | "unknown";
  last_received_at: string | null;
  last_verification_at: string | null;
  received_24h: number;
  received_7d: number;
  invalid_signature_24h: number;
  sync_caught_7d: number;
};

export type BackofficeWebhookEvent = {
  id: number;
  platform: string;
  kind: "received" | "invalid_signature" | "verification" | "sync_caught";
  events_count: number;
  payload: unknown;
  created_at: string | null;
};

/** A feature flag as the flags page lists it. */
export interface BackofficeFlag {
  name: string;
  label: string;
  description: string;
  /** On for everyone, whatever each user's own flag says. */
  everyone: boolean;
  /** How many users it was turned on for by name. */
  people: number;
}

/** A feature flag as one user's page lists it. */
export interface BackofficeUserFlag {
  name: string;
  label: string;
  description: string;
  everyone: boolean;
  /** The user's own flag, apart from `everyone`. */
  enabled: boolean;
}
