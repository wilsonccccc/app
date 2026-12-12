export type LlmsPage = { path: string; label: string; blurb: string };

/**
 * The hand-written index behind /llms.txt and /llms-full.txt, one entry per
 * marketing page. Docs pages and blog articles are appended from their front
 * matter, so only the hubs for those sections are listed here.
 */
export const llmsSections = {
  Pages: [
    {
      path: "/",
      label: "Home",
      blurb:
        "Open-source social media scheduler (AGPL-3.0). Schedule social posts from a dashboard or trigger them via REST API and MCP.",
    },
    {
      path: "/pricing",
      label: "Pricing",
      blurb: "Plans, limits, and what is included on each tier.",
    },
    {
      path: "/for/agencies",
      label: "For agencies",
      blurb:
        "Social media management built for agencies: one workspace per client holding every account (including multiple accounts per network), unlimited freelancers and client reviewers on paid plans, client approvals before anything publishes, client links so clients connect their own accounts without sharing passwords, and flat pricing from $19/mo — no per-seat or per-social-set fees.",
    },
    {
      path: "/for/business",
      label: "For business",
      blurb:
        "Social media scheduling for businesses with several accounts: manage multiple Instagram, Facebook, and TikTok profiles for different stores or brands in one workspace, then add unlimited colleagues and leadership sign-off on any paid plan without per-seat fees.",
    },
    {
      path: "/agents",
      label: "Social media CLI for AI agents",
      blurb:
        "Zilfu's command line for AI agents: sixteen commands to schedule, publish, and measure posts across Instagram, TikTok, Facebook, LinkedIn, Pinterest, Threads, and X. Install it with npm, add --json to any command for machine-readable output, and drive it from a shell, a cron job, or CI. A hosted MCP server, a REST API, and webhooks are available on every plan. Inviting an agent with restricted permissions and routing its work into approvals requires a paid plan.",
    },
    {
      path: "/vs",
      label: "Comparisons",
      blurb:
        "Zilfu compared with 15 other schedulers — Hootsuite, Buffer, Later, Metricool, Sprout Social, Sendible, Agorapulse, SocialPilot, Publer, SocialBee, Loomly, Planoly, Pallyy, Vista Social and Planable. Covers what each one meters (per seat, per social account, or per workspace) and where each genuinely beats Zilfu.",
    },
    {
      path: "/vs/buffer",
      label: "Buffer alternative",
      blurb:
        "Zilfu vs Buffer — flat pricing from $19/month, full REST API, MCP server, and webhooks across Instagram, TikTok, LinkedIn, Threads, Pinterest, Facebook, and X.",
    },
    {
      path: "/vs/hootsuite",
      label: "Hootsuite alternative",
      blurb:
        "Zilfu vs Hootsuite — flat paid plans with unlimited team members and approval workflows instead of $99–$249 per-user pricing, with plans starting at $19/month.",
    },
    {
      path: "/vs/later",
      label: "Later alternative",
      blurb:
        "Zilfu vs Later (later.com) — no social sets, so multiple same-network accounts cost nothing extra; flat paid plans from $19/mo with unlimited posts, members and approvals, plus X support and a full REST API.",
    },
    {
      path: "/vs/metricool",
      label: "Metricool alternative",
      blurb:
        "Zilfu vs Metricool — no brand slots (multiple same-network accounts in one workspace), no +$5/mo X add-ons, API and MCP on every plan, and approvals plus unlimited members on every paid plan instead of behind Advanced (~$53/mo).",
    },
    {
      path: "/vs/sendible",
      label: "Sendible alternative",
      blurb:
        "Zilfu vs Sendible — client approvals and unlimited team members on every flat plan from $19/mo, instead of approvals gated behind Sendible's $89 Traction tier and bundled per-tier user limits. Sendible leads on white-label client dashboards and a unified inbox.",
    },
    {
      path: "/vs/sprout-social",
      label: "Sprout Social alternative",
      blurb:
        "Zilfu vs Sprout Social — scheduling, approvals, and multi-account publishing on a flat plan from $19/mo with unlimited team members, instead of Sprout's per-seat pricing (about $199/seat) and approvals gated at its Professional tier. Sprout leads on enterprise listening and a unified inbox.",
    },
    {
      path: "/vs/pallyy",
      label: "Pallyy alternative",
      blurb:
        "Zilfu vs Pallyy — multiple accounts per network in one flat plan from $19/mo with unlimited team members, instead of Pallyy's per-social-set pricing (a second same-network account is another set, about $10/mo) and about $10/mo per extra user. Pallyy leads on its social inbox and Instagram grid planner.",
    },
    {
      path: "/vs/agorapulse",
      label: "Agorapulse alternative",
      blurb:
        "Zilfu vs Agorapulse — flat paid pricing with unlimited team members and approvals from $19/mo, instead of Agorapulse's per-seat pricing (about $79–$149 per seat), a 10-profile cap, and approvals gated at its Professional tier. Agorapulse leads on its unified inbox, social listening, and ROI reporting.",
    },
    {
      path: "/vs/planoly",
      label: "Planoly alternative",
      blurb:
        "Zilfu vs Planoly — multiple accounts per network and every platform on one flat plan from $19/mo with unlimited users, instead of Planoly's Instagram-first, per-social-set pricing with paid seats. Planoly leads on its visual Instagram grid planner and shoppable storefront.",
    },
    {
      path: "/vs/loomly",
      label: "Loomly alternative",
      blurb:
        "Zilfu vs Loomly — approvals and unlimited users on every paid plan from $19/mo, instead of Loomly's ~$49 entry for 3 users and a jump to ~$249 for unlimited (clients count against your seat cap). Loomly leads on content ideation and asset mockups.",
    },
    {
      path: "/vs/socialbee",
      label: "SocialBee alternative",
      blurb:
        "Zilfu vs SocialBee — flat paid pricing with unlimited team members and approvals from $19/mo, instead of SocialBee's per-profile and per-seat metering with approvals gated at its $49 tier. SocialBee leads on evergreen category content recycling and its AI copilot.",
    },
    {
      path: "/vs/publer",
      label: "Publer alternative",
      blurb:
        "Zilfu vs Publer — flat paid pricing instead of Publer's per-account ($4–7/mo each) plus per-member ($2–3/mo each) calculator, with analytics, API, and unlimited teammates from $19/mo. 10 accounts with analytics run ~$69/mo on Publer vs $19 flat on Zilfu. Publer leads on network breadth and bulk CSV scheduling.",
    },
    {
      path: "/vs/socialpilot",
      label: "SocialPilot alternative",
      blurb:
        "Zilfu vs SocialPilot — client approvals and API on every flat plan from $19/mo with unlimited team members, instead of approvals gated at SocialPilot's $100 Premium tier, API at Enterprise, and $4/account + $5/user add-on fees. SocialPilot leads on its white-label dashboard, its social inbox, and bulk CSV scheduling.",
    },
    {
      path: "/vs/vista-social",
      label: "Vista Social alternative",
      blurb:
        "Zilfu vs Vista Social — $79 buys 100 accounts with unlimited users on Zilfu vs 15 profiles and 3 seats on Vista Social, with X included on every plan instead of a $29/mo-per-profile add-on. Vista Social leads on network breadth, its unified inbox, review management, and listening.",
    },
    {
      path: "/vs/planable",
      label: "Planable alternative",
      blurb:
        "Zilfu vs Planable — approvals, analytics, and unlimited posts included on flat plans from $19/mo, instead of Planable's per-workspace pricing ($33–49 per client per month) with 60–150 post caps and analytics as a paid add-on. Planable leads on multi-level approval chains, on-post annotations, and universal content.",
    },
    {
      path: "/privacy",
      label: "Privacy policy",
      blurb: "How user data and connected social accounts are handled.",
    },
    { path: "/terms", label: "Terms of service", blurb: "Rules for using the Zilfu service." },
  ],
  Features: [
    {
      path: "/features/link-in-bio",
      label: "Link in bio",
      blurb:
        "A Linktree alternative built into Zilfu’s scheduler: a mobile-friendly link-in-bio page at zilfu.app/u/your-slug with links, image and video embeds, social icons that sync from connected accounts, five customizable themes, and a live preview — included with your plan, no separate subscription, with a separate page per workspace for creators, businesses, and agencies.",
    },
    {
      path: "/features/first-comment",
      label: "First comment",
      blurb:
        "Schedule a comment that auto-posts on your own post: keep links out of the post so the algorithm doesn’t suppress reach, then drop your CTA, hashtags, or a follow-up in an automatic comment instead. Set it once when you schedule the post — post it right away or land it a little later to ride the post’s momentum — and edit or cancel it any time before it goes out.",
    },
    {
      path: "/features/client-links",
      label: "Client links",
      blurb:
        "Send a client one link and they connect their own Instagram, Facebook, TikTok, LinkedIn, Threads or Pinterest accounts into their workspace by signing in on the network itself: no password shared, no Zilfu account or seat for the client. They pick which Facebook Pages or LinkedIn organizations to share; links last 48 hours and can be revoked; the agency gets an email each time one is used; reconnecting an account already in the workspace takes no extra plan slot. On every paid plan.",
    },
    {
      path: "/features/inbox",
      label: "Social inbox",
      blurb:
        "One inbox for the comments people leave on your Threads, Instagram and Facebook posts, inside the scheduler you publish from. Each back-and-forth stays together as a single conversation showing who wrote it, when, and which post it came from; you reply publicly as the connected account without opening another app, filter to one account, and archive what is handled — with the conversation reopening at the top if that person writes again. Public comments only, not DMs, and included on every plan.",
    },
    {
      path: "/features/approvals",
      label: "Approvals",
      blurb:
        "Content approval workflows on every paid plan: posts enter a Pending state that holds the schedule until an approver signs off or requests changes, reviewers do not add a seat charge, and per-post comments keep internal notes separate from client-visible ones.",
    },
    {
      path: "/features/scheduling",
      label: "Scheduling",
      blurb:
        "Schedule posts to an exact time or into recurring weekly slots, fill the Smart Queue with one click, publish now, and rely on automatic daily token refresh — all in your organization timezone.",
    },
    {
      path: "/features/analytics",
      label: "Analytics",
      blurb:
        "Analytics on every plan: one account at a time, in that network's own metrics — Threads quotes, Pinterest saves and outbound clicks, Instagram views and reach — each with a plain-English definition, plus per-account best times, top posts, CSV export, and automatic refresh every four hours.",
    },
    {
      path: "/features/team",
      label: "Team & permissions",
      blurb:
        "Every paid plan includes unlimited team members and workspaces, granular per-person permissions (create, edit, publish, approve, delete, manage accounts, manage team), and approve-only access for clients.",
    },
    {
      path: "/features/multiple-accounts",
      label: "Multiple accounts per network",
      blurb:
        "Connect as many accounts per network as you have — several Facebook pages, multiple X profiles, two LinkedIn organizations — in one workspace, with no social-set fees; your plan caps the total accounts, not the per-network count.",
    },
    {
      path: "/features/api",
      label: "Developer API",
      blurb:
        "A full REST API on every plan: named Bearer tokens, endpoints for posts, media, workspaces, accounts, slots, and billing, plus webhooks — fully documented at zilfu.app/docs.",
    },
    {
      path: "/features/ai-assistant",
      label: "AI assistant (MCP)",
      blurb:
        "Connect any MCP-compatible AI assistant, like Claude, to draft, schedule, and publish in your workspace through a personal access token, within your permissions and plan limits.",
    },
  ],
  "Supported channels": [
    {
      path: "/channels/facebook",
      label: "Facebook",
      blurb: "Publish and schedule Facebook posts.",
    },
    {
      path: "/channels/instagram",
      label: "Instagram",
      blurb: "Publish and schedule Instagram posts.",
    },
    { path: "/channels/threads", label: "Threads", blurb: "Publish and schedule Threads posts." },
    { path: "/channels/tiktok", label: "TikTok", blurb: "Publish and schedule TikTok posts." },
    {
      path: "/channels/linkedin",
      label: "LinkedIn",
      blurb: "Publish and schedule LinkedIn posts.",
    },
    {
      path: "/channels/pinterest",
      label: "Pinterest",
      blurb: "Publish and schedule Pinterest posts.",
    },
    { path: "/channels/x", label: "X", blurb: "Publish and schedule X posts." },
  ],
  "Free tools": [
    {
      path: "/tools",
      label: "Free tools",
      blurb:
        "Free tools for social media managers — character counter, Instagram font and line break generators, engagement rate calculator, hashtag counter, thread splitter, UTM builder, image resizer, Instagram grid maker, and the 2026 image size cheat sheet.",
    },
    {
      path: "/tools/character-counter",
      label: "Character Counter",
      blurb:
        "Check your post against every platform's limit at once — X, Instagram, LinkedIn, TikTok, and more, with X's link rules applied.",
    },
    {
      path: "/tools/instagram-font-generator",
      label: "Instagram Font Generator",
      blurb:
        "Turn plain text into 𝐛𝐨𝐥𝐝, 𝘪𝘵𝘢𝘭𝘪𝘤, 𝓈𝒸𝓇𝒾𝓅𝓉, and 20+ fancy styles for bios, captions, and comments. Copy-paste ready.",
    },
    {
      path: "/tools/instagram-line-break-generator",
      label: "Instagram Line Break Generator",
      blurb:
        "Make caption spacing survive the paste. No more walls of text when Instagram eats your line breaks.",
    },
    {
      path: "/tools/engagement-rate-calculator",
      label: "Engagement Rate Calculator",
      blurb:
        "Calculate engagement by followers, reach, or impressions — with per-platform benchmarks that tell you if it's good.",
    },
    {
      path: "/tools/hashtag-counter",
      label: "Hashtag Counter",
      blurb:
        "Count hashtags against 2026 limits — including Instagram's new 5-hashtag cap — and catch duplicates before posting.",
    },
    {
      path: "/tools/thread-splitter",
      label: "Thread Splitter",
      blurb:
        "Split long text into a ready-to-post thread for X or Threads, with smart breaks and optional (1/n) numbering.",
    },
    {
      path: "/tools/utm-builder",
      label: "UTM Builder",
      blurb:
        "Build clean campaign tracking URLs with presets for Instagram, Facebook, X, LinkedIn, and email.",
    },
    {
      path: "/tools/social-media-image-sizes",
      label: "Social Media Image Sizes",
      blurb:
        "The 2026 cheat sheet: every post, story, profile, and cover dimension for all eight major platforms.",
    },
    {
      path: "/tools/image-resizer",
      label: "Image Resizer",
      blurb:
        "Resize one image for every network — crop with a focal point or fit with a blurred background. Nothing gets uploaded.",
    },
    {
      path: "/tools/instagram-grid-maker",
      label: "Instagram Grid Maker",
      blurb:
        "Split a photo into a 3×3, 3×2, or 3×1 puzzle grid or carousel slides, with a live profile preview and posting order built in.",
    },
  ],
  Documentation: [
    {
      path: "/docs",
      label: "Documentation",
      blurb:
        "Zilfu documentation — using the product, every social network, AI agents, the REST API, and the CLI.",
    },
  ],
  Blog: [{ path: "/blog", label: "Blog index", blurb: "All articles." }],
  Changelog: [
    {
      path: "/changelog.md",
      label: "Changelog",
      blurb:
        "New features and fixes in each release, newest first, as Markdown. The same list is an Atom feed at /changelog.xml.",
    },
  ],
} satisfies Record<string, LlmsPage[]>;
