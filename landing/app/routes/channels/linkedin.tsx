import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  BellRing,
  Building2,
  CalendarDays,
  ChartNoAxesColumn,
  Check,
  Clock,
  Code,
  Eye,
  Heart,
  Images,
  MessageSquare,
  PartyPopper,
  Plus,
  Repeat2,
  Share2,
  ThumbsUp,
} from "lucide-react";
import { FaLinkedinIn } from "react-icons/fa6";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "LinkedIn Scheduler: Schedule Posts to Profiles and Pages | Zilfu";

const description =
  "Plan a week of LinkedIn posts for your profile and every company page you manage. Zilfu publishes them on time, builds your link previews and shows how each one did.";

const url = `${siteOrigin}/channels/linkedin`;

const image = openGraphImage("/channels/linkedin");

const faq = [
  {
    question: "Can I post to my profile and company pages?",
    answer:
      "Yes, both. When you connect LinkedIn, Zilfu finds your personal profile and every company page you manage in one step. Pick which ones to add, then post to any of them.",
  },
  {
    question: "What kinds of LinkedIn posts can I schedule?",
    answer:
      "Text posts, a single image, several images in one post, and video. Document posts (the PDF carousels) aren't supported yet.",
  },
  {
    question: "Will my links show a preview card?",
    answer:
      "Yes. LinkedIn doesn't build link previews for scheduled posts, so Zilfu does it for you: paste a link and it goes out with the page's title, description and image. If you attach your own media, that's what shows instead.",
  },
  {
    question: "LinkedIn has its own scheduler. Why use Zilfu?",
    answer:
      "If you only post from one profile, LinkedIn's scheduler may be all you need. Zilfu helps when LinkedIn is one of several accounts: one calendar for every network, weekly posting slots, your profile and pages side by side, and approvals before anything goes out.",
  },
  {
    question: "How many LinkedIn accounts can I connect?",
    answer:
      "Pro includes 10 social accounts, Business 100 and Scale 300, across every workspace you own. Your profile and each company page count as one account each.",
  },
  {
    question: "Does Zilfu include LinkedIn analytics?",
    answer:
      "Yes. Impressions, reactions, comments and reposts for every post, refreshed every four hours. Company pages also get follower growth; LinkedIn doesn't share follower counts for personal profiles.",
  },
  {
    question: "Is it safe to connect LinkedIn?",
    answer:
      "Yes. You connect through LinkedIn's official login, so Zilfu never sees your password, and you can remove access from your LinkedIn settings at any time.",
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
          { "@type": "ListItem", position: 2, name: "LinkedIn", item: url },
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

function PublishedPost() {
  return (
    <div className="col-span-2 flex overflow-hidden rounded-xl border bg-muted/20">
      <Tile tone={tiles[4]} className="w-2/5 shrink-0 rounded-none" />
      <div className="flex min-w-0 flex-1 flex-col p-4">
        <div className="flex items-center gap-2">
          <span className="grid size-6 shrink-0 place-items-center rounded bg-[#0a66c2] text-[10px] font-medium text-white">
            L
          </span>
          <p className="truncate text-xs font-medium">Lumen Studio</p>
        </div>
        <p className="mt-3 line-clamp-3 text-xs leading-5 text-muted-foreground">
          We spent a year rebuilding our glaze line. Here's what we learned about scaling a small
          studio without losing the handmade part.
        </p>
        <div className="mt-auto pt-4">
          <p className="flex items-baseline gap-1.5">
            <span className="text-2xl font-medium tabular-nums">6.2k</span>
            <span className="text-xs text-muted-foreground">impressions</span>
          </p>
          <div className="mt-2 flex gap-3.5 text-xs text-muted-foreground">
            <span className="flex items-center gap-1">
              <ThumbsUp className="size-3.5 text-muted-foreground" />
              184
            </span>
            <span className="flex items-center gap-1">
              <MessageSquare className="size-3.5 text-muted-foreground" />
              32
            </span>
            <span className="flex items-center gap-1">
              <Repeat2 className="size-3.5 text-muted-foreground" />
              27
            </span>
          </div>
        </div>
      </div>
    </div>
  );
}

function ScheduledTile({ tone, when }: { tone: string; when: string }) {
  return (
    <div className="relative aspect-4/5 overflow-hidden rounded-xl">
      <Tile tone={tone} className="size-full rounded-none" />
      <span className="absolute top-3 left-3 flex items-center gap-1.5 rounded-full bg-black/50 px-2 py-0.5 text-[11px] text-white backdrop-blur">
        <span className="size-1.5 rounded-full bg-primary" />
        {when}
      </span>
    </div>
  );
}

function DraftCard() {
  return (
    <div className="flex aspect-4/5 flex-col rounded-xl border bg-muted/20 p-4">
      <span className="flex w-fit items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px]">
        <span className="size-1.5 rounded-full bg-amber-400" />
        Thu 8:30
      </span>
      <p className="mt-3 line-clamp-5 text-xs leading-5 text-muted-foreground">
        We're hiring a studio manager. Three things we look for, and one we don't.
      </p>
      <p className="mt-auto text-[11px] text-muted-foreground">Waiting for Maya</p>
    </div>
  );
}

const reactions = [
  { icon: ThumbsUp, tone: "bg-[#378fe9]" },
  { icon: PartyPopper, tone: "bg-[#5f9b41]" },
  { icon: Heart, tone: "bg-[#df704d]" },
];

function ReactionsCard() {
  return (
    <div className="flex aspect-4/5 flex-col rounded-xl border bg-muted/20 p-4">
      <p className="text-xs text-muted-foreground">Reactions</p>
      <p className="mt-2 text-2xl font-medium tabular-nums">612</p>
      <span className="mt-1.5 w-fit">
        <Badge>+14%</Badge>
      </span>
      <div className="mt-auto flex -space-x-1.5">
        {reactions.map((reaction, index) => {
          const Icon = reaction.icon;

          return (
            <span
              key={index}
              className={cn(
                "grid size-7 place-items-center rounded-full ring-2 ring-background",
                reaction.tone,
              )}
            >
              <Icon className="size-3.5 text-white" />
            </span>
          );
        })}
      </div>
    </div>
  );
}

function FollowersCard() {
  return (
    <div className="flex aspect-4/5 flex-col rounded-xl border bg-muted/20 p-4">
      <p className="text-xs text-muted-foreground">New followers</p>
      <p className="mt-2 text-2xl font-medium tabular-nums">96</p>
      <span className="mt-1.5 w-fit">
        <Badge>+8%</Badge>
      </span>
      <p className="mt-auto text-xs text-muted-foreground">
        <span className="font-medium text-foreground tabular-nums">2,418</span> following the page
      </p>
    </div>
  );
}

function AppPreview() {
  return (
    <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3" aria-hidden>
      <div className="max-h-[28rem] overflow-hidden rounded-2xl border bg-background mask-b-from-60% p-4 text-left sm:max-h-[34rem] sm:p-5">
        <div className="flex items-center gap-3">
          <span className="grid size-9 place-items-center rounded-lg bg-[#0a66c2] text-xs font-medium text-white">
            L
          </span>
          <div>
            <p className="text-sm font-medium">Lumen Studio</p>
            <p className="text-xs text-muted-foreground">Company page</p>
          </div>
          <span className="ml-auto rounded-lg border px-2.5 py-1 text-xs text-muted-foreground">
            Last 7 days
          </span>
        </div>
        <div className="mt-5 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
          <div className="col-span-2 flex flex-col rounded-xl border bg-muted/20 p-4 sm:p-5">
            <div className="flex items-baseline gap-2">
              <p className="text-xs text-muted-foreground">Impressions</p>
              <Badge>+21%</Badge>
            </div>
            <p className="mt-2 text-3xl font-medium tabular-nums">18.9k</p>
            <Bars className="mt-5 min-h-20 flex-1" />
          </div>
          <PublishedPost />
          <ScheduledTile tone={tiles[2]} when="Tue 9:00" />
          <ReactionsCard />
          <DraftCard />
          <FollowersCard />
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
  const week = [
    { day: "Tue 9:00", text: "What a year of rebuilding our glaze line taught us." },
    { day: "Wed 12:00", text: "Three tools our studio can't run without." },
    { day: "Thu 8:30", text: "We're hiring a studio manager. Here's the role." },
  ];

  return (
    <ol className="w-64 space-y-2.5">
      {week.map((post, index) => {
        return (
          <li
            key={post.day}
            className={cn(
              "flex items-start gap-3 rounded-xl border bg-background p-3 text-xs shadow-xl shadow-black/40",
              index === 1 && "translate-x-4",
            )}
          >
            <span className="shrink-0 rounded-full border px-2 py-0.5 text-[11px] font-medium tabular-nums">
              {post.day}
            </span>
            <span className="text-muted-foreground">{post.text}</span>
          </li>
        );
      })}
    </ol>
  );
}

const destinations = [
  {
    name: "Maya Chen",
    kind: "Founder, Lumen Studio",
    mark: "M",
    avatar: "rounded-full bg-muted text-foreground",
    turn: "-rotate-6 translate-y-3",
  },
  {
    name: "Lumen Studio",
    kind: "Company page",
    mark: "L",
    avatar: "rounded-md bg-[#0a66c2] text-white",
    turn: "rotate-6 -translate-y-1",
  },
];

function AccountsVisual() {
  return (
    <div className="flex -space-x-8">
      {destinations.map((destination) => {
        return (
          <div key={destination.name} className={cn("relative w-40 sm:w-44", destination.turn)}>
            <div className="rounded-xl border bg-background p-3 shadow-xl shadow-black/40">
              <div className="flex items-center gap-2">
                <span
                  className={cn(
                    "grid size-7 shrink-0 place-items-center text-[11px] font-semibold",
                    destination.avatar,
                  )}
                >
                  {destination.mark}
                </span>
                <div className="min-w-0">
                  <p className="truncate text-[11px] font-medium">{destination.name}</p>
                  <p className="truncate text-[10px] text-muted-foreground">{destination.kind}</p>
                </div>
              </div>
              <p className="mt-2.5 line-clamp-2 text-[11px] leading-4 text-muted-foreground">
                Our spring collection is live. Thank you to everyone who came to the opening.
              </p>
              <Tile tone={tiles[0]} className="mt-2.5 aspect-[1.91/1] w-full" />
            </div>
            <span className="absolute -bottom-3 left-1/2 -translate-x-1/2 rounded-full border bg-background px-2 py-0.5 text-[11px] font-medium whitespace-nowrap tabular-nums">
              Tue 9:00
            </span>
          </div>
        );
      })}
    </div>
  );
}

function PreviewVisual() {
  return (
    <div className="w-64 overflow-hidden rounded-xl border bg-background text-[13px] leading-5 shadow-xl shadow-black/40">
      <p className="p-3.5">
        <span className="font-medium">Lumen Studio</span>{" "}
        <span className="text-muted-foreground">Our guide to caring for handmade ceramics.</span>
      </p>
      <div className="mx-3.5 mb-3.5 overflow-hidden rounded-lg border">
        <Tile tone={tiles[5]} className="aspect-[1.91/1] w-full rounded-none" />
        <div className="space-y-0.5 p-2.5">
          <p className="text-xs font-medium">How to care for handmade ceramics</p>
          <p className="text-[11px] text-muted-foreground">lumenstudio.co</p>
        </div>
      </div>
    </div>
  );
}

function MeasureVisual() {
  return (
    <div className="relative">
      <div className="w-36 rounded-xl border bg-background p-3.5 text-xs leading-5 text-muted-foreground shadow-xl shadow-black/40 sm:w-40">
        What a year of rebuilding our glaze line taught us about scaling a small studio.
      </div>
      <span className={cn(chip, "absolute -top-6 -left-20 flex items-center gap-1.5")}>
        <Eye className="size-3.5 text-muted-foreground" />
        6.2k impressions
      </span>
      <span className={cn(chip, "absolute top-1/2 -right-28 flex items-center gap-1.5")}>
        <ThumbsUp className="size-3.5 text-muted-foreground" />
        184 reactions
        <span className="text-primary">+21%</span>
      </span>
      <span className={cn(chip, "absolute -bottom-6 -left-14 flex items-center gap-1.5")}>
        <Repeat2 className="size-3.5 text-muted-foreground" />
        27 reposts
      </span>
    </div>
  );
}

const showcase = [
  {
    title: "Write Sunday, post all week",
    body: "Draft the week's posts in one sitting and spread them across the days, each posting at its own time.",
    visual: <PlanVisual />,
  },
  {
    title: "Your profile and pages together",
    body: "Post as yourself, as your company page, or both, from the same place.",
    visual: <AccountsVisual />,
  },
  {
    title: "Links that look like links",
    body: "Paste a URL and the post goes out with a proper preview card, title and image included.",
    visual: <PreviewVisual />,
  },
  {
    title: "See what each post did",
    body: "Impressions, reactions, comments and reposts for every post, so you know what to write more of.",
    visual: <MeasureVisual />,
  },
];

const details = [
  {
    icon: Building2,
    title: "Profiles and company pages",
    body: "Connect with LinkedIn login and pick your profile and any page you manage.",
  },
  {
    icon: Clock,
    title: "Posting slots",
    body: "Set your usual times once and new posts fill the next free one.",
  },
  {
    icon: Images,
    title: "Images and video",
    body: "Add one image, several in a single post, or a native video.",
  },
  {
    icon: Share2,
    title: "Post everywhere at once",
    body: "Send the same post to Instagram, TikTok, Facebook, Threads, Pinterest and X.",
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
            <FaLinkedinIn className="size-4" aria-hidden />
            LinkedIn scheduler
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Schedule LinkedIn posts for your profile and pages
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Write the week in one sitting and let Zilfu post it for you, on time, with proper link
            previews and the numbers to show what's working.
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
            <FaLinkedinIn className="size-8 text-foreground" aria-hidden />
            <h2 className="mt-6 max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Writing is the <span className="text-muted-foreground">easy part.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Showing up every week, on every page, is where the hours go.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            Posting well on LinkedIn is more than one update: your profile, the company page,
            timing, sign-off and knowing what landed.{" "}
            <span className="text-foreground">Zilfu keeps it together.</span> Plan on one{" "}
            <FeatureLink href="/features/scheduling" icon={CalendarDays}>
              schedule
            </FeatureLink>
            , get{" "}
            <FeatureLink href="/features/approvals" icon={Check}>
              approvals
            </FeatureLink>{" "}
            from your team, and track every post with{" "}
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
              The small things that make posting every week easier.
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
