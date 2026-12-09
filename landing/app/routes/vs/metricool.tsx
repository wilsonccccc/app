import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowLeftRight,
  ArrowRight,
  CalendarX,
  ChartNoAxesColumn,
  Check,
  Code,
  Layers,
  Link as LinkIcon,
  Lock,
  Plus,
  UserPlus,
  Users,
} from "lucide-react";
import { FaXTwitter } from "react-icons/fa6";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Metricool Alternative — No Brand Slots, No $10 X Add-Ons | Zilfu";

const description =
  "Compare Metricool alternatives. Metricool gates approvals, roles and API behind Advanced and charges $10/mo per X account. Zilfu is flat from $19 for 10 accounts, with approvals, X, API and MCP included.";

const url = `${siteOrigin}/vs/metricool`;

const image = openGraphImage("/vs/metricool");

// Mirrors Plan::accountLimit() and Plan::monthlyPriceCents() in app/.
const plans = [
  { name: "Pro", limit: 10, price: 19 },
  { name: "Business", limit: 100, price: 79 },
  { name: "Scale", limit: 300, price: 179 },
];

const faq = [
  {
    question: "Can Metricool connect two Facebook Pages (or two Instagram accounts) to one brand?",
    answer:
      "No. Metricool's help center is explicit: each brand can hold only one profile per social network. If a client runs 3 Facebook Pages (per country, language or location), each Page needs its own brand, using 3 of your plan's brand slots and splitting that client's calendar and analytics three ways. On Zilfu, one workspace holds all of a client's accounts, including several on the same network, at no extra charge.",
  },
  {
    question: "Does Metricool charge extra for X (Twitter)?",
    answer:
      "Yes. X is a +$10/mo (or $120/yr) add-on per connected X account, on Starter and Advanced alike, and it isn't available on the Free plan at all. Metricool doubled it from $5 on 13 July 2026, so an agency with 5 client X accounts now pays an extra $600/yr before posting anything. On Zilfu, X is included on every plan.",
  },
  {
    question: "Which Metricool plan has post approvals?",
    answer:
      "Only Advanced (from $53/mo annual, $67 monthly) and Custom. That's also where roles, permissions and the Client role live; on Free and Starter there's no approval workflow at all. Zilfu includes approvals, internal and client-visible comments, and unlimited reviewers on every plan from $19.",
  },
  {
    question: "Does Metricool have an API and MCP server?",
    answer:
      "Yes. Metricool has a real API (with Zapier and Make integrations) and an official MCP server, but both need an API token that's only issued on Advanced or Custom plans, so automation effectively starts at $53/mo. Zilfu ships its REST API, personal access tokens, webhooks and hosted MCP server on every plan.",
  },
  {
    question: "Is Metricool's free plan enough?",
    answer:
      "It's one of the better free tiers in the category, but know the limits: 1 brand, 20 posts per month, 30 days of analytics history, and no X or LinkedIn at all. Zilfu plans start at $19/month for 10 connected accounts, with unlimited posts, team members and approvals, plus X, LinkedIn, the REST API, webhooks and MCP.",
  },
  {
    question: "Is Metricool cheaper than Zilfu at scale?",
    answer:
      "No. Metricool's slider tops out around $210/mo for 50 brands on Advanced (annual billing), before X add-ons. Zilfu's Scale plan is $179/mo for 300 accounts with approvals, API, webhooks and MCP included, and since one workspace holds a whole client, you don't burn slots on same-network duplicates.",
  },
  {
    question: "What does Metricool have that Zilfu doesn't?",
    answer:
      "Honestly: a lot of analytics. Web analytics, competitor benchmarking up to 100 profiles, Looker Studio connections and unlimited history, plus an inbox that also covers DMs and Google reviews, ad reporting for Meta, Google and TikTok Ads, and more networks: YouTube, Google Business Profile, Bluesky and Twitch. If you're analytics-first, Metricool earns its price. If you're a scheduling-and-approvals agency, you're paying for depth you may not use, while the brand model and add-ons charge you for what you do.",
  },
  {
    question: "How do I switch from Metricool to Zilfu?",
    answer:
      "Choose a Zilfu plan, connect your accounts through each platform's official sign-in, and schedule your next posts; there's nothing to export or import. Run both side by side, then cancel Metricool before its renewal date when you're ready to move.",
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
        name: "Metricool alternative",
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
          { "@type": "ListItem", position: 3, name: "Metricool alternative", item: url },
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

type Side = "zilfu" | "metricool";

// Each row names who comes out ahead, or null for a tie, so the table can
// show the verdict instead of leaving the reader to work it out.
const table: { title: string; rows: [string, string, string, Side | null][] }[] = [
  {
    title: "Account model",
    rows: [
      ["Accounts per network", "Any mix, one pool", "1 per network per brand", "zilfu"],
      ["A client's 3 Facebook Pages", "3 of 10 Pro slots", "3 separate brands", "zilfu"],
      ["2nd same-network account", "No extra cost", "One more brand slot", "zilfu"],
      ["Client calendar & analytics", "One workspace", "Split across brands", "zilfu"],
    ],
  },
  {
    title: "Pricing & add-ons",
    rows: [
      ["Pricing model", "Flat tiers", "Brand slider + add-ons", "zilfu"],
      ["X (Twitter)", "Included", "+$10 / month per account", "zilfu"],
      ["Entry price", "$19 / month, 10 accounts", "$25 / month, 5 brands", "zilfu"],
      ["Top tier", "$179 / month, 300 accounts", "≈$210 / month, 50 brands", "zilfu"],
      ["Free plan", "None", "1 brand, 20 posts, no X", "metricool"],
    ],
  },
  {
    title: "Team & approvals",
    rows: [
      ["Approval workflow", "Every plan", "Advanced at $53–67 / month", "zilfu"],
      ["Client reviewers", "Unlimited, free", "Client role, Advanced+", "zilfu"],
      ["Roles & permissions", "Every plan", "Advanced+", "zilfu"],
      ["Team members", "Unlimited", "Unlimited on Advanced+", "zilfu"],
    ],
  },
  {
    title: "Channels",
    rows: [
      ["Instagram, TikTok, LinkedIn, Facebook", "Yes", "Yes", null],
      ["Threads, Pinterest", "Yes", "Yes", null],
      ["X", "Included", "Paid add-on", "zilfu"],
      ["YouTube", "Coming soon", "Yes", "metricool"],
      ["Google Business, Bluesky, Twitch", "Not yet", "Yes", "metricool"],
    ],
  },
  {
    title: "Analytics, inbox & ads",
    rows: [
      ["Analytics", "Unified across networks", "Web, full history, Looker Studio", "metricool"],
      ["Competitor analysis", "None", "Up to 100 profiles", "metricool"],
      ["Social inbox", "Comments, 3 networks", "Comments, DMs, reviews", "metricool"],
      ["Ad reporting", "None", "Meta, Google, TikTok Ads", "metricool"],
      ["Branded client reports", "Every plan", "Custom plan", "zilfu"],
    ],
  },
  {
    title: "Automation & API",
    rows: [
      ["REST API", "Every plan", "Advanced+", "zilfu"],
      ["Webhooks", "Every plan", "None", "zilfu"],
      ["MCP server for AI agents", "Hosted, every plan", "Needs Advanced token", "zilfu"],
    ],
  },
];

const tint: Record<Side, { pill: string; dot: string; icon: string }> = {
  zilfu: {
    pill: "bg-primary/10 ring-primary/30",
    dot: "bg-primary",
    icon: "text-primary",
  },
  metricool: {
    pill: "bg-[#10b3a3]/10 ring-[#10b3a3]/30",
    dot: "bg-[#10b3a3]",
    icon: "text-[#10b3a3]",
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
  metricool,
  rows,
}: {
  zilfu: number;
  metricool: number;
  rows: number;
}) {
  if (zilfu === metricool) {
    return <p className="text-xs text-muted-foreground">Even</p>;
  }

  const leader: Side = zilfu > metricool ? "zilfu" : "metricool";

  return (
    <p className="text-xs text-muted-foreground tabular-nums">
      <span className={cn("font-medium", tint[leader].icon)}>{names[leader]}</span> wins{" "}
      {Math.max(zilfu, metricool)} of {rows}
    </p>
  );
}

const names: Record<Side, string> = { zilfu: "Zilfu", metricool: "Metricool" };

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
        {(["zilfu", "metricool"] as const).map((side) => {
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
          <span className="block text-2xl font-semibold tracking-tight">Metricool</span>
          <span className="text-sm text-muted-foreground">From $25 / month + add-ons</span>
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
                metricool={wins("metricool")}
                rows={group.rows.length}
              />
            </div>
            <ul className="rounded-2xl border">
              {group.rows.map(([feature, zilfu, metricool, winner]) => {
                return (
                  <li
                    key={feature}
                    className="border-b text-sm transition-colors last:border-b-0 hover:bg-muted/20"
                  >
                    <MobileRow feature={feature} values={{ zilfu, metricool }} winner={winner} />
                    <div className={cn(columns, "hidden items-center px-3 py-3.5 sm:grid")}>
                      <span className="flex justify-end">
                        <span className="sr-only">Zilfu: </span>
                        <Verdict side="zilfu" value={zilfu} winner={winner} mirror />
                      </span>
                      <span className="text-center font-medium">{feature}</span>
                      <span>
                        <span className="sr-only">Metricool: </span>
                        <Verdict side="metricool" value={metricool} winner={winner} />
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

// Metricool's published monthly rates, as checked August 2026. A brand holds
// one profile per network, and X is billed per connected account on top.
const metricoolPlans = [
  { name: "Starter", price: 25, brands: 5, approvals: false },
  { name: "Starter", price: 45, brands: 10, approvals: false },
  { name: "Advanced", price: 67, brands: 15, approvals: true },
];

const X_ADDON = 10;

// Common setups priced on both. `brands` is one per client, plus one for each
// extra same-network account; Free is left out because it has no X.
const scenarios = [
  {
    who: "Solo creator",
    setup: "Instagram, TikTok, LinkedIn and X for one brand",
    accounts: 4,
    brands: 1,
    x: 1,
    approvals: false,
  },
  {
    who: "Client with several Pages",
    setup: "3 Facebook Pages, 2 Instagram accounts and an X account, approvals",
    accounts: 6,
    brands: 3,
    x: 1,
    approvals: true,
  },
  {
    who: "Small agency",
    setup: "5 clients, an Instagram and an X account each",
    accounts: 10,
    brands: 5,
    x: 5,
    approvals: false,
  },
  {
    who: "Growing agency",
    setup: "8 clients, 2 with a second Facebook Page, 20 accounts with 4 on X, approvals",
    accounts: 20,
    brands: 10,
    x: 4,
    approvals: true,
  },
];

function price(scenario: (typeof scenarios)[number]) {
  const metricool =
    metricoolPlans.find((candidate) => {
      return candidate.brands >= scenario.brands && (!scenario.approvals || candidate.approvals);
    }) ?? metricoolPlans[metricoolPlans.length - 1];

  const total = metricool.price + scenario.x * X_ADDON;

  const plan =
    plans.find((candidate) => {
      return scenario.accounts <= candidate.limit;
    }) ?? plans[plans.length - 1];

  return {
    metricool: { tier: metricool.name, total },
    zilfu: plan,
    yearly: (total - plan.price) * 12,
  };
}

function money(amount: number) {
  return `$${amount.toLocaleString("en-US")}`;
}

const receipts = [
  {
    label: "Brand model",
    figure: "1 profile per network",
    body: "Per brand. Metricool's help center says each extra Facebook Page needs its own brand, splitting one client across slots.",
    source: "help.metricool.com, June 2026",
    icon: Layers,
  },
  {
    label: "X add-on",
    figure: "+$10 a month",
    body: "Per connected X account, on Starter and Advanced alike, doubled from $5 in July 2026. Five client X accounts: +$600 a year.",
    source: "Metricool help center, August 2026",
    icon: FaXTwitter,
  },
  {
    label: "Approvals and API",
    figure: "From $53 a month",
    body: "Advanced, billed annually ($67 monthly), is the cheapest plan with approvals, roles, client access or an API token.",
    source: "metricool.com/pricing, August 2026",
    icon: Lock,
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
    body: "Each network's official sign-in, including a client's second and third account on the same network.",
    time: "~30 seconds each",
  },
  {
    icon: CalendarX,
    title: "Cancel Metricool",
    body: "Auto-renewals are a recurring complaint. Cancel before your renewal date and keep the confirmation email.",
    time: "~1 minute",
  },
];

const others = [
  ["Buffer", "/vs/buffer"],
  ["Hootsuite", "/vs/hootsuite"],
  ["Later", "/vs/later"],
  ["Sendible", "/vs/sendible"],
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
            Metricool alternative
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            The Metricool alternative{" "}
            <span className="text-muted-foreground">without brand math.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            On Metricool a client's second Facebook Page costs a brand slot, X is $10 a month per
            account, and approvals start on Advanced. Zilfu is flat from $19 for 10 accounts in any
            mix, with all three included.
          </p>
          <div className="mt-10 flex flex-wrap items-center justify-center gap-3">
            <Button asChild size="lg" className="px-4">
              <a href={appUrl("/signup")}>
                Switch from Metricool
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
              Metricool prices brands.{" "}
              <span className="text-muted-foreground">Zilfu prices accounts.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Its analytics are genuinely good. Switchers leave the meter, not the charts.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            A Metricool brand holds one profile per network, X is billed per account, and
            collaboration waits for Advanced.{" "}
            <span className="text-foreground">On Zilfu one workspace holds the whole client.</span>{" "}
            Connect{" "}
            <FeatureLink to="/features/multiple-accounts" icon={Layers}>
              several accounts per network
            </FeatureLink>
            , bring the{" "}
            <FeatureLink to="/features/team" icon={Users}>
              team
            </FeatureLink>
            , route posts through{" "}
            <FeatureLink to="/features/approvals" icon={Check}>
              approvals
            </FeatureLink>
            , send branded{" "}
            <FeatureLink to="/features/analytics" icon={ChartNoAxesColumn}>
              reports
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
                Zilfu vs Metricool, <span className="text-muted-foreground">line by line.</span>
              </span>
            }
            lead="Metricool takes analytics, inbox, ads and network breadth. Zilfu takes the account model, pricing, approvals and automation."
          />
          <div className="mt-14">
            <HeadToHead />
          </div>
          <p className="mx-auto mt-6 max-w-3xl text-center text-xs leading-5 text-pretty text-muted-foreground">
            Published rates as of August 2026. Metricool Starter is $25/month ($20 annual) for 5
            brands, Advanced $67/month ($53 annual) for 15, scaling to about $210/month at 50
            brands; X is +$10/month per connected account on paid plans. Accurate to the best of our
            knowledge; verify on each provider's pricing page.
          </p>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 pb-24 sm:pb-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              What the same accounts <span className="text-muted-foreground">cost.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Four common setups, priced on both at August 2026 monthly rates, X add-ons included.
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
                        Metricool {bill.metricool.tier}
                      </dt>
                      <dd className="mt-1 text-xl font-medium tracking-tight text-muted-foreground tabular-nums sm:text-2xl">
                        {money(bill.metricool.total)}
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
                Why agencies leave. <span className="text-muted-foreground">On the record.</span>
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
            lead="Run both side by side, then cancel Metricool when you're ready."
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
            Leaving Metricool, <span className="text-muted-foreground">answered.</span>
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
