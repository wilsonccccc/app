import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowLeftRight,
  ArrowRight,
  ChartNoAxesColumn,
  Check,
  Code,
  Link as LinkIcon,
  Plus,
  Scale,
  UserPlus,
  Users,
} from "lucide-react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Planable Alternative — Approvals Without the Per-Workspace Meter | Zilfu";

const description =
  "A Planable alternative without per-workspace billing or post caps. Zilfu is flat from $19/mo with unlimited posts, analytics and approvals; Planable charges $33–49 per workspace, caps posts at 60–150 and sells analytics as an add-on.";

const url = `${siteOrigin}/vs/planable`;

const image = openGraphImage("/vs/planable");

// Mirrors Plan::accountLimit() and Plan::monthlyPriceCents() in app/.
const plans = [
  { name: "Pro", limit: 10, price: 19 },
  { name: "Business", limit: 100, price: 79 },
  { name: "Scale", limit: 300, price: 179 },
];

const faq = [
  {
    question: "Is Zilfu a cheaper Planable alternative?",
    answer:
      "For agencies and multi-client teams, yes. Zilfu is one flat plan from $19/month with unlimited workspaces, unlimited posts and analytics included, while Planable bills $33 to $49 per workspace per month, caps posts at 60 to 150 per workspace, and sells analytics as a $12 to $14 per-workspace add-on. A 10-client agency on Planable Pro with analytics runs about $610/month; Zilfu Business is $79/month flat for up to 100 accounts.",
  },
  {
    question: "Does Planable have a free plan?",
    answer:
      "No. Planable offers a trial of 50 posts total, not per month, with no X (Twitter) publishing during the trial. Zilfu plans start at $19/month for 10 connected accounts, with unlimited posts, team members and approvals.",
  },
  {
    question: "Does Planable limit how many posts I can schedule?",
    answer:
      "Yes. Planable Basic includes 60 posts per workspace per month and Pro includes 150, and even drafts count against the quota. Zilfu plans have unlimited posts, and drafts never count against anything.",
  },
  {
    question: "Are approvals included on Planable Basic?",
    answer:
      "Only partially. Planable Basic offers None and Optional approval types; there's no required-approval mode until Pro, and multi-level approvals are reserved for Enterprise. Zilfu includes approvals on every plan from $19: posts hold in a pending state until a teammate or client approves or requests changes, with unlimited client reviewers.",
  },
  {
    question: "Does Planable have an API?",
    answer:
      "Planable has no public developer API, only a Zapier integration. Zilfu includes a full REST API with tokens, signed webhooks and a hosted MCP server on every plan.",
  },
  {
    question: "What does Planable do that Zilfu does not?",
    answer:
      "Planable's review workflow goes deeper: multi-level approval chains, a kanban approvals view, one-click client approve, and comments and annotations directly on post previews. It also reviews non-social content (briefs, blog posts, emails, newsletters) in the same pipeline, publishes to YouTube and Google Business Profile today, and sells a social inbox as a paid add-on. Zilfu keeps sign-off simple, approve or request changes, and focuses on scheduling, approvals and analytics at a flat price.",
  },
];

export function meta() {
  return [
    { title: pageTitle },
    { name: "description", content: description },
    { name: "robots", content: "index,follow" },
    { tagName: "link", rel: "canonical", href: url },
    { property: "og:title", content: pageTitle },
    { property: "og:description", content: description },
    { property: "og:type", content: "website" },
    { property: "og:url", content: url },
    { property: "og:site_name", content: "Zilfu" },
    { property: "og:image", content: image },
    { name: "twitter:card", content: "summary_large_image" },
    { name: "twitter:title", content: pageTitle },
    { name: "twitter:description", content: description },
    { name: "twitter:image", content: image },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "WebPage",
        "@id": `${url}#webpage`,
        url,
        name: "Planable alternative",
        isPartOf: { "@id": `${siteOrigin}/#website` },
        about: { "@id": `${siteOrigin}/#software` },
        datePublished: "2026-07-05T00:00:00Z",
        dateModified: "2026-10-20T00:00:00Z",
        publisher: { "@id": `${siteOrigin}/#organization` },
      },
    },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "SoftwareApplication",
        "@id": `${siteOrigin}/#software`,
        name: "Zilfu",
        applicationCategory: "BusinessApplication",
        operatingSystem: "Web",
        url: `${siteOrigin}/`,
        description:
          "Plan, schedule, and publish social posts across every major network. Every plan includes unlimited posts, team members, and built-in approvals at one flat price, starting at $19/month.",
        offers: {
          "@type": "AggregateOffer",
          priceCurrency: "USD",
          lowPrice: "19",
          highPrice: "179",
          offerCount: plans.length,
          offers: plans.map((plan) => {
            return {
              "@type": "Offer",
              name: plan.name,
              price: String(plan.price),
              priceCurrency: "USD",
              category: "subscription",
              url: `${siteOrigin}/pricing`,
            };
          }),
        },
      },
    },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "BreadcrumbList",
        itemListElement: [
          { "@type": "ListItem", position: 1, name: "Zilfu", item: `${siteOrigin}/` },
          { "@type": "ListItem", position: 2, name: "Comparisons", item: `${siteOrigin}/vs` },
          { "@type": "ListItem", position: 3, name: "Planable alternative", item: url },
        ],
      },
    },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "FAQPage",
        mainEntity: faq.map((item) => {
          return {
            "@type": "Question",
            name: item.question,
            acceptedAnswer: { "@type": "Answer", text: item.answer },
          };
        }),
      },
    },
  ];
}

const link = "underline decoration-muted-foreground/40 underline-offset-4 hover:text-foreground";

function FeatureLink({
  to,
  icon: Icon,
  children,
}: {
  to: string;
  icon: React.ComponentType<{ className?: string }>;
  children: React.ReactNode;
}) {
  return (
    <Link
      to={to}
      className="whitespace-nowrap text-foreground decoration-muted-foreground/40 underline-offset-[6px] hover:underline"
    >
      <span className="mr-2 inline-grid size-[1.15em] translate-y-[-0.08em] place-items-center rounded-md border bg-muted align-middle text-muted-foreground">
        <Icon className="size-[0.6em]" aria-hidden />
      </span>
      {children}
    </Link>
  );
}

type Side = "zilfu" | "planable";

// Each row names who comes out ahead, or null for a tie, so the table can
// show the verdict instead of leaving the reader to work it out.
const table: { title: string; rows: [string, string, string, Side | null][] }[] = [
  {
    title: "Pricing & limits",
    rows: [
      ["Pricing model", "Flat tiers", "Per workspace + add-ons", "zilfu"],
      ["Entry price", "$19 / month, unlimited workspaces", "$33 / workspace / month", "zilfu"],
      ["Monthly post caps", "Unlimited", "60 or 150 per workspace, drafts count", "zilfu"],
      ["Analytics", "Every plan", "$12–14 / workspace add-on", "zilfu"],
      ["Accounts per workspace", "Up to plan cap, any mix", "4 or 10 pages", "zilfu"],
    ],
  },
  {
    title: "Approvals",
    rows: [
      ["Required approvals", "Every plan", "Pro+, Basic is optional only", "zilfu"],
      ["Client reviewers", "Unlimited, free", "Unlimited, free", null],
      ["Multi-level approval chains", "None", "Enterprise", "planable"],
    ],
  },
  {
    title: "Review depth & content",
    rows: [
      ["Feedback on posts", "Internal and client comments", "Annotations on previews", "planable"],
      ["Kanban approvals view", "None", "Yes", "planable"],
      ["Briefs, blogs and emails", "None", "Yes", "planable"],
      ["Social inbox", "Comments, 3 networks, included", "Paid add-on", null],
    ],
  },
  {
    title: "Channels",
    rows: [
      ["Instagram, TikTok, LinkedIn, Facebook", "Yes", "Yes", null],
      ["Threads, Pinterest, X", "Yes", "Yes", null],
      ["YouTube", "Coming soon", "Yes", "planable"],
      ["Google Business", "Not yet", "Yes", "planable"],
      ["Link in bio", "Included", "None", "zilfu"],
    ],
  },
  {
    title: "Automation & API",
    rows: [
      ["REST API", "Every plan", "None, Zapier only", "zilfu"],
      ["Webhooks", "Signed, every plan", "None", "zilfu"],
      ["MCP server for AI agents", "Hosted, included", "None", "zilfu"],
    ],
  },
];

const tint: Record<Side, { pill: string; dot: string; icon: string }> = {
  zilfu: {
    pill: "bg-primary/10 ring-primary/30",
    dot: "bg-primary",
    icon: "text-primary",
  },
  planable: {
    pill: "bg-[#1d4ed8]/10 ring-[#1d4ed8]/30",
    dot: "bg-[#1d4ed8]",
    icon: "text-[#1d4ed8]",
  },
};

function Verdict({
  side,
  value,
  winner,
  mirror = false,
}: {
  side: Side;
  value: string;
  winner: Side | null;
  mirror?: boolean;
}) {
  const won = winner === side;

  return (
    <span
      className={cn(
        "inline-flex items-center gap-1.5 rounded-full py-1 text-pretty",
        won && cn("px-3 font-medium text-foreground ring-1", tint[side].pill),
        winner && !won && "text-muted-foreground",
        mirror && "flex-row-reverse text-right",
      )}
    >
      {won && <Check className={cn("size-3.5 shrink-0", tint[side].icon)} aria-hidden />}
      {value}
      {won && <span className="sr-only"> (ahead)</span>}
    </span>
  );
}

// One verdict per group, in words. Ties count toward the total, so a split
// group like Channels honestly reads "2 of 5".
function GroupVerdict({
  zilfu,
  planable,
  rows,
}: {
  zilfu: number;
  planable: number;
  rows: number;
}) {
  if (zilfu === planable) {
    return <p className="text-xs text-muted-foreground">Even</p>;
  }

  const leader: Side = zilfu > planable ? "zilfu" : "planable";

  return (
    <p className="text-xs text-muted-foreground tabular-nums">
      <span className={cn("font-medium", tint[leader].icon)}>{names[leader]}</span> wins{" "}
      {Math.max(zilfu, planable)} of {rows}
    </p>
  );
}

const names: Record<Side, string> = { zilfu: "Zilfu", planable: "Planable" };

const columns = "grid grid-cols-[1fr_minmax(11rem,16rem)_1fr] gap-x-12";

function MobileRow({
  feature,
  values,
  winner,
}: {
  feature: string;
  values: Record<Side, string>;
  winner: Side | null;
}) {
  return (
    <div className="px-4 py-4 sm:hidden">
      <p className="font-medium">{feature}</p>
      <dl className="mt-3 space-y-2">
        {(["zilfu", "planable"] as const).map((side) => {
          return (
            <div key={side} className="flex items-center justify-between gap-4">
              <dt className="flex shrink-0 items-center gap-2 text-xs text-muted-foreground">
                <span className={cn("size-1.5 rounded-full", tint[side].dot)} aria-hidden />
                {names[side]}
              </dt>
              <dd
                className={cn(
                  "flex items-center justify-end gap-1.5 text-right text-pretty",
                  winner === side && "font-medium text-foreground",
                  winner && winner !== side && "text-muted-foreground",
                )}
              >
                {winner === side && (
                  <Check className={cn("size-3.5 shrink-0", tint[side].icon)} aria-hidden />
                )}
                {values[side]}
                {winner === side && <span className="sr-only"> (ahead)</span>}
              </dd>
            </div>
          );
        })}
      </dl>
    </div>
  );
}

function HeadToHead() {
  return (
    <div className="mx-auto max-w-5xl">
      <div
        className={cn(
          columns,
          "sticky top-16 z-10 hidden items-end border-b bg-background/80 py-5 backdrop-blur-lg sm:grid",
        )}
      >
        <p className="text-right">
          <span className="block text-2xl font-semibold tracking-tight">Zilfu</span>
          <span className="text-sm text-muted-foreground">From $19 / month</span>
        </p>
        <p className="self-center text-center text-sm text-muted-foreground">vs</p>
        <p>
          <span className="block text-2xl font-semibold tracking-tight">Planable</span>
          <span className="text-sm text-muted-foreground">From $33 / workspace / month</span>
        </p>
      </div>

      {table.map((group, index) => {
        const wins = (side: Side) => {
          return group.rows.filter((row) => {
            return row[3] === side;
          }).length;
        };

        return (
          <section
            key={group.title}
            aria-label={group.title}
            className={cn("mt-12", index === 0 && "mt-0 sm:mt-12")}
          >
            <div className="flex items-center justify-between gap-4 pb-3">
              <h3 className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {group.title}
              </h3>
              <GroupVerdict
                zilfu={wins("zilfu")}
                planable={wins("planable")}
                rows={group.rows.length}
              />
            </div>
            <ul className="rounded-2xl border">
              {group.rows.map(([feature, zilfu, planable, winner]) => {
                return (
                  <li
                    key={feature}
                    className="border-b text-sm transition-colors last:border-b-0 hover:bg-muted/20"
                  >
                    <MobileRow feature={feature} values={{ zilfu, planable }} winner={winner} />
                    <div className={cn(columns, "hidden items-center px-3 py-3.5 sm:grid")}>
                      <span className="flex justify-end">
                        <span className="sr-only">Zilfu: </span>
                        <Verdict side="zilfu" value={zilfu} winner={winner} mirror />
                      </span>
                      <span className="text-center font-medium">{feature}</span>
                      <span>
                        <span className="sr-only">Planable: </span>
                        <Verdict side="planable" value={planable} winner={winner} />
                      </span>
                    </div>
                  </li>
                );
              })}
            </ul>
          </section>
        );
      })}
    </div>
  );
}

// Planable's published per-workspace rates, as checked June 2026. Basic
// holds 4 pages with optional approvals only; Pro holds 10 with required
// approvals. Analytics on Pro is $12 a workspace; the Basic add-on price
// isn't pinned down, so no setup below asks for it.
const BASIC = 33;
const PRO = 49;
const PRO_ANALYTICS = 12;

// Common setups priced on both, one Planable workspace per brand or client.
// Zilfu takes the smallest plan that holds the accounts.
const scenarios = [
  {
    who: "Freelancer",
    setup: "1 brand, 4 accounts, optional sign-off",
    workspaces: 1,
    accounts: 4,
    pro: false,
  },
  {
    who: "In-house team",
    setup: "1 brand, 8 accounts, required approvals and analytics",
    workspaces: 1,
    accounts: 8,
    pro: true,
  },
  {
    who: "Small agency",
    setup: "3 clients, 9 accounts, approvals and analytics",
    workspaces: 3,
    accounts: 9,
    pro: true,
  },
  {
    who: "Agency",
    setup: "10 clients, 40 accounts, approvals and analytics",
    workspaces: 10,
    accounts: 40,
    pro: true,
  },
];

function price(scenario: (typeof scenarios)[number]) {
  const tier = scenario.pro
    ? { name: "Pro + Analytics", workspace: PRO + PRO_ANALYTICS }
    : { name: "Basic", workspace: BASIC };

  const total = scenario.workspaces * tier.workspace;

  const plan =
    plans.find((candidate) => {
      return scenario.accounts <= candidate.limit;
    }) ?? plans[plans.length - 1];

  return {
    planable: { tier: tier.name, total },
    zilfu: plan,
    yearly: (total - plan.price) * 12,
  };
}

function money(amount: number) {
  return `$${amount.toLocaleString("en-US")}`;
}

const reasons = [
  {
    label: "Pricing",
    figure: "Flat, not per workspace",
    body: "Add clients without adding bills. Zilfu Business is $79/mo for up to 100 accounts across unlimited workspaces.",
    rival: "$33–49 per workspace plus $12–14 for analytics: about $610/mo for 10 clients.",
    icon: Scale,
  },
  {
    label: "Posts",
    figure: "No post meter",
    body: "Schedule as much as the calendar holds. Every plan has unlimited posts, and drafts never count.",
    rival: "60 posts (Basic) or 150 (Pro) per workspace per month, drafts included.",
    icon: Code,
  },
  {
    label: "Approvals",
    figure: "Sign-off on every plan",
    body: "Hold posts until a teammate or client approves, from $19, with reviewers at no extra cost.",
    rival: "no required-approval mode on Basic; multi-level approvals are Enterprise-only.",
    icon: Check,
  },
];

const steps = [
  {
    icon: UserPlus,
    title: "Create your account",
    body: "Pick the plan that fits your account count.",
    time: "~20 seconds",
  },
  {
    icon: LinkIcon,
    title: "Connect your accounts",
    body: "Each network's official sign-in. No export or CSV.",
    time: "~30 seconds each",
  },
  {
    icon: Users,
    title: "Invite the team",
    body: "Add teammates and client reviewers at no per-seat cost, then set your approval flow.",
    time: "~1 minute",
  },
];

const others = [
  ["Loomly", "/vs/loomly"],
  ["Sendible", "/vs/sendible"],
  ["Hootsuite", "/vs/hootsuite"],
  ["Buffer", "/vs/buffer"],
] as const;

function SectionHeading({ title, lead }: { title: React.ReactNode; lead?: string }) {
  return (
    <div className="mx-auto max-w-2xl text-center">
      <h2 className="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">{title}</h2>
      {lead && <p className="mt-4 text-lg text-pretty text-muted-foreground">{lead}</p>}
    </div>
  );
}

export default function Page() {
  return (
    <>
      <main id="main-content" className="mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
        <section className="pt-16 text-center sm:pt-24">
          <p className="inline-flex items-center gap-2 text-sm text-muted-foreground">
            <ArrowLeftRight className="size-4" aria-hidden />
            Planable alternative
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            The Planable alternative{" "}
            <span className="text-muted-foreground">without the per-workspace meter.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Planable charges $33–49 per workspace, caps posts at 60–150 a month and sells analytics
            as an add-on, per workspace. Zilfu is flat from $19/month, with unlimited posts,
            workspaces, analytics and approvals.
          </p>
          <div className="mt-10 flex flex-wrap items-center justify-center gap-3">
            <Button asChild size="lg" className="px-4">
              <a href={appUrl("/signup")}>
                Switch from Planable
                <ArrowRight aria-hidden />
              </a>
            </Button>
            <Button asChild size="lg" variant="outline" className="px-4">
              <a href="#compare">Compare side by side</a>
            </Button>
          </div>
        </section>

        <section className="mx-auto grid max-w-5xl gap-8 py-24 sm:py-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <Scale className="size-8 text-foreground" aria-hidden />
            <h2 className="mt-6 max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Planable meters approvals per workspace.{" "}
              <span className="text-muted-foreground">Zilfu includes them, flat.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              If multi-level chains and on-post annotations are the job, Planable earns its price.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            Every client is another workspace bill, every post counts against a cap, and analytics
            costs extra on each one.{" "}
            <span className="text-foreground">Zilfu is flat from $19.</span> Bring the whole{" "}
            <FeatureLink to="/features/team" icon={Users}>
              team
            </FeatureLink>
            , route posts through{" "}
            <FeatureLink to="/features/approvals" icon={Check}>
              approvals
            </FeatureLink>
            , report with{" "}
            <FeatureLink to="/features/analytics" icon={ChartNoAxesColumn}>
              analytics
            </FeatureLink>{" "}
            and automate it with the{" "}
            <FeatureLink to="/features/api" icon={Code}>
              API
            </FeatureLink>
            . The bill only moves when your account count does.
          </p>
        </section>

        <section
          id="compare"
          aria-labelledby="compare-title"
          className="scroll-mt-24 pb-24 sm:pb-32"
        >
          <SectionHeading
            title={
              <span id="compare-title">
                Zilfu vs Planable, <span className="text-muted-foreground">line by line.</span>
              </span>
            }
            lead="Planable takes review depth and non-social content. Zilfu takes price, post limits, analytics and the API."
          />
          <div className="mt-14">
            <HeadToHead />
          </div>
          <p className="mx-auto mt-6 max-w-3xl text-center text-xs leading-5 text-pretty text-muted-foreground">
            Published per-workspace rates as of June 2026: Basic $33 and Pro $49 per
            workspace/month, with 60 or 150 posts and 4 or 10 social pages per workspace; analytics
            ($12–14) and the social inbox ($7.50–9) are per-workspace add-ons. Accurate to the best
            of our knowledge; verify on each provider's pricing page.
          </p>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 pb-24 sm:pb-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              What the same clients <span className="text-muted-foreground">cost.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Four common setups, priced on both at June 2026 rates.
            </p>
          </div>
          <ul className="border-t">
            {scenarios.map((scenario) => {
              const bill = price(scenario);

              return (
                <li key={scenario.who} className="border-b py-6 sm:py-7">
                  <p className="text-xl leading-snug font-medium tracking-tight sm:text-2xl">
                    {scenario.who}
                  </p>
                  <p className="mt-1 text-sm text-pretty text-muted-foreground">{scenario.setup}</p>
                  <dl className="mt-5 grid grid-cols-3 gap-4">
                    <div>
                      <dt className="text-xs text-muted-foreground">
                        Planable {bill.planable.tier}
                      </dt>
                      <dd className="mt-1 text-xl font-medium tracking-tight text-muted-foreground tabular-nums sm:text-2xl">
                        {money(bill.planable.total)}
                        <span className="text-sm font-normal">/mo</span>
                      </dd>
                    </div>
                    <div>
                      <dt className="text-xs text-muted-foreground">Zilfu {bill.zilfu.name}</dt>
                      <dd className="mt-1 text-xl font-medium tracking-tight tabular-nums sm:text-2xl">
                        {money(bill.zilfu.price)}
                        <span className="text-sm font-normal text-muted-foreground">/mo</span>
                      </dd>
                    </div>
                    <div>
                      <dt className="text-xs text-muted-foreground">You keep</dt>
                      <dd className="mt-1 text-xl font-medium tracking-tight text-primary tabular-nums sm:text-2xl">
                        {money(bill.yearly)}
                        <span className="text-sm font-normal text-muted-foreground">/yr</span>
                      </dd>
                    </div>
                  </dl>
                </li>
              );
            })}
          </ul>
        </section>

        <section className="pb-24 sm:pb-32">
          <SectionHeading
            title={
              <>
                Approvals shouldn't come{" "}
                <span className="text-muted-foreground">with a meter.</span>
              </>
            }
            lead="Planable's review workflow is genuinely deep. Its per-workspace meter is the cost."
          />
          <ul className="mx-auto mt-14 grid max-w-5xl gap-4 lg:grid-cols-3">
            {reasons.map((reason) => {
              const Icon = reason.icon;

              return (
                <li key={reason.label} className="flex flex-col rounded-[1.75rem] border p-7">
                  <span className="grid size-10 place-items-center rounded-xl bg-muted text-foreground">
                    <Icon className="size-5" aria-hidden />
                  </span>
                  <div className="mt-6 flex flex-1 flex-col">
                    <p className="text-xs text-muted-foreground">{reason.label}</p>
                    <h3 className="mt-1.5 text-xl font-semibold tracking-tight">{reason.figure}</h3>
                    <p className="mt-2 mb-6 text-[15px] leading-6 text-pretty text-muted-foreground">
                      {reason.body}
                    </p>
                    <p className="mt-auto text-xs text-muted-foreground/70">
                      Planable: {reason.rival}
                    </p>
                  </div>
                </li>
              );
            })}
          </ul>
        </section>

        <section className="pb-24 sm:pb-32">
          <SectionHeading
            title={
              <>
                Switch before lunch.{" "}
                <span className="text-muted-foreground">No export needed.</span>
              </>
            }
            lead="Let Planable publish what's queued, or rebuild the queue in Zilfu in minutes."
          />
          <ol className="mx-auto mt-14 grid max-w-5xl gap-4 lg:grid-cols-3">
            {steps.map((step, index) => {
              const Icon = step.icon;

              return (
                <li key={step.title} className="relative rounded-[1.75rem] border p-7">
                  <span className="flex items-center justify-between">
                    <span className="grid size-10 place-items-center rounded-xl bg-primary/10 text-primary">
                      <Icon className="size-5" aria-hidden />
                    </span>
                    <span className="font-mono text-xs text-muted-foreground">{step.time}</span>
                  </span>
                  <h3 className="mt-6 font-semibold tracking-tight">{step.title}</h3>
                  <p className="mt-2 text-sm leading-6 text-pretty text-muted-foreground">
                    {step.body}
                  </p>
                  {index < steps.length - 1 && (
                    <ArrowRight
                      className="absolute top-1/2 -right-3.5 z-10 hidden size-5 -translate-y-1/2 rounded-full bg-background text-muted-foreground lg:block"
                      aria-hidden
                    />
                  )}
                </li>
              );
            })}
          </ol>
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Leaving Planable, <span className="text-muted-foreground">answered.</span>
          </h2>
          <div className="mx-auto mt-14 max-w-4xl border-t">
            {faq.map((item, index) => {
              return (
                <details key={item.question} open={index === 0} className="group border-b">
                  <summary className="flex cursor-pointer list-none items-center justify-between gap-6 py-7 text-xl font-medium tracking-tight text-muted-foreground transition-colors group-open:text-foreground hover:text-foreground sm:text-2xl [&::-webkit-details-marker]:hidden">
                    {item.question}
                    <Plus
                      className="size-5 shrink-0 transition-transform group-open:rotate-45 motion-reduce:transition-none"
                      aria-hidden
                    />
                  </summary>
                  <p className="-mt-2 max-w-2xl pb-8 text-lg leading-8 text-pretty text-muted-foreground">
                    {item.answer}
                  </p>
                </details>
              );
            })}
          </div>
          <p className="mx-auto mt-10 max-w-2xl text-center text-pretty text-muted-foreground">
            Still shopping? Compare Zilfu with{" "}
            {others.map(([name, path], index) => {
              return (
                <span key={path}>
                  <a href={path} className={link}>
                    {name}
                  </a>
                  {index < others.length - 2 ? ", " : index === others.length - 2 ? " and " : ""}
                </span>
              );
            })}
            . Running an agency?{" "}
            <Link to="/for/agencies" className={link}>
              Zilfu for agencies
            </Link>
            .
          </p>
        </section>
      </main>
      <FinalCta />
    </>
  );
}
