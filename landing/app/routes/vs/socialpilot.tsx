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

const pageTitle = "SocialPilot Alternative — Approvals on Every Plan, No Add-On Math | Zilfu";

const description =
  "A SocialPilot alternative without the $100/mo approvals tier or per-account add-ons. Zilfu is flat from $19/mo with approvals, unlimited team members and the REST API; SocialPilot bills $4 per extra account and $5 per extra user.";

const url = `${siteOrigin}/vs/socialpilot`;

const image = openGraphImage("/vs/socialpilot");

// Mirrors Plan::accountLimit() and Plan::monthlyPriceCents() in app/.
const plans = [
  { name: "Pro", limit: 10, price: 19 },
  { name: "Business", limit: 100, price: 79 },
  { name: "Scale", limit: 300, price: 179 },
];

const faq = [
  {
    question: "Does SocialPilot have a free plan?",
    answer:
      "No. SocialPilot offers a 14-day trial, then its plans start at $30/month for 7 accounts and 1 user. Zilfu plans start at $19/month for 10 connected accounts, with unlimited posts, team members and approvals.",
  },
  {
    question: "Which SocialPilot plan includes client approvals?",
    answer:
      "Client approvals start on SocialPilot's Premium tier at $100/month, which also unlocks white-label reports and bulk scheduling. Zilfu includes approvals on every plan, with a pending state, request-changes notes and client reviewers at no extra cost.",
  },
  {
    question: "How are extra accounts and users billed on SocialPilot?",
    answer:
      "Each tier includes a fixed allowance (7, 15, 25 or 50 accounts and 1, 3, 6 or unlimited users); beyond that, extra social accounts are $4/month each and extra users $5/month each. Zilfu uses flat tiers (Pro $19/mo for 10 accounts, Business $79/mo for 100) with unlimited team members and no add-on line items.",
  },
  {
    question: "Does SocialPilot have an API?",
    answer:
      "API access is reserved for SocialPilot's Enterprise plan, arranged through sales. Zilfu ships a full REST API with personal access tokens, webhooks with signing secrets, and a hosted MCP server on every plan.",
  },
  {
    question: "Can I connect multiple accounts from the same network?",
    answer:
      "Both tools allow it. On SocialPilot every connected account counts against your tier's cap (7, 15, 25 or 50), and each account past it is $4/month. A Zilfu workspace holds as many accounts per network as you connect, up to your plan's flat total: 10 on Pro, 100 on Business, 300 on Scale.",
  },
  {
    question: "What does SocialPilot do that Zilfu does not?",
    answer:
      "SocialPilot has a full white-label dashboard on your own domain, DMs and review management in its inbox, bulk CSV scheduling up to 500 posts, built-in AI content, and it publishes to Bluesky, Google Business Profile and YouTube. Zilfu doesn't do those: its branded client reports are share links, not a dashboard clients log into, and its inbox covers comments on Threads, Instagram and Facebook. It focuses on scheduling, approvals, analytics and multi-account publishing at a flat price.",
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
        name: "SocialPilot alternative",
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
          { "@type": "ListItem", position: 3, name: "SocialPilot alternative", item: url },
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

type Side = "zilfu" | "socialpilot";

// Each row names who comes out ahead, or null for a tie, so the table can
// show the verdict instead of leaving the reader to work it out.
const table: { title: string; rows: [string, string, string, Side | null][] }[] = [
  {
    title: "Pricing & team",
    rows: [
      ["Pricing model", "Flat tiers", "4 tiers + per-account and per-user add-ons", "zilfu"],
      ["Entry price", "$19 / month, 10 accounts", "$30 / month, 7 accounts", "zilfu"],
      ["Team members", "Unlimited", "1, 3, 6 by tier, then $5 / user", "zilfu"],
      ["Extra accounts", "Next flat tier", "$4 / month each", "zilfu"],
      ["100 accounts", "$79 / month", "≈$400 / month", "zilfu"],
    ],
  },
  {
    title: "Approvals & reporting",
    rows: [
      ["Approval workflow", "Every plan", "Premium+ at $100 / month", "zilfu"],
      ["Client reviewers", "Unlimited, free", "Free approvers on Premium+", "zilfu"],
      ["Branded client reports", "Every plan", "Premium+", "zilfu"],
      ["White-label client dashboard", "None", "Ultimate at $200 / month", "socialpilot"],
    ],
  },
  {
    title: "Channels",
    rows: [
      ["Instagram, TikTok, LinkedIn, Facebook", "Yes", "Yes", null],
      ["Threads, Pinterest, X", "Yes", "Yes", null],
      ["YouTube", "Coming soon", "Yes", "socialpilot"],
      ["Bluesky, Google Business", "Not yet", "Yes", "socialpilot"],
    ],
  },
  {
    title: "Engagement & content",
    rows: [
      ["Social inbox", "Comments, 3 networks", "Comments, DMs, reviews", "socialpilot"],
      ["Bulk CSV scheduling", "None", "Up to 500 posts, Premium+", "socialpilot"],
      ["Built-in AI content", "None", "Yes", "socialpilot"],
      ["Per-account analytics", "Yes", "Yes", null],
    ],
  },
  {
    title: "Automation & API",
    rows: [
      ["REST API", "Every plan", "Enterprise only", "zilfu"],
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
  socialpilot: {
    pill: "bg-[#e25a2b]/10 ring-[#e25a2b]/30",
    dot: "bg-[#e25a2b]",
    icon: "text-[#e25a2b]",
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
// group like Channels honestly reads "2 of 4".
function GroupVerdict({
  zilfu,
  socialpilot,
  rows,
}: {
  zilfu: number;
  socialpilot: number;
  rows: number;
}) {
  if (zilfu === socialpilot) {
    return <p className="text-xs text-muted-foreground">Even</p>;
  }

  const leader: Side = zilfu > socialpilot ? "zilfu" : "socialpilot";

  return (
    <p className="text-xs text-muted-foreground tabular-nums">
      <span className={cn("font-medium", tint[leader].icon)}>{names[leader]}</span> wins{" "}
      {Math.max(zilfu, socialpilot)} of {rows}
    </p>
  );
}

const names: Record<Side, string> = { zilfu: "Zilfu", socialpilot: "SocialPilot" };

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
        {(["zilfu", "socialpilot"] as const).map((side) => {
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
          <span className="block text-2xl font-semibold tracking-tight">SocialPilot</span>
          <span className="text-sm text-muted-foreground">From $30 / month + add-ons</span>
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
                socialpilot={wins("socialpilot")}
                rows={group.rows.length}
              />
            </div>
            <ul className="rounded-2xl border">
              {group.rows.map(([feature, zilfu, socialpilot, winner]) => {
                return (
                  <li
                    key={feature}
                    className="border-b text-sm transition-colors last:border-b-0 hover:bg-muted/20"
                  >
                    <MobileRow feature={feature} values={{ zilfu, socialpilot }} winner={winner} />
                    <div className={cn(columns, "hidden items-center px-3 py-3.5 sm:grid")}>
                      <span className="flex justify-end">
                        <span className="sr-only">Zilfu: </span>
                        <Verdict side="zilfu" value={zilfu} winner={winner} mirror />
                      </span>
                      <span className="text-center font-medium">{feature}</span>
                      <span>
                        <span className="sr-only">SocialPilot: </span>
                        <Verdict side="socialpilot" value={socialpilot} winner={winner} />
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

// SocialPilot's published monthly rates, as checked June 2026. Each tier
// bundles accounts and users; past that, accounts are $4 and users $5 each.
const socialpilotPlans = [
  { name: "Essentials", price: 30, accounts: 7, users: 1, approvals: false },
  { name: "Standard", price: 50, accounts: 15, users: 3, approvals: false },
  { name: "Premium", price: 100, accounts: 25, users: 6, approvals: true },
  { name: "Ultimate", price: 200, accounts: 50, users: Infinity, approvals: true },
];

const EXTRA_ACCOUNT = 4;
const EXTRA_USER = 5;

// Common setups priced on both. SocialPilot takes the cheapest tier once
// add-ons are counted; Zilfu takes the smallest plan that holds the accounts.
const scenarios = [
  {
    who: "Solo creator",
    setup: "1 person, 10 accounts",
    people: 1,
    accounts: 10,
    approvals: false,
  },
  { who: "Small team", setup: "3 people, 10 accounts", people: 3, accounts: 10, approvals: false },
  {
    who: "Agency with client sign-off",
    setup: "5 people, 30 accounts, approvals",
    people: 5,
    accounts: 30,
    approvals: true,
  },
  {
    who: "Growing agency",
    setup: "8 people, 100 accounts, approvals",
    people: 8,
    accounts: 100,
    approvals: true,
  },
];

function price(scenario: (typeof scenarios)[number]) {
  const socialpilot = socialpilotPlans
    .filter((candidate) => {
      return !scenario.approvals || candidate.approvals;
    })
    .map((candidate) => {
      const accounts = Math.max(0, scenario.accounts - candidate.accounts);
      const users = Math.max(0, scenario.people - candidate.users);

      return {
        name: candidate.name,
        total: candidate.price + accounts * EXTRA_ACCOUNT + users * EXTRA_USER,
      };
    })
    .reduce((cheapest, candidate) => {
      return candidate.total < cheapest.total ? candidate : cheapest;
    });

  const plan =
    plans.find((candidate) => {
      return scenario.accounts <= candidate.limit;
    }) ?? plans[plans.length - 1];

  return {
    socialpilot: { tier: socialpilot.name, total: socialpilot.total },
    zilfu: plan,
    yearly: (socialpilot.total - plan.price) * 12,
  };
}

function money(amount: number) {
  return `$${amount.toLocaleString("en-US")}`;
}

const reasons = [
  {
    label: "Approvals",
    figure: "Sign-off without the $100 tier",
    body: "Hold posts until a teammate or client approves, on every plan from $19, with unlimited client reviewers.",
    rival: "client approvals start at Premium, $100/mo.",
    icon: Check,
  },
  {
    label: "Pricing",
    figure: "Flat, not add-on math",
    body: "$19/mo covers 10 accounts and unlimited teammates; $79 covers 100. No line items creeping onto the invoice.",
    rival: "$30 buys 7 accounts and 1 user; extras run $4/account and $5/user every month.",
    icon: Users,
  },
  {
    label: "API",
    figure: "Automation on every plan",
    body: "A full REST API, signed webhooks and a hosted MCP server. Build integrations without a sales call.",
    rival: "API access is Enterprise-only.",
    icon: Code,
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
    title: "Invite clients and team",
    body: "Add teammates and client reviewers at no per-seat cost, then set your approval flow.",
    time: "~1 minute",
  },
];

const others = [
  ["Sendible", "/vs/sendible"],
  ["Publer", "/vs/publer"],
  ["Buffer", "/vs/buffer"],
  ["Hootsuite", "/vs/hootsuite"],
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
            SocialPilot alternative
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            The SocialPilot alternative{" "}
            <span className="text-muted-foreground">where approvals aren't a $100 tier.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            SocialPilot gates client approvals behind its $100/month Premium tier and bills $4 per
            extra account and $5 per extra user. Zilfu is flat from $19/month, with approvals,
            unlimited team members and the API included.
          </p>
          <div className="mt-10 flex flex-wrap items-center justify-center gap-3">
            <Button asChild size="lg" className="px-4">
              <a href={appUrl("/signup")}>
                Switch from SocialPilot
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
              SocialPilot is a feature ladder.{" "}
              <span className="text-muted-foreground">Zilfu is one flat plan.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              If white-label dashboards, DMs and bulk CSV runs are the job, SocialPilot earns its
              tiers.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            Inbox at $50, approvals at $100, white-label at $200, the API on a sales call.{" "}
            <span className="text-foreground">Zilfu ships one feature set from $19.</span> Bring the
            whole{" "}
            <FeatureLink to="/features/team" icon={Users}>
              team
            </FeatureLink>
            , route posts through{" "}
            <FeatureLink to="/features/approvals" icon={Check}>
              approvals
            </FeatureLink>
            , send clients branded{" "}
            <FeatureLink to="/features/analytics" icon={ChartNoAxesColumn}>
              reports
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
                Zilfu vs SocialPilot, <span className="text-muted-foreground">line by line.</span>
              </span>
            }
            lead="SocialPilot takes its white-label dashboard, DMs, reviews and bulk tools. Zilfu takes price, team model, approvals and the API."
          />
          <div className="mt-14">
            <HeadToHead />
          </div>
          <p className="mx-auto mt-6 max-w-3xl text-center text-xs leading-5 text-pretty text-muted-foreground">
            Published monthly rates as of June 2026: Essentials $30, Standard $50, Premium $100 and
            Ultimate $200, with 7, 15, 25 or 50 accounts and 1, 3, 6 or unlimited users; extra
            accounts $4/month and extra users $5/month. Accurate to the best of our knowledge;
            verify on each provider's pricing page.
          </p>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 pb-24 sm:pb-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              What the same team <span className="text-muted-foreground">costs.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Four common setups, priced on both at June 2026 rates, add-ons included.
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
                        SocialPilot {bill.socialpilot.tier}
                      </dt>
                      <dd className="mt-1 text-xl font-medium tracking-tight text-muted-foreground tabular-nums sm:text-2xl">
                        {money(bill.socialpilot.total)}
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
                Every feature, <span className="text-muted-foreground">from Pro.</span>
              </>
            }
            lead="Collaboration shouldn't mean climbing a four-step ladder."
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
                      SocialPilot: {reason.rival}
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
            lead="Let SocialPilot publish what's queued, or rebuild the queue in Zilfu in minutes."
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
            Leaving SocialPilot, <span className="text-muted-foreground">answered.</span>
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
