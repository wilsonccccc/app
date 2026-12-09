import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowRight,
  Bookmark,
  Check,
  ChevronDown,
  Clock,
  Heart,
  Link as LinkIcon,
  MessageCircle,
  Plus,
  Send,
} from "lucide-react";
import { FaFacebookF, FaInstagram, FaThreads } from "react-icons/fa6";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Schedule a First Comment on Instagram, Facebook and Threads | Zilfu";

const description =
  "Write the comment with your post and Zilfu posts it for you, 5 minutes to 2 hours after the post goes live. Keep links and hashtags out of the caption. Every plan.";

const url = `${siteOrigin}/features/first-comment`;

const image = openGraphImage("/features/first-comment");

const faq = [
  {
    question: "What is a scheduled first comment?",
    answer:
      "A comment you write in advance that Zilfu posts on your own post for you. You add it while scheduling, pick when it should appear, and never have to come back to paste the link yourself.",
  },
  {
    question: "Which networks support it?",
    answer:
      "Instagram, Facebook and Threads. On Threads the comment goes up as a reply to your post.",
  },
  {
    question: "Why put my link in a comment instead of the caption?",
    answer:
      "Feeds tend to favour posts that keep people in the app and can hold back ones that send them away. A link-free caption reads as native content, while your call to action still sits at the top of the comments.",
  },
  {
    question: "When does the comment post?",
    answer:
      "Between 5 minutes and 2 hours after your post goes live, whichever you pick. The delay counts from the moment the post actually publishes, not when it was queued.",
  },
  {
    question: "Can I edit or cancel it after scheduling?",
    answer:
      "Yes. Change the text or the timing, or cancel it, any time before it goes out, even after the post itself has published.",
  },
  {
    question: "What happens if my post doesn't go out?",
    answer: "The comment is skipped. It's tied to its post and never goes up without it.",
  },
  {
    question: "Can I add a comment to a post I already scheduled?",
    answer:
      "Yes. Open the scheduled post and add a follow-up comment, or change the one that's there.",
  },
  {
    question: "Is it included in my plan?",
    answer: "Yes. Scheduled comments are on every plan, starting at $19/month.",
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
          { "@type": "ListItem", position: 2, name: "First comment", item: url },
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

const photos = {
  avatar: "1771523351104-03d9c2cc347c",
  post: "1764072396689-953cc059db86",
  fan: "1494790108377-be9c29b29330",
};

const caption =
  "The spring line is live ✨ Twelve pieces, all made by hand. Link in the comments 👇";

function Avatar({ size = "size-8" }: { size?: string }) {
  return (
    <img
      src={unsplash(photos.avatar, 96)}
      alt=""
      loading="lazy"
      className={cn("shrink-0 rounded-full object-cover", size)}
    />
  );
}

function Composer() {
  return (
    <div className="grid content-start gap-2.5">
      <div className="rounded-xl border bg-muted/20 p-4">
        <div className="flex items-center gap-2">
          <p className="text-[11px] text-muted-foreground">Post</p>
          <span className="ml-auto flex items-center gap-1.5 text-muted-foreground">
            <FaInstagram className="size-3.5" />
            <FaFacebookF className="size-3.5" />
            <FaThreads className="size-3.5" />
          </span>
        </div>
        <div className="mt-3 flex gap-3">
          <p className="flex-1 text-sm leading-6">{caption}</p>
          <img
            src={unsplash(photos.post, 200)}
            alt=""
            loading="lazy"
            className="size-16 shrink-0 rounded-lg object-cover"
          />
        </div>
        <p className="mt-3 flex items-center gap-1.5 text-[11px] text-muted-foreground">
          <Check className="size-3 text-primary" />
          No link in the caption
        </p>
      </div>

      <div className="rounded-xl border border-primary/40 bg-primary/5 p-4">
        <p className="flex items-center gap-1.5 text-[11px] text-muted-foreground">
          <MessageCircle className="size-3.5 text-primary" />
          Follow-up comment
        </p>
        <div className="mt-3 rounded-lg border border-primary bg-background px-3 py-2.5 text-sm ring-2 ring-primary/20">
          Shop the whole drop here 🛍️ <span className="text-primary">lumenstudio.co/spring</span>
          <span className="ml-px inline-block h-4 w-px translate-y-0.5 animate-pulse bg-primary motion-reduce:animate-none" />
        </div>
        <div className="mt-3 flex flex-wrap items-center gap-2">
          <span className="flex items-center gap-2 rounded-lg border bg-background px-3 py-1.5 text-xs">
            <Clock className="size-3.5 text-muted-foreground" />
            45 minutes after
            <ChevronDown className="size-3.5 text-muted-foreground" />
          </span>
          <span className="text-[11px] text-muted-foreground">
            counted from when the post goes live
          </span>
        </div>
      </div>

      <div className="flex items-center gap-2 rounded-xl border bg-muted/20 p-3">
        <span className="text-xs text-muted-foreground">Thu 9:00</span>
        <span className="ml-auto rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground">
          Schedule post + comment
        </span>
      </div>

      <div className="rounded-xl border bg-muted/20 p-4">
        <ol className="flex items-center gap-3 text-xs">
          <li className="flex items-center gap-2">
            <span className="grid size-7 place-items-center rounded-full border bg-background">
              <Send className="size-3.5 text-muted-foreground" />
            </span>
            <span>
              <span className="block font-medium tabular-nums">9:00</span>
              <span className="text-[11px] text-muted-foreground">Post goes live</span>
            </span>
          </li>
          <li className="flex flex-1 items-center gap-2" aria-hidden>
            <span className="h-px flex-1 border-t border-dashed border-primary/60" />
            <span className="rounded-full bg-primary/15 px-2 py-0.5 text-[10px] font-medium text-primary tabular-nums">
              +45 min
            </span>
            <span className="h-px flex-1 border-t border-dashed border-primary/60" />
          </li>
          <li className="flex items-center gap-2">
            <span className="grid size-7 place-items-center rounded-full bg-primary text-primary-foreground">
              <MessageCircle className="size-3.5" />
            </span>
            <span>
              <span className="block font-medium tabular-nums">9:45</span>
              <span className="text-[11px] text-muted-foreground">Comment posts itself</span>
            </span>
          </li>
        </ol>
      </div>
    </div>
  );
}

// An Instagram-style post, drawn as it looks once both pieces are live.
function LivePost() {
  return (
    <div className="h-full rounded-xl border bg-muted/20 p-4">
      <div className="flex items-center gap-2.5">
        <Avatar />
        <div className="min-w-0">
          <p className="text-xs font-medium">lumenstudio</p>
          <p className="text-[11px] text-muted-foreground">Thu 9:00</p>
        </div>
        <span className="ml-auto flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px]">
          <span className="size-1.5 rounded-full bg-primary" />
          Live
        </span>
      </div>
      <img
        src={unsplash(photos.post, 640)}
        alt=""
        loading="lazy"
        className="mt-3 aspect-4/3 w-full rounded-lg object-cover"
      />
      <div className="mt-3 flex gap-3.5 text-muted-foreground">
        <Heart className="size-4" />
        <MessageCircle className="size-4" />
        <Send className="size-4" />
        <Bookmark className="ml-auto size-4" />
      </div>
      <p className="mt-2.5 text-xs leading-5">
        <span className="font-medium">lumenstudio</span>{" "}
        <span className="text-foreground/85">{caption}</span>
      </p>

      <div className="mt-3 flex gap-2.5 rounded-xl border border-primary/40 bg-primary/5 p-2.5">
        <Avatar size="size-6" />
        <div className="min-w-0">
          <p className="text-xs leading-5">
            <span className="font-medium">lumenstudio</span> Shop the whole drop here 🛍️{" "}
            <span className="inline-flex items-center gap-1 text-primary">
              <LinkIcon className="size-3" />
              lumenstudio.co/spring
            </span>
          </p>
          <p className="mt-0.5 flex items-center gap-1 text-[10px] text-primary">
            <Check className="size-3" />
            Posted automatically · 9:45
          </p>
        </div>
      </div>
      <div className="mt-2.5 flex gap-2.5 px-2.5">
        <img
          src={unsplash(photos.fan, 96)}
          alt=""
          loading="lazy"
          className="size-6 shrink-0 rounded-full object-cover"
        />
        <p className="text-xs leading-5 text-foreground/85">
          <span className="font-medium text-foreground">maya.makes</span> Just ordered the green one
          😍
        </p>
      </div>
    </div>
  );
}

function AppPreview() {
  return (
    <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3" aria-hidden>
      <div className="max-h-[34rem] overflow-hidden rounded-2xl border bg-background mask-b-from-80% p-4 text-left sm:max-h-[38rem] sm:p-5">
        <div className="grid gap-2.5 md:grid-cols-5">
          <div className="md:col-span-3">
            <Composer />
          </div>
          <div className="max-md:hidden md:col-span-2">
            <LivePost />
          </div>
        </div>
      </div>
    </div>
  );
}

const chores: { when: string; now: React.ReactNode; before: string }[] = [
  {
    when: "The link",
    before: "Putting the link in the caption and losing reach.",
    now: "The link goes in the first comment instead.",
  },
  {
    when: "The alarm",
    before: "Setting an alarm to comment the second it posts.",
    now: "Write the comment with the post. It posts itself, 5 minutes to 2 hours later.",
  },
  {
    when: "Hashtags",
    before: "A wall of hashtags under your caption.",
    now: "Hashtags live in the comment.",
  },
  {
    when: "Timing",
    before: "Guessing when the post actually went live.",
    now: "The delay starts when it publishes.",
  },
  {
    when: "Typos",
    before: "Deleting a comment to fix one word.",
    now: "Edit or cancel it until it posts.",
  },
  {
    when: "Failed posts",
    before: "A comment left on a post that never went out.",
    now: "No post, no comment.",
  },
  {
    when: "The bill",
    before: "Paying for a second tool just to comment.",
    now: "Included on every plan, in the same composer.",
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
            <MessageCircle className="size-4" aria-hidden />
            First comment
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Link in the comments. <span className="text-muted-foreground">Posted for you.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Write the comment with your post and Zilfu drops it under the post once it's live, on
            Instagram, Facebook and Threads. Clean caption, link one tap away, no alarm.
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
              Clean caption. <span className="text-muted-foreground">Link still there.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Cross out the comment chores. Keep the click.
            </p>
          </div>
          <ChoreGrid />
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Before you <span className="text-muted-foreground">drop the link.</span>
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
