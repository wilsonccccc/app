import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import { Archive, ArrowRight, Inbox, MousePointer2, Plus, Send } from "lucide-react";
import { FaFacebookF, FaInstagram, FaThreads } from "react-icons/fa6";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Social Inbox for Instagram, Facebook and Threads Comments | Zilfu";

const description =
  "Every comment from Threads, Instagram and Facebook in one inbox, next to the calendar you schedule from. Answer buying questions while they still matter. Every plan.";

const url = `${siteOrigin}/features/inbox`;

const image = openGraphImage("/features/inbox");

const faq = [
  {
    question: "Which networks does the inbox cover?",
    answer:
      "Threads, Instagram and Facebook. Comments on those accounts' posts arrive in the inbox and can be answered from it. X, LinkedIn, TikTok and Pinterest aren't covered yet, though you can still schedule to all seven.",
  },
  {
    question: "Does it include direct messages?",
    answer:
      "No. The inbox handles public comments on your posts. Everything in it is already public on the platform, and every reply you send is public too.",
  },
  {
    question: "Is the inbox included in every plan?",
    answer:
      "Yes. Every plan includes the inbox, unlimited posts and unlimited teammates. Higher plans connect more accounts; there's no inbox add-on.",
  },
  {
    question: "How quickly do comments show up?",
    answer:
      "On their own, without refreshing. New conversations land at the top of Needs reply, and an archived one reopens there if the person writes again.",
  },
  {
    question: "Who on my team can reply?",
    answer:
      "Anyone who can edit posts. Replies post publicly from the connected account, under the right comment, as if you'd opened the app yourself.",
  },
  {
    question: "What happens if a reply fails to publish?",
    answer:
      "It's marked as not published with the reason and a Retry button, and whoever wrote it gets an email, so a failure never goes unnoticed.",
  },
  {
    question: "Can I reply to comments on posts I didn't schedule in Zilfu?",
    answer:
      "Yes. The inbox reads comments on your published posts from the connected account, whether or not they were scheduled here.",
  },
  {
    question: "Do I need to reconnect my accounts?",
    answer:
      "Only if you connected them before comment access existed. The Accounts page tells you if so, and reconnecting takes a few seconds and costs nothing against your plan.",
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
          { "@type": "ListItem", position: 2, name: "Inbox", item: url },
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
function unsplash(id: string, width: number) {
  return `https://images.unsplash.com/photo-${id}?w=${width}&q=70&auto=format&fit=crop`;
}

const brand = "1771523351104-03d9c2cc347c";

const post = "1764072396689-953cc059db86";

const networks = { instagram: FaInstagram, facebook: FaFacebookF, threads: FaThreads };

type Network = keyof typeof networks;

const conversations: {
  name: string;
  face: string;
  on: Network;
  text: string;
  when: string;
  open?: boolean;
}[] = [
  {
    name: "ana.ribeiro",
    face: "1438761681033-6461ffad8d80",
    on: "instagram",
    text: "Do you ship to Lisbon? The green one is perfect 😍",
    when: "4m",
    open: true,
  },
  {
    name: "Tom Hayes",
    face: "1500648767791-00dcc994a43e",
    on: "facebook",
    text: "Are you open on Monday? Want to pick up an order.",
    when: "22m",
  },
  {
    name: "jules.makes",
    face: "1534528741775-53994a69daeb",
    on: "threads",
    text: "Which glaze is this? Asking for my own kiln 👀",
    when: "1h",
  },
  {
    name: "maya.ceramics",
    face: "1494790108377-be9c29b29330",
    on: "instagram",
    text: "Is the class on Saturday for beginners too?",
    when: "3h",
  },
  {
    name: "Daniel Ortiz",
    face: "1507003211169-0a1dd7228f2d",
    on: "facebook",
    text: "Got my mugs today, they're even better in person!",
    when: "Yesterday",
  },
  {
    name: "Priya Shah",
    face: "1517841905240-472988babdf9",
    on: "facebook",
    text: "Do you do custom orders for weddings?",
    when: "Yesterday",
  },
  {
    name: "leo.builds",
    face: "1506794778202-cad84cf45f1d",
    on: "threads",
    text: "That kiln setup is unreal. What temperature do you fire at?",
    when: "Mon",
  },
  {
    name: "sofia.home",
    face: "1544005313-94ddf0286df2",
    on: "instagram",
    text: "Will the speckled bowls come back in stock?",
    when: "Mon",
  },
];

const alsoOnPost = [
  {
    name: "maya.ceramics",
    face: "1494790108377-be9c29b29330",
    text: "The glaze on the third one 🤍",
    when: "Today 9:41",
  },
  {
    name: "leo.builds",
    face: "1506794778202-cad84cf45f1d",
    text: "Twelve pieces in one firing is wild",
    when: "Today 9:30",
  },
  {
    name: "sofia.home",
    face: "1544005313-94ddf0286df2",
    text: "Saving this for my birthday list",
    when: "Today 9:12",
  },
];

function Face({ id, className }: { id: string; className?: string }) {
  return (
    <img
      src={unsplash(id, 96)}
      alt=""
      loading="lazy"
      className={cn("size-8 shrink-0 rounded-full bg-muted object-cover", className)}
    />
  );
}

function NetworkBadge({ on }: { on: Network }) {
  const Icon = networks[on];

  return (
    <span className="absolute -right-0.5 -bottom-0.5 grid size-4 place-items-center rounded-full border bg-background">
      <Icon className="size-2.5" />
    </span>
  );
}

function ConversationList() {
  return (
    <div className="rounded-xl border bg-muted/20">
      <div className="flex gap-1 border-b p-2 text-xs">
        <span className="flex items-center gap-1.5 rounded-lg bg-background px-2.5 py-1.5 font-medium shadow-sm">
          Needs reply
          <span className="rounded-full bg-primary px-1.5 text-[10px] text-primary-foreground tabular-nums">
            3
          </span>
        </span>
        <span className="px-2.5 py-1.5 text-muted-foreground">All open</span>
        <span className="hidden px-2.5 py-1.5 text-muted-foreground sm:inline">Archived</span>
      </div>
      <ul>
        {conversations.map((conversation) => {
          return (
            <li
              key={conversation.name}
              className={cn(
                "flex gap-3 border-b px-3 py-3 last:border-b-0",
                conversation.open && "bg-primary/10",
              )}
            >
              <span className="relative">
                <Face id={conversation.face} />
                <NetworkBadge on={conversation.on} />
              </span>
              <div className="min-w-0 flex-1">
                <p className="flex items-baseline gap-2 text-xs">
                  <span className="font-medium">{conversation.name}</span>
                  <span className="ml-auto shrink-0 text-[10px] text-muted-foreground">
                    {conversation.when}
                  </span>
                </p>
                <p className="mt-0.5 truncate text-xs text-muted-foreground">{conversation.text}</p>
              </div>
            </li>
          );
        })}
      </ul>
    </div>
  );
}

function Conversation() {
  return (
    <div className="flex h-full flex-col rounded-xl border bg-muted/20 p-4">
      <div className="flex items-center gap-3 rounded-lg border bg-background p-2">
        <img
          src={unsplash(post, 160)}
          alt=""
          loading="lazy"
          className="size-10 shrink-0 rounded-md object-cover"
        />
        <div className="min-w-0">
          <p className="flex items-center gap-1.5 text-[11px] text-muted-foreground">
            <FaInstagram className="size-3" />
            Comment on your post · lumenstudio
          </p>
          <p className="truncate text-xs">
            The spring line is live ✨ Twelve pieces, all made by hand.
          </p>
        </div>
        <span className="ml-auto hidden shrink-0 items-center gap-1.5 rounded-lg border px-2 py-1 text-[11px] text-muted-foreground sm:flex">
          <Archive className="size-3" />
          Archive
        </span>
      </div>

      <ol className="mt-5 grid gap-4">
        <li className="flex gap-3">
          <Face id={conversations[0].face} />
          <div className="min-w-0">
            <p className="flex items-baseline gap-2 text-xs">
              <span className="font-medium">ana.ribeiro</span>
              <span className="text-[10px] text-muted-foreground">Today 10:14</span>
            </p>
            <p className="mt-1 text-xs leading-5 text-foreground/85">
              Do you ship to Lisbon? The green one is perfect 😍
            </p>
          </div>
        </li>
        <li className="ml-11 flex gap-3 border-l-2 border-primary/40 pl-3">
          <Face id={brand} className="size-7" />
          <div className="min-w-0">
            <p className="flex items-baseline gap-2 text-xs">
              <span className="font-medium">lumenstudio</span>
              <span className="text-[10px] text-muted-foreground">Today 10:16 · sent by Maya</span>
            </p>
            <p className="mt-1 text-xs leading-5 text-foreground/85">
              We do! Shipping to Portugal takes 3 to 5 days. The green one has two left 💚
            </p>
          </div>
        </li>
        <li className="flex gap-3">
          <Face id={conversations[0].face} />
          <div className="min-w-0">
            <p className="flex items-baseline gap-2 text-xs">
              <span className="font-medium">ana.ribeiro</span>
              <span className="text-[10px] text-muted-foreground">Today 10:18</span>
            </p>
            <p className="mt-1 text-xs leading-5 text-foreground/85">Amazing, ordering now!</p>
          </div>
        </li>
      </ol>

      <div className="pt-5">
        <div className="rounded-xl border border-primary bg-background p-3 ring-2 ring-primary/20">
          <p className="text-xs leading-5 text-foreground/85">
            Thank you Ana! Use SPRING10 for 10% off 💚
            <span className="ml-px inline-block h-3.5 w-px translate-y-0.5 animate-pulse bg-primary motion-reduce:animate-none" />
          </p>
          <div className="mt-3 flex items-center gap-2">
            <span className="flex items-center gap-1.5 text-[11px] text-muted-foreground">
              <Face id={brand} className="size-4" />
              Replying publicly as @lumenstudio on Instagram
            </span>
            <span className="relative ml-auto flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground">
              <Send className="size-3" />
              Reply publicly
              <MousePointer2 className="absolute -right-2 -bottom-4 size-5 fill-foreground text-background drop-shadow-lg" />
            </span>
          </div>
        </div>
      </div>

      <div className="mt-6">
        <p className="text-[11px] text-muted-foreground">Also on this post</p>
        <ol className="mt-3 grid gap-3.5">
          {alsoOnPost.map((comment) => {
            return (
              <li key={comment.name} className="flex gap-3">
                <Face id={comment.face} className="size-7" />
                <div className="min-w-0">
                  <p className="flex items-baseline gap-2 text-xs">
                    <span className="font-medium">{comment.name}</span>
                    <span className="text-[10px] text-muted-foreground">{comment.when}</span>
                  </p>
                  <p className="mt-0.5 text-xs leading-5 text-foreground/85">{comment.text}</p>
                </div>
              </li>
            );
          })}
        </ol>
      </div>
    </div>
  );
}

function AppPreview() {
  return (
    <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3" aria-hidden>
      <div className="max-h-[32rem] overflow-hidden rounded-2xl border bg-background mask-b-from-65% p-4 text-left sm:max-h-[35rem] sm:p-5">
        <div className="grid items-start gap-2.5 md:grid-cols-5">
          <div className="md:col-span-2">
            <ConversationList />
          </div>
          <div className="max-md:hidden md:col-span-3">
            <Conversation />
          </div>
        </div>
      </div>
    </div>
  );
}

const chores: { when: string; now: React.ReactNode; before: string }[] = [
  {
    when: "Buying questions",
    before: "Finding “do you ship here?” a week too late.",
    now: "Every comment lands in one queue, the day it's posted.",
  },
  {
    when: "Three apps",
    before: "Checking Instagram, then Facebook, then Threads.",
    now: "All three in one inbox, right next to your calendar.",
  },
  {
    when: "Context",
    before: "Hunting for which post they mean.",
    now: "The post is right there.",
  },
  {
    when: "Inbox zero",
    before: "A notifications feed that never ends.",
    now: "Needs reply empties as you answer.",
  },
  {
    when: "The team",
    before: "Waiting for the one person with the login.",
    now: "Anyone who edits posts can reply.",
  },
  {
    when: "Failed replies",
    before: "A reply that quietly never posted.",
    now: "You get the reason and a retry.",
  },
  {
    when: "The bill",
    before: "Paying for a separate social inbox tool.",
    now: "Included on every plan, no per-seat price.",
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
            <Inbox className="size-4" aria-hidden />
            Inbox
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Your next customer <span className="text-muted-foreground">is in the comments.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Every comment from Threads, Instagram and Facebook lands in one inbox, next to the
            calendar you schedule from, so buying questions get answered while they still matter.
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
              One queue. <span className="text-muted-foreground">Every reply.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Cross out the app-hopping. Keep the customers.
            </p>
          </div>
          <ChoreGrid />
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Before you <span className="text-muted-foreground">open the inbox.</span>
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
