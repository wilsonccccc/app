import type {
  FlashMessage,
  Quota,
  SettingsPanelPayload,
  SidebarAccount,
  Space,
  PlatformIncident,
  PlanInfo,
  User,
} from "./index";

declare module "@inertiajs/core" {
  export interface InertiaConfig {
    sharedPageProps: {
      auth: {
        user: User | null;
        spaces: Space[];
        /** Suspended memberships shown for context but never offered as navigation targets. */
        paused_organizations: Array<{
          id: number;
          name: string;
          spaces: Array<Pick<Space, "id" | "name">>;
        }>;
      };
      flash: {
        new_token: string | null;
        new_space_id: number | null;
        oauth_success: FlashMessage | null;
        oauth_error: FlashMessage | null;
        success: string | null;
        error: string | null;
        new_webhook_secret: string | null;
      };
      impersonating: boolean;
      /** False on an install with no Stripe key: every plan limit is lifted and the billing screens are hidden. */
      billing_enabled: boolean;
      /** The free trial this owner still has to start, shown as an offer they cannot dismiss. */
      trial_offer: { days: number; plan: PlanInfo } | null;
      /** The plan picker: forced on an owner with no plan, opened on demand by a trialist. */
      plan_picker: {
        required: boolean;
        trial_ended: boolean;
        plans: PlanInfo[];
        stripe_key: string;
      } | null;
      /** Whether the product tour still owes this user its one unprompted showing. */
      product_tour: boolean;
      /** Local development only: mounts the dev command menu (⌘K). */
      dev_tools: boolean;
      current_space_id: number | null;
      settings_panel: SettingsPanelPayload | null;
      /** The organization the current space belongs to, shown to members too. */
      organization: {
        id: number;
        name: string;
        logo_url: string | null;
        /**
         * The whole team — owner first — since membership is organization-wide.
         * Names only: this rides every response to every member, and addresses
         * are the team page's to show.
         */
        people: { id: number; name: string }[];
        space_count: number;
      } | null;
      /** Lean current-space account identities used by the two-tier sidebar. */
      sidebar_accounts: SidebarAccount[];
      /**
       * What is wrong with this space's connections, as ids rather than counts:
       * one account can lose several capabilities at once, so `degraded` has to
       * be de-duplicated by account before anything can be counted.
       */
      account_alerts: {
        /** Account ids whose token is dead and needs reauthorizing. */
        disconnected: string[];
        /** "accountId:capability" for connections that lost a feature. */
        degraded: string[];
      };
      /** Confirmed provider incidents relevant to accounts in the current space. */
      platform_incidents: PlatformIncident[];
      failed_posts: boolean;
      /** Feature flags that are on for the signed-in person. */
      features: { assistant: boolean };
      /** Posts currently waiting for a decision in the active space. */
      approval_waiting: number;
      /** Conversations still waiting on a reply — the same set as the inbox's "Needs reply" tab. */
      inbox_unanswered: number;
      /**
       * The connect gate as the server answers it: every social whose OAuth
       * keys are set on the server. Read it via `useConnectableSocials`.
       */
      connect_socials: string[];
      media: {
        transform: boolean;
        host: string | null;
        limits: import("@/shared/lib/media-limits").MediaLimits;
      };
      quota: Quota | null;
    };
  }
}
