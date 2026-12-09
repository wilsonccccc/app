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

const pageTitle =
  "Vista Social Alternative — 100 Accounts for $79, X Included, Unlimited Users | Zilfu";

const description =
  "A Vista Social alternative without seat caps or a $29/mo X add-on. For the same $79, Vista Social includes 15 profiles and 3 users; Zilfu Business includes 100 accounts, unlimited team members, X and approvals.";

const url = `${siteOrigin}/vs/vista-social`;

const image = openGraphImage("/vs/vista-social");

// Mirrors Plan::accountLimit() and Plan::monthlyPriceCents() in app/.
const plans = [
  { name: "Pro", limit: 10, price: 19 },
  { name: "Business", limit: 100, price: 79 },
  { name: "Scale", limit: 300, price: 179 },
];

const faq = [
  {
    question: "Is Zilfu a cheaper Vista Social alternative?",
    answer:
      "At the price points that matter, yes. Vista Social's entry plan is $79/month for 15 profiles and 3 users, with X (Twitter) as a $29/month add-on per connected X profile. Zilfu Pro is $19/month for 10 accounts, and Zilfu Business is $79/month for up to 100, both with unlimited team members and X included. Vista Social is a broader suite (DMs, listening, review management), so it does more, at a metered price.",
  },
  {
    question: "Does Vista Social have a free plan in 2026?",
    answer:
      "No. Its current pricing page offers a 14-day trial and paid plans from $79/month. Zilfu plans start at $19/month for 10 connected accounts, with unlimited posts, team members and approvals.",
  },
  {
    question: "Why does Vista Social charge extra for X (Twitter)?",
    answer:
      "Since March 1, 2026, Vista Social bills X as an add-on at $29 per month per connected X profile, citing X API costs. Zilfu includes X publishing on every plan, at no extra charge.",
  },
  {
    question: "Can I connect multiple Instagram or TikTok accounts on each tool?",
    answer:
      "Both tools allow multiple accounts from the same network. Vista Social counts every account against its 15, 30 or 70 profile caps, and going past a cap means jumping to the next tier, $79 to $149. Zilfu counts accounts against flat plan totals of 10, 100 or 300, any mix of networks.",
  },
  {
    question: "How do client approvals compare?",
    answer:
      "Vista Social offers single-stage approvals from its $79 Professional plan and multi-stage approvals from its $149 Advanced plan. Zilfu includes single-stage approvals on every plan from $19: posts hold in a pending state until a teammate or client approves, with unlimited client reviewers.",
  },
  {
    question: "What does Vista Social do that Zilfu does not?",
    answer:
      "Vista Social has a unified inbox with DM automation, review management, social listening, multi-stage approvals, white-labeling on its $349 Scale tier, a built-in AI assistant, and a longer network list: YouTube, Google Business Profile, Bluesky, Reddit, Snapchat and Tumblr. Zilfu doesn't do those, though it has a comment inbox for Threads, Instagram and Facebook and branded client report links on every plan. It focuses on scheduling, approvals, analytics and multi-account publishing at a flat price.",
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
        name: "Vista Social alternative",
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
          { "@type": "ListItem", position: 3, name: "Vista Social alternative", item: url },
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

type Side = "zilfu" | "vista";

// Each row names who comes out ahead, or null for a tie, so the table can
// show the verdict instead of leaving the reader to work it out.
const table: { title: string; rows: [string, string, string, Side | null][] }[] = [
  {
    title: "Pricing & team",
    rows: [
      ["Entry price", "$19 / month, 10 accounts", "$79 / month, 15 profiles", "zilfu"],
      ["Accounts at $79 / month", "Up to 100, any mix", "15, then the $149 tier", "zilfu"],
      ["X (Twitter)", "Included", "$29 / month per X profile", "zilfu"],
      ["Team members", "Unlimited", "3, 6 or 10 by tier", "zilfu"],
    ],
  },
  {
    title: "Approvals & reporting",
    rows: [
      ["Approval workflow", "Every plan", "Single-stage from $79", "zilfu"],
      ["Multi-stage approvals", "None", "From $149", "vista"],
      ["Client reviewers", "Unlimited, free", "Count against seat caps", "zilfu"],
      ["Branded client reports", "Every plan", "Scale tier, $349 / month", "zilfu"],
    ],
  },
  {
    title: "Engagement & suite",
    rows: [
      ["Social inbox", "Comments, 3 networks", "Unified, with DM automation", "vista"],
      ["Review management", "None", "Yes", "vista"],
      ["Social listening", "None", "Yes", "vista"],
      ["AI content assistant", "None", "Yes", "vista"],
    ],
  },
  {
    title: "Channels",
    rows: [
      ["Instagram, TikTok, LinkedIn, Facebook", "Yes", "Yes", null],
      ["Threads, Pinterest", "Yes", "Yes", null],
      ["YouTube", "Coming soon", "Yes", "vista"],
      ["Google Business, Bluesky, Reddit, Snapchat, Tumblr", "Not yet", "Yes", "vista"],
    ],
  },
  {
    title: "Automation & API",
    rows: [
      ["REST API", "Self-serve, every plan", "Provisioned by a rep", "zilfu"],
      ["Webhooks", "Signed, every plan", "None", "zilfu"],
      ["MCP server for AI agents", "Hosted, every plan", "Advanced+", "zilfu"],
      ["Link in bio", "Included", "Custom domain from $149", "zilfu"],
    ],
  },
];

const tint: Record<Side, { pill: string; dot: string; icon: string }> = {
  zilfu: {
    pill: "bg-primary/10 ring-primary/30",
    dot: "bg-primary",
    icon: "text-primary",
  },
  vista: {
    pill: "bg-[#6d28d9]/10 ring-[#6d28d9]/30",
    dot: "bg-[#6d28d9]",
    icon: "text-[#6d28d9]",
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
function GroupVerdict({ zilfu, vista, rows }: { zilfu: number; vista: number; rows: number }) {
  if (zilfu === vista) {
    return <p className="text-xs text-muted-foreground">Even</p>;
  }

  const leader: Side = zilfu > vista ? "zilfu" : "vista";

  return (
    <p className="text-xs text-muted-foreground tabular-nums">
      <span className={cn("font-medium", tint[leader].icon)}>{names[leader]}</span> wins{" "}
      {Math.max(zilfu, vista)} of {rows}
    </p>
  );
}

const names: Record<Side, string> = { zilfu: "Zilfu", vista: "Vista Social" };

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
        {(["zilfu", "vista"] as const).map((side) => {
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
          <span className="block text-2xl font-semibold tracking-tight">Vista Social</span>
          <span className="text-sm text-muted-foreground">From $79 / month + X</span>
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
              <GroupVerdict zilfu={wins("zilfu")} vista={wins("vista")} rows={group.rows.length} />
            </div>
            <ul className="rounded-2xl border">
              {group.rows.map(([feature, zilfu, vista, winner]) => {
                return (
                  <li
                    key={feature}
                    className="border-b text-sm transition-colors last:border-b-0 hover:bg-muted/20"
                  >
                    <MobileRow feature={feature} values={{ zilfu, vista }} winner={winner} />
                    <div className={cn(columns, "hidden items-center px-3 py-3.5 sm:grid")}>
                      <span className="flex justify-end">
                        <span className="sr-only">Zilfu: </span>
                        <Verdict side="zilfu" value={zilfu} winner={winner} mirror />
                      </span>
                      <span className="text-center font-medium">{feature}</span>
                      <span>
                        <span className="sr-only">Vista Social: </span>
                        <Verdict side="vista" value={vista} winner={winner} />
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

// Vista Social's published monthly rates, as checked June 2026. Profiles and
// seats are capped per tier with no add-on, so outgrowing either means the
// next tier. X is $29 a month per connected X profile on top.
const vistaPlans = [
  { name: "Professional", price: 79, users: 3, profiles: 15 },
  { name: "Advanced", price: 149, users: 6, profiles: 30 },
  { name: "Scale", price: 349, users: 10, profiles: 70 },
];

const X_ADDON = 29;

// Common setups priced on both. Zilfu takes the smallest plan that holds
// the accounts.
const scenarios = [
  { who: "Solo marketer", setup: "1 person, 8 accounts, 1 on X", people: 1, accounts: 8, x: 1 },
  {
    who: "Small agency",
    setup: "3 people, 15 accounts, 2 on X",
    people: 3,
    accounts: 15,
    x: 2,
  },
  {
    who: "Growing team",
    setup: "4 people, 15 accounts, 2 on X",
    people: 4,
    accounts: 15,
    x: 2,
  },
  {
    who: "Agency",
    setup: "8 people, 40 accounts, 5 on X",
    people: 8,
    accounts: 40,
    x: 5,
  },
];

function price(scenario: (typeof scenarios)[number]) {
  const vista =
    vistaPlans.find((candidate) => {
      return candidate.users >= scenario.people && candidate.profiles >= scenario.accounts;
    }) ?? vistaPlans[vistaPlans.length - 1];

  const total = vista.price + scenario.x * X_ADDON;

  const plan =
    plans.find((candidate) => {
      return scenario.accounts <= candidate.limit;
    }) ?? plans[plans.length - 1];

  return {
    vista: { tier: vista.name, total },
    zilfu: plan,
    yearly: (total - plan.price) * 12,
  };
}

function money(amount: number) {
  return `$${amount.toLocaleString("en-US")}`;
}

const reasons = [
  {
    label: "Accounts",
    figure: "Same $79, 6× the accounts",
    body: "Zilfu Business holds up to 100 accounts, any mix of networks, for what Vista Social charges for 15 profiles and 3 seats.",
    rival: "15 profiles at $79; profile 16 forces the $149 Advanced tier.",
    icon: Scale,
  },
  {
    label: "X add-on",
    figure: "X isn't an upsell",
    body: "Post to X on every plan at no extra charge. Five client X accounts save $145/month on the add-on alone.",
    rival: "$29/mo per connected X profile since March 1, 2026.",
    icon: Code,
  },
  {
    label: "Approvals",
    figure: "Sign-off from $19",
    body: "Hold posts until a teammate or client approves, on every plan, with reviewers that never touch a cap.",
    rival: "single-stage approvals need $79/mo; multi-stage needs $149/mo.",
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
    title: "Invite clients and team",
    body: "Add teammates and client reviewers at no per-seat cost, then set your approval flow.",
    time: "~1 minute",
  },
];

const others = [
  ["Sendible", "/vs/sendible"],
  ["Agorapulse", "/vs/agorapulse"],
  ["Hootsuite", "/vs/hootsuite"],
  ["Metricool", "/vs/metricool"],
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
            Vista Social alternative
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            The Vista Social alternative{" "}
            <span className="text-muted-foreground">where $79 buys 100 accounts.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Vista Social's entry plan is $79/month for 15 profiles and 3 users, and posting to X
            costs another $29/month per X profile. Zilfu Business is the same $79 for up to 100
            accounts, with unlimited team members and X included.
          </p>
          <div className="mt-10 flex flex-wrap items-center justify-center gap-3">
            <Button asChild size="lg" className="px-4">
              <a href={appUrl("/signup")}>
                Switch from Vista Social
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
              Vista Social is a command center.{" "}
              <span className="text-muted-foreground">Zilfu is the flat-rate scheduler.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              If DMs, reviews and listening are the job, Vista Social earns its meter.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            Vista Social meters profiles, seats and even X.{" "}
            <span className="text-foreground">Zilfu counts one thing: accounts.</span> Bring the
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
                Zilfu vs Vista Social, <span className="text-muted-foreground">line by line.</span>
              </span>
            }
            lead="Vista Social takes DMs, reviews, listening and network breadth. Zilfu takes price per account, the team model, X and the API."
          />
          <div className="mt-14">
            <HeadToHead />
          </div>
          <p className="mx-auto mt-6 max-w-3xl text-center text-xs leading-5 text-pretty text-muted-foreground">
            Published rates as of June 2026: Professional $79/month (15 profiles, 3 users), Advanced
            $149 (30 profiles, 6 users, multi-stage approvals) and Scale $349 (70 profiles, 10
            users, white-label). X is $29/month per connected X profile since March 1, 2026, and
            listening beyond owned profiles is $75/month. Accurate to the best of our knowledge;
            verify on each provider's pricing page.
          </p>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 pb-24 sm:pb-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              What the same team <span className="text-muted-foreground">costs.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Four common setups, priced on both at June 2026 rates, X add-ons included.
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
                        Vista Social {bill.vista.tier}
                      </dt>
                      <dd className="mt-1 text-xl font-medium tracking-tight text-muted-foreground tabular-nums sm:text-2xl">
                        {money(bill.vista.total)}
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
                A scheduler, <span className="text-muted-foreground">not three meters.</span>
              </>
            }
            lead="Profile caps, seat tiers and the X add-on add up fast."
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
                      Vista Social: {reason.rival}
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
            lead="Let Vista Social publish what's queued, or rebuild the queue in Zilfu in minutes."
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
            Leaving Vista Social, <span className="text-muted-foreground">answered.</span>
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
