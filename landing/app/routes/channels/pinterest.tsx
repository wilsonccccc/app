import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  BellRing,
  Bookmark,
  CalendarDays,
  ChartNoAxesColumn,
  Check,
  Clock,
  Code,
  Eye,
  LayoutGrid,
  Link as LinkIcon,
  MousePointerClick,
  Play,
  Plus,
  Share2,
  SquarePlay,
} from "lucide-react";
import { FaPinterestP } from "react-icons/fa6";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Pinterest Scheduler: Schedule Image and Video Pins | Zilfu";

const description =
  "Plan a month of Pinterest pins in one sitting. Zilfu posts them to the right board with your title and link, and shows which pins send people to your site.";

const url = `${siteOrigin}/channels/pinterest`;

const image = openGraphImage("/channels/pinterest");

const faq = [
  {
    question: "Can I choose which board each pin goes to?",
    answer:
      "Yes. When you connect Pinterest, Zilfu picks up your boards, and you choose the board for every pin.",
  },
  {
    question: "What kinds of pins can I schedule?",
    answer:
      "Image pins and video pins. Each one can have a title of up to 100 characters, a description of up to 500, and a link to your site.",
  },
  {
    question: "How do video pins get a cover?",
    answer:
      "Pinterest needs a cover image for every video pin. Add a photo alongside the video and Zilfu uses it as the cover.",
  },
  {
    question: "How many Pinterest accounts can I connect?",
    answer:
      "Pro includes 10 social accounts, Business 100 and Scale 300, across every workspace you own. Give each brand or client its own workspace and switch in one click.",
  },
  {
    question: "Does Zilfu include Pinterest analytics?",
    answer:
      "Yes. Impressions, saves, pin clicks and outbound clicks for every pin, plus followers and monthly views for the account, refreshed every four hours.",
  },
  {
    question: "Is it safe to connect Pinterest?",
    answer:
      "Yes. You connect through Pinterest's official login, so Zilfu never sees your password, and you can remove access from your Pinterest settings at any time.",
  },
  {
    question: "Can I change a pin after scheduling it?",
    answer:
      "Yes. Edit the title, swap the media, change the board or the link, move the time or cancel it, right up until it posts.",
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
          { "@type": "ListItem", position: 2, name: "Pinterest", item: url },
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

function PinTile({
  tone,
  shape,
  title,
  board,
  video = false,
  impressions,
  saves,
  when,
  status,
}: {
  tone: string;
  shape: string;
  title: string;
  board: string;
  video?: boolean;
  impressions?: string;
  saves?: string;
  when?: string;
  status?: "Scheduled" | "In review";
}) {
  return (
    <div className="mb-2.5 break-inside-avoid">
      <div className={cn("relative overflow-hidden rounded-2xl", shape)}>
        <Tile tone={tone} className="size-full rounded-none" />
        {video && <Play className="absolute top-3 right-3 size-3.5 fill-white text-white" />}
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
        {impressions && (
          <div className="absolute inset-x-0 bottom-0 flex gap-3 bg-linear-to-t from-black/60 to-transparent px-3 pt-8 pb-2.5 text-xs text-white">
            <span className="flex items-center gap-1">
              <Eye className="size-3.5" />
              {impressions}
            </span>
            <span className="flex items-center gap-1">
              <Bookmark className="size-3.5" />
              {saves}
            </span>
          </div>
        )}
      </div>
      <p className="mt-2 truncate px-1 text-xs font-medium">{title}</p>
      <p className="truncate px-1 text-[11px] text-muted-foreground">{board}</p>
    </div>
  );
}

function StatTile({
  label,
  value,
  change,
  children,
}: {
  label: string;
  value: string;
  change: string;
  children?: React.ReactNode;
}) {
  return (
    <div className="mb-2.5 break-inside-avoid rounded-2xl border bg-muted/20 p-4">
      <div className="flex items-baseline gap-2">
        <p className="text-xs text-muted-foreground">{label}</p>
        <Badge>{change}</Badge>
      </div>
      <p className="mt-2 text-2xl font-medium tabular-nums">{value}</p>
      {children}
    </div>
  );
}

function AppPreview() {
  return (
    <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3" aria-hidden>
      <div className="max-h-[28rem] overflow-hidden rounded-2xl border bg-background mask-b-from-60% p-4 text-left sm:max-h-[34rem] sm:p-5">
        <div className="flex items-center gap-3">
          <span className="grid size-9 place-items-center rounded-full bg-[#e60023] text-xs font-medium text-white">
            L
          </span>
          <div>
            <p className="text-sm font-medium">Lumen Studio</p>
            <p className="text-xs text-muted-foreground">Pinterest account</p>
          </div>
          <span className="ml-auto rounded-lg border px-2.5 py-1 text-xs text-muted-foreground">
            Last 30 days
          </span>
        </div>
        <div className="mt-5 columns-2 gap-2.5 sm:columns-4">
          <StatTile label="Impressions" value="41.2k" change="+28%">
            <Bars className="mt-4 h-14" />
          </StatTile>
          <PinTile
            tone={tiles[4]}
            shape="aspect-2/3"
            title="Mixing spring glazes"
            board="Glaze ideas"
            impressions="9.6k"
            saves="534"
          />
          <PinTile
            tone={tiles[5]}
            shape="aspect-square"
            title="Hand-glazed ring dishes"
            board="Spring collection"
            when="Mon 20:00"
            status="Scheduled"
          />
          <StatTile label="Saves" value="1.8k" change="+22%">
            <span className="mt-4 grid size-8 place-items-center rounded-full bg-[#e60023] text-white">
              <Bookmark className="size-4 fill-white" />
            </span>
          </StatTile>
          <PinTile
            tone={tiles[2]}
            shape="aspect-3/4"
            title="A morning at the wheel"
            board="Studio life"
            video
            impressions="6.3k"
            saves="287"
          />
          <PinTile
            tone={tiles[0]}
            shape="aspect-4/5"
            title="Throwing a bud vase"
            board="Studio life"
            when="Wed 21:00"
            status="In review"
          />
          <StatTile label="Outbound clicks" value="642" change="+17%">
            <p className="mt-4 flex items-center gap-1.5 text-xs text-muted-foreground">
              <LinkIcon className="size-3.5 shrink-0" />
              <span className="truncate">lumenstudio.co</span>
            </p>
          </StatTile>
          <PinTile
            tone={tiles[1]}
            shape="aspect-2/3"
            title="Painted bowls, small batch"
            board="Spring collection"
          />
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
    { photo: tiles[5], slot: "Mar 10", turn: "-rotate-4" },
    { photo: tiles[2], slot: "Mar 17", turn: "rotate-4" },
    { photo: tiles[0], slot: "Mar 24", turn: "rotate-12 translate-y-4" },
  ];

  return (
    <div className="flex -space-x-6">
      {month.map((card) => {
        return (
          <div key={card.slot} className={cn("relative w-20 sm:w-24", card.turn)}>
            <Tile
              tone={card.photo}
              className="aspect-2/3 w-full rounded-xl border-2 border-background shadow-xl shadow-black/40"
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

const boards = [
  { name: "Spring collection", pins: "48 pins", tone: tiles[5], picked: true },
  { name: "Glaze ideas", pins: "112 pins", tone: tiles[4], picked: false },
  { name: "Studio life", pins: "76 pins", tone: tiles[2], picked: false },
];

function BoardVisual() {
  return (
    <div className="w-60 rounded-xl border bg-background p-3 shadow-xl shadow-black/40">
      <p className="px-1 text-xs text-muted-foreground">Save to board</p>
      <ul className="mt-2.5 space-y-1">
        {boards.map((board) => {
          return (
            <li
              key={board.name}
              className={cn(
                "flex items-center gap-2.5 rounded-lg p-1.5",
                board.picked && "bg-muted",
              )}
            >
              <Tile tone={board.tone} className="size-9 shrink-0 rounded-lg" />
              <span className="min-w-0">
                <span className="block truncate text-xs font-medium">{board.name}</span>
                <span className="block text-[11px] text-muted-foreground">{board.pins}</span>
              </span>
              {board.picked && <Check className="ml-auto size-4 shrink-0 text-primary" />}
            </li>
          );
        })}
      </ul>
    </div>
  );
}

function LinkVisual() {
  return (
    <div className="flex items-center gap-4">
      <Tile
        tone={tiles[5]}
        className="aspect-2/3 w-24 -rotate-3 rounded-xl border-2 border-background shadow-xl shadow-black/40 sm:w-28"
      />
      <div className="w-48 rounded-xl border bg-background p-3.5 shadow-xl shadow-black/40">
        <p className="text-xs font-medium">Hand-glazed ring dishes</p>
        <p className="mt-1.5 line-clamp-2 text-[11px] leading-4 text-muted-foreground">
          Twelve small dishes for rings and keys, each glazed by hand.
        </p>
        <p className="mt-3 flex items-center gap-1.5 rounded-lg bg-muted px-2.5 py-1.5 text-[11px] text-primary">
          <LinkIcon className="size-3 shrink-0" />
          <span className="truncate">lumenstudio.co/spring</span>
        </p>
      </div>
    </div>
  );
}

function MeasureVisual() {
  return (
    <div className="relative">
      <Tile
        tone={tiles[4]}
        className="aspect-2/3 w-28 rounded-xl shadow-xl shadow-black/40 sm:w-32"
      />
      <span className={cn(chip, "absolute top-4 -left-20 flex items-center gap-1.5")}>
        <Eye className="size-3.5 text-muted-foreground" />
        9.6k impressions
      </span>
      <span className={cn(chip, "absolute top-1/2 -right-24 flex items-center gap-1.5")}>
        <Bookmark className="size-3.5 text-muted-foreground" />
        534 saves
        <span className="text-primary">+22%</span>
      </span>
      <span className={cn(chip, "absolute bottom-5 -left-20 flex items-center gap-1.5")}>
        <MousePointerClick className="size-3.5 text-muted-foreground" />
        128 outbound clicks
      </span>
    </div>
  );
}

const showcase = [
  {
    title: "Plan a month of pins",
    body: "Lay out a month of image and video pins in one sitting, each posting at its own time.",
    visual: <PlanVisual />,
  },
  {
    title: "The right board, every time",
    body: "Pick the board for each pin, so every pin lands where your followers expect it.",
    visual: <BoardVisual />,
  },
  {
    title: "Send people to your site",
    body: "Give every pin a title, a description and a link, so a save can turn into a visit.",
    visual: <LinkVisual />,
  },
  {
    title: "See which pins pull traffic",
    body: "Impressions, saves, pin clicks and outbound clicks for every pin, so you know what to make more of.",
    visual: <MeasureVisual />,
  },
];

const details = [
  {
    icon: LayoutGrid,
    title: "Your boards",
    body: "Connect with Pinterest login and your boards are ready to pick from.",
  },
  {
    icon: Clock,
    title: "Posting slots",
    body: "Set your usual times once and new pins fill the next free one.",
  },
  {
    icon: SquarePlay,
    title: "Video pins with a cover",
    body: "Add a photo alongside the video and it becomes the cover.",
  },
  {
    icon: Share2,
    title: "Post everywhere at once",
    body: "Send the same post to Instagram, TikTok, Facebook, LinkedIn, Threads and X.",
  },
  {
    icon: BellRing,
    title: "Failure alerts",
    body: "If a pin can't go out, you get an email instead of a gap in your feed.",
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
            <FaPinterestP className="size-4" aria-hidden />
            Pinterest scheduler
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Schedule Pinterest pins to every board
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Plan a month of pins in one sitting and let Zilfu post them for you, on time, on the
            right board, with a link back to your site.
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
            <FaPinterestP className="size-8 text-foreground" aria-hidden />
            <h2 className="mt-6 max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Pinning is the <span className="text-muted-foreground">easy part.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Pinning fresh every week, to the right boards, is where the hours go.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            Pinning well is more than one image: boards, titles, links, steady timing, sign-off and
            knowing which pins send traffic.{" "}
            <span className="text-foreground">Zilfu keeps it together.</span> Plan on one{" "}
            <FeatureLink href="/features/scheduling" icon={CalendarDays}>
              schedule
            </FeatureLink>
            , get{" "}
            <FeatureLink href="/features/approvals" icon={Check}>
              approvals
            </FeatureLink>{" "}
            from clients, and track clicks with{" "}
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
                Plan it, pin it, <span className="text-muted-foreground">see how it did.</span>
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
              The small things that make pinning every week easier.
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
