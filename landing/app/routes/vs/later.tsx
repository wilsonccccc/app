import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowLeftRight,
  ArrowRight,
  CalendarX,
  ChartNoAxesColumn,
  Check,
  Code,
  FileText,
  Layers,
  Link as LinkIcon,
  Plus,
  Star,
  UserPlus,
  Users,
} from "lucide-react";
import { FaXTwitter } from "react-icons/fa6";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Later Alternative — No Social Sets, Flat Plans from $19/mo | Zilfu";

const description =
  "Compare Later alternatives. Later meters social sets, one profile per network, so a second Instagram account costs +$25/mo. Zilfu is flat from $19 for 10 accounts in any mix, with approvals, X and an API.";

const url = `${siteOrigin}/vs/later`;

const image = openGraphImage("/vs/later");

// Mirrors Plan::accountLimit() and Plan::monthlyPriceCents() in app/.
const plans = [
  { name: "Pro", limit: 10, price: 19 },
  { name: "Business", limit: 100, price: 79 },
  { name: "Scale", limit: 300, price: 179 },
];

const faq = [
  {
    question: "How much does a second Instagram account cost on Later vs Zilfu?",
    answer:
      "On Later, a second Instagram account needs a second social set. Starter ($25/mo) includes one set and can't buy add-ons, so you're forced up to Growth at $50/mo: a +$25/mo jump for one account. On Growth or Scale, extra sets cost roughly $11–15/mo each. On Zilfu, a second Instagram account costs nothing extra; it just counts toward your plan's pool (10 on Pro, 100 on Business, 300 on Scale).",
  },
  {
    question: "What is a Later social set and why does it matter for agencies?",
    answer:
      "A social set is Later's billing unit: one profile per network, bundled together. It works fine for a single brand, but agencies hit it immediately. A client with 3 Facebook Pages needs 3 social sets (the $110/mo Scale tier, or Growth plus paid add-ons), with the other network slots in each set going to waste. Zilfu has no set concept: any mix of accounts shares one flat pool.",
  },
  {
    question: "Does Later have a free plan in 2026?",
    answer:
      "Effectively no. Later's pricing page lists only paid plans with a 14-day trial; its help center still references a limited legacy free plan, but new signups shouldn't count on it. Zilfu plans start at $19/month for 10 connected accounts, with unlimited posts, team members, and approvals.",
  },
  {
    question: "Does Later still support X (Twitter)?",
    answer:
      "No. Later ended X support on August 28, 2025, including for customers midway through paid annual plans. Zilfu publishes and schedules to X on every plan.",
  },
  {
    question: "Are approvals included on Later's cheapest plan?",
    answer:
      "No. Later's Starter plan has no approval workflows and is capped at one user. Approvals start at Growth ($50/mo), and anyone who reviews posts needs a paid seat. Zilfu includes approval workflows, internal and client-visible comments, and unlimited reviewers on every plan from $19.",
  },
  {
    question: "Does Later have an API?",
    answer:
      "No. Later has no public API, no webhooks, and no MCP server at any price. Zilfu ships a full REST API with personal access tokens, webhooks for publish, fail and schedule events, and a hosted MCP server for AI agents on every plan.",
  },
  {
    question: "What does Later's 30-posts-per-profile limit mean in practice?",
    answer:
      "On Starter, each profile can publish at most 30 posts a month: one a day and you're done, before counting stories or experiments. Growth raises it to 180; only Scale ($110/mo) is unlimited. Every Zilfu plan has unlimited posts; only connected-account capacity changes between tiers.",
  },
  {
    question: "What does Zilfu not have that Later does?",
    answer:
      "Honestly: Later's visual Instagram grid planner is best-in-class and Zilfu doesn't have one. Later publishes to Snapchat and YouTube today (Zilfu's YouTube support is in development, Snapchat isn't planned), its Linkin.bio is deeper than Zilfu's Link in Bio, and Later Influence plus the Mavely creator network have no Zilfu equivalent. If those are core to your workflow, Later may be worth it. If flat pricing, approvals, X and an API are, Zilfu does it for less.",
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
        name: "Later alternative",
        isPartOf: { "@id": `${siteOrigin}/#website` },
        about: { "@id": `${siteOrigin}/#software` },
        datePublished: "2026-06-10T00:00:00Z",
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
          { "@type": "ListItem", position: 3, name: "Later alternative", item: url },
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

type Side = "zilfu" | "later";

// Each row names who comes out ahead, or null for a tie, so the table can
// show the verdict instead of leaving the reader to work it out.
const table: { title: string; rows: [string, string, string, Side | null][] }[] = [
  {
    title: "Account model",
    rows: [
      ["Accounts per network", "Any mix, one pool", "One per network per set", "zilfu"],
      ["2nd Instagram account", "No extra cost", "+$25 / month tier jump", "zilfu"],
      ["A client's 3 Facebook Pages", "3 of 10 Pro slots", "3 social sets, Scale tier", "zilfu"],
      ["Add capacity on entry plan", "Upgrade anytime", "Not on Starter", "zilfu"],
    ],
  },
  {
    title: "Pricing & limits",
    rows: [
      ["Pricing model", "Flat tiers", "Social sets, per tier", "zilfu"],
      ["Entry price", "$19 / month", "$25 / month", "zilfu"],
      ["Post limits", "Unlimited", "30 / profile / month on Starter", "zilfu"],
      ["AI credits", "No credit meters", "5–100 / month, expire", "zilfu"],
    ],
  },
  {
    title: "Team & approvals",
    rows: [
      ["Team members", "Unlimited", "1–4 by tier, then per seat", "zilfu"],
      ["Approval workflow", "Every plan", "Growth+ at $50 / month", "zilfu"],
      ["Client reviewers", "Unlimited, free", "Paid seat each", "zilfu"],
      ["Workspaces", "Unlimited", "Social sets, capped by tier", "zilfu"],
    ],
  },
  {
    title: "Channels",
    rows: [
      ["Instagram, TikTok, LinkedIn, Facebook", "Yes", "Yes", null],
      ["Threads, Pinterest", "Yes", "Yes", null],
      ["X", "Yes", "Dropped Aug 2025", "zilfu"],
      ["YouTube", "Coming soon", "Yes", "later"],
      ["Snapchat", "No", "Yes", "later"],
    ],
  },
  {
    title: "Content & analytics",
    rows: [
      ["Visual Instagram grid planner", "None", "Best-in-class", "later"],
      ["Link in bio", "Included", "Linkin.bio, deeper", "later"],
      ["Influencer marketing", "None", "Later Influence + Mavely", "later"],
      ["Analytics", "Unified across networks", "Strong on IG and TikTok", null],
    ],
  },
  {
    title: "Automation & API",
    rows: [
      ["REST API", "Every plan", "None", "zilfu"],
      ["Webhooks", "Every plan", "None", "zilfu"],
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
  later: {
    pill: "bg-[#6c4df6]/10 ring-[#6c4df6]/30",
    dot: "bg-[#6c4df6]",
    icon: "text-[#6c4df6]",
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
function GroupVerdict({ zilfu, later, rows }: { zilfu: number; later: number; rows: number }) {
  if (zilfu === later) {
    return <p className="text-xs text-muted-foreground">Even</p>;
  }

  const leader: Side = zilfu > later ? "zilfu" : "later";

  return (
    <p className="text-xs text-muted-foreground tabular-nums">
      <span className={cn("font-medium", tint[leader].icon)}>{names[leader]}</span> wins{" "}
      {Math.max(zilfu, later)} of {rows}
    </p>
  );
}

const names: Record<Side, string> = { zilfu: "Zilfu", later: "Later" };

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
        {(["zilfu", "later"] as const).map((side) => {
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
          <span className="block text-2xl font-semibold tracking-tight">Later</span>
          <span className="text-sm text-muted-foreground">From $25 / month</span>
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
              <GroupVerdict zilfu={wins("zilfu")} later={wins("later")} rows={group.rows.length} />
            </div>
            <ul className="rounded-2xl border">
              {group.rows.map(([feature, zilfu, later, winner]) => {
                return (
                  <li
                    key={feature}
                    className="border-b text-sm transition-colors last:border-b-0 hover:bg-muted/20"
                  >
                    <MobileRow feature={feature} values={{ zilfu, later }} winner={winner} />
                    <div className={cn(columns, "hidden items-center px-3 py-3.5 sm:grid")}>
                      <span className="flex justify-end">
                        <span className="sr-only">Zilfu: </span>
                        <Verdict side="zilfu" value={zilfu} winner={winner} mirror />
                      </span>
                      <span className="text-center font-medium">{feature}</span>
                      <span>
                        <span className="sr-only">Later: </span>
                        <Verdict side="later" value={later} winner={winner} />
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

// Later's published monthly rates, as checked June 2026. A set holds one
// profile per network, so the busiest network decides how many sets you need.
const laterPlans = [
  { name: "Starter", price: 25, sets: 1, approvals: false },
  { name: "Growth", price: 50, sets: 2, approvals: true },
  { name: "Scale", price: 110, sets: 6, approvals: true },
];

// Common setups priced on both. `sets` is the most accounts on any one network.
const scenarios = [
  {
    who: "Solo creator",
    setup: "Instagram, TikTok, Pinterest and Threads, one of each",
    accounts: 4,
    sets: 1,
    approvals: false,
  },
  {
    who: "Two-brand creator",
    setup: "2 Instagram accounts, 2 TikToks and a Pinterest",
    accounts: 5,
    sets: 2,
    approvals: false,
  },
  {
    who: "Client with several Pages",
    setup: "3 Facebook Pages and 2 Instagram accounts, approvals",
    accounts: 5,
    sets: 3,
    approvals: true,
  },
  {
    who: "Small agency",
    setup: "6 clients, an Instagram and a Facebook Page each, approvals",
    accounts: 12,
    sets: 6,
    approvals: true,
  },
];

function price(scenario: (typeof scenarios)[number]) {
  const later =
    laterPlans.find((candidate) => {
      return candidate.sets >= scenario.sets && (!scenario.approvals || candidate.approvals);
    }) ?? laterPlans[laterPlans.length - 1];

  const plan =
    plans.find((candidate) => {
      return scenario.accounts <= candidate.limit;
    }) ?? plans[plans.length - 1];

  return {
    later,
    zilfu: plan,
    yearly: (later.price - plan.price) * 12,
  };
}

function money(amount: number) {
  return `$${amount.toLocaleString("en-US")}`;
}

const receipts = [
  {
    label: "X support",
    figure: "Dropped August 2025",
    body: "Later ended X publishing midway through paid years for annual subscribers, with no reported refunds or credits.",
    source: "Later help center",
    icon: FaXTwitter,
  },
  {
    label: "Customer rating",
    figure: "1.3 out of 5",
    body: "Later's Trustpilot score across 329 reviews, dominated by unexpected renewals, denied refunds and cancellation friction.",
    source: "Trustpilot, June 2026",
    icon: Star,
  },
  {
    label: "Post cap",
    figure: "30 posts a month",
    body: "Per profile on Later Starter, which also allows exactly one user, no approvals and no add-on sets.",
    source: "later.com/pricing, June 2026",
    icon: FileText,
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
    title: "Cancel Later",
    body: "Cancel from a desktop browser before your renewal date, and keep the confirmation email.",
    time: "~1 minute",
  },
];

const others = [
  ["Buffer", "/vs/buffer"],
  ["Hootsuite", "/vs/hootsuite"],
  ["Planoly", "/vs/planoly"],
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
            Later alternative
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            The Later alternative{" "}
            <span className="text-muted-foreground">without social sets.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            On Later a second Instagram account means a second social set, and a jump from $25 to
            $50 a month. Zilfu is flat from $19 for 10 accounts in any mix, with approvals, X and an
            API.
          </p>
          <div className="mt-10 flex flex-wrap items-center justify-center gap-3">
            <Button asChild size="lg" className="px-4">
              <a href={appUrl("/signup")}>
                Switch from Later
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
            <Layers className="size-8 text-foreground" aria-hidden />
            <h2 className="mt-6 max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Later prices networks.{" "}
              <span className="text-muted-foreground">Zilfu prices accounts.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              That one difference is most of this page.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            A Later social set holds one profile per network, so every second brand, client or
            region on the same network buys another set.{" "}
            <span className="text-foreground">On Zilfu an account is just an account.</span> Connect{" "}
            <FeatureLink to="/features/multiple-accounts" icon={Layers}>
              as many per network
            </FeatureLink>{" "}
            as you need, bring the whole{" "}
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
            .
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
                Zilfu vs Later, <span className="text-muted-foreground">line by line.</span>
              </span>
            }
            lead="Later takes visual planning and Snapchat and YouTube. Zilfu takes the account model, pricing, approvals and automation."
          />
          <div className="mt-14">
            <HeadToHead />
          </div>
          <p className="mx-auto mt-6 max-w-3xl text-center text-xs leading-5 text-pretty text-muted-foreground">
            Published rates as of June 2026, monthly billing. Later Starter is $25, Growth $50 and
            Scale $110 a month; annual billing is 25% less and still metered by social set. Accurate
            to the best of our knowledge; verify on each provider's pricing page.
          </p>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 pb-24 sm:pb-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              What the same accounts <span className="text-muted-foreground">cost.</span>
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
                      <dt className="text-xs text-muted-foreground">Later {bill.later.name}</dt>
                      <dd className="mt-1 text-xl font-medium tracking-tight text-muted-foreground tabular-nums sm:text-2xl">
                        {money(bill.later.price)}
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
                Why people leave. <span className="text-muted-foreground">On the record.</span>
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
            lead="Let Later publish what's queued, or rebuild the queue in Zilfu in minutes."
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
            Leaving Later, <span className="text-muted-foreground">answered.</span>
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
