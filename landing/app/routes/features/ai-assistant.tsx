import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import { ArrowRight, ArrowUp, Check, ChevronDown, Plus, Sparkles } from "lucide-react";
import { FaInstagram } from "react-icons/fa6";
import { SiClaude } from "react-icons/si";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Connect Claude and Other AI Assistants to Your Social Scheduler | Zilfu";

const description =
  "Plug Claude, Cursor, Codex or any MCP assistant into Zilfu and let it plan, draft and schedule posts from your own analytics and posting slots. Every plan.";

const url = `${siteOrigin}/features/ai-assistant`;

const image = openGraphImage("/features/ai-assistant");

const faq = [
  {
    question: "What is the AI assistant connection?",
    answer:
      "Zilfu runs an MCP server, so AI assistants like Claude, Cursor or Codex can work inside your workspace: read your accounts and numbers, and create posts for you.",
  },
  {
    question: "Does Zilfu have its own AI writer?",
    answer:
      "No. Zilfu doesn't write posts itself. You bring the assistant you already use, and it works with your real accounts, slots and analytics.",
  },
  {
    question: "What can the assistant do?",
    answer:
      "Create posts as drafts, scheduled or published straight away, to several accounts at once; hand you a link to upload media; set up or remove posting slots; look up posts and their status; and read account analytics to see what's working.",
  },
  {
    question: "How do I connect it?",
    answer:
      "In Claude, add Zilfu as a connector and sign in. Other clients use the key from Settings → AI agents, which has copy-paste setup for each. The same key works for the API and the CLI.",
  },
  {
    question: "Is it safe?",
    answer:
      "It can never do more than you can. Every action is checked against your permissions, posts from someone without publish rights go to approval, and you can revoke the key at any time.",
  },
  {
    question: "Which plans include it?",
    answer: "Every plan, starting at $19/month.",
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
          { "@type": "ListItem", position: 2, name: "AI assistant", item: url },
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
  shelf: "1764072396689-953cc059db86",
  bowls: "1771523351104-03d9c2cc347c",
  studio: "1721328004336-c19ee38adcd1",
};

const created = [
  {
    when: "Tue 18:00",
    text: "Two glazes, one winner. You picked it, now it's in the shop 💚",
    photo: photos.shelf,
  },
  {
    when: "Thu 9:00",
    text: "Vote again: which colour should the summer mugs come in? 👇",
    photo: photos.bowls,
  },
  {
    when: "Sat 12:30",
    text: "Open studio from 10. Bring a friend, leave with a bowl.",
    photo: photos.studio,
  },
];

function AssistantMark({ className }: { className?: string }) {
  return (
    <span
      className={cn(
        "grid size-8 shrink-0 place-items-center rounded-full bg-linear-135 from-primary to-[#8b5cf6] text-white",
        className,
      )}
    >
      <Sparkles className="size-4" />
    </span>
  );
}

function PostCard({ post, className }: { post: (typeof created)[number]; className?: string }) {
  return (
    <li
      className={cn(
        "relative overflow-hidden rounded-2xl border border-primary/40 shadow-[0_0_40px_-12px] shadow-primary/60",
        className,
      )}
    >
      <img
        src={unsplash(post.photo, 480)}
        alt=""
        loading="lazy"
        className="aspect-4/5 w-full object-cover"
      />
      <div className="absolute inset-x-0 top-0 flex items-center justify-between p-2.5">
        <span className="flex items-center gap-1.5 rounded-full bg-black/55 px-2 py-1 text-[11px] font-medium text-white backdrop-blur">
          <FaInstagram className="size-3" />
          {post.when}
        </span>
        <span className="grid size-6 place-items-center rounded-full bg-primary text-primary-foreground">
          <Check className="size-3.5" />
        </span>
      </div>
      <p className="absolute inset-x-0 bottom-0 bg-linear-to-t from-black/85 via-black/50 to-transparent p-3 pt-10 text-xs leading-5 text-white">
        {post.text}
      </p>
    </li>
  );
}

function AppPreview() {
  return (
    <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3" aria-hidden>
      <div className="max-h-[38rem] overflow-hidden rounded-2xl border bg-background bg-[radial-gradient(ellipse_at_top,color-mix(in_oklab,var(--color-primary)_16%,transparent),transparent_65%)] mask-b-from-80% px-4 pt-6 pb-4 text-left sm:max-h-[42rem] sm:px-8 sm:pt-8">
        <div className="mx-auto max-w-3xl">
          <div className="ml-auto w-fit max-w-[85%] rounded-2xl rounded-br-sm bg-muted px-4 py-3 text-sm leading-6">
            Which Instagram post did best last month? Plan three more like it in this week's open
            slots.
          </div>

          <div className="mt-6 flex gap-3">
            <AssistantMark />
            <div className="min-w-0 flex-1">
              <p className="text-sm leading-6 text-foreground/90">
                Your glaze vote won last month:{" "}
                <span className="font-semibold text-foreground">18.4k views</span>, about{" "}
                <span className="font-semibold text-foreground">3×</span> your average. I scheduled
                three more in the same spirit into your open slots.
              </p>
              <ul className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                {created.map((post, index) => {
                  return (
                    <PostCard
                      key={post.when}
                      post={post}
                      className={cn(index > 1 && "hidden sm:block")}
                    />
                  );
                })}
              </ul>
            </div>
          </div>

          <div className="mt-6 flex items-center gap-2 rounded-2xl border bg-background p-2 pl-4">
            <span className="flex-1 text-sm text-muted-foreground">Ask a follow-up…</span>
            <span className="flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs">
              <SiClaude className="size-3.5 text-[#d97757]" />
              Claude
              <ChevronDown className="size-3 text-muted-foreground" />
            </span>
            <span className="grid size-8 place-items-center rounded-full bg-primary text-primary-foreground">
              <ArrowUp className="size-4" />
            </span>
          </div>
        </div>
      </div>
    </div>
  );
}

const chores: { when: string; now: React.ReactNode; before: string }[] = [
  {
    when: "Planning",
    before: "Copying AI drafts into your scheduler one by one.",
    now: "Ask your assistant. The posts land in Zilfu.",
  },
  {
    when: "Your numbers",
    before: "Pasting analytics into a chat so the AI can see them.",
    now: "It reads your analytics itself and plans around what worked.",
  },
  {
    when: "Timing",
    before: "Telling it every posting time.",
    now: "It knows your slots.",
  },
  {
    when: "Access",
    before: "Handing a bot your password.",
    now: "A key you can revoke any time.",
  },
  {
    when: "Approvals",
    before: "An AI posting things nobody checked.",
    now: "No publish rights, no publishing. It goes to approval.",
  },
  {
    when: "Setup",
    before: "Wiring up an integration for a day.",
    now: "Paste one line, or sign in from Claude.",
  },
  {
    when: "Your tools",
    before: "Learning a new AI writer inside every app.",
    now: "Use the assistant you already have: Claude, Cursor, Codex and more.",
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
        <Link to="/docs/mcp-connecting">Connect your assistant</Link>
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
            <Sparkles className="size-4" aria-hidden />
            AI assistant
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Ask for a week of posts.{" "}
            <span className="text-muted-foreground">Get a week of posts.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Plug Claude, Cursor, Codex or any MCP assistant into Zilfu. It reads what worked, finds
            your open slots and schedules the posts, within your own permissions.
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
              Your assistant. <span className="text-muted-foreground">Your scheduler.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Cross out the copy and paste. Keep the ideas.
            </p>
          </div>
          <ChoreGrid />
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Before you <span className="text-muted-foreground">plug it in.</span>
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
