export type PricingPlan = {
  key: "pro" | "business" | "scale";
  label: string;
  account_limit: number;
  monthly_price_cents: number;
  monthly_post_limit: number | null;
  team_member_limit: number | null;
  trial_available: boolean;
};

export type Pricing = {
  currency: string;
  trial_days: number;
  plans: PricingPlan[];
};

export const planDescriptions: Record<PricingPlan["key"], string> = {
  pro: "For creators running a few brands.",
  business: "For agencies managing many clients.",
  scale: "For larger agencies and operators.",
};

export function formatPrice(cents: number, currency: string): string {
  return new Intl.NumberFormat("en-US", {
    style: "currency",
    currency,
    minimumFractionDigits: cents % 100 === 0 ? 0 : 2,
    maximumFractionDigits: 2,
  }).format(cents / 100);
}

export function formatLimit(limit: number | null): string {
  return limit === null ? "Unlimited" : limit.toLocaleString("en-US");
}

export const featureGroups = [
  {
    title: "Plans & limits",
    features: [
      {
        label: "Price",
        description:
          "The monthly subscription price in USD. Switch plans at any time; Stripe prorates the change.",
        kind: "price",
      },
      {
        label: "Social accounts",
        description:
          "How many social accounts your plan holds, pooled across every workspace you own. An account that has expired still holds its place until you remove it; reconnecting one is free.",
        kind: "account_limit",
      },
      {
        label: "Posts per month",
        description:
          "The monthly post allowance across your connected accounts and workspaces, including multi-account publishing and threads.",
        kind: "monthly_post_limit",
      },
      {
        label: "Seven networks",
        description:
          "Instagram, TikTok, LinkedIn, Threads, Pinterest, Facebook and X — connect and publish to every one of them.",
        kind: "included",
      },
    ],
  },
  {
    title: "Publishing",
    features: [
      {
        label: "Recurring time slots",
        description: "Set the weekly times a workspace publishes at.",
        kind: "included",
      },
      {
        label: "Smart Queue",
        description:
          "Shows your next nine open recurring slots, already-filled ones skipped, so you can schedule into the next free window in one click.",
        kind: "included",
      },
      {
        label: "Cross-post to multiple accounts",
        description: "One compose sends the same post to every account you pick.",
        kind: "included",
      },
      {
        label: "Calendar, table and feed views",
        description:
          "Three ways to see what is scheduled, with drag-and-drop rescheduling on the calendar.",
        kind: "included",
      },
      {
        label: "Unlimited drafts",
        description:
          "Save a post without scheduling it. Drafts never count toward the monthly post limit.",
        kind: "included",
      },
      {
        label: "Per-network options and limits",
        description:
          "Pinterest board and pin link, TikTok privacy and comment settings, Threads topic tag and the rest, set per network. The composer also checks each network’s character limit before a post can be scheduled.",
        kind: "included",
      },
      {
        label: "Media library",
        description:
          "Reusable images and video per workspace. Images too large for a network are automatically resized for it on the way out.",
        kind: "included",
      },
      {
        label: "Retry failed posts",
        description: "Change a scheduled post, or resend one that failed to publish.",
        kind: "included",
      },
    ],
  },
  {
    title: "Engagement",
    features: [
      {
        label: "First comment on Threads, Instagram and Facebook",
        description: "Schedule a follow-up comment that posts on your own post once it goes live.",
        kind: "included",
      },
      {
        label: "Social inbox",
        description:
          "Read and reply to public comments from Threads, Instagram and Facebook in one place. Comments only, not DMs.",
        kind: "included",
      },
      {
        label: "Link in bio",
        description:
          "A public bio page with link, header, social icon, text, image and embed blocks, in five themes.",
        kind: "included",
      },
    ],
  },
  {
    title: "Analytics & reporting",
    features: [
      {
        label: "Account analytics",
        description:
          "Follower and post metrics for each account, in that network’s own terms, refreshed every four hours. Which metrics a network reports varies, and X analytics are paused while they are reworked.",
        kind: "included",
      },
      {
        label: "CSV export",
        description: "Download an account’s metrics for the selected range as a CSV file.",
        kind: "included",
      },
      {
        label: "Shared client report links",
        description:
          "A public link a client can open without an account, on a rolling or fixed date range.",
        kind: "included",
      },
      {
        label: "Report branding",
        description:
          "Put your own name, logo, accent color and footer on shared report links, with Zilfu’s branding switched off.",
        kind: "included",
      },
    ],
  },
  {
    title: "Team & clients",
    features: [
      {
        label: "Workspaces",
        description:
          "Each workspace has its own accounts, posts and posting times. All workspaces share the organization’s timezone.",
        kind: "included",
      },
      {
        label: "Team members",
        description: "The total active members in your organization, including its owner.",
        kind: "team_member_limit",
      },
      {
        label: "Granular permissions",
        description:
          "Tick create, edit, publish, approve and delete posts, manage accounts and manage team per member. Permissions are set once per member and apply across every workspace in your organization.",
        kind: "included",
      },
      {
        label: "Client review access",
        description:
          "Invite a client with Approve posts only: they review and sign off, and cannot publish or edit.",
        kind: "included",
      },
      {
        label: "Approvals",
        description:
          "Members without publish permission send posts for review; an approver signs off or sends them back.",
        kind: "included",
      },
    ],
  },
  {
    title: "Automation & API",
    features: [
      {
        label: "REST APIs",
        description:
          "The same endpoints the app itself uses, authenticated with a named bearer token.",
        kind: "included",
      },
      {
        label: "Webhooks",
        description: "Signed callbacks per workspace for eight post, comment and account events.",
        kind: "included",
      },
      {
        label: "AI assistant (MCP)",
        description:
          "Connect Claude or another MCP client to schedule posts and read analytics, within your permissions and plan limits.",
        kind: "included",
      },
      {
        label: "CLI",
        description: "Sign in from your terminal and drive Zilfu from scripts.",
        kind: "included",
      },
      {
        label: "API rate limits",
        description: "The same request ceiling on every plan, plus 30 publish calls a minute.",
        kind: "api_rate_limit",
      },
    ],
  },
] as const;
