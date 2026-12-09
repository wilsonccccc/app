import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowRight,
  Bookmark,
  ChartNoAxesColumn,
  Eye,
  Info,
  MousePointer2,
  Plus,
} from "lucide-react";
import {
  FaFacebookF,
  FaInstagram,
  FaLinkedinIn,
  FaPinterestP,
  FaThreads,
  FaTiktok,
} from "react-icons/fa6";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Social Media Analytics for Every Network, Explained | Zilfu";

const description =
  "Each account in its own network's metrics, every number defined in plain English, plus shareable reports and CSV export. Included on every plan from $19/month.";

const url = `${siteOrigin}/features/analytics`;

const image = openGraphImage("/features/analytics");

const faq = [
  {
    question: "Is analytics included in every plan?",
    answer: "Yes. The full analytics dashboard is on every plan, starting at $19/month. No add-on.",
  },
  {
    question: "What metrics does Zilfu show?",
    answer:
      "Whatever the network reports for that account. Threads gives views, likes, replies, reposts and quotes; Instagram views, reach, likes, comments, saves and shares; Facebook Pages reach, Like and Love reactions, comments, shares and clicks; TikTok views, likes, comments and shares; Pinterest impressions, saves, pin clicks and outbound clicks; LinkedIn impressions plus the people-counting version of them, reactions, comments and reposts. Each comes with a plain-English definition of what it counts.",
  },
  {
    question: "Does Zilfu average metrics across platforms?",
    answer:
      "No, on purpose. An Instagram view and a Facebook reach are different things, and adding them produces a number that means nothing. You read one account at a time in its own units, and switching accounts is one click.",
  },
  {
    question: "What happens when a metric can't be collected?",
    answer:
      "It says so instead of reading zero. A metric the network never reports is simply absent; one blocked by a missing permission, retired by the platform or not yet synced shows the reason and, where a reconnect would fix it, that next step.",
  },
  {
    question: "How is engagement rate calculated?",
    answer:
      "Interactions divided by that network's own audience metric, with both parts named on the page. Where the platform publishes its own interaction total, as Instagram does, Zilfu uses it. The definition also says whether the denominator counts people or deliveries. Pinterest gets a save rate and an outbound click rate instead.",
  },
  {
    question: "Can I track follower growth?",
    answer:
      "Yes. Daily snapshots plot the follower count from the moment analytics start collecting, on Instagram, Threads, Facebook, Pinterest and LinkedIn company pages. Pinterest adds monthly views, boards and pins; Facebook adds Page likes.",
  },
  {
    question: "Can I share reports with clients?",
    answer:
      "Yes. Publish a read-only link to an account's report that needs no login and can be revoked any time, or export every post's metrics for the range as a CSV.",
  },
  {
    question: "How often does the data update?",
    answer:
      "Automatically every four hours, and the dashboard shows when the account was last collected.",
  },
  {
    question: "Does Zilfu tell me the best time to post?",
    answer:
      "No. A recommended slot built on a handful of your own posts is too thin to schedule against. You get every post's publish time and metrics, on the page and in the CSV, so you can read your own pattern.",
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
        "@type": "BreadcrumbList",
        itemListElement: [
          { "@type": "ListItem", position: 1, name: "Zilfu", item: `${siteOrigin}/` },
          { "@type": "ListItem", position: 2, name: "Analytics", item: url },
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

// Photos are hotlinked from Unsplash, as its guidelines ask.
const tiles = [
  "1764072396689-953cc059db86",
  "1771523351104-03d9c2cc347c",
  "1721328004336-c19ee38adcd1",
  "1764507768733-667e135d8cb9",
];

function Tile({ tone, className }: { tone: string; className?: string }) {
  return (
    <img
      src={`https://images.unsplash.com/photo-${tone}?w=320&q=70&auto=format&fit=crop`}
      alt=""
      loading="lazy"
      className={cn("block shrink-0 rounded-lg bg-muted object-cover", className)}
    />
  );
}

const networks = [
  { name: "Instagram", icon: FaInstagram, active: true },
  { name: "Threads", icon: FaThreads },
  { name: "TikTok", icon: FaTiktok },
  { name: "LinkedIn", icon: FaLinkedinIn },
  { name: "Facebook", icon: FaFacebookF },
  { name: "Pinterest", icon: FaPinterestP },
];

// Daily views over the range and the 30 days before it, as a 0-100 share of
// the chart height.
const views = [
  22, 26, 24, 31, 28, 35, 33, 30, 38, 36, 42, 40, 47, 44, 39, 46, 52, 49, 58, 55, 61, 57, 66, 72,
  64, 70, 78, 74, 86, 82,
];

const previous = [
  18, 20, 23, 21, 25, 24, 28, 26, 25, 29, 31, 28, 33, 30, 34, 36, 33, 38, 35, 39, 41, 38, 43, 40,
  45, 47, 44, 49, 46, 50,
];

// A Catmull-Rom curve through the points, written as cubic Beziers.
function smoothPath(values: number[], width: number, height: number) {
  const step = width / (values.length - 1);

  const points = values.map((value, index) => {
    return [index * step, height - value] as const;
  });

  return points.reduce((path, point, index) => {
    if (index === 0) {
      return `M${point[0]},${point[1]}`;
    }

    const before = points[index - 2] ?? points[index - 1];
    const start = points[index - 1];
    const after = points[index + 1] ?? point;

    const c1 = [start[0] + (point[0] - before[0]) / 6, start[1] + (point[1] - before[1]) / 6];
    const c2 = [point[0] - (after[0] - start[0]) / 6, point[1] - (after[1] - start[1]) / 6];

    return `${path} C${c1[0].toFixed(1)},${c1[1].toFixed(1)} ${c2[0].toFixed(1)},${c2[1].toFixed(1)} ${point[0].toFixed(1)},${point[1].toFixed(1)}`;
  }, "");
}

function ViewsChart() {
  const width = 300;
  const height = 100;
  const line = smoothPath(views, width, height);
  const last = views[views.length - 1];

  return (
    <div className="relative mt-4">
      <svg
        viewBox={`0 0 ${width} ${height}`}
        preserveAspectRatio="none"
        className="h-36 w-full overflow-visible text-primary sm:h-44"
      >
        <defs>
          <linearGradient id="views-fill" x1="0" x2="0" y1="0" y2="1">
            <stop offset="0%" stopColor="currentColor" stopOpacity="0.3" />
            <stop offset="100%" stopColor="currentColor" stopOpacity="0" />
          </linearGradient>
        </defs>
        {[25, 50, 75].map((y) => {
          return (
            <line
              key={y}
              x1="0"
              x2={width}
              y1={y}
              y2={y}
              className="stroke-border"
              strokeDasharray="2 3"
              vectorEffect="non-scaling-stroke"
            />
          );
        })}
        <path
          d={smoothPath(previous, width, height)}
          fill="none"
          className="stroke-muted-foreground/40"
          strokeWidth="1.5"
          strokeDasharray="4 4"
          vectorEffect="non-scaling-stroke"
        />
        <path d={`${line} L${width},${height} L0,${height} Z`} fill="url(#views-fill)" />
        <path
          d={line}
          fill="none"
          stroke="currentColor"
          strokeWidth="2"
          vectorEffect="non-scaling-stroke"
        />
      </svg>
      {/* The dot sits outside the stretched SVG so it stays round. */}
      <span
        className="absolute right-0 size-2.5 translate-x-1/2 -translate-y-1/2 rounded-full bg-primary ring-4 ring-primary/25"
        style={{ top: `${100 - last}%` }}
      />
    </div>
  );
}

function Sparkline({ values }: { values: number[] }) {
  return (
    <svg viewBox="0 0 100 30" preserveAspectRatio="none" className="h-7 w-20 text-primary">
      <path
        d={smoothPath(values, 100, 30)}
        fill="none"
        stroke="currentColor"
        strokeWidth="1.5"
        vectorEffect="non-scaling-stroke"
      />
    </svg>
  );
}

function Badge({ children }: { children: React.ReactNode }) {
  return (
    <span className="rounded-full bg-primary/15 px-2 py-0.5 text-[11px] font-medium text-primary">
      {children}
    </span>
  );
}

const metrics = [
  {
    label: "Reach",
    value: "41.2k",
    change: "+12%",
    trend: [6, 9, 8, 12, 11, 15, 14, 19, 22],
    defined: true,
  },
  { label: "Saves", value: "2,318", change: "+31%", trend: [4, 6, 5, 9, 12, 11, 16, 20, 26] },
  { label: "Shares", value: "964", change: "+8%", trend: [10, 12, 9, 13, 12, 14, 13, 16, 17] },
  {
    label: "Engagement rate",
    value: "4.1%",
    change: "+0.6 pts",
    trend: [12, 11, 14, 13, 15, 17, 16, 18, 21],
  },
];

const topPosts = [
  {
    photo: tiles[1],
    caption: "Three glazes, one kiln. Which one ships? Vote below 👇",
    views: "18.4k",
    saves: "612",
  },
  {
    photo: tiles[0],
    caption: "Spring line drops Friday. Here's a first look ✨",
    views: "12.9k",
    saves: "388",
  },
  {
    photo: tiles[3],
    caption: "Open studio Saturday from 10. Come get your hands muddy.",
    views: "9.7k",
    saves: "241",
  },
  {
    photo: tiles[2],
    caption: "POV: opening the kiln after 12 hours 🔥 #pottery",
    views: "8.1k",
    saves: "197",
  },
];

function AppPreview() {
  return (
    <div className="relative" aria-hidden>
      <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3">
        <div className="max-h-[32rem] overflow-hidden rounded-2xl border bg-background mask-b-from-60% p-4 text-left sm:max-h-[38rem] sm:p-5">
          <div className="flex items-center gap-2">
            <div className="flex min-w-0 gap-1.5 overflow-hidden">
              {networks.map((network, index) => {
                const Icon = network.icon;

                return (
                  <span
                    key={network.name}
                    className={cn(
                      "flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs",
                      network.active
                        ? "border-primary/50 bg-primary/10 font-medium text-foreground"
                        : "text-muted-foreground",
                      index > 2 && "hidden sm:flex",
                    )}
                  >
                    <Icon className="size-3" />
                    {network.name}
                  </span>
                );
              })}
            </div>
            <span className="ml-auto shrink-0 rounded-lg border px-2.5 py-1 text-xs text-muted-foreground">
              Last 30 days
            </span>
          </div>

          <div className="mt-4 grid gap-2.5 sm:grid-cols-5 lg:mt-9">
            <div className="rounded-xl border bg-muted/20 p-4 sm:col-span-3 sm:p-5">
              <div className="flex items-center gap-2">
                <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                  <Eye className="size-3.5" />
                  Views
                </p>
                <Badge>+18% vs previous 30 days</Badge>
              </div>
              <div className="mt-2 flex flex-wrap items-baseline gap-x-5 gap-y-2">
                <p className="text-3xl font-medium tabular-nums">128.4k</p>
                <span className="flex items-center gap-3 text-[11px] text-muted-foreground">
                  <span className="flex items-center gap-1.5">
                    <span className="h-0.5 w-3.5 rounded-full bg-primary" />
                    This period
                  </span>
                  <span className="flex items-center gap-1.5">
                    <span className="w-3.5 border-t-[1.5px] border-dashed border-muted-foreground/60" />
                    Previous
                  </span>
                </span>
              </div>
              <ViewsChart />
              <div className="mt-2 flex justify-between text-[10px] text-muted-foreground tabular-nums">
                <span>Sep 20</span>
                <span>Oct 5</span>
                <span>Oct 19</span>
              </div>
            </div>

            <div className="relative grid grid-cols-2 gap-2.5 sm:col-span-2">
              {metrics.map((metric) => {
                return (
                  <div
                    key={metric.label}
                    className={cn(
                      "flex flex-col rounded-xl border bg-muted/20 p-4",
                      metric.defined && "border-primary/50 bg-primary/5",
                    )}
                  >
                    <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                      <span
                        className={cn(
                          metric.defined &&
                            "underline decoration-dotted decoration-muted-foreground/60 underline-offset-4",
                        )}
                      >
                        {metric.label}
                      </span>
                      {metric.defined && <Info className="size-3 text-primary" />}
                    </p>
                    <p className="mt-2 text-2xl font-medium tabular-nums">{metric.value}</p>
                    <div className="mt-auto flex items-end justify-between gap-2 pt-3">
                      <Badge>{metric.change}</Badge>
                      <Sparkline values={metric.trend} />
                    </div>
                  </div>
                );
              })}

              {/* Tooltip hanging off the info icon beside the Reach label. */}
              <div className="absolute bottom-[calc(100%+0.5rem)] left-4 z-10 hidden w-64 rounded-xl border bg-background px-3.5 py-2.5 shadow-2xl shadow-black/60 lg:block">
                <span className="absolute -bottom-[5px] left-10 size-2.5 rotate-45 border-r border-b bg-background" />
                <p className="text-[11px] leading-4 text-muted-foreground">
                  Accounts that saw your posts. Counts people, so it's lower than views.
                </p>
              </div>
              <MousePointer2 className="absolute top-[1.55rem] left-[3.55rem] z-10 hidden size-5 fill-foreground text-background drop-shadow-lg lg:block" />
            </div>
          </div>

          <div className="mt-2.5 rounded-xl border bg-muted/20 p-4 sm:p-5">
            <ul className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
              {topPosts.map((post) => {
                return (
                  <li key={post.caption} className="rounded-xl border bg-background p-2">
                    <Tile tone={post.photo} className="aspect-4/3 w-full" />
                    <p className="mt-2 line-clamp-2 text-[11px] leading-4 text-foreground/85">
                      {post.caption}
                    </p>
                    <p className="mt-2 flex gap-3 text-[11px] text-muted-foreground tabular-nums">
                      <span className="flex items-center gap-1">
                        <Eye className="size-3" />
                        {post.views}
                      </span>
                      <span className="flex items-center gap-1">
                        <Bookmark className="size-3" />
                        {post.saves}
                      </span>
                    </p>
                  </li>
                );
              })}
            </ul>
          </div>
        </div>
      </div>
    </div>
  );
}

const chores: { when: string; now: React.ReactNode; before: string }[] = [
  {
    when: "Monday report",
    before: "Logging into six apps to find last week's numbers.",
    now: "Every account's numbers, one click apart.",
  },
  {
    when: "Definitions",
    before: "Guessing what “reach” means on each network.",
    now: "Every metric says, in plain English, exactly what it counts.",
  },
  {
    when: "Missing data",
    before: "Trusting a 0 that really means “no data”.",
    now: "Missing metrics say why, and how to fix it.",
  },
  {
    when: "Comparisons",
    before: "Adding Instagram views to Facebook reach.",
    now: "Each network in its own units.",
  },
  {
    when: "Client reports",
    before: "Screenshotting dashboards into a slide deck.",
    now: "Send a read-only report link.",
  },
  {
    when: "Spreadsheets",
    before: "Copying numbers into a sheet by hand.",
    now: "Every post's metrics, one CSV.",
  },
  {
    when: "The bill",
    before: "Paying extra for the analytics add-on.",
    now: "Included on every plan, from $19/month.",
  },
];

const shapes = ["sm:col-span-2", "sm:row-span-2", "", "", "", "", "sm:col-span-2"];

const hero = new Set([0, 1, 6]);

function ChoreGrid() {
  return (
    <ul className="grid gap-4 sm:auto-rows-[18rem] sm:grid-cols-2">
      {chores.map((item, index) => {
        return (
          <li
            key={item.when}
            className={cn(
              "flex min-h-64 flex-col rounded-[1.75rem] bg-muted/40 p-7 sm:p-8",
              shapes[index],
            )}
          >
            <p className="text-sm font-semibold text-primary">{item.when}</p>
            <p
              className={cn(
                "mt-3 max-w-md font-semibold tracking-tight text-balance text-muted-foreground/60 line-through decoration-primary/80 decoration-2",
                hero.has(index) ? "text-2xl/[1.2] sm:text-[1.75rem]/[1.15]" : "text-xl/[1.25]",
              )}
            >
              {item.before}
            </p>
            <p
              className={cn(
                "mt-auto max-w-md pt-8 font-semibold tracking-tight text-balance",
                hero.has(index) ? "text-[1.75rem]/[1.15] sm:text-[2rem]/[1.1]" : "text-2xl/[1.2]",
              )}
            >
              {item.now}
            </p>
          </li>
        );
      })}
    </ul>
  );
}

function Ctas() {
  return (
    <div className="flex flex-wrap items-center justify-center gap-3">
      <Button asChild size="lg" className="px-4">
        <a href={appUrl("/signup")}>
          Get started
          <ArrowRight aria-hidden />
        </a>
      </Button>
      <Button asChild size="lg" variant="outline" className="px-4">
        <a href="/pricing">See pricing</a>
      </Button>
    </div>
  );
}

export default function Page() {
  return (
    <>
      <main id="main-content" className="mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
        <section className="pt-16 text-center sm:pt-24">
          <p className="inline-flex items-center gap-2 text-sm text-muted-foreground">
            <ChartNoAxesColumn className="size-4" aria-hidden />
            Analytics
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            See what worked. <span className="text-muted-foreground">Do more of it.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Every account in its own network's numbers, each one explained in plain English, so you
            know which posts earned their place and what to write next.
          </p>
          <div className="mt-10">
            <Ctas />
          </div>
          <div className="mt-16 sm:mt-20">
            <AppPreview />
          </div>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 py-24 sm:py-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Fewer tabs. <span className="text-muted-foreground">Clearer numbers.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Cross out the reporting chores. Keep the answers.
            </p>
          </div>
          <ChoreGrid />
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Before you <span className="text-muted-foreground">dig in.</span>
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
        </section>
      </main>
      <FinalCta />
    </>
  );
}
