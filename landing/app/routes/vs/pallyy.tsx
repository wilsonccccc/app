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

const pageTitle = "Pallyy Alternative — Multiple Accounts Per Network, No Per-Set Fees | Zilfu";

const description =
  "A Pallyy alternative without per-social-set metering. Zilfu holds several accounts per network on one flat plan from $19/mo, with unlimited team members, where Pallyy charges ~$10 for each extra set and each extra user.";

const url = `${siteOrigin}/vs/pallyy`;

const image = openGraphImage("/vs/pallyy");

// Mirrors Plan::accountLimit() and Plan::monthlyPriceCents() in app/.
const plans = [
  { name: "Pro", limit: 10, price: 19 },
  { name: "Business", limit: 100, price: 79 },
  { name: "Scale", limit: 300, price: 179 },
];

const faq = [
  {
    question: "Is Zilfu a cheaper Pallyy alternative?",
    answer:
      "It depends on your accounts. Pallyy is priced per social set, one account per network, so a second Instagram account or another client is a new set at about $10/month, and extra teammates are about $10/month each. Zilfu is flat from $19/month with several accounts per network and unlimited team members included, so it gets cheaper the more you add.",
  },
  {
    question: "I run two Instagram accounts. What's the difference?",
    answer:
      "On Pallyy, two Instagram accounts means two social sets, roughly $10/month extra. On Zilfu, both live in one workspace at no extra charge; your plan only caps the total number of connected accounts, not how many sit on the same network.",
  },
  {
    question: "Does Zilfu charge per teammate like Pallyy?",
    answer:
      "No. Every Zilfu plan includes unlimited team members. Pallyy charges about $10/month per extra user on top of the plan.",
  },
  {
    question: "Does Pallyy do anything Zilfu does not?",
    answer:
      "Yes. Pallyy answers DMs as well as comments, and it has a visual Instagram grid planner for arranging your feed. Zilfu has neither, though its comment inbox for Threads, Instagram and Facebook covers replying to comments on every plan. Both include a link-in-bio page. If DMs or feed planning are core to your workflow, Pallyy adds them.",
  },
  {
    question: "Can clients approve posts on Zilfu?",
    answer:
      "Yes, on every plan: send a post for sign-off and it holds in a pending state until a reviewer approves it or requests changes. Reviewers add no charge. Pallyy also supports client review through a shared calendar link.",
  },
  {
    question: "Which networks does each support?",
    answer:
      "Zilfu supports Instagram, TikTok, LinkedIn, Threads, Pinterest, Facebook and X, with YouTube in development. Pallyy also covers Google Business Profile, YouTube and Bluesky.",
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
        name: "Pallyy alternative",
        isPartOf: { "@id": `${siteOrigin}/#website` },
        about: { "@id": `${siteOrigin}/#software` },
        datePublished: "2026-06-25T00:00:00Z",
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
          { "@type": "ListItem", position: 3, name: "Pallyy alternative", item: url },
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

type Side = "zilfu" | "pallyy";

// Each row names who comes out ahead, or null for a tie, so the table can
// show the verdict instead of leaving the reader to work it out.
const table: { title: string; rows: [string, string, string, Side | null][] }[] = [
  {
    title: "Pricing & accounts",
    rows: [
      ["Pricing model", "Flat tiers", "Per social set + per user", "zilfu"],
      ["Second account, same network", "Included", "New set, ~$10 / month", "zilfu"],
      ["Extra teammate", "Included", "~$10 / month each", "zilfu"],
      ["One account per network, solo", "$19 / month", "$15 / month Starter", "pallyy"],
    ],
  },
  {
    title: "Approvals & team",
    rows: [
      ["Client review", "Approve or request changes", "Shared calendar link", null],
      ["Team members", "Unlimited", "+$10 / user", "zilfu"],
    ],
  },
  {
    title: "Engagement & planning",
    rows: [
      ["Social inbox", "Comments, 3 networks", "Comments and DMs", "pallyy"],
      ["Visual Instagram grid planner", "None", "Yes", "pallyy"],
      ["Link in bio", "Included", "Included", null],
    ],
  },
  {
    title: "Channels",
    rows: [
      ["Instagram, TikTok, LinkedIn, Facebook", "Yes", "Yes", null],
      ["Threads, Pinterest, X", "Yes", "Yes", null],
      ["YouTube", "Coming soon", "Yes", "pallyy"],
      ["Google Business, Bluesky", "Not yet", "Yes", "pallyy"],
    ],
  },
  {
    title: "Automation & API",
    rows: [
      ["REST API", "Every plan", "Limited", "zilfu"],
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
  pallyy: {
    pill: "bg-[#6c4cf1]/10 ring-[#6c4cf1]/30",
    dot: "bg-[#6c4cf1]",
    icon: "text-[#6c4cf1]",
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
function GroupVerdict({ zilfu, pallyy, rows }: { zilfu: number; pallyy: number; rows: number }) {
  if (zilfu === pallyy) {
    return <p className="text-xs text-muted-foreground">Even</p>;
  }

  const leader: Side = zilfu > pallyy ? "zilfu" : "pallyy";

  return (
    <p className="text-xs text-muted-foreground tabular-nums">
      <span className={cn("font-medium", tint[leader].icon)}>{names[leader]}</span> wins{" "}
      {Math.max(zilfu, pallyy)} of {rows}
    </p>
  );
}

const names: Record<Side, string> = { zilfu: "Zilfu", pallyy: "Pallyy" };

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
        {(["zilfu", "pallyy"] as const).map((side) => {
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
          <span className="block text-2xl font-semibold tracking-tight">Pallyy</span>
          <span className="text-sm text-muted-foreground">From $15 / month per set</span>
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
                pallyy={wins("pallyy")}
                rows={group.rows.length}
              />
            </div>
            <ul className="rounded-2xl border">
              {group.rows.map(([feature, zilfu, pallyy, winner]) => {
                return (
                  <li
                    key={feature}
                    className="border-b text-sm transition-colors last:border-b-0 hover:bg-muted/20"
                  >
                    <MobileRow feature={feature} values={{ zilfu, pallyy }} winner={winner} />
                    <div className={cn(columns, "hidden items-center px-3 py-3.5 sm:grid")}>
                      <span className="flex justify-end">
                        <span className="sr-only">Zilfu: </span>
                        <Verdict side="zilfu" value={zilfu} winner={winner} mirror />
                      </span>
                      <span className="text-center font-medium">{feature}</span>
                      <span>
                        <span className="sr-only">Pallyy: </span>
                        <Verdict side="pallyy" value={pallyy} winner={winner} />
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

// Pallyy's published monthly rates, as checked June 2026. A social set holds
// one account per network; extra sets and extra users run about $10 each.
// What the $99 Agency and $199 Scale tiers bundle isn't published here, so
// every setup below stays cheaper than Agency on Starter plus add-ons.
const pallyyPlans = [{ name: "Starter", price: 15, sets: 1, users: 1, approvals: true }];

const EXTRA_SET = 10;
const EXTRA_USER = 10;

// Common setups priced on both. `sets` is the most accounts on any one
// network. Zilfu takes the smallest plan that holds the accounts.
const scenarios = [
  {
    who: "Two-account creator",
    setup: "2 Instagram accounts and a teammate",
    people: 2,
    accounts: 2,
    sets: 2,
    approvals: false,
  },
  {
    who: "Brand team",
    setup: "3 people, 3 Instagram accounts and a TikTok",
    people: 3,
    accounts: 4,
    sets: 3,
    approvals: false,
  },
  {
    who: "Small agency",
    setup: "3 people, 4 clients with an Instagram and a Facebook Page each",
    people: 3,
    accounts: 8,
    sets: 4,
    approvals: false,
  },
];

function price(scenario: (typeof scenarios)[number]) {
  const pallyy = pallyyPlans
    .filter((candidate) => {
      return !scenario.approvals || candidate.approvals;
    })
    .map((candidate) => {
      const sets = Math.max(0, scenario.sets - candidate.sets);
      const users = Math.max(0, scenario.people - candidate.users);

      return {
        name: candidate.name,
        total: candidate.price + sets * EXTRA_SET + users * EXTRA_USER,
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
    pallyy: pallyy,
    zilfu: plan,
    yearly: (pallyy.total - plan.price) * 12,
  };
}

function money(amount: number) {
  return `$${amount.toLocaleString("en-US")}`;
}

const reasons = [
  {
    label: "Multi-account",
    figure: "Same network, no new set",
    body: "Connect as many Instagram, Facebook or TikTok accounts as you like in one workspace, with no per-set surcharge.",
    rival: "each extra same-network account needs another social set at about $10/month.",
    icon: Scale,
  },
  {
    label: "Team",
    figure: "Unlimited teammates, free",
    body: "Add colleagues, freelancers and client reviewers without a per-user line item.",
    rival: "extra users are about $10/month each.",
    icon: Users,
  },
  {
    label: "Developer tools",
    figure: "API and MCP included",
    body: "A documented REST API and a hosted MCP server on every plan, so your stack and AI agents can publish directly.",
    rival: "no MCP server and limited API access.",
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
  ["Planoly", "/vs/planoly"],
  ["Later", "/vs/later"],
  ["Buffer", "/vs/buffer"],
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
            Pallyy alternative
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            The Pallyy alternative{" "}
            <span className="text-muted-foreground">that doesn't charge per account.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Pallyy prices per social set, one account per network, so a second Instagram is a second
            set at ~$10/mo, and each extra teammate is ~$10/mo. Zilfu is flat from $19/month for 10
            accounts in any mix, with unlimited team members.
          </p>
          <div className="mt-10 flex flex-wrap items-center justify-center gap-3">
            <Button asChild size="lg" className="px-4">
              <a href={appUrl("/signup")}>
                Switch from Pallyy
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
              Pallyy meters by the account.{" "}
              <span className="text-muted-foreground">Zilfu charges one flat price.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Pallyy has a lovely DM inbox and grid planner, and it's a great single-brand tool.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            Run several accounts per network or grow the team, and the per-set math adds up.{" "}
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
                Zilfu vs Pallyy, <span className="text-muted-foreground">line by line.</span>
              </span>
            }
            lead="Pallyy takes DMs, its grid planner and network breadth. Zilfu takes multi-account pricing, team flexibility and developer tools."
          />
          <div className="mt-14">
            <HeadToHead />
          </div>
          <p className="mx-auto mt-6 max-w-3xl text-center text-xs leading-5 text-pretty text-muted-foreground">
            Published rates as of June 2026: Free, Starter $15, Pro $25, Agency $99 and Scale $199
            per month, with an extra social set and an extra user about $10/month each; a social set
            holds one account per network. Accurate to the best of our knowledge; verify on each
            provider's pricing page.
          </p>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 pb-24 sm:pb-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              What the same team <span className="text-muted-foreground">costs.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Three common setups, priced on both at June 2026 monthly rates, add-ons included.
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
                      <dt className="text-xs text-muted-foreground">Pallyy {bill.pallyy.name}</dt>
                      <dd className="mt-1 text-xl font-medium tracking-tight text-muted-foreground tabular-nums sm:text-2xl">
                        {money(bill.pallyy.total)}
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
                When the per-set math{" "}
                <span className="text-muted-foreground">stops adding up.</span>
              </>
            }
            lead="The friction shows up when you manage several accounts per network, or grow the team."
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
                      Pallyy: {reason.rival}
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
            lead="Let Pallyy publish what's queued, or rebuild the queue in Zilfu in minutes."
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
            Leaving Pallyy, <span className="text-muted-foreground">answered.</span>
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
