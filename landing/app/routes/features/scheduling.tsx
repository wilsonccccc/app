import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import { ArrowRight, CalendarClock, Check, MousePointer2, Plus } from "lucide-react";
import {
  FaFacebookF,
  FaInstagram,
  FaLinkedinIn,
  FaPinterestP,
  FaThreads,
  FaTiktok,
  FaXTwitter,
} from "react-icons/fa6";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Social Media Scheduling with Recurring Slots and a Smart Queue | Zilfu";

const description =
  "Set your posting times once, write the week in one sitting and Zilfu posts it on time across seven networks, in your timezone, while you get on with your day.";

const url = `${siteOrigin}/features/scheduling`;

const image = openGraphImage("/features/scheduling");

const faq = [
  {
    question: "Does Zilfu support recurring schedules?",
    answer:
      "Yes. Pick the days and times you want to post and they repeat every week. New posts drop into the next free one with a click, so you never open a date picker for a routine post.",
  },
  {
    question: "How does the Smart Queue work?",
    answer:
      "It lists your next nine open slots from your weekly schedule and skips any that already have a post, so nothing is double-booked. Pick one straight from the composer.",
  },
  {
    question: "Can I still pick an exact date and time?",
    answer:
      "Yes. Launches and announcements can go out at any minute you choose, or right now with Publish now. Slots are there for the routine, not to box you in.",
  },
  {
    question: "Which timezone do posts go out in?",
    answer:
      "Your organization's timezone. Slots, the queue and the calendar all use it, so 9:00 means 9:00 where your audience is. The owner can change it in organization settings.",
  },
  {
    question: "Which networks can I schedule to?",
    answer:
      "Instagram, TikTok, Facebook, LinkedIn, Pinterest, Threads and X. Write once, pick the accounts, and each network's own settings and limits are applied when the post goes out.",
  },
  {
    question: "What happens if a scheduled post fails?",
    answer:
      "You get an email, and the post is flagged in the calendar, feed and table views. Fix the cause and retry it with one click.",
  },
  {
    question: "Can I schedule a comment with my post?",
    answer:
      "Yes. Add a first comment in the composer and choose when it follows, from a few minutes up to seven days after the post. It's skipped if the post never goes out. Available on Instagram, Facebook and Threads.",
  },
  {
    question: "Is there a limit on how many posts I can schedule?",
    answer:
      "No. Every plan includes unlimited posts. Your plan sets how many social accounts you connect, not how much you publish.",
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
          { "@type": "ListItem", position: 2, name: "Scheduling", item: url },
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

const networks = {
  instagram: FaInstagram,
  tiktok: FaTiktok,
  linkedin: FaLinkedinIn,
  facebook: FaFacebookF,
  pinterest: FaPinterestP,
  threads: FaThreads,
  x: FaXTwitter,
};

type Network = keyof typeof networks;

function Tile({ tone, className }: { tone: string; className?: string }) {
  return (
    <img
      src={`https://images.unsplash.com/photo-${tone}?w=240&q=70&auto=format&fit=crop`}
      alt=""
      loading="lazy"
      className={cn("block shrink-0 rounded-lg bg-muted object-cover", className)}
    />
  );
}

type Status = "Published" | "Scheduled" | "In review";

type Cell =
  | { kind: "post"; text: string; on: Network[]; status: Status; photo?: string }
  | { kind: "open"; next?: boolean }
  | { kind: "none" };

const none: Cell = { kind: "none" };

const open: Cell = { kind: "open" };

const days = [
  { day: "Mon", date: 12 },
  { day: "Tue", date: 13, today: true },
  { day: "Wed", date: 14 },
  { day: "Thu", date: 15 },
  { day: "Fri", date: 16 },
  { day: "Sat", date: 17 },
  { day: "Sun", date: 18 },
];

// One row per posting time, one cell per day. "none" means no slot that day.
const board: { time: string; cells: Cell[] }[] = [
  {
    time: "9:00",
    cells: [
      {
        kind: "post",
        text: "Spring line drops Friday. Here's a first look ✨",
        on: ["instagram", "threads"],
        status: "Published",
        photo: tiles[0],
      },
      {
        kind: "post",
        text: "Three glazes, one kiln. Which one ships? Vote below 👇",
        on: ["instagram", "facebook", "threads"],
        status: "Published",
        photo: tiles[1],
      },
      {
        kind: "post",
        text: "We price every piece by hand. Here's the math behind a $48 mug.",
        on: ["linkedin"],
        status: "Scheduled",
      },
      {
        kind: "post",
        text: "Studio playlist, vol. 4 🎧 what we're throwing to this week",
        on: ["tiktok", "instagram"],
        status: "In review",
        photo: tiles[2],
      },
      {
        kind: "post",
        text: "Last call! Pre-orders close tonight at midnight. Link in bio.",
        on: ["instagram", "facebook"],
        status: "Scheduled",
      },
      none,
      none,
    ],
  },
  {
    time: "12:30",
    cells: [
      none,
      {
        kind: "post",
        text: "Spring palette: sage, clay and cream",
        on: ["pinterest"],
        status: "Scheduled",
        photo: tiles[3],
      },
      none,
      open,
      none,
      {
        kind: "post",
        text: "Open studio Saturday from 10. Come get your hands muddy.",
        on: ["instagram", "facebook"],
        status: "Scheduled",
        photo: tiles[2],
      },
      open,
    ],
  },
  {
    time: "18:00",
    cells: [
      {
        kind: "post",
        text: "POV: opening the kiln after 12 hours 🔥 #pottery",
        on: ["tiktok"],
        status: "Published",
      },
      { kind: "open", next: true },
      open,
      {
        kind: "post",
        text: "Hot take: the wonky pieces always sell first.",
        on: ["threads", "x"],
        status: "Scheduled",
      },
      {
        kind: "post",
        text: "It's live. The spring line is in the shop now 🌱",
        on: ["instagram", "facebook", "linkedin", "x"],
        status: "Scheduled",
        photo: tiles[0],
      },
      open,
      none,
    ],
  },
  {
    time: "20:30",
    cells: [
      open,
      none,
      {
        kind: "post",
        text: "Glaze questions? Drop them below, we're answering live tonight.",
        on: ["threads", "instagram"],
        status: "Scheduled",
      },
      none,
      open,
      {
        kind: "post",
        text: "A whole weekend in the studio, in 30 seconds",
        on: ["tiktok"],
        status: "Scheduled",
        photo: tiles[3],
      },
      none,
    ],
  },
];

const statusDot: Record<Status, string> = {
  Published: "bg-muted-foreground",
  Scheduled: "bg-primary",
  "In review": "bg-amber-400",
};

function Icons({ on, className }: { on: Network[]; className?: string }) {
  return (
    <span className={cn("flex items-center gap-1 text-muted-foreground", className)}>
      {on.map((name) => {
        const Icon = networks[name];

        return <Icon key={name} className="size-3" />;
      })}
    </span>
  );
}

function BoardCell({ cell }: { cell: Cell }) {
  if (cell.kind === "none") {
    return <div className="h-full" />;
  }

  if (cell.kind === "open") {
    return (
      <div
        className={cn(
          "grid h-full place-items-center rounded-xl border border-dashed",
          cell.next
            ? "border-primary bg-primary/10 text-primary shadow-[0_0_32px_-6px] shadow-primary/50"
            : "text-muted-foreground/50",
        )}
      >
        <span className="flex flex-col items-center gap-1 text-[11px] font-medium">
          <Plus className="size-4" />
          {cell.next && "Next free slot"}
        </span>
      </div>
    );
  }

  return (
    <div
      className={cn(
        "flex h-full flex-col gap-2 overflow-hidden rounded-xl border bg-background p-2",
        cell.status === "Published" && "opacity-55",
      )}
    >
      {cell.photo && <Tile tone={cell.photo} className="h-8 w-full shrink-0 rounded-md" />}
      <p
        className={cn(
          "text-[11px] leading-4 text-foreground/85",
          cell.photo ? "line-clamp-2" : "line-clamp-4 pt-0.5",
        )}
      >
        {cell.text}
      </p>
      <span className="mt-auto flex items-center justify-between gap-1">
        <Icons on={cell.on} />
        {cell.status === "Published" ? (
          <Check className="size-3 shrink-0 text-muted-foreground" />
        ) : (
          <span className={cn("size-1.5 shrink-0 rounded-full", statusDot[cell.status])} />
        )}
      </span>
    </div>
  );
}

// Columns past the third hide on phones, past the fifth on tablets.
function dayVisibility(index: number) {
  return cn(index > 2 && "hidden sm:block", index > 4 && "sm:hidden lg:block");
}

// Today's column is tinted top to bottom, so every row wraps its cells in
// padding instead of using grid gaps.
function Column({
  index,
  edge,
  className,
  children,
}: {
  index: number;
  edge?: "top" | "bottom";
  className?: string;
  children: React.ReactNode;
}) {
  return (
    <div
      className={cn(
        "px-1 py-1",
        dayVisibility(index),
        days[index].today && "bg-primary/[0.07]",
        days[index].today && edge === "top" && "rounded-t-xl",
        days[index].today && edge === "bottom" && "rounded-b-xl",
        className,
      )}
    >
      {children}
    </div>
  );
}

function AppPreview() {
  return (
    <div className="relative" aria-hidden>
      <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3">
        <div className="max-h-[30rem] overflow-hidden rounded-2xl border bg-background mask-b-from-55% p-3 text-left sm:max-h-[36rem] sm:p-4">
          <div className="grid grid-cols-[2.75rem_repeat(3,minmax(0,1fr))] sm:grid-cols-[3.25rem_repeat(5,minmax(0,1fr))] lg:grid-cols-[3.5rem_repeat(7,minmax(0,1fr))]">
            <span />
            {days.map((day, index) => {
              return (
                <Column key={day.day} index={index} edge="top" className="pt-2 pb-2">
                  <p className="flex items-baseline gap-1.5 px-1.5 text-xs">
                    <span className={cn("font-medium", day.today && "text-primary")}>
                      {day.day}
                    </span>
                    <span className="text-muted-foreground tabular-nums">{day.date}</span>
                    {day.today && (
                      <span className="ml-auto hidden text-[10px] font-medium text-primary xl:inline">
                        Today
                      </span>
                    )}
                  </p>
                </Column>
              );
            })}
            {board.map((row, rowIndex) => {
              const last = rowIndex === board.length - 1;

              const cells = row.cells.map((cell, index) => {
                return (
                  <Column
                    key={`${row.time}-${index}`}
                    index={index}
                    edge={last ? "bottom" : undefined}
                    className={cn("h-32", last && "pb-2")}
                  >
                    <BoardCell cell={cell} />
                  </Column>
                );
              });

              const label = (
                <span
                  key={row.time}
                  className="pt-2 pr-2 text-right text-[11px] text-muted-foreground tabular-nums"
                >
                  {row.time}
                </span>
              );

              return [label].concat(cells);
            })}
          </div>
        </div>
      </div>

      <div className="absolute right-6 -bottom-8 hidden w-72 rounded-2xl border bg-background p-4 text-left shadow-2xl shadow-black/60 lg:block">
        <p className="text-[11px] text-muted-foreground">New post</p>
        <p className="mt-1.5 text-sm leading-5">Glaze test results are in. Which one ships?</p>
        <div className="mt-3.5 flex items-center gap-2">
          <Icons on={["instagram", "facebook", "threads"]} />
          <span className="relative ml-auto flex items-center gap-1.5 rounded-lg bg-primary px-2.5 py-1.5 text-xs font-medium text-primary-foreground">
            Add to queue
            <ArrowRight className="size-3" />
            Tue 18:00
            <MousePointer2 className="absolute -right-2 -bottom-4 size-5 fill-foreground text-background drop-shadow-lg" />
          </span>
        </div>
      </div>
    </div>
  );
}

const link = "underline decoration-foreground/30 underline-offset-4 hover:decoration-foreground";

const chores: { when: string; now: React.ReactNode; before: string }[] = [
  {
    when: "Monday",
    now: "Write the whole week in one sitting.",
    before: "Setting an alarm so you remember to post.",
  },
  {
    when: "Client sign-off",
    now: (
      <>
        Their yes comes through{" "}
        <a href="/features/approvals" className={link}>
          approvals
        </a>
        . The post goes out by itself.
      </>
    ),
    before: "Chasing a yes, then posting by hand.",
  },
  {
    when: "Every post",
    now: "Drop it into the next free slot.",
    before: "Picking a date for every post.",
  },
  {
    when: "Every network",
    now: "Send it everywhere at once.",
    before: "Pasting one post into seven apps.",
  },
  {
    when: "Launch slips",
    now: "Drag one post to Friday.",
    before: "Rebuilding the week around one delay.",
  },
  {
    when: "After posting",
    now: (
      <>
        The link follows as a{" "}
        <a href="/features/first-comment" className={link}>
          first comment
        </a>
        .
      </>
    ),
    before: "Coming back an hour later to drop the link.",
  },
  {
    when: "Something fails",
    now: "An email lands, with a retry button.",
    before: "Spotting a failed post from the gap in your feed.",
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
                hero.has(index)
                  ? "text-[2rem]/[1.1] sm:text-[2.5rem]/[1.1]"
                  : "text-[1.75rem]/[1.15]",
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
            <CalendarClock className="size-4" aria-hidden />
            Scheduling
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Write the week on Monday.{" "}
            <span className="text-muted-foreground">Take the rest of it off.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Set your posting times once, fill them in one sitting, and Zilfu posts every one on time
            across all your networks, whether you're at your desk or not.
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
              Same week. <span className="text-muted-foreground">Fewer chores.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Cross out what used to eat your mornings. Zilfu does it now.
            </p>
          </div>
          <ChoreGrid />
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Before you <span className="text-muted-foreground">plan the week.</span>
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
