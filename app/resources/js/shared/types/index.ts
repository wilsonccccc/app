export type User = {
  id: number;
  name: string;
  email: string;
  email_verified_at: string | null;
  is_admin: boolean;
  is_app_owner: boolean;
};

/**
 * Flash messages are plain strings, except connect outcomes that carry a
 * separate next step to show under the headline.
 */
export type FlashMessage = string | { title: string; description?: string | null };

export type SpacePermission =
  | "create_posts"
  | "edit_posts"
  | "publish_posts"
  | "approve_posts"
  | "delete_posts"
  | "manage_accounts"
  | "manage_team";

export type OrganizationRole = "owner" | "creator" | "publisher" | "approver" | "manager";

export type Space = {
  id: number;
  name: string;
  timezone?: string | null;
  user_id?: number;
  is_owner?: boolean;
  /** Exact predefined role; null identifies a legacy custom permission bundle. */
  role?: OrganizationRole | null;
  permissions?: SpacePermission[];
  /** The organization holding this space; a user's spaces can span several. */
  organization_id?: number;
  organization_name?: string | null;
};

export type Account = {
  id: number;
  social: string;
  display_name: string;
  handler: string;
  /** The account's page/profile on the platform. Null when it has no public URL. */
  profile_url?: string | null;
  avatar: string | null;
  is_active: boolean;
  /**
   * When the plan stopped covering this account and the server parked it —
   * `is_active` false with a timestamp beside it.
   *
   * Null while the account is active, and null when `is_active` is false
   * because the user switched it off themselves. That is the whole job of this
   * field: the two look identical otherwise, and they want opposite things
   * said. Activating an account clears it, so a timestamp always means the
   * account is parked right now, never that it once was.
   */
  quota_parked_at: string | null;
  disconnected_at: string | null;
  /**
   * Features this connection is known to have lost, because the token predates
   * the permission they need or the user withheld it. Empty also means
   * "unknown" — the platform never told us — so never read a missing entry as
   * proof the feature works.
   *
   * Mirrors App\Enums\AccountCapability.
   */
  unavailable_capabilities?: AccountCapability[];
};

export type SidebarAccount = Pick<
  Account,
  | "id"
  | "social"
  | "display_name"
  | "handler"
  | "avatar"
  | "is_active"
  | "quota_parked_at"
  | "disconnected_at"
  | "profile_url"
>;

export type PlatformIncident = {
  platform: string;
  name: string;
  source: string;
  source_url: string;
};

export type PlatformProviderStatus = {
  id: string;
  name: string;
  status: "operational" | "degraded" | "unknown";
  status_url: string;
  platforms: string[];
  notices: string[];
  checked_at: string | null;
};

export type AccountCapability = "first_comment" | "inbox" | "post_import" | "post_insights";

export type ScheduledComment = {
  id: number;
  content: string;
  status: number;
  delay_minutes: number;
  scheduled_at: string | null;
  published_at: string | null;
  metadata: Record<string, unknown> | null;
  post_id: number;
  account_id: number;
  created_at: string;
  updated_at: string;
};

export type PostMetric = {
  key: string;
  label: string;
  /**
   * Null whenever `status` serves no value — a metric the platform never
   * delivered and one it refused are the same absence here, which is why the
   * reason travels beside it rather than being guessed from the null.
   */
  value: number | null;
  status: string;
  reason: string | null;
};

export type Post = {
  created_with?: "web" | "api" | "cli" | "mcp" | "import" | null;
  id: number;
  content: string;
  status: string;
  scheduled_at: string | null;
  published_at: string | null;
  metadata: Record<string, unknown> | null;
  type?: "text" | "image" | "video" | "carousel";
  analytics: Record<string, number> | null;
  /**
   * The account's declared post metrics, labelled by the server's catalogue.
   * Present only when the post's account is loaded; a metric the platform
   * reports but did not deliver carries a null value rather than a zero.
   */
  analytics_metrics?: PostMetric[];
  cluster_id: string;
  account_id: number;
  account: Account;
  children: Post[];
  scheduled_comments?: ScheduledComment[];
  media: Media[];
  review?: PostReview | null;
};

export type ReviewCommentAuthor = {
  type: "member";
  name: string | null;
};

export type ReviewComment = {
  id: number;
  body: string;
  author: ReviewCommentAuthor;
  created_at: string;
};

export type PostReview = {
  id: number;
  post_id: number;
  decision: "approved" | "changes_requested" | null;
  publish_now: boolean;
  requested_at: string | null;
  decided_at: string | null;
  scheduled_at: string | null;
  requested_by?: { id: number; name: string | null } | null;
  decided_by?: { type: "member" | "client"; name: string | null } | null;
  comments?: ReviewComment[];
  rounds?: ReviewRound[];
  post?: Post | null;
};

export type ReviewRound = {
  id: number;
  decision: "approved" | "changes_requested";
  publish_now: boolean;
  requested_at: string | null;
  decided_at: string | null;
  scheduled_at: string | null;
  requested_by?: { id: number; name: string | null } | null;
  decided_by?: { id: number; name: string | null } | null;
};

export type Media = {
  id: number;
  type: string;
  url: string;
  name: string | null;
  mime: string;
  /** Null on imported assets, which we never held and so never measured. */
  width: number | null;
  height: number | null;
  size: number | null;
  /** Seconds, for video the server could measure; null for everything else. */
  duration?: number | null;
  alt: string | null;
  order: number;
};

export type Slot = {
  id: number;
  day_of_week: number;
  time: string;
};

export type SettingsPanelPayload =
  | {
      section: "accounts";
      props: {
        space: Pick<Space, "id" | "name">;
        accounts: { data: Account[] };
        client_account_ids: number[];
        connect_links: {
          available: boolean;
          can_upgrade: boolean;
          active: { id: number; url: string; expires_at: string } | null;
        };
      };
    }
  | {
      section: "posting-times";
      props: {
        space: Pick<Space, "id" | "name" | "timezone">;
        slots: { data: Slot[] };
        availableSlots: Array<{ datetime: string; timestamp_ms: number; label: string }>;
      };
    }
  | {
      /** Both developer sections read the same payload — see ApiSettingsProps. */
      section: "ai-agents" | "api";
      props: {
        apiKey: {
          id: number;
          masked: string;
          created_at: string;
          last_used_at: string | null;
        };
        tokens: Array<{
          id: number;
          name: string;
          created_at: string;
          last_used_at: string | null;
        }>;
        mcpUrl: string;
        apiUrl: string;
      };
    }
  | {
      section: "webhooks";
      props: {
        space: Pick<Space, "id" | "name">;
        webhooks: {
          data: Array<{
            id: number;
            url: string;
            events: string[];
            is_active: boolean;
            created_at: string;
            updated_at: string;
          }>;
        };
      };
    };

export type PlanKey = "free" | "pro" | "business" | "scale";

/** The plan an account is on: a catalog plan, or "none" when it has no plan at all. */
export type CurrentPlanKey = PlanKey | "none";

/** One entry of the server's plan catalog (Plan::catalog()). */
export type PlanInfo = {
  key: PlanKey;
  label: string;
  account_limit: number;
  monthly_price_cents: number;
  monthly_post_limit: number | null;
  /** Total active organization users, including the owner; null means unlimited. */
  team_member_limit: number | null;
  trial_available: boolean;
};

export type Quota = {
  subscribed: boolean;
  is_gifted: boolean;
  plan: CurrentPlanKey;
  plan_label: string;
  accounts_used: number;
  max_connectable_accounts: number | null;
  posts_used_this_month: number;
  monthly_post_limit: number | null;
  on_trial: boolean;
  /** When the trial ends (ISO 8601), or null when not on one. */
  trial_ends_at: string | null;
  /** A card on file: a trial with one converts by itself when it ends. */
  has_payment_method: boolean;
  /** A charge Stripe is still retrying. Plan caps are retained throughout, so this is the only signal. */
  past_due: boolean;
};

export type Paginated<T> = {
  data: T[];
  links: {
    first: string | null;
    last: string | null;
    prev: string | null;
    next: string | null;
  };
  meta: {
    current_page: number;
    from: number | null;
    last_page: number;
    path: string;
    per_page: number;
    to: number | null;
    total: number;
  };
};
