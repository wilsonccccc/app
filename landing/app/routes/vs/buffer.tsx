import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowLeftRight,
  ArrowRight,
  CalendarClock,
  CalendarX,
  ChartNoAxesColumn,
  Check,
  Code,
  Link as LinkIcon,
  ListX,
  Plus,
  Receipt,
  Scale,
  UserPlus,
  Users,
  Webhook,
} from "lucide-react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Buffer Alternative — No Per-Channel Pricing, Flat Plans from $19/mo | Zilfu";

const description =
  "Compare Buffer alternatives. Buffer bills every channel and puts teammates and approvals on its Team plan. Zilfu is flat from $19 for 10 accounts, with teammates, approvals and webhooks included.";

const url = `${siteOrigin}/vs/buffer`;

const image = openGraphImage("/vs/buffer");

// Mirrors Plan::accountLimit() and Plan::monthlyPriceCents() in app/.
const plans = [
  { name: "Pro", limit: 10, price: 19 },
  { name: "Business", limit: 100, price: 79 },
  { name: "Scale", limit: 300, price: 179 },
];

const faq = [
  {
    question: "How much does Buffer cost per channel in 2026?",
    answer:
      "Buffer bills per connected channel. As of October 2026, Essentials is $5 per channel per month and Team is $10 per channel per month at Buffer's annual rates, so ten channels on Team come to $100 a month. Channels above ten get a lower rate Buffer doesn't publish. Zilfu is flat: $19/month for 10 accounts, $79 for 100, $179 for 300.",
  },
  {
    question: "Does Buffer charge for extra team members?",
    answer:
      "Not per seat, but Free and Essentials are single-user. Inviting anyone means moving every channel to the Team plan, which doubles the per-channel rate. Zilfu includes unlimited team members on every plan.",
  },
  {
    question: "Which Buffer plan has approval workflows?",
    answer:
      "Only Team. Free and Essentials have no approvals because they have no second user to approve. On Zilfu, approvals are included on every plan, along with approve-only client reviewers who never need a paid seat.",
  },
  {
    question: "Is Buffer's free plan enough?",
    answer:
      "For up to three channels and one person, often yes. It caps each channel at 10 queued posts and keeps 30 days of analytics history. Zilfu has no free plan; it starts at $19/month, so if Buffer Free covers you, it's the cheaper choice.",
  },
  {
    question: "Does Buffer have an API and an MCP server?",
    answer:
      "Yes. Buffer launched a GraphQL API in May 2026, available on every plan with monthly request quotas, and an MCP server in June 2026. Its legacy REST API is closed to new apps and retires on 1 February 2027. Zilfu also includes a REST API and a hosted MCP server on every plan.",
  },
  {
    question: "Does Buffer support webhooks?",
    answer:
      "No. Buffer's developer docs don't offer webhooks, so tools have to poll for changes. Zilfu sends webhooks when posts publish, fail or get scheduled, on every plan.",
  },
  {
    question: "Will I lose my scheduled posts when I leave Buffer?",
    answer:
      "Anything Buffer hasn't published yet stays inside Buffer until you cancel. You can let those posts go out and switch fresh, or rebuild the queue in Zilfu in a few minutes. Already-published posts keep living on each social platform either way.",
  },
  {
    question: "Does Zilfu support every network Buffer does?",
    answer:
      "Not yet, honestly. Zilfu covers Instagram, TikTok, LinkedIn, Threads, Pinterest, Facebook, and X, with YouTube in development. Buffer additionally supports YouTube, Bluesky, Mastodon, Google Business Profile, and Substack. If those are core to your workflow, Buffer is the better fit.",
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
        name: "Buffer alternative",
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
          { "@type": "ListItem", position: 3, name: "Buffer alternative", item: url },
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

type Side = "zilfu" | "buffer";

// Each row names who comes out ahead, or null for a tie, so the table can
// show the verdict instead of leaving the reader to work it out.
const table: { title: string; rows: [string, string, string, Side | null][] }[] = [
  {
    title: "Pricing & limits",
    rows: [
      ["Pricing model", "Flat tiers", "Per channel, per tier", "zilfu"],
      ["10 channels", "$19 / month", "$50 to $100 / month", "zilfu"],
      ["Free plan", "None", "3 channels, 1 user", "buffer"],
      ["Extra teammates", "Never charged", "Team plan, double the rate", "zilfu"],
      ["Trying it out", "Monthly, cancel anytime", "14-day trial", null],
    ],
  },
  {
    title: "Team & approvals",
    rows: [
      ["Team members", "Unlimited, every plan", "Team plan only", "zilfu"],
      ["Approval workflow", "Every plan", "Team plan only", "zilfu"],
      ["Client reviewers", "Unlimited, free", "Team plan only", "zilfu"],
      ["Branded client reports", "Every plan", "Team plan only", "zilfu"],
    ],
  },
  {
    title: "Channels",
    rows: [
      ["Instagram, TikTok, LinkedIn, Facebook", "Yes", "Yes", null],
      ["Threads, Pinterest, X", "Yes", "Yes", null],
      ["YouTube", "Coming soon", "Yes", "buffer"],
      ["Bluesky, Mastodon, Google Business, Substack", "Not yet", "Yes", "buffer"],
    ],
  },
  {
    title: "Engagement & analytics",
    rows: [
      ["Comment inbox", "Threads, Instagram, Facebook", "Every plan", null],
      ["AI reply suggestions", "None", "Yes", "buffer"],
      ["Per-account analytics", "Every plan", "Every plan", null],
    ],
  },
  {
    title: "Automation & API",
    rows: [
      ["API", "REST, every plan", "GraphQL, every plan", null],
      ["MCP server for AI agents", "Hosted, included", "Hosted, included", null],
      ["Webhooks", "Every plan", "None", "zilfu"],
    ],
  },
];

const tint: Record<Side, { pill: string; dot: string; icon: string }> = {
  zilfu: {
    pill: "bg-primary/10 ring-primary/30",
    dot: "bg-primary",
    icon: "text-primary",
  },
  buffer: {
    pill: "bg-white/10 ring-white/30",
    dot: "bg-white",
    icon: "text-white",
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
function GroupVerdict({ zilfu, buffer, rows }: { zilfu: number; buffer: number; rows: number }) {
  if (zilfu === buffer) {
    return <p className="text-xs text-muted-foreground">Even</p>;
  }

  const leader: Side = zilfu > buffer ? "zilfu" : "buffer";

  return (
    <p className="text-xs text-muted-foreground tabular-nums">
      <span className={cn("font-medium", tint[leader].icon)}>{names[leader]}</span> wins{" "}
      {Math.max(zilfu, buffer)} of {rows}
    </p>
  );
}

const names: Record<Side, string> = { zilfu: "Zilfu", buffer: "Buffer" };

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
        {(["zilfu", "buffer"] as const).map((side) => {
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
          <span className="block text-2xl font-semibold tracking-tight">Buffer</span>
          <span className="text-sm text-muted-foreground">From $5 / channel / month</span>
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
                buffer={wins("buffer")}
                rows={group.rows.length}
              />
            </div>
            <ul className="rounded-2xl border">
              {group.rows.map(([feature, zilfu, buffer, winner]) => {
                return (
                  <li
                    key={feature}
                    className="border-b text-sm transition-colors last:border-b-0 hover:bg-muted/20"
                  >
                    <MobileRow feature={feature} values={{ zilfu, buffer }} winner={winner} />
                    <div className={cn(columns, "hidden items-center px-3 py-3.5 sm:grid")}>
                      <span className="flex justify-end">
                        <span className="sr-only">Zilfu: </span>
                        <Verdict side="zilfu" value={zilfu} winner={winner} mirror />
                      </span>
                      <span className="text-center font-medium">{feature}</span>
                      <span>
                        <span className="sr-only">Buffer: </span>
                        <Verdict side="buffer" value={buffer} winner={winner} />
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

// Buffer's published per-channel rates at annual billing, as checked October
// 2026. Monthly billing costs more, so the savings below are the floor.
const ESSENTIALS = 5;
const TEAM = 10;

// Common setups priced on both. A second person or approvals force Buffer's
// Team plan. Buffer discounts channels above ten by an unpublished amount, so
// every setup stays at ten or fewer.
const scenarios = [
  { who: "Solo creator", setup: "1 person, 6 channels", people: 1, channels: 6, approvals: false },
  {
    who: "Busy creator",
    setup: "1 person, 10 channels",
    people: 1,
    channels: 10,
    approvals: false,
  },
  { who: "Small team", setup: "3 people, 7 channels", people: 3, channels: 7, approvals: false },
  {
    who: "Agency",
    setup: "4 teammates and a client reviewer, 10 channels, approvals",
    people: 5,
    channels: 10,
    approvals: true,
  },
];

function price(scenario: (typeof scenarios)[number]) {
  const team = scenario.approvals || scenario.people > 1;
  const total = scenario.channels * (team ? TEAM : ESSENTIALS);

  const plan =
    plans.find((candidate) => {
      return scenario.channels <= candidate.limit;
    }) ?? plans[plans.length - 1];

  return {
    buffer: { tier: team ? "Team" : "Essentials", total },
    zilfu: plan,
    yearly: (total - plan.price) * 12,
  };
}

function money(amount: number) {
  return `$${amount.toLocaleString("en-US")}`;
}

const receipts = [
  {
    label: "Pricing",
    figure: "Billed per channel",
    body: "Ten channels on the Team plan come to $100 a month. Every new client account raises the bill.",
    source: "buffer.com/pricing, October 2026",
    icon: Receipt,
  },
  {
    label: "Free plan",
    figure: "10 posts per channel",
    body: "The free queue holds ten posts per channel. Anything beyond that waits until one publishes.",
    source: "buffer.com/pricing, October 2026",
    icon: ListX,
  },
  {
    label: "Legacy API",
    figure: "Retires February 2027",
    body: "Integrations on Buffer's old REST API must be rebuilt on its new GraphQL API before then.",
    source: "developers.buffer.com, 2026",
    icon: CalendarClock,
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
    title: "Cancel Buffer",
    body: "Downgrade from Buffer's billing page once your first week is scheduled.",
    time: "~1 minute",
  },
];

const others = [
  ["Hootsuite", "/vs/hootsuite"],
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
            Buffer alternative
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            The Buffer alternative{" "}
            <span className="text-muted-foreground">that doesn't charge per channel.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Buffer bills every channel you connect, and doubles the rate once you add a teammate.
            Zilfu is flat from $19/month for 10 accounts, with teammates, approvals and webhooks
            included.
          </p>
          <div className="mt-10 flex flex-wrap items-center justify-center gap-3">
            <Button asChild size="lg" className="px-4">
              <a href={appUrl("/signup")}>
                Switch from Buffer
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
              Buffer meters channels.{" "}
              <span className="text-muted-foreground">Zilfu sells plans.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              That one difference is most of this page.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            On Buffer every new client account is another $5 to $10 a month, and the first teammate
            moves every channel to the pricier plan.{" "}
            <span className="text-foreground">Zilfu is flat from $19.</span> Bring the whole{" "}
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
            </FeatureLink>{" "}
            and{" "}
            <FeatureLink to="/docs/webhooks" icon={Webhook}>
              webhooks
            </FeatureLink>
            . Ten accounts or one, the bill stays the same.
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
                Zilfu vs Buffer, <span className="text-muted-foreground">line by line.</span>
              </span>
            }
            lead="Buffer takes channels and the free tier. Zilfu takes pricing, teams and webhooks."
          />
          <div className="mt-14">
            <HeadToHead />
          </div>
          <p className="mx-auto mt-6 max-w-3xl text-center text-xs leading-5 text-pretty text-muted-foreground">
            Published rates as of October 2026. Buffer Essentials is $5 and Team $10 per
            channel/month, billed annually; channels above ten get an unpublished discount. Accurate
            to the best of our knowledge; verify on each provider's pricing page.
          </p>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 pb-24 sm:pb-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              What the same team <span className="text-muted-foreground">costs.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Four common setups, priced on both at October 2026 rates.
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
                      <dt className="text-xs text-muted-foreground">Buffer {bill.buffer.tier}</dt>
                      <dd className="mt-1 text-xl font-medium tracking-tight text-muted-foreground tabular-nums sm:text-2xl">
                        {money(bill.buffer.total)}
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
            lead="Let Buffer publish what's queued, or rebuild the queue in Zilfu in minutes."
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
            Leaving Buffer, <span className="text-muted-foreground">answered.</span>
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
