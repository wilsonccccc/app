import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowRight,
  CalendarClock,
  Check,
  CircleCheck,
  MousePointer2,
  Plus,
  RotateCcw,
} from "lucide-react";
import { FaInstagram } from "react-icons/fa6";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Social Media Approval Workflow for Clients and Teams | Zilfu";

const description =
  "Send posts for sign-off, let clients approve or comment right on the post, and publish at the planned time once approved. Unlimited free reviewers on every plan.";

const url = `${siteOrigin}/features/approvals`;

const image = openGraphImage("/features/approvals");

const faq = [
  {
    question: "Which plans include approvals?",
    answer:
      "Every plan. Pro, Business and Scale all include the full approval workflow and unlimited reviewers, starting at $19/month.",
  },
  {
    question: "Can clients approve posts without editing access?",
    answer:
      "Yes. Invite a client with only the approve permission. They can review, approve, request changes and comment, but can't write, publish, connect accounts or change settings.",
  },
  {
    question: "Do reviewers cost extra?",
    answer:
      "No. Every plan includes unlimited team members, so bringing a client in to review never changes the price.",
  },
  {
    question: "What happens when a post is approved?",
    answer:
      "It's scheduled, or published straight away, exactly as the author planned, and the author gets an email saying it was approved.",
  },
  {
    question: "What does “request changes” do?",
    answer:
      "It sends the post back to draft with a note on what to fix. The author edits it and sends it for review again, and every round is kept on the post.",
  },
  {
    question: "Can the author edit a post while it's pending?",
    answer:
      "Yes. The author can withdraw it from review at any time, keep editing, and send it again. No approver is needed to unlock it.",
  },
  {
    question: "What if one post goes to several accounts?",
    answer:
      "Each account's version is reviewed on its own, so you can approve Instagram now and send LinkedIn back for edits.",
  },
  {
    question: "Do people who can publish have to go through review?",
    answer:
      "No. Anyone with publish rights posts directly. They can still send a single post for review when they want a second pair of eyes.",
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
          { "@type": "ListItem", position: 2, name: "Approvals", item: url },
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

const photo = "1764072396689-953cc059db86";

const people = {
  maya: { name: "Maya", role: "Author", face: "1494790108377-be9c29b29330" },
  daniel: { name: "Daniel", role: "Client", face: "1507003211169-0a1dd7228f2d" },
};

function Face({ person, className }: { person: keyof typeof people; className?: string }) {
  return (
    <img
      src={unsplash(people[person].face, 96)}
      alt=""
      loading="lazy"
      className={cn(
        "size-8 shrink-0 rounded-full bg-muted object-cover ring-2 ring-background",
        className,
      )}
    />
  );
}

function Bubble({
  person,
  mine = false,
  className,
  children,
}: {
  person: keyof typeof people;
  mine?: boolean;
  className?: string;
  children: React.ReactNode;
}) {
  return (
    <div className={cn("flex w-64 items-end gap-2.5", mine && "flex-row-reverse", className)}>
      <Face person={person} />
      <div
        className={cn(
          "rounded-2xl px-3.5 py-2.5 shadow-xl shadow-black/40",
          mine
            ? "rounded-br-sm border border-primary/30 bg-[color-mix(in_oklab,var(--color-primary)_14%,var(--color-background))]"
            : "rounded-bl-sm border bg-background",
        )}
      >
        <p className="text-[11px] text-muted-foreground">
          <span className="font-medium text-foreground">{people[person].name}</span>{" "}
          {people[person].role}
        </p>
        <p className="mt-0.5 text-xs leading-5">{children}</p>
      </div>
    </div>
  );
}

const chip =
  "flex w-fit items-center gap-2 rounded-full border bg-background/90 py-1.5 pr-3.5 pl-1.5 text-xs text-muted-foreground shadow-lg shadow-black/30 backdrop-blur";

function AppPreview() {
  return (
    <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3" aria-hidden>
      <div className="grid items-center justify-items-center gap-10 overflow-hidden rounded-2xl border bg-background bg-[radial-gradient(var(--color-border)_1px,transparent_1px)] bg-size-[18px_18px] px-4 py-10 text-left sm:py-14 lg:grid-cols-[1fr_auto_1fr] lg:gap-8 lg:px-8">
        <div className="hidden flex-col items-end gap-5 justify-self-end lg:flex">
          <Bubble person="maya" mine className="-rotate-2">
            Spring launch post for Thursday morning. Good to go?
          </Bubble>
          <span className={chip}>
            <Face person="maya" className="size-6 ring-0" />
            Sent for review · Mon 16:02
          </span>
        </div>

        <div className="w-full max-w-sm">
          <div className="rounded-2xl border bg-background p-4 shadow-2xl shadow-black/50">
            <div className="flex items-center gap-2.5">
              <span className="grid size-8 place-items-center rounded-full bg-foreground text-xs font-semibold text-background">
                L
              </span>
              <div className="min-w-0">
                <p className="text-xs font-medium">lumenstudio</p>
                <p className="flex items-center gap-1 text-[11px] text-muted-foreground">
                  <FaInstagram className="size-3" />
                  Instagram
                </p>
              </div>
              <span className="ml-auto flex shrink-0 items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px]">
                <span className="size-1.5 rounded-full bg-amber-400" />
                Waiting for approval
              </span>
            </div>
            <img
              src={unsplash(photo, 760)}
              alt=""
              loading="lazy"
              className="mt-3.5 aspect-4/3 w-full rounded-xl bg-muted object-cover"
            />
            <p className="mt-3.5 pb-4 text-[13px] leading-5">
              <span className="font-medium">Handmade in Athens</span>, fired in one kiln. The spring
              line is here: twelve pieces, no two the same 🌱
            </p>
          </div>

          <div className="relative mx-auto -mt-5 flex w-fit items-center gap-1.5 rounded-full border bg-background p-1.5 shadow-2xl shadow-black/60">
            <Face person="daniel" className="size-7 ring-0" />
            <span className="flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs text-muted-foreground">
              <RotateCcw className="size-3.5" />
              Request changes
            </span>
            <span className="relative flex items-center gap-1.5 rounded-full bg-primary px-4 py-1.5 text-xs font-medium text-primary-foreground shadow-[0_0_28px_-6px] shadow-primary/60">
              <Check className="size-3.5" />
              Approve
              <MousePointer2 className="absolute -right-2 -bottom-4 size-5 fill-foreground text-background drop-shadow-lg" />
            </span>
          </div>
        </div>

        <div className="hidden flex-col items-start gap-5 justify-self-start lg:flex">
          <Bubble person="daniel" className="rotate-1">
            Love it. Can the first line say “handmade in Athens”?
          </Bubble>
          <Bubble person="maya" mine className="ml-10 -rotate-1">
            Done, caption updated 👍
          </Bubble>
          <span className={chip}>
            <span className="grid size-6 place-items-center rounded-full bg-primary/15 text-primary">
              <CalendarClock className="size-3.5" />
            </span>
            Goes out Thu 9:00 once approved
          </span>
        </div>
      </div>
    </div>
  );
}

const chores: { when: string; now: React.ReactNode; before: string }[] = [
  {
    when: "Sign-off",
    before: "Emailing screenshots and waiting for a reply.",
    now: "Send it for review. It waits for a yes.",
  },
  {
    when: "The client",
    before: "Sharing your password so the client can check.",
    now: "Invite them to review. They approve, comment or send it back. Nothing else.",
  },
  {
    when: "Feedback",
    before: "Digging for notes across three email threads.",
    now: "Comments live on the post.",
  },
  {
    when: "Changes",
    before: "Rebuilding the post after one small edit.",
    now: "Send it back with a note.",
  },
  {
    when: "Timing",
    before: "Rescheduling everything once it's approved.",
    now: "It goes out at the time you planned.",
  },
  {
    when: "Status",
    before: "Writing “any update?” emails.",
    now: "Everyone's emailed when it moves.",
  },
  {
    when: "Seats",
    before: "Paying for a seat so a client can click approve.",
    now: "Reviewers are free, unlimited, on every plan.",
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
            <CircleCheck className="size-4" aria-hidden />
            Approvals
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Get the yes. <span className="text-muted-foreground">Skip the email chain.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Send posts for sign-off, let clients approve or comment right on the post, and approved
            posts go out at the time you planned. Reviewers are free on every plan.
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
              Fewer emails. <span className="text-muted-foreground">Faster yes.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Cross out the back-and-forth. Keep the sign-off.
            </p>
          </div>
          <ChoreGrid />
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Before you <span className="text-muted-foreground">invite a client.</span>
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
