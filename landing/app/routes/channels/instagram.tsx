import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  BellRing,
  CalendarDays,
  ChartNoAxesColumn,
  Bookmark,
  Check,
  Clock,
  Code,
  Eye,
  Layers,
  MessageCircle,
  Link as LinkIcon,
  Play,
  Plus,
  Share2,
  UserRound,
} from "lucide-react";
import { FaInstagram } from "react-icons/fa6";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Instagram Scheduler: Schedule Reels, Carousels and Photos | Zilfu";

const description =
  "Plan a week of Instagram Reels, carousels and photos in one sitting. Zilfu posts them on time, adds your first comment and shows you what's working.";

const url = `${siteOrigin}/channels/instagram`;

const image = openGraphImage("/channels/instagram");

const faq = [
  {
    question: "Do I need an Instagram Business or Creator account?",
    answer:
      "Yes, Instagram only allows scheduling for Business and Creator accounts. Switching is free and takes a minute in the Instagram app. You don't need a Facebook Page.",
  },
  {
    question: "Can Zilfu publish Reels and carousels automatically?",
    answer:
      "Yes. Reels, carousels of up to 10 photos or videos, and single photos all publish on their own at the time you pick. No reminders, no finishing the post on your phone.",
  },
  {
    question: "Is it safe to schedule Instagram posts with Zilfu?",
    answer:
      "Yes. You connect through Instagram's official login, so Zilfu never sees your password, and you can remove access from your Instagram settings at any time.",
  },
  {
    question: "How many Instagram accounts can I connect?",
    answer:
      "Pro includes 10 social accounts, Business 100 and Scale 300, across every workspace you own. Give each brand or client its own workspace and switch in one click.",
  },
  {
    question: "Does Zilfu include Instagram analytics?",
    answer:
      "Yes. Reach, saves, shares and follower growth for every post, refreshed every four hours.",
  },
  {
    question: "Can I change a post after scheduling it?",
    answer:
      "Yes. Edit the caption, swap the media, move the time or cancel it, right up until it posts.",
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
          { "@type": "ListItem", position: 2, name: "Instagram", item: url },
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

function PostTile({
  tone,
  kind,
  reach,
  saves,
  when,
  status,
}: {
  tone: string;
  kind?: "reel" | "carousel";
  reach?: string;
  saves?: string;
  when?: string;
  status?: "Scheduled" | "In review";
}) {
  return (
    <div className="relative aspect-4/5 overflow-hidden rounded-xl">
      <Tile tone={tone} className="size-full rounded-none" />
      {kind === "reel" && (
        <Play className="absolute top-3 right-3 size-3.5 fill-white text-white" />
      )}
      {kind === "carousel" && <Layers className="absolute top-3 right-3 size-3.5 text-white" />}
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
      {reach && (
        <div className="absolute inset-x-0 bottom-0 flex gap-3 bg-linear-to-t from-black/60 to-transparent px-3 pt-8 pb-2.5 text-xs text-white">
          <span className="flex items-center gap-1">
            <Eye className="size-3.5" />
            {reach}
          </span>
          <span className="flex items-center gap-1">
            <Bookmark className="size-3.5" />
            {saves}
          </span>
        </div>
      )}
    </div>
  );
}

function StatCard({ label, value, change }: { label: string; value: string; change: string }) {
  return (
    <div className="flex aspect-4/5 flex-col rounded-xl border bg-muted/20 p-4">
      <p className="text-xs text-muted-foreground">{label}</p>
      <p className="mt-2 text-2xl font-medium tabular-nums">{value}</p>
      <span className="mt-1.5 w-fit">
        <Badge>{change}</Badge>
      </span>
      <Bars className="mt-auto h-1/3" />
    </div>
  );
}

function AppPreview() {
  return (
    <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3" aria-hidden>
      <div className="max-h-[28rem] overflow-hidden rounded-2xl border bg-background mask-b-from-60% p-4 text-left sm:max-h-[34rem] sm:p-5">
        <div className="flex items-center gap-3">
          <span className="grid size-9 place-items-center rounded-full bg-linear-to-br from-[#f58529] via-[#dd2a7b] to-[#8134af] p-0.5">
            <span className="grid size-full place-items-center rounded-full bg-background text-xs font-medium">
              L
            </span>
          </span>
          <div>
            <p className="text-sm font-medium">lumenstudio</p>
            <p className="text-xs text-muted-foreground">Business account</p>
          </div>
          <span className="ml-auto rounded-lg border px-2.5 py-1 text-xs text-muted-foreground">
            Last 7 days
          </span>
        </div>
        <div className="mt-5 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
          <div className="col-span-2 flex flex-col rounded-xl border bg-muted/20 p-4 sm:p-5">
            <div className="flex items-baseline gap-2">
              <p className="text-xs text-muted-foreground">Reach</p>
              <Badge>+18%</Badge>
            </div>
            <p className="mt-2 text-3xl font-medium tabular-nums">12.4k</p>
            <Bars className="mt-6 min-h-24 flex-1" />
          </div>
          <PostTile tone={tiles[0]} kind="reel" reach="4.1k" saves="212" />
          <PostTile tone={tiles[1]} kind="carousel" when="Fri 9:00" status="Scheduled" />
          <PostTile tone={tiles[3]} reach="2.7k" saves="96" />
          <StatCard label="Saves" value="486" change="+9%" />
          <PostTile tone={tiles[2]} kind="reel" when="Sat 11:30" status="In review" />
          <StatCard label="New followers" value="212" change="+12%" />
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

function PlanVisual() {
  const hand = [
    { photo: tiles[0], slot: "Mon 9:00", turn: "-rotate-12 translate-y-4" },
    { photo: tiles[1], slot: "Wed 12:30", turn: "-rotate-4" },
    { photo: tiles[3], slot: "Fri 18:00", turn: "rotate-4" },
    { photo: tiles[5], slot: "Sun 10:00", turn: "rotate-12 translate-y-4" },
  ];

  return (
    <div className="flex -space-x-6">
      {hand.map((card) => {
        return (
          <div key={card.slot} className={cn("relative w-24 sm:w-28", card.turn)}>
            <Tile
              tone={card.photo}
              className="aspect-4/5 w-full rounded-xl border-2 border-background shadow-xl shadow-black/40"
            />
            <span className="absolute -bottom-3 left-1/2 -translate-x-1/2 rounded-full border bg-background px-2 py-0.5 text-[11px] font-medium whitespace-nowrap tabular-nums">
              {card.slot}
            </span>
          </div>
        );
      })}
    </div>
  );
}

function GrowVisual() {
  return (
    <div className="relative">
      <Tile
        tone={tiles[0]}
        className="aspect-4/5 w-32 rounded-xl shadow-xl shadow-black/40 sm:w-36"
      />
      <span className={cn(chip, "absolute top-4 -left-20 flex items-center gap-1.5")}>
        <Eye className="size-3.5 text-muted-foreground" />
        4.1k reach
      </span>
      <span className={cn(chip, "absolute top-1/2 -right-24 flex items-center gap-1.5")}>
        <Bookmark className="size-3.5 text-muted-foreground" />
        212 saves
        <span className="text-primary">+18%</span>
      </span>
      <span className={cn(chip, "absolute bottom-5 -left-16 flex items-center gap-1.5")}>
        <Share2 className="size-3.5 text-muted-foreground" />
        38 shares
      </span>
    </div>
  );
}

function CaptionVisual() {
  return (
    <div className="w-64 overflow-hidden rounded-xl border bg-background shadow-xl shadow-black/40">
      <Tile tone={tiles[4]} className="aspect-[5/2] w-full rounded-none" />
      <div className="space-y-2.5 p-3.5 text-[13px] leading-5">
        <p>
          <span className="font-medium">lumenstudio</span>{" "}
          <span className="text-muted-foreground">New glazes drop Friday at 6pm.</span>
        </p>
        <p className="border-t pt-2.5">
          <span className="font-medium">lumenstudio</span>{" "}
          <span className="text-primary">#ceramics #handmade #pottery</span>
        </p>
      </div>
    </div>
  );
}

const trail = [
  { mark: "Y", who: "You", what: "sent it for review", tone: "bg-muted text-foreground" },
  { mark: "check", who: "Maya", what: "approved it", tone: "bg-emerald-500 text-white" },
  {
    mark: "clock",
    who: "Scheduled",
    what: "for Fri 9:00",
    tone: "bg-primary text-primary-foreground",
  },
];

function ApproveVisual() {
  return (
    <div className="flex items-center gap-4">
      <Tile
        tone={tiles[1]}
        className="aspect-4/5 w-24 -rotate-3 rounded-xl border-2 border-background shadow-xl shadow-black/40 sm:w-28"
      />
      <ol className="relative w-52 space-y-4 rounded-xl border bg-background p-4 shadow-xl shadow-black/40">
        <span className="absolute top-7 bottom-7 left-[1.85rem] w-px bg-border" />
        {trail.map((step) => {
          return (
            <li key={step.who} className="relative flex items-center gap-3 text-xs">
              <span
                className={cn(
                  "grid size-6 shrink-0 place-items-center rounded-full text-[11px] font-semibold",
                  step.tone,
                )}
              >
                {step.mark === "check" ? (
                  <Check className="size-3.5" />
                ) : step.mark === "clock" ? (
                  <Clock className="size-3.5" />
                ) : (
                  step.mark
                )}
              </span>
              <span>
                <span className="font-medium">{step.who}</span>{" "}
                <span className="text-muted-foreground">{step.what}</span>
              </span>
            </li>
          );
        })}
      </ol>
    </div>
  );
}

const showcase = [
  {
    title: "Plan a week in one sitting",
    body: "Reels, carousels and photos laid out across the week, each posting at its own time.",
    visual: <PlanVisual />,
  },
  {
    title: "See what grows the account",
    body: "Reach, saves, shares and follower growth for every post, so you know what to make more of.",
    visual: <GrowVisual />,
  },
  {
    title: "Keep captions clean",
    body: "Hashtags go in a first comment that posts with it. The caption reads well and the tags still work.",
    visual: <CaptionVisual />,
  },
  {
    title: "Get a yes before it posts",
    body: "Send posts to a client or teammate. Nothing goes live until someone approves it.",
    visual: <ApproveVisual />,
  },
];

const details = [
  {
    icon: UserRound,
    title: "Business and Creator profiles",
    body: "Connect with Instagram login in a couple of clicks. No Facebook Page needed.",
  },
  {
    icon: Clock,
    title: "Posting slots",
    body: "Set your usual times once and new posts fill the next free one.",
  },
  {
    icon: Share2,
    title: "Post everywhere at once",
    body: "Send the same post to TikTok, Facebook, LinkedIn, Threads, Pinterest and X.",
  },
  {
    icon: BellRing,
    title: "Failure alerts",
    body: "If a post can't go out, you get an email instead of a gap in your feed.",
  },
  {
    icon: LinkIcon,
    title: "Link in bio",
    body: "A simple page for your bio link, so followers can find your products and offers.",
    to: "/features/link-in-bio",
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
            <FaInstagram className="size-4" aria-hidden />
            Instagram scheduler
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Schedule Instagram posts, Reels and carousels
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Plan your week in one sitting and let Zilfu post it for you, on time, with your first
            comment and the numbers to show what's working.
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
            <FaInstagram className="size-8 text-foreground" aria-hidden />
            <h2 className="mt-6 max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Posting is the <span className="text-muted-foreground">easy part.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Doing it well, every single day, is where the hours go.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            Posting well on Instagram is more than one caption: Reels, carousels, hashtags, timing,
            sign-off and knowing what landed.{" "}
            <span className="text-foreground">Zilfu keeps it together.</span> Plan on one{" "}
            <FeatureLink href="/features/scheduling" icon={CalendarDays}>
              schedule
            </FeatureLink>
            , tuck hashtags into a{" "}
            <FeatureLink href="/features/first-comment" icon={MessageCircle}>
              first comment
            </FeatureLink>
            , get{" "}
            <FeatureLink href="/features/approvals" icon={Check}>
              approvals
            </FeatureLink>{" "}
            from clients, and track growth with{" "}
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
