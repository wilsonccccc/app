import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  AtSign,
  BarChart3,
  BellRing,
  Bookmark,
  CalendarDays,
  ChartNoAxesColumn,
  Check,
  Clock,
  Code,
  Eye,
  Images,
  Plus,
  Repeat2,
  Share2,
} from "lucide-react";
import { FaXTwitter } from "react-icons/fa6";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "X Scheduler: Schedule Posts, Images and Video on X | Zilfu";

const description =
  "Plan a week of X posts in one sitting. Zilfu publishes them on time with your images and video, counts characters the way X does, and shows how each post did.";

const url = `${siteOrigin}/channels/x`;

const image = openGraphImage("/channels/x");

const faq = [
  {
    question: "Do I need X Premium?",
    answer:
      "No. Zilfu publishes standard posts of up to 280 characters, on any X account, Premium or not.",
  },
  {
    question: "What kinds of X posts can I schedule?",
    answer:
      "Text posts, posts with images, and posts with a video. Each one publishes on its own at the time you pick.",
  },
  {
    question: "How are characters counted?",
    answer:
      "The way X counts them. Emoji count as two characters, so the counter in Zilfu matches what X will accept and nothing gets refused at posting time.",
  },
  {
    question: "How many X accounts can I connect?",
    answer:
      "Pro includes 10 social accounts, Business 100 and Scale 300, across every workspace you own. Give each brand or client its own workspace and switch in one click.",
  },
  {
    question: "Does Zilfu include X analytics?",
    answer:
      "Yes. Impressions, likes, replies, reposts, quotes and bookmarks for every post, plus follower growth, refreshed every four hours.",
  },
  {
    question: "Is it safe to connect X?",
    answer:
      "Yes. You connect through X's official login, so Zilfu never sees your password, and you can remove access from your X settings at any time.",
  },
  {
    question: "Can I change a post after scheduling it?",
    answer:
      "Yes. Edit the text, swap the media, move the time or cancel it, right up until it posts.",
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
          { "@type": "ListItem", position: 2, name: "X", item: url },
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
  "1676125105332-608345abe20e",
  "1764072396689-953cc059db86",
  "1764507768733-667e135d8cb9",
  "1610206349499-c932c3b3aacb",
  "1771523351104-03d9c2cc347c",
  "1721328004336-c19ee38adcd1",
];

function Tile({ tone, className }: { tone: string; className?: string }) {
  return (
    <img
      src={`https://images.unsplash.com/photo-${tone}?w=480&q=70&auto=format&fit=crop`}
      alt=""
      loading="lazy"
      className={cn("block rounded-md bg-muted object-cover", className)}
    />
  );
}

function Badge({ children, muted = false }: { children: React.ReactNode; muted?: boolean }) {
  return (
    <span
      className={cn(
        "rounded-full px-2 py-0.5 text-[11px] font-medium",
        muted ? "bg-muted text-muted-foreground" : "bg-primary/15 text-primary",
      )}
    >
      {children}
    </span>
  );
}

function Avatar({ className }: { className?: string }) {
  return (
    <span
      className={cn(
        "grid size-7 shrink-0 place-items-center rounded-full bg-foreground text-[11px] font-semibold text-background",
        className,
      )}
    >
      L
    </span>
  );
}

function Handle({ when }: { when?: string }) {
  return (
    <p className="flex min-w-0 items-center gap-1 text-xs">
      <span className="truncate font-medium">Lumen Studio</span>
      <span className="truncate text-muted-foreground">@lumenstudio</span>
      {when && <span className="shrink-0 text-muted-foreground">· {when}</span>}
    </p>
  );
}

function PhotoPost({
  tone,
  views,
  reposts,
  when,
  status,
}: {
  tone: string;
  views?: string;
  reposts?: string;
  when?: string;
  status?: "Scheduled" | "In review";
}) {
  return (
    <div className="relative aspect-4/5 overflow-hidden rounded-xl">
      <Tile tone={tone} className="size-full rounded-none" />
      {when && (
        <span className="absolute top-3 left-3 flex items-center gap-1.5 rounded-full bg-black/50 px-2 py-0.5 text-[11px] text-white backdrop-blur">
          <span
            className={cn(
              "size-1.5 rounded-full",
              status === "In review" ? "bg-amber-400" : "bg-primary",
            )}
          />
          {when}
        </span>
      )}
      {views && (
        <div className="absolute inset-x-0 bottom-0 flex gap-3 bg-linear-to-t from-black/60 to-transparent px-3 pt-8 pb-2.5 text-xs text-white">
          <span className="flex items-center gap-1">
            <BarChart3 className="size-3.5" />
            {views}
          </span>
          <span className="flex items-center gap-1">
            <Repeat2 className="size-3.5" />
            {reposts}
          </span>
        </div>
      )}
    </div>
  );
}

function StatCard({
  label,
  value,
  change,
  children,
}: {
  label: string;
  value: string;
  change: string;
  children: React.ReactNode;
}) {
  return (
    <div className="flex aspect-4/5 flex-col rounded-xl border bg-muted/20 p-4">
      <p className="text-xs text-muted-foreground">{label}</p>
      <p className="mt-2 text-2xl font-medium tabular-nums">{value}</p>
      <span className="mt-1.5 w-fit">
        <Badge>{change}</Badge>
      </span>
      <div className="mt-auto">{children}</div>
    </div>
  );
}

function AppPreview() {
  return (
    <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3" aria-hidden>
      <div className="max-h-[28rem] overflow-hidden rounded-2xl border bg-background mask-b-from-60% p-4 text-left sm:max-h-[34rem] sm:p-5">
        <div className="flex items-center gap-3">
          <Avatar className="size-9 text-xs" />
          <div>
            <p className="text-sm font-medium">Lumen Studio</p>
            <p className="text-xs text-muted-foreground">@lumenstudio</p>
          </div>
          <span className="ml-auto rounded-lg border px-2.5 py-1 text-xs text-muted-foreground">
            Last 7 days
          </span>
        </div>
        <div className="mt-5 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
          <div className="col-span-2 flex flex-col rounded-xl border bg-muted/20 p-4 sm:p-5">
            <div className="flex items-baseline gap-2">
              <p className="text-xs text-muted-foreground">Impressions</p>
              <Badge>+23%</Badge>
            </div>
            <p className="mt-2 text-3xl font-medium tabular-nums">48.3k</p>
            <Bars className="mt-6 min-h-24 flex-1" />
          </div>
          <PhotoPost tone={tiles[4]} views="12.8k" reposts="61" />
          <PhotoPost tone={tiles[5]} when="Fri 18:00" status="Scheduled" />
          <PhotoPost tone={tiles[1]} views="9.4k" reposts="37" />
          <StatCard label="Bookmarks" value="286" change="+33%">
            <span className="grid size-8 place-items-center rounded-full bg-primary/15 text-primary">
              <Bookmark className="size-4 fill-current" />
            </span>
          </StatCard>
          <PhotoPost tone={tiles[2]} when="Sat 10:00" status="In review" />
          <StatCard label="New followers" value="131" change="+7%">
            <p className="text-xs text-muted-foreground">
              <span className="font-medium text-foreground tabular-nums">4,072</span> followers
            </p>
          </StatCard>
        </div>
      </div>
    </div>
  );
}

const bars = [35, 50, 42, 60, 48, 92, 70];

function Bars({ className }: { className?: string }) {
  return (
    <div className={cn("flex items-end gap-1.5", className)}>
      {bars.map((height, index) => {
        return (
          <span
            key={index}
            className={cn("flex-1 rounded-sm", index === 5 ? "bg-primary" : "bg-muted")}
            style={{ height: `${height}%` }}
          />
        );
      })}
    </div>
  );
}

const chip =
  "rounded-full border bg-background/90 px-3 py-1.5 text-xs font-medium shadow-lg shadow-black/30 backdrop-blur";

const hand = [
  {
    slot: "Mon 9:00",
    text: "Unpopular opinion: the wonky pieces are the best pieces.",
    turn: "-rotate-8 translate-y-3",
  },
  {
    slot: "Wed 18:00",
    text: "Glaze test results are in. Which one ships?",
    photo: tiles[4],
    turn: "z-10 -translate-y-2",
  },
  {
    slot: "Fri 9:00",
    text: "Studio open day, Saturday from 10.",
    photo: tiles[2],
    turn: "rotate-8 translate-y-3",
  },
];

function PlanVisual() {
  return (
    <div className="flex items-center -space-x-5">
      {hand.map((card) => {
        return (
          <div key={card.slot} className={cn("relative w-36 sm:w-40", card.turn)}>
            <div className="rounded-xl border bg-background p-3 shadow-xl shadow-black/40">
              <div className="flex items-center gap-1.5">
                <Avatar className="size-5 text-[9px]" />
                <span className="truncate text-[11px] font-medium">@lumenstudio</span>
              </div>
              <p className="mt-1.5 text-[11px] leading-4 text-muted-foreground">{card.text}</p>
              {card.photo && (
                <Tile tone={card.photo} className="mt-2.5 aspect-video w-full rounded-lg" />
              )}
            </div>
            <span className="absolute -bottom-3 left-1/2 -translate-x-1/2 rounded-full border bg-background px-2 py-0.5 text-[11px] font-medium whitespace-nowrap tabular-nums">
              {card.slot}
            </span>
          </div>
        );
      })}
    </div>
  );
}

function Emoji({ children }: { children: string }) {
  return <span className="rounded bg-primary/20 px-0.5">{children}</span>;
}

function CountVisual() {
  const used = 67;

  const limit = 280;

  const circumference = 2 * Math.PI * 9;

  return (
    <div className="relative">
      <div className="w-60 rounded-xl border bg-background p-3.5 shadow-xl shadow-black/40">
        <div className="flex gap-2.5">
          <Avatar />
          <p className="text-xs leading-5 text-muted-foreground">
            New glazes drop Friday at 6pm <Emoji>🏺</Emoji> Twelve pieces, all made by hand{" "}
            <Emoji>✨</Emoji>
          </p>
        </div>
        <div className="mt-3 flex items-center justify-end gap-2">
          <span className="text-xs font-medium tabular-nums">
            {used}
            <span className="text-muted-foreground"> / {limit}</span>
          </span>
          <svg viewBox="0 0 24 24" className="size-5 -rotate-90">
            <circle cx="12" cy="12" r="9" fill="none" className="stroke-muted" strokeWidth="3" />
            <circle
              cx="12"
              cy="12"
              r="9"
              fill="none"
              className="stroke-primary"
              strokeWidth="3"
              strokeLinecap="round"
              strokeDasharray={circumference}
              strokeDashoffset={circumference * (1 - used / limit)}
            />
          </svg>
        </div>
      </div>
      <span className={cn(chip, "absolute -top-8 -right-10 flex rotate-3 items-center gap-1.5")}>
        Emoji count as <span className="text-primary">2</span>
      </span>
      <span className={cn(chip, "absolute -bottom-8 -left-12 flex -rotate-3 items-center gap-1.5")}>
        <Check className="size-3.5 text-primary" />
        Same count as X
      </span>
    </div>
  );
}

function MediaVisual() {
  return (
    <div className="w-64 rounded-xl border bg-background p-3 shadow-xl shadow-black/40">
      <Handle />
      <p className="mt-1 text-xs leading-5 text-muted-foreground">Four glazes, one shelf.</p>
      <div className="mt-2.5 grid aspect-video grid-cols-2 grid-rows-2 gap-0.5 overflow-hidden rounded-xl">
        {[tiles[4], tiles[5], tiles[1], tiles[0]].map((tone) => {
          return <Tile key={tone} tone={tone} className="size-full rounded-none" />;
        })}
      </div>
    </div>
  );
}

function MeasureVisual() {
  return (
    <div className="relative">
      <div className="w-40 rounded-xl border bg-background p-3.5 shadow-xl shadow-black/40">
        <div className="flex items-center gap-2">
          <Avatar className="size-6 text-[10px]" />
          <span className="text-xs font-medium">@lumenstudio</span>
        </div>
        <p className="mt-2 text-xs leading-5 text-muted-foreground">
          Nine test pieces, three glazes, one kiln. The winner ships Friday.
        </p>
      </div>
      <span className={cn(chip, "absolute -top-6 -left-20 flex items-center gap-1.5")}>
        <Eye className="size-3.5 text-muted-foreground" />
        12.8k impressions
      </span>
      <span className={cn(chip, "absolute top-1/2 -right-24 flex items-center gap-1.5")}>
        <Repeat2 className="size-3.5 text-muted-foreground" />
        61 reposts
        <span className="text-primary">+23%</span>
      </span>
      <span className={cn(chip, "absolute -bottom-6 -left-14 flex items-center gap-1.5")}>
        <Bookmark className="size-3.5 text-muted-foreground" />
        94 bookmarks
      </span>
    </div>
  );
}

const showcase = [
  {
    title: "Plan the week in one sitting",
    body: "Write a week of posts at once and spread them across the days, each posting at its own time.",
    visual: <PlanVisual />,
  },
  {
    title: "Counted the way X counts",
    body: "The character count matches X's own, emoji included, so a post never gets refused at posting time.",
    visual: <CountVisual />,
  },
  {
    title: "Images and video, natively",
    body: "Attach photos or a video and they upload straight to X, not as a link to somewhere else.",
    visual: <MediaVisual />,
  },
  {
    title: "See what each post did",
    body: "Impressions, likes, replies, reposts, quotes and bookmarks for every post, so you know what to write more of.",
    visual: <MeasureVisual />,
  },
];

const details = [
  {
    icon: AtSign,
    title: "Your X account",
    body: "Connect with X login in a couple of clicks.",
  },
  {
    icon: Clock,
    title: "Posting slots",
    body: "Set your usual times once and new posts fill the next free one.",
  },
  {
    icon: Images,
    title: "Photos and video",
    body: "Post text on its own, or add photos or a video.",
  },
  {
    icon: Share2,
    title: "Post everywhere at once",
    body: "Send the same post to Instagram, TikTok, Facebook, LinkedIn, Threads and Pinterest.",
  },
  {
    icon: BellRing,
    title: "Failure alerts",
    body: "If a post can't go out, you get an email instead of a gap in your feed.",
  },
  {
    icon: Code,
    title: "API, CLI and MCP",
    body: "Schedule from your own tools or an AI assistant like Claude.",
    to: "/docs/mcp-overview",
  },
];

function Ctas() {
  return (
    <div className="flex flex-wrap items-center justify-center gap-3">
      <Button asChild size="lg" className="px-4">
        <a href={appUrl("/signup")}>Get started</a>
      </Button>
      <Button asChild size="lg" variant="outline" className="px-4">
        <a href="/pricing">See pricing</a>
      </Button>
    </div>
  );
}

function SectionHeading({ title, lead }: { title: React.ReactNode; lead?: string }) {
  return (
    <div className="mx-auto max-w-2xl text-center">
      <h2 className="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">{title}</h2>
      {lead && <p className="mt-4 text-lg text-pretty text-muted-foreground">{lead}</p>}
    </div>
  );
}

function FeatureLink({
  href,
  icon: Icon,
  children,
}: {
  href: string;
  icon: React.ComponentType<{ className?: string }>;
  children: React.ReactNode;
}) {
  return (
    <Link
      to={href}
      className="whitespace-nowrap text-foreground decoration-muted-foreground/40 underline-offset-[6px] hover:underline"
    >
      <span className="mr-2 inline-grid size-[1.15em] translate-y-[-0.08em] place-items-center rounded-md border bg-muted align-middle text-muted-foreground">
        <Icon className="size-[0.6em]" aria-hidden />
      </span>
      {children}
    </Link>
  );
}

export default function Page() {
  return (
    <>
      <main id="main-content" className="mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
        <section className="pt-16 text-center sm:pt-24">
          <p className="inline-flex items-center gap-2 text-sm text-muted-foreground">
            <FaXTwitter className="size-4" aria-hidden />X scheduler
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Schedule X posts, images and video
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Write the week in one sitting and let Zilfu post it for you, on time, with your media
            and the numbers to show what's working.
          </p>
          <div className="mt-10">
            <Ctas />
          </div>
          <div className="mt-16 sm:mt-20">
            <AppPreview />
          </div>
        </section>

        <section className="mx-auto grid max-w-5xl gap-8 py-24 sm:py-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <FaXTwitter className="size-8 text-foreground" aria-hidden />
            <h2 className="mt-6 max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Having a take is the <span className="text-muted-foreground">easy part.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Posting it every day, while it still matters, is where the hours go.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            Posting well on X is more than 280 characters: timing, media, sign-off and knowing what
            landed. <span className="text-foreground">Zilfu keeps it together.</span> Plan on one{" "}
            <FeatureLink href="/features/scheduling" icon={CalendarDays}>
              schedule
            </FeatureLink>
            , get{" "}
            <FeatureLink href="/features/approvals" icon={Check}>
              approvals
            </FeatureLink>{" "}
            from clients, and track every post with{" "}
            <FeatureLink href="/features/analytics" icon={ChartNoAxesColumn}>
              analytics
            </FeatureLink>{" "}
            that refresh every few hours.
          </p>
        </section>

        <section className="pb-24 sm:pb-32">
          <SectionHeading
            title={
              <>
                Plan it, post it, <span className="text-muted-foreground">see how it did.</span>
              </>
            }
            lead="Four things that used to take four tabs."
          />
          <div className="mx-auto mt-14 grid max-w-5xl gap-4 md:grid-cols-2">
            {showcase.map((item) => {
              return (
                <div key={item.title} className="rounded-2xl border p-3">
                  <div
                    className="grid h-72 place-items-center overflow-hidden rounded-xl border bg-muted/15 bg-[radial-gradient(var(--color-border)_1px,transparent_1px)] bg-size-[18px_18px]"
                    aria-hidden
                  >
                    {item.visual}
                  </div>
                  <div className="p-3 pt-5">
                    <h3 className="font-medium">{item.title}</h3>
                    <p className="mt-1.5 text-[15px] leading-6 text-pretty text-muted-foreground">
                      {item.body}
                    </p>
                  </div>
                </div>
              );
            })}
          </div>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 pb-24 sm:pb-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              The small stuff, <span className="text-muted-foreground">sorted.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              The small things that make posting every day easier.
            </p>
          </div>
          <ul className="border-t">
            {details.map((detail) => {
              const Icon = detail.icon;

              const title = detail.to ? (
                <Link to={detail.to} className="underline-offset-[6px] hover:underline">
                  {detail.title}
                </Link>
              ) : (
                detail.title
              );

              return (
                <li key={detail.title} className="flex gap-5 border-b py-6 sm:gap-6 sm:py-7">
                  <Icon className="mt-1.5 size-5 shrink-0 text-muted-foreground" aria-hidden />
                  <p className="text-xl leading-snug font-medium tracking-tight text-pretty text-muted-foreground sm:text-2xl">
                    <span className="text-foreground">{title}.</span> {detail.body}
                  </p>
                </li>
              );
            })}
          </ul>
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Before you <span className="text-muted-foreground">connect.</span>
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
