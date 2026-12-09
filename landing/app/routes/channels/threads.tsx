import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  AtSign,
  BellRing,
  CalendarDays,
  ChartNoAxesColumn,
  Check,
  Clock,
  Code,
  Eye,
  Hash,
  Heart,
  Images,
  Link as LinkIcon,
  MessageCircle,
  Plus,
  Repeat2,
  Send,
  Share2,
} from "lucide-react";
import { FaThreads } from "react-icons/fa6";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Threads Scheduler: Schedule Threads Posts, Photos and Carousels | Zilfu";

const description =
  "Plan a week of Threads posts in one sitting. Zilfu posts them on time with your topic tag and first reply, and shows the views, likes and reposts each one earned.";

const url = `${siteOrigin}/channels/threads`;

const image = openGraphImage("/channels/threads");

const faq = [
  {
    question: "Do I need a special Threads account?",
    answer:
      "No. Any Threads account works. You connect through Threads' official login, so Zilfu never sees your password, and you can remove access from your Threads settings at any time.",
  },
  {
    question: "What kinds of Threads posts can I schedule?",
    answer:
      "Text posts up to 500 characters, a photo, a video, or a carousel of several photos and videos. Each one publishes on its own at the time you pick.",
  },
  {
    question: "Can I add a topic tag?",
    answer:
      "Yes. Add one topic tag to any post and it goes out with it, so the post shows up for people following that topic.",
  },
  {
    question: "Can I schedule a first reply?",
    answer:
      "Yes. Add a first comment and Zilfu posts it as a reply under your post. It's a good home for a link or the details that don't fit.",
  },
  {
    question: "How many Threads accounts can I connect?",
    answer:
      "Pro includes 10 social accounts, Business 100 and Scale 300, across every workspace you own. Give each brand or client its own workspace and switch in one click.",
  },
  {
    question: "Does Zilfu include Threads analytics?",
    answer:
      "Yes. Views, likes, replies, reposts, quotes and shares for every post, plus follower growth, refreshed every four hours.",
  },
  {
    question: "Can I change a post after scheduling it?",
    answer:
      "Yes. Edit the text, swap the media, change the topic, move the time or cancel it, right up until it posts.",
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
          { "@type": "ListItem", position: 2, name: "Threads", item: url },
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

function FeedPost({
  text,
  topic,
  photos = [],
  stats,
  when,
  status,
}: {
  text: string;
  topic?: string;
  photos?: string[];
  stats?: { likes: string; replies: string; reposts: string; shares: string };
  when: string;
  status?: "Scheduled" | "In review";
}) {
  return (
    <li className="flex gap-3 border-b px-4 py-4 last:border-b-0">
      <Avatar />
      <div className="min-w-0 flex-1">
        <div className="flex items-center gap-1.5 text-xs">
          <span className="font-medium">lumenstudio</span>
          {topic && (
            <>
              <span className="text-muted-foreground">›</span>
              <span className="text-muted-foreground">{topic}</span>
            </>
          )}
          {status ? (
            <span className="ml-auto flex shrink-0 items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px]">
              <span
                className={cn(
                  "size-1.5 rounded-full",
                  status === "In review" ? "bg-amber-400" : "bg-primary",
                )}
              />
              {when}
            </span>
          ) : (
            <span className="ml-auto text-[11px] text-muted-foreground">{when}</span>
          )}
        </div>
        <p className="mt-1.5 text-xs leading-5 text-muted-foreground">{text}</p>
        {photos.length > 0 && (
          <div className="mt-2.5 flex gap-1.5">
            {photos.map((tone) => {
              return <Tile key={tone} tone={tone} className="aspect-4/5 w-1/4 rounded-lg" />;
            })}
          </div>
        )}
        {stats && (
          <div className="mt-3 flex gap-3.5 text-xs text-muted-foreground">
            <span className="flex items-center gap-1">
              <Heart className="size-3.5" />
              {stats.likes}
            </span>
            <span className="flex items-center gap-1">
              <MessageCircle className="size-3.5" />
              {stats.replies}
            </span>
            <span className="flex items-center gap-1">
              <Repeat2 className="size-3.5" />
              {stats.reposts}
            </span>
            <span className="flex items-center gap-1">
              <Send className="size-3.5" />
              {stats.shares}
            </span>
          </div>
        )}
      </div>
    </li>
  );
}

function StatCard({ label, value, change }: { label: string; value: string; change: string }) {
  return (
    <div className="rounded-xl border bg-muted/20 p-4">
      <p className="text-xs text-muted-foreground">{label}</p>
      <p className="mt-2 text-2xl font-medium tabular-nums">{value}</p>
      <span className="mt-1.5 inline-block">
        <Badge>{change}</Badge>
      </span>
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
            <p className="text-sm font-medium">lumenstudio</p>
            <p className="text-xs text-muted-foreground">Threads profile</p>
          </div>
          <span className="ml-auto rounded-lg border px-2.5 py-1 text-xs text-muted-foreground">
            Last 7 days
          </span>
        </div>
        <div className="mt-5 grid gap-2.5 sm:grid-cols-5">
          <ul className="rounded-xl border bg-muted/20 sm:col-span-3">
            <FeedPost
              topic="Ceramics"
              when="2d"
              text="Three glazes, one kiln, nine test pieces. Which one goes into the spring line?"
              photos={[tiles[4], tiles[5], tiles[1]]}
              stats={{ likes: "318", replies: "46", reposts: "22", shares: "9" }}
            />
            <FeedPost
              topic="Small business"
              when="Tue 9:00"
              status="Scheduled"
              text="We almost didn't ship the spring line. Here's the email that changed our minds."
            />
            <FeedPost
              when="Thu 12:00"
              status="In review"
              text="Hot take: the wonky pieces sell first. Every single time."
            />
          </ul>
          <div className="grid content-start gap-2.5 sm:col-span-2">
            <div className="rounded-xl border bg-muted/20 p-4 sm:p-5">
              <div className="flex items-baseline gap-2">
                <p className="text-xs text-muted-foreground">Views</p>
                <Badge>+26%</Badge>
              </div>
              <p className="mt-2 text-3xl font-medium tabular-nums">32.5k</p>
              <Bars className="mt-5 h-24" />
            </div>
            <div className="grid grid-cols-2 gap-2.5">
              <StatCard label="Replies" value="204" change="+19%" />
              <StatCard label="New followers" value="173" change="+9%" />
            </div>
          </div>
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
    text: "Hot take: the wonky pieces sell first. Every single time.",
    turn: "-rotate-8 translate-y-3",
  },
  {
    slot: "Wed 18:00",
    text: "Glaze test results are in. Vote below.",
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
                <span className="truncate text-[11px] font-medium">lumenstudio</span>
              </div>
              <p className="mt-1.5 text-[11px] leading-4 text-muted-foreground">{card.text}</p>
              {card.photo && (
                <Tile tone={card.photo} className="mt-2.5 aspect-[4/3] w-full rounded-lg" />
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

const topicChips = [
  { name: "Ceramics", spot: "-top-5 -right-8 rotate-6", picked: true },
  { name: "Handmade", spot: "-top-10 left-2 -rotate-6" },
  { name: "Small business", spot: "top-1/2 -left-24 -rotate-3" },
  { name: "Design", spot: "-bottom-8 left-6 rotate-3" },
  { name: "Pottery", spot: "-right-16 -bottom-5 -rotate-6" },
];

function TopicVisual() {
  return (
    <div className="relative w-56">
      <div className="rounded-xl border bg-background p-3 shadow-xl shadow-black/40">
        <div className="flex items-center gap-2">
          <Avatar className="size-6 text-[10px]" />
          <p className="flex items-center gap-1 text-[11px]">
            <span className="font-medium">lumenstudio</span>
            <span className="text-muted-foreground">›</span>
            <span className="font-medium text-primary">Ceramics</span>
          </p>
        </div>
        <p className="mt-1.5 pl-8 text-[11px] leading-4 text-muted-foreground">
          New glazes drop Friday. Here's the one we almost didn't ship.
        </p>
        <div className="mt-2.5 pl-8">
          <Tile tone={tiles[4]} className="aspect-[2.2/1] w-full rounded-lg" />
        </div>
      </div>
      {topicChips.map((topic) => {
        return (
          <span
            key={topic.name}
            className={cn(
              chip,
              "absolute flex items-center gap-1 whitespace-nowrap",
              topic.spot,
              topic.picked && "border-primary bg-primary text-primary-foreground",
            )}
          >
            <Hash className={cn("size-3.5", !topic.picked && "text-muted-foreground")} />
            {topic.name}
          </span>
        );
      })}
    </div>
  );
}

function ReplyVisual() {
  return (
    <div className="w-64 rounded-xl border bg-background p-3.5 shadow-xl shadow-black/40">
      <div className="flex gap-2.5">
        <div className="flex flex-col items-center">
          <Avatar />
          <span className="mt-1.5 w-px flex-1 bg-border" />
        </div>
        <div className="min-w-0 pb-4">
          <p className="text-xs font-medium">lumenstudio</p>
          <p className="mt-1 text-xs leading-5 text-muted-foreground">
            The spring collection is live. Twelve pieces, all made by hand.
          </p>
          <Tile tone={tiles[5]} className="mt-2 aspect-[2/1] w-full rounded-lg" />
        </div>
      </div>
      <div className="flex gap-2.5">
        <Avatar />
        <div className="min-w-0">
          <p className="text-xs font-medium">lumenstudio</p>
          <p className="mt-1 flex items-center gap-1 text-xs whitespace-nowrap text-primary">
            <LinkIcon className="size-3 shrink-0" />
            lumenstudio.co/spring
          </p>
        </div>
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
          <span className="text-xs font-medium">lumenstudio</span>
        </div>
        <p className="mt-2 text-xs leading-5 text-muted-foreground">
          Three glazes, one kiln, nine test pieces. Which one goes into the spring line?
        </p>
      </div>
      <span className={cn(chip, "absolute -top-6 -left-20 flex items-center gap-1.5")}>
        <Eye className="size-3.5 text-muted-foreground" />
        8.4k views
      </span>
      <span className={cn(chip, "absolute top-1/2 -right-24 flex items-center gap-1.5")}>
        <Heart className="size-3.5 text-muted-foreground" />
        318 likes
        <span className="text-primary">+26%</span>
      </span>
      <span className={cn(chip, "absolute -bottom-6 -left-14 flex items-center gap-1.5")}>
        <Repeat2 className="size-3.5 text-muted-foreground" />
        22 reposts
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
    title: "Reach people who follow the topic",
    body: "Add a topic tag to a post so it shows up for people following that conversation.",
    visual: <TopicVisual />,
  },
  {
    title: "Put the link in the first reply",
    body: "Add a first comment and it posts as a reply under your post, so the link sits right where people look.",
    visual: <ReplyVisual />,
  },
  {
    title: "See what each post did",
    body: "Views, likes, replies, reposts and quotes for every post, so you know what to write more of.",
    visual: <MeasureVisual />,
  },
];

const details = [
  {
    icon: AtSign,
    title: "Any Threads profile",
    body: "Connect with Threads login in a couple of clicks.",
  },
  {
    icon: Clock,
    title: "Posting slots",
    body: "Set your usual times once and new posts fill the next free one.",
  },
  {
    icon: Images,
    title: "Photos, video and carousels",
    body: "Post text on its own, or add a photo, a video or a whole carousel.",
  },
  {
    icon: Share2,
    title: "Post everywhere at once",
    body: "Send the same post to Instagram, TikTok, Facebook, LinkedIn, Pinterest and X.",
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
            <FaThreads className="size-4" aria-hidden />
            Threads scheduler
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Schedule Threads posts, photos and carousels
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Write the week in one sitting and let Zilfu post it for you, on time, with your topic
            tag, your first reply and the numbers to show what's working.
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
            <FaThreads className="size-8 text-foreground" aria-hidden />
            <h2 className="mt-6 max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Having something to say is the{" "}
              <span className="text-muted-foreground">easy part.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Saying it every day, at the right hour, is where the hours go.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            Posting well on Threads is more than one line of text: timing, topics, links, sign-off
            and knowing what landed.{" "}
            <span className="text-foreground">Zilfu keeps it together.</span> Plan on one{" "}
            <FeatureLink href="/features/scheduling" icon={CalendarDays}>
              schedule
            </FeatureLink>
            , drop links into a{" "}
            <FeatureLink href="/features/first-comment" icon={MessageCircle}>
              first reply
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
