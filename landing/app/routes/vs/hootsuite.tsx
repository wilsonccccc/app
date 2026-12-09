import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowLeftRight,
  ArrowRight,
  Ban,
  CalendarX,
  ChartNoAxesColumn,
  Check,
  Code,
  CreditCard,
  Link as LinkIcon,
  Plus,
  Scale,
  Star,
  UserPlus,
  Users,
} from "lucide-react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Hootsuite Alternative — No Per-Seat Pricing, Flat Plans from $19/mo | Zilfu";

const description =
  "Compare Hootsuite alternatives. Hootsuite charges per user with no free plan. Zilfu plans are flat from $19 with unlimited teammates and approvals; API and MCP are included on every plan.";

const url = `${siteOrigin}/vs/hootsuite`;

const image = openGraphImage("/vs/hootsuite");

// Mirrors Plan::accountLimit() and Plan::monthlyPriceCents() in app/.
const plans = [
  { name: "Pro", limit: 10, price: 19 },
  { name: "Business", limit: 100, price: 79 },
  { name: "Scale", limit: 300, price: 179 },
];

const faq = [
  {
    question: "Does Hootsuite have a free plan in 2026?",
    answer:
      "No. Hootsuite killed its free plan in March 2023 and has not brought it back. The cheapest way in is now $99 per user per month, billed annually. Zilfu plans start at $19/month for 10 connected accounts, with unlimited posts, team members, and approvals.",
  },
  {
    question: "How much does Hootsuite cost per user?",
    answer:
      "As of June 2026, Hootsuite Standard is $99 per user per month and Advanced is $249 per user per month, both billed annually: roughly $1,188 and $2,988 per person per year. Enterprise is custom-priced and commonly reported at $15,000+/year. Zilfu's plans are flat regardless of team size: $19/mo for 10 accounts, $79/mo for 100, $179/mo for 300.",
  },
  {
    question: "Does Hootsuite charge for extra team members?",
    answer:
      "Yes. Every additional user costs the full plan price again, with no bundled team discount: a second person on Standard is another $99/month, on Advanced another $249/month. Zilfu includes unlimited team members on every plan.",
  },
  {
    question: "Which Hootsuite plan has approval workflows?",
    answer:
      "Approval workflows are only available on Hootsuite Advanced ($249/user/mo) and Enterprise. On Zilfu, approvals are included on every plan, along with internal and client-visible comments and approve-only client reviewers who never need a paid seat.",
  },
  {
    question: "Does Hootsuite's free trial require a credit card?",
    answer:
      "Yes. The 30-day trial requires a credit card and auto-converts to a paid, often annual, subscription when it ends, which is a recurring theme in Hootsuite's billing complaints. Zilfu plans start at $19/month and can be cancelled anytime.",
  },
  {
    question: "Can I manage multiple Facebook Pages or Instagram accounts in one plan?",
    answer:
      "Both tools allow it. The difference is the meter: on Hootsuite Standard each Page or profile counts against a 10-account cap per $99 user, so one multi-page client can nearly exhaust it. On Zilfu each account counts against your plan's pool (10 on Pro, 100 on Business, 300 on Scale) at one flat price.",
  },
  {
    question: "Does Hootsuite have an API?",
    answer:
      "Yes, but access requires developer-account approval and practical use is effectively tied to Enterprise plans. Zilfu ships a full REST API with personal access tokens, webhooks, and a hosted MCP server for AI agents on every plan.",
  },
  {
    question: "Will I lose my scheduled posts when I leave Hootsuite?",
    answer:
      "Anything Hootsuite hasn't published yet stays inside Hootsuite until you cancel. You can let those posts go out and switch fresh, or rebuild the queue in Zilfu in a few minutes. Already-published posts keep living on each social platform either way.",
  },
  {
    question: "Does Zilfu support every network Hootsuite does?",
    answer:
      "Not yet, honestly. Zilfu covers Instagram, TikTok, LinkedIn, Threads, Pinterest, Facebook, and X, with YouTube in development. Hootsuite additionally supports Bluesky, WhatsApp (inbox), Google Business Profile, and Reddit, plus DMs in its inbox and Talkwalker-powered listening Zilfu doesn't have. If those are core to your workflow, Hootsuite may be worth its price. If scheduling, approvals, and reporting are, Zilfu does it for a fraction.",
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
        name: "Hootsuite alternative",
        isPartOf: { "@id": `${siteOrigin}/#website` },
        about: { "@id": `${siteOrigin}/#software` },
        datePublished: "2026-06-10T00:00:00Z",
        dateModified: "2026-08-12T00:00:00Z",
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
          { "@type": "ListItem", position: 3, name: "Hootsuite alternative", item: url },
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

type Side = "zilfu" | "hootsuite";

// Each row names who comes out ahead, or null for a tie, so the table can
// show the verdict instead of leaving the reader to work it out.
const table: { title: string; rows: [string, string, string, Side | null][] }[] = [
  {
    title: "Pricing & limits",
    rows: [
      ["Pricing model", "Flat tiers", "Per user, per tier", "zilfu"],
      ["Entry price", "$19 / month", "$99 / user / month", "zilfu"],
      ["Extra teammates", "Never charged", "Full price per seat", "zilfu"],
      ["Accounts on entry plan", "10 for $19", "10 per $99 user", "zilfu"],
      ["Trying it out", "Monthly, cancel anytime", "30-day trial, card required", null],
    ],
  },
  {
    title: "Team & approvals",
    rows: [
      ["Team members", "Unlimited", "Paid per seat", "zilfu"],
      ["Approval workflow", "Every plan", "Advanced+ at $249 / user", "zilfu"],
      ["Client reviewers", "Unlimited, free", "Paid seat each", "zilfu"],
      ["Workspaces", "Unlimited", "Tier dependent", "zilfu"],
    ],
  },
  {
    title: "Channels",
    rows: [
      ["Instagram, TikTok, LinkedIn, Facebook", "Yes", "Yes", null],
      ["Threads, Pinterest, X", "Yes", "Yes", null],
      ["YouTube", "Coming soon", "Yes", "hootsuite"],
      ["Bluesky, Google Business, Reddit", "Not yet", "Yes", "hootsuite"],
    ],
  },
  {
    title: "Engagement & analytics",
    rows: [
      ["Social inbox", "Comments, 3 networks", "Comments and DMs", "hootsuite"],
      ["Social listening", "None", "Talkwalker", "hootsuite"],
      ["Per-account analytics", "Yes", "Yes", null],
      ["Branded client reports", "Every plan", "Advanced+", "zilfu"],
      ["Custom report builder", "None", "Advanced+", "hootsuite"],
    ],
  },
  {
    title: "Automation & API",
    rows: [
      ["REST API", "Every plan", "Enterprise in practice", "zilfu"],
      ["Webhooks", "Every plan", "Via Enterprise API", "zilfu"],
      ["MCP server for AI agents", "Hosted, included", "None", "zilfu"],
      ["Zapier, n8n, Make", "Via API", "Native apps", "hootsuite"],
    ],
  },
];

const tint: Record<Side, { pill: string; dot: string; icon: string }> = {
  zilfu: {
    pill: "bg-primary/10 ring-primary/30",
    dot: "bg-primary",
    icon: "text-primary",
  },
  hootsuite: {
    pill: "bg-[#ffd24f]/10 ring-[#ffd24f]/30",
    dot: "bg-[#ffd24f]",
    icon: "text-[#ffd24f]",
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
  hootsuite,
  rows,
}: {
  zilfu: number;
  hootsuite: number;
  rows: number;
}) {
  if (zilfu === hootsuite) {
    return <p className="text-xs text-muted-foreground">Even</p>;
  }

  const leader: Side = zilfu > hootsuite ? "zilfu" : "hootsuite";

  return (
    <p className="text-xs text-muted-foreground tabular-nums">
      <span className={cn("font-medium", tint[leader].icon)}>{names[leader]}</span> wins{" "}
      {Math.max(zilfu, hootsuite)} of {rows}
    </p>
  );
}

const names: Record<Side, string> = { zilfu: "Zilfu", hootsuite: "Hootsuite" };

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
        {(["zilfu", "hootsuite"] as const).map((side) => {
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
          <span className="block text-2xl font-semibold tracking-tight">Hootsuite</span>
          <span className="text-sm text-muted-foreground">From $99 / user / month</span>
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
                hootsuite={wins("hootsuite")}
                rows={group.rows.length}
              />
            </div>
            <ul className="rounded-2xl border">
              {group.rows.map(([feature, zilfu, hootsuite, winner]) => {
                return (
                  <li
                    key={feature}
                    className="border-b text-sm transition-colors last:border-b-0 hover:bg-muted/20"
                  >
                    <MobileRow feature={feature} values={{ zilfu, hootsuite }} winner={winner} />
                    <div className={cn(columns, "hidden items-center px-3 py-3.5 sm:grid")}>
                      <span className="flex justify-end">
                        <span className="sr-only">Zilfu: </span>
                        <Verdict side="zilfu" value={zilfu} winner={winner} mirror />
                      </span>
                      <span className="text-center font-medium">{feature}</span>
                      <span>
                        <span className="sr-only">Hootsuite: </span>
                        <Verdict side="hootsuite" value={hootsuite} winner={winner} />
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

// Hootsuite's published per-user rates, billed annually, as checked June 2026.
const STANDARD = 99;
const ADVANCED = 249;

// Common setups priced on both. Approvals, or more than 10 accounts, force
// Hootsuite Advanced; Zilfu takes the smallest plan that holds the accounts.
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
    who: "Agency",
    setup: "5 teammates and 2 client reviewers, 15 accounts, approvals",
    people: 7,
    accounts: 15,
    approvals: true,
  },
  {
    who: "In-house team",
    setup: "12 people, 100 accounts, approvals",
    people: 12,
    accounts: 100,
    approvals: true,
  },
];

function price(scenario: (typeof scenarios)[number]) {
  const advanced = scenario.approvals || scenario.accounts > 10;
  const seat = advanced ? ADVANCED : STANDARD;

  const plan =
    plans.find((candidate) => {
      return scenario.accounts <= candidate.limit;
    }) ?? plans[plans.length - 1];

  return {
    hootsuite: { tier: advanced ? "Advanced" : "Standard", total: scenario.people * seat },
    zilfu: plan,
    yearly: (scenario.people * seat - plan.price) * 12,
  };
}

function money(amount: number) {
  return `$${amount.toLocaleString("en-US")}`;
}

const receipts = [
  {
    label: "Free plan",
    figure: "Gone since March 2023",
    body: "Existing users got 30 days to upgrade or lose access. The cheapest way in is now $99 per user.",
    source: "Widely reported; cited in G2 reviews",
    icon: Ban,
  },
  {
    label: "Customer rating",
    figure: "1.5 out of 5",
    body: "Hootsuite's Trustpilot score across 540+ reviews, dominated by surprise renewals and refused refunds.",
    source: "Trustpilot, 2024–2026",
    icon: Star,
  },
  {
    label: "Free trial",
    figure: "30 days, then billed",
    body: "Card required up front. It converts to a paid, often annual, plan unless you cancel first.",
    source: "hootsuite.com/plans, June 2026",
    icon: CreditCard,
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
    icon: CalendarX,
    title: "Cancel Hootsuite",
    body: "Check the renewal date first: trials auto-convert and annual plans auto-renew.",
    time: "~1 minute",
  },
];

const others = [
  ["Buffer", "/vs/buffer"],
  ["Sprout Social", "/vs/sprout-social"],
  ["Later", "/vs/later"],
  ["Agorapulse", "/vs/agorapulse"],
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
            Hootsuite alternative
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            The Hootsuite alternative{" "}
            <span className="text-muted-foreground">that doesn't charge per seat.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Hootsuite starts at $99 per user and puts approvals on a $249-per-user plan. Zilfu is
            flat from $19/month, with unlimited teammates, approvals and client reviewers.
          </p>
          <div className="mt-10 flex flex-wrap items-center justify-center gap-3">
            <Button asChild size="lg" className="px-4">
              <a href={appUrl("/signup")}>
                Switch from Hootsuite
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
              Hootsuite prices people.{" "}
              <span className="text-muted-foreground">Zilfu prices accounts.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              That one difference is most of this page.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            On Hootsuite every teammate, freelancer and client who clicks approve is another seat at
            $99 to $249 a month. <span className="text-foreground">Zilfu is flat from $19.</span>{" "}
            Bring the whole{" "}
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
            and drive it all from the{" "}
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
                Zilfu vs Hootsuite, <span className="text-muted-foreground">line by line.</span>
              </span>
            }
            lead="Hootsuite takes channels and engagement. Zilfu takes pricing, teams and automation."
          />
          <div className="mt-14">
            <HeadToHead />
          </div>
          <p className="mx-auto mt-6 max-w-3xl text-center text-xs leading-5 text-pretty text-muted-foreground">
            Published rates as of June 2026. Hootsuite Standard is $99 and Advanced $249 per
            user/month, billed annually; Enterprise is custom. Accurate to the best of our
            knowledge; verify on each provider's pricing page.
          </p>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 pb-24 sm:pb-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              What the same team <span className="text-muted-foreground">costs.</span>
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
                        Hootsuite {bill.hootsuite.tier}
                      </dt>
                      <dd className="mt-1 text-xl font-medium tracking-tight text-muted-foreground tabular-nums sm:text-2xl">
                        {money(bill.hootsuite.total)}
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
                Why teams leave. <span className="text-muted-foreground">On the record.</span>
              </>
            }
          />
          <ul className="mx-auto mt-14 grid max-w-5xl gap-4 lg:grid-cols-3">
            {receipts.map((receipt) => {
              const Icon = receipt.icon;

              return (
                <li key={receipt.label} className="flex flex-col rounded-[1.75rem] border p-7">
                  <span className="grid size-10 place-items-center rounded-xl bg-muted text-foreground">
                    <Icon className="size-5" aria-hidden />
                  </span>
                  <div className="mt-6 flex flex-1 flex-col">
                    <p className="text-xs text-muted-foreground">{receipt.label}</p>
                    <h3 className="mt-1.5 text-xl font-semibold tracking-tight">
                      {receipt.figure}
                    </h3>
                    <p className="mt-2 mb-6 text-[15px] leading-6 text-pretty text-muted-foreground">
                      {receipt.body}
                    </p>
                    <p className="mt-auto text-xs text-muted-foreground/70">
                      Source: {receipt.source}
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
            lead="Let Hootsuite publish what's queued, or rebuild the queue in Zilfu in minutes."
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
            Leaving Hootsuite, <span className="text-muted-foreground">answered.</span>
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
