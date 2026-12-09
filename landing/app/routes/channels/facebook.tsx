import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  BellRing,
  CalendarDays,
  ChartNoAxesColumn,
  Check,
  Clock,
  Code,
  Flag,
  Heart,
  Images,
  Link as LinkIcon,
  MessageCircle,
  Play,
  Plus,
  Share2,
  ThumbsUp,
  Users,
} from "lucide-react";
import { FaFacebookF } from "react-icons/fa6";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Facebook Scheduler: Schedule Page Posts, Photos and Reels | Zilfu";

const description =
  "Plan a month of Facebook Page posts in one sitting. Zilfu publishes photos, albums and Reels on time, adds your first comment and shows you what's working.";

const url = `${siteOrigin}/channels/facebook`;

const image = openGraphImage("/channels/facebook");

const faq = [
  {
    question: "Do I need a business account?",
    answer:
      "No. A personal Facebook account that manages at least one Page is enough, and Pages held in a Meta business portfolio work too. You don't need to use Meta Business Suite.",
  },
  {
    question: "Can I post to my personal profile or a group?",
    answer:
      "No. Facebook only lets apps publish to Pages, so Zilfu posts to the Pages you manage, not to personal profiles or groups.",
  },
  {
    question: "What kinds of Facebook posts can I schedule?",
    answer:
      "Text posts, a single photo, several photos in one post, and Reels. Each one publishes on its own at the time you pick.",
  },
  {
    question: "How many Facebook Pages can I connect?",
    answer:
      "Pro includes 10 social accounts, Business 100 and Scale 300, across every workspace you own. Each Page counts as one account, and you choose which Pages each post goes to.",
  },
  {
    question: "Does Zilfu include Facebook analytics?",
    answer:
      "Yes. Reach, reactions, comments, shares and clicks for every post, plus follower growth for the Page, refreshed every four hours.",
  },
  {
    question: "Is it safe to connect Facebook?",
    answer:
      "Yes. You connect through Facebook's official login, so Zilfu never sees your password, and you can remove access from your Facebook settings at any time.",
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
          { "@type": "ListItem", position: 2, name: "Facebook", item: url },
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
  likes,
  when,
  status,
}: {
  tone: string;
  kind?: "reel" | "album";
  reach?: string;
  likes?: string;
  when?: string;
  status?: "Scheduled" | "In review";
}) {
  return (
    <div className="relative aspect-4/5 overflow-hidden rounded-xl">
      <Tile tone={tone} className="size-full rounded-none" />
      {kind === "reel" && (
        <Play className="absolute top-3 right-3 size-3.5 fill-white text-white" />
      )}
      {kind === "album" && <Images className="absolute top-3 right-3 size-3.5 text-white" />}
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
            <Users className="size-3.5" />
            {reach}
          </span>
          <span className="flex items-center gap-1">
            <ThumbsUp className="size-3.5" />
            {likes}
          </span>
        </div>
      )}
    </div>
  );
}

const reactions = [
  { icon: ThumbsUp, tone: "bg-[#0866ff]" },
  { icon: Heart, tone: "bg-[#f33e58]" },
];

function ReactionsCard() {
  return (
    <div className="flex aspect-4/5 flex-col rounded-xl border bg-muted/20 p-4">
      <p className="text-xs text-muted-foreground">Reactions</p>
      <p className="mt-2 text-2xl font-medium tabular-nums">1.3k</p>
      <span className="mt-1.5 w-fit">
        <Badge>+11%</Badge>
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
              <Icon className="size-3.5 fill-white text-white" />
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
      <p className="mt-2 text-2xl font-medium tabular-nums">148</p>
      <span className="mt-1.5 w-fit">
        <Badge>+6%</Badge>
      </span>
      <p className="mt-auto text-xs text-muted-foreground">
        <span className="font-medium text-foreground tabular-nums">5,920</span> following the Page
      </p>
    </div>
  );
}

function AppPreview() {
  return (
    <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3" aria-hidden>
      <div className="max-h-[28rem] overflow-hidden rounded-2xl border bg-background mask-b-from-60% p-4 text-left sm:max-h-[34rem] sm:p-5">
        <div className="flex items-center gap-3">
          <span className="grid size-9 place-items-center rounded-full bg-[#0866ff] text-xs font-medium text-white">
            L
          </span>
          <div>
            <p className="text-sm font-medium">Lumen Studio</p>
            <p className="text-xs text-muted-foreground">Facebook Page</p>
          </div>
          <span className="ml-auto rounded-lg border px-2.5 py-1 text-xs text-muted-foreground">
            Last 7 days
          </span>
        </div>
        <div className="mt-5 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
          <div className="col-span-2 flex flex-col rounded-xl border bg-muted/20 p-4 sm:p-5">
            <div className="flex items-baseline gap-2">
              <p className="text-xs text-muted-foreground">Reach</p>
              <Badge>+16%</Badge>
            </div>
            <p className="mt-2 text-3xl font-medium tabular-nums">24.7k</p>
            <Bars className="mt-6 min-h-24 flex-1" />
          </div>
          <PostTile tone={tiles[4]} kind="album" reach="7.3k" likes="412" />
          <PostTile tone={tiles[2]} kind="reel" when="Fri 18:00" status="Scheduled" />
          <PostTile tone={tiles[5]} reach="5.1k" likes="268" />
          <ReactionsCard />
          <PostTile tone={tiles[0]} kind="reel" when="Sat 10:00" status="In review" />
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
  const month = [
    { photo: tiles[4], slot: "Mar 3", turn: "-rotate-12 translate-y-4" },
    { photo: tiles[2], slot: "Mar 10", turn: "-rotate-4" },
    { photo: tiles[5], slot: "Mar 17", turn: "rotate-4" },
    { photo: tiles[0], slot: "Mar 24", turn: "rotate-12 translate-y-4" },
  ];

  return (
    <div className="flex -space-x-6">
      {month.map((card) => {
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

function CommentVisual() {
  return (
    <div className="flex items-center gap-4">
      <div className="relative">
        <Tile
          tone={tiles[5]}
          className="aspect-4/5 w-24 -rotate-3 rounded-xl border-2 border-background shadow-xl shadow-black/40 sm:w-28"
        />
        <span className="absolute -bottom-3 left-1/2 -translate-x-1/2 rounded-full border bg-background px-2 py-0.5 text-[11px] font-medium whitespace-nowrap tabular-nums">
          Fri 18:00
        </span>
      </div>
      <div className="w-56 space-y-3">
        <div className="rounded-xl border bg-background p-3 shadow-xl shadow-black/40">
          <div className="flex items-center gap-2">
            <span className="grid size-6 shrink-0 place-items-center rounded-full bg-[#0866ff] text-[10px] font-medium text-white">
              L
            </span>
            <span className="text-xs font-medium">Lumen Studio</span>
          </div>
          <p className="mt-2 text-xs leading-5 text-muted-foreground">
            The spring collection is here. Twelve pieces, all made by hand.
          </p>
        </div>
        <div className="relative ml-9 flex gap-2">
          <span className="absolute -top-3 -left-3 h-6 w-3 rounded-bl-lg border-b border-l" />
          <span className="grid size-6 shrink-0 place-items-center rounded-full bg-[#0866ff] text-[10px] font-medium text-white">
            L
          </span>
          <div className="min-w-0">
            <div className="rounded-2xl border bg-background px-3 py-2 shadow-xl shadow-black/40">
              <p className="text-xs font-medium whitespace-nowrap">Lumen Studio</p>
              <p className="mt-0.5 flex items-center gap-1 text-xs whitespace-nowrap text-primary">
                <LinkIcon className="size-3 shrink-0" />
                lumenstudio.co/spring
              </p>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}

function ReachVisual() {
  return (
    <div className="relative">
      <Tile
        tone={tiles[4]}
        className="aspect-4/5 w-32 rounded-xl shadow-xl shadow-black/40 sm:w-36"
      />
      <span className={cn(chip, "absolute top-4 -left-20 flex items-center gap-1.5")}>
        <Users className="size-3.5 text-muted-foreground" />
        7.3k reached
      </span>
      <span className={cn(chip, "absolute top-1/2 -right-24 flex items-center gap-1.5")}>
        <ThumbsUp className="size-3.5 text-muted-foreground" />
        412 likes
        <span className="text-primary">+16%</span>
      </span>
      <span className={cn(chip, "absolute bottom-5 -left-16 flex items-center gap-1.5")}>
        <Share2 className="size-3.5 text-muted-foreground" />
        54 shares
      </span>
    </div>
  );
}

const trail = [
  { mark: "Y", who: "You", what: "sent it for review", tone: "bg-muted text-foreground" },
  { mark: "check", who: "Maya", what: "approved it", tone: "bg-emerald-500 text-white" },
  {
    mark: "clock",
    who: "Scheduled",
    what: "for Fri 18:00",
    tone: "bg-primary text-primary-foreground",
  },
];

function ApproveVisual() {
  return (
    <div className="flex items-center gap-4">
      <Tile
        tone={tiles[2]}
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
    title: "Plan a month, then step away",
    body: "Photos, albums and Reels laid out across the month, each posting at its own time.",
    visual: <PlanVisual />,
  },
  {
    title: "Put the link in the first comment",
    body: "Add a first comment that posts with it, so the shop link or the details sit right under the post.",
    visual: <CommentVisual />,
  },
  {
    title: "See who you reached",
    body: "Reach, reactions, comments, shares and clicks for every post, so you know what to make more of.",
    visual: <ReachVisual />,
  },
  {
    title: "Get a yes before it posts",
    body: "Send posts to a client or teammate. Nothing goes live until someone approves it.",
    visual: <ApproveVisual />,
  },
];

const details = [
  {
    icon: Flag,
    title: "Every Page you manage",
    body: "Connect with Facebook login and pick your Pages, including ones in a business portfolio.",
  },
  {
    icon: Clock,
    title: "Posting slots",
    body: "Set your usual times once and new posts fill the next free one.",
  },
  {
    icon: Images,
    title: "Photos, albums and Reels",
    body: "Post one photo, several in a single post, or a Reel.",
  },
  {
    icon: Share2,
    title: "Post everywhere at once",
    body: "Send the same post to Instagram, TikTok, LinkedIn, Threads, Pinterest and X.",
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
            <FaFacebookF className="size-4" aria-hidden />
            Facebook scheduler
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Schedule Facebook posts, photos and Reels
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Plan your Page in one sitting and let Zilfu post it for you, on time, with your first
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
            <FaFacebookF className="size-8 text-foreground" aria-hidden />
            <h2 className="mt-6 max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Posting is the <span className="text-muted-foreground">easy part.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Keeping every Page fresh, week after week, is where the hours go.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            Running a Facebook Page well is more than one post: photos, Reels, links, timing,
            sign-off and knowing what landed.{" "}
            <span className="text-foreground">Zilfu keeps it together.</span> Plan on one{" "}
            <FeatureLink href="/features/scheduling" icon={CalendarDays}>
              schedule
            </FeatureLink>
            , drop links into a{" "}
            <FeatureLink href="/features/first-comment" icon={MessageCircle}>
              first comment
            </FeatureLink>
            , get{" "}
            <FeatureLink href="/features/approvals" icon={Check}>
              approvals
            </FeatureLink>{" "}
            from clients, and track reach with{" "}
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
              The small things that make running a Page easier.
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
