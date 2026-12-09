import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowRight,
  CalendarDays,
  ChartNoAxesColumn,
  CircleCheck,
  Code,
  Eye,
  Inbox,
  Layers,
  LayoutGrid,
  Link as LinkIcon,
  MapPin,
  MessageSquare,
  Minus,
  Plus,
  Store,
  UserRound,
  Users,
} from "lucide-react";
import { useState } from "react";
import type { IconType } from "react-icons";
import {
  FaFacebookF,
  FaInstagram,
  FaLinkedinIn,
  FaPinterestP,
  FaThreads,
  FaTiktok,
  FaXTwitter,
} from "react-icons/fa6";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Social Media Scheduler for Businesses with Multiple Accounts | Zilfu";

const description =
  "Manage every store, location and brand profile in one place. Schedule across multiple Instagram, Facebook and TikTok accounts, add colleagues free, and give the owner sign-off. From $19/mo.";

const url = `${siteOrigin}/for/business`;

const image = openGraphImage("/for/business");

const faq = [
  {
    question: "Can I schedule to multiple Instagram or Facebook accounts?",
    answer:
      "Yes. A workspace holds as many accounts per network as you connect: multiple Instagram, Facebook or TikTok profiles, scheduled side by side. There are no per-network limits; your plan caps only the total number of connected accounts.",
  },
  {
    question: "Can a colleague help without paying for a seat?",
    answer:
      "Yes. Every plan includes unlimited team members. Invite a colleague or store manager to schedule alongside you at no extra cost, and nobody has to share a password.",
  },
  {
    question: "Can the owner see the schedule without editing it?",
    answer:
      "Yes. Invite them with Approve posts ticked and nothing else: they see the schedule and analytics and sign off on what is queued, while billing stays hidden. They cannot create, edit, publish or delete a post.",
  },
  {
    question: "Can leadership approve posts before they go live?",
    answer:
      "Yes. Send a post for sign-off and it waits in a Pending state until an approver accepts it or requests changes with a note. Approvals are included on every plan.",
  },
  {
    question: "How much does Zilfu cost?",
    answer:
      "Pro is $19/month for 10 connected accounts, Business is $79/month for 100, and Scale is $179/month for 300. Every plan includes unlimited team members and posts.",
  },
  {
    question: "I run several locations. Does that work?",
    answer:
      "Yes. Connect each location's accounts in one workspace, or split them across separate workspaces (unlimited on every plan) and manage them all from one login.",
  },
  {
    question: "Which networks can I schedule to?",
    answer: "Instagram, TikTok, LinkedIn, Threads, Pinterest, Facebook, and X.",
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
          { "@type": "ListItem", position: 2, name: "For business", item: url },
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

const link = "underline decoration-muted-foreground/40 underline-offset-4 hover:text-foreground";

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
        <a href="#count">Count your accounts</a>
      </Button>
    </div>
  );
}

// A drawn diagram, not a screenshot: the scattered profiles a business keeps
// separate logins for, converging on one workspace.
const handles: { icon: IconType; name: string }[] = [
  { icon: FaInstagram, name: "@atlas.downtown" },
  { icon: FaInstagram, name: "@atlas.harbor" },
  { icon: FaFacebookF, name: "Atlas Coffee Downtown" },
  { icon: FaFacebookF, name: "Atlas Coffee Harbor" },
  { icon: FaTiktok, name: "@atlascoffee" },
];

function Converge() {
  return (
    <figure
      className="mx-auto flex max-w-3xl flex-col items-center gap-4 sm:flex-row sm:items-stretch sm:gap-0"
      aria-hidden
    >
      <ul className="grid w-full max-w-xs shrink-0 grid-rows-5 sm:w-64">
        {handles.map((handle) => {
          const Icon = handle.icon;

          return (
            <li key={handle.name} className="py-1">
              <span className="flex items-center gap-2.5 rounded-full border bg-background py-1.5 pr-4 pl-1.5 text-left text-sm">
                <span className="grid size-7 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground">
                  <Icon className="size-3.5" />
                </span>
                <span className="truncate">{handle.name}</span>
              </span>
            </li>
          );
        })}
      </ul>

      <svg
        viewBox="0 0 100 100"
        preserveAspectRatio="none"
        className="hidden min-h-full flex-1 text-border sm:block"
        fill="none"
        stroke="currentColor"
        strokeWidth="1.5"
      >
        {[10, 30, 50, 70, 90].map((y) => {
          return (
            <path key={y} d={`M0 ${y} C55 ${y} 45 50 100 50`} vectorEffect="non-scaling-stroke" />
          );
        })}
      </svg>

      <ArrowRight className="size-5 rotate-90 text-muted-foreground sm:hidden" />

      <div className="flex shrink-0 items-center self-center">
        <div className="rounded-3xl border bg-background p-5 text-left shadow-sm">
          <span className="grid size-11 place-items-center rounded-xl bg-primary text-primary-foreground">
            <Store className="size-5" />
          </span>
          <p className="mt-4 font-medium">Atlas Coffee</p>
          <p className="text-sm text-muted-foreground">5 accounts · 1 workspace</p>
          <p className="mt-3 flex gap-1.5">
            {[FaInstagram, FaFacebookF, FaTiktok].map((Icon, index) => {
              return (
                <span
                  key={index}
                  className="grid size-7 place-items-center rounded-lg bg-primary/10 text-primary"
                >
                  <Icon className="size-3.5" />
                </span>
              );
            })}
          </p>
        </div>
      </div>
    </figure>
  );
}

const pains = [
  "Each of our accounts is separate. I'm managing five profiles across three networks.",
  "I want a colleague to help schedule without a seat fee or sharing passwords.",
  "The owner wants to see the plan and sign off, but not touch the accounts.",
  "Enterprise tools are overkill and overpriced for a team our size.",
];

// Mirrors Plan::accountLimit() and Plan::monthlyPriceCents() in app/.
const plans = [
  { name: "Pro", limit: 10, price: 19 },
  { name: "Business", limit: 100, price: 79 },
  { name: "Scale", limit: 300, price: 179 },
];

const networks: { name: string; icon: IconType; start: number }[] = [
  { name: "Instagram", icon: FaInstagram, start: 2 },
  { name: "Facebook", icon: FaFacebookF, start: 2 },
  { name: "TikTok", icon: FaTiktok, start: 1 },
  { name: "LinkedIn", icon: FaLinkedinIn, start: 0 },
  { name: "Pinterest", icon: FaPinterestP, start: 0 },
  { name: "Threads", icon: FaThreads, start: 0 },
  { name: "X", icon: FaXTwitter, start: 0 },
];

function Stepper({
  label,
  value,
  onChange,
}: {
  label: string;
  value: number;
  onChange: (value: number) => void;
}) {
  const button =
    "grid size-8 place-items-center rounded-full border bg-background text-muted-foreground transition-colors hover:text-foreground disabled:opacity-40 disabled:hover:text-muted-foreground";

  return (
    <span className="flex items-center gap-2">
      <button
        type="button"
        className={button}
        disabled={value === 0}
        aria-label={`Remove a ${label} account`}
        onClick={() => {
          onChange(Math.max(0, value - 1));
        }}
      >
        <Minus className="size-3.5" />
      </button>
      <span className="w-7 text-center text-lg font-semibold tabular-nums">{value}</span>
      <button
        type="button"
        className={button}
        disabled={value === 99}
        aria-label={`Add a ${label} account`}
        onClick={() => {
          onChange(Math.min(99, value + 1));
        }}
      >
        <Plus className="size-3.5" />
      </button>
    </span>
  );
}

function Counter() {
  const [counts, setCounts] = useState(
    networks.map((network) => {
      return network.start;
    }),
  );

  const total = counts.reduce((sum, count) => {
    return sum + count;
  }, 0);

  const used = counts.filter((count) => {
    return count > 0;
  }).length;

  const plan = plans.find((candidate) => {
    return total <= candidate.limit;
  });

  return (
    <div className="grid overflow-hidden rounded-[2rem] border lg:grid-cols-[3fr_2fr]">
      <ul className="divide-y p-3 sm:p-5">
        {networks.map((network, index) => {
          const Icon = network.icon;
          const count = counts[index];

          return (
            <li key={network.name} className="flex items-center gap-4 px-2 py-3 sm:px-4">
              <span
                className={cn(
                  "grid size-10 shrink-0 place-items-center rounded-xl transition-colors",
                  count > 0 ? "bg-primary/10 text-primary" : "bg-muted text-muted-foreground",
                )}
              >
                <Icon className="size-4" />
              </span>
              <span className="flex-1 font-medium">{network.name}</span>
              <Stepper
                label={network.name}
                value={count}
                onChange={(value) => {
                  setCounts(
                    counts.map((current, position) => {
                      return position === index ? value : current;
                    }),
                  );
                }}
              />
            </li>
          );
        })}
      </ul>

      <div className="flex flex-col bg-muted/40 p-7 sm:p-10" aria-live="polite">
        <p className="text-sm text-muted-foreground">You're running</p>
        <p className="mt-2 text-3xl font-semibold tracking-tight text-balance">
          {total} {total === 1 ? "profile" : "profiles"} across {used}{" "}
          {used === 1 ? "network" : "networks"}
        </p>
        <ul className="mt-8 space-y-2.5 text-sm text-muted-foreground">
          {["One login for all of them", "Unlimited colleagues, $0 each", "Unlimited posts"].map(
            (item) => {
              return (
                <li key={item} className="flex gap-3">
                  <CircleCheck className="mt-0.5 size-4 shrink-0 text-primary" aria-hidden />
                  {item}
                </li>
              );
            },
          )}
        </ul>

        {plan ? (
          <div className="mt-auto flex flex-wrap items-end justify-between gap-4 pt-10">
            <p className="text-sm text-muted-foreground">
              {plan.name} plan,
              <br />
              up to {plan.limit} accounts
            </p>
            <p className="text-5xl font-semibold tracking-tight tabular-nums sm:text-6xl">
              ${plan.price}
              <span className="text-base font-normal text-muted-foreground">/mo</span>
            </p>
          </div>
        ) : (
          <div className="mt-auto pt-10">
            <p className="text-2xl font-semibold tracking-tight">Over 300 accounts?</p>
            <p className="mt-2 text-muted-foreground">
              <a href="mailto:hello@zilfu.app" className={link}>
                Email us
              </a>{" "}
              and we'll set you up.
            </p>
          </div>
        )}
      </div>
    </div>
  );
}

const roles = [
  {
    icon: UserRound,
    who: "You",
    headline: "Run the whole thing.",
    items: ["Every account and workspace", "Weekly time slots", "Invite and permission the team"],
  },
  {
    icon: Users,
    who: "A colleague or store manager",
    headline: "Help, without your password.",
    items: ["Create, edit and publish posts", "Only what you tick", "Remove them any time"],
  },
  {
    icon: Eye,
    who: "The owner",
    headline: "See it all. Sign off. Touch nothing.",
    items: [
      "Schedule and analytics in view",
      "Approve or request changes",
      "No edit, publish or delete",
    ],
  },
];

const splits = [
  {
    icon: Layers,
    title: "One workspace, every location",
    body: "Every store's accounts side by side, one calendar, one post sent to all of them at once.",
    groups: [["Downtown", "Harbor", "Airport"]],
  },
  {
    icon: MapPin,
    title: "A workspace per location",
    body: "Each store keeps its own calendar and bio link page. Switch between them in a click.",
    groups: [["Downtown"], ["Harbor"], ["Airport"]],
  },
];

const included = [
  { icon: CalendarDays, title: "Scheduling", path: "/features/scheduling" },
  { icon: CircleCheck, title: "Approvals", path: "/features/approvals" },
  { icon: ChartNoAxesColumn, title: "Analytics", path: "/features/analytics" },
  { icon: LayoutGrid, title: "Multiple accounts", path: "/features/multiple-accounts" },
  { icon: LinkIcon, title: "Link in bio", path: "/features/link-in-bio" },
  { icon: MessageSquare, title: "First comment", path: "/features/first-comment" },
  { icon: Inbox, title: "Social inbox", path: "/features/inbox" },
  { icon: Code, title: "API and MCP", path: "/features/api" },
];

export default function Page() {
  return (
    <>
      <main id="main-content" className="mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
        <section className="pt-16 text-center sm:pt-24">
          <p className="text-sm text-muted-foreground">Zilfu for business</p>
          <h1 className="mx-auto mt-5 max-w-4xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Five logins became one.{" "}
            <span className="text-muted-foreground">Every account, in one place.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Run every store, location and brand profile from a single workspace. Let a colleague
            help without buying a seat, give the owner the final sign-off, and keep it all on one
            flat plan.
          </p>
          <div className="mt-10">
            <Ctas />
          </div>
          <div className="mt-16 sm:mt-20">
            <Converge />
          </div>
          <p className="mx-auto mt-14 max-w-3xl text-left leading-7 text-pretty text-muted-foreground sm:text-center">
            Zilfu lets a business manage several social accounts, including multiple Instagram,
            Facebook and TikTok profiles for different stores or brands, from one workspace,
            composed and scheduled together. Every plan includes unlimited colleagues with no
            per-seat charge, and the owner can sign off on posts before they publish, from
            $19/month.
          </p>
        </section>

        <section className="py-24 sm:py-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
            The everyday friction. <span className="text-muted-foreground">Sound familiar?</span>
          </h2>
          <ul className="mx-auto mt-14 grid max-w-5xl gap-4 sm:grid-cols-2">
            {pains.map((pain) => {
              return (
                <li key={pain} className="rounded-[1.75rem] bg-muted/40 p-7 sm:p-8">
                  <p className="text-xl/[1.35] font-medium tracking-tight text-balance text-muted-foreground">
                    <span className="mr-1 text-primary" aria-hidden>
                      &ldquo;
                    </span>
                    {pain}
                  </p>
                </li>
              );
            })}
          </ul>
        </section>

        <section id="count" className="scroll-mt-24 pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
            Count your accounts. <span className="text-muted-foreground">That's your price.</span>
          </h2>
          <p className="mx-auto mt-4 max-w-xl text-center text-lg text-pretty text-muted-foreground">
            As many profiles per network as you really have. No social sets, no per-network fees.
          </p>
          <div className="mt-14">
            <Counter />
          </div>
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
            Three people, one plan.{" "}
            <span className="text-muted-foreground">Nobody pays for a seat.</span>
          </h2>
          <ul className="mt-14 grid gap-4 md:grid-cols-3">
            {roles.map((role) => {
              const Icon = role.icon;

              return (
                <li key={role.who} className="flex flex-col rounded-[1.75rem] border p-7 sm:p-8">
                  <span className="flex items-center justify-between gap-4">
                    <span className="grid size-10 place-items-center rounded-xl bg-primary/10 text-primary">
                      <Icon className="size-5" aria-hidden />
                    </span>
                    <span className="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium tabular-nums">
                      $0 / seat
                    </span>
                  </span>
                  <p className="mt-6 text-sm font-semibold text-primary">{role.who}</p>
                  <p className="mt-2 text-2xl/[1.2] font-semibold tracking-tight text-balance">
                    {role.headline}
                  </p>
                  <ul className="mt-6 space-y-2.5 text-muted-foreground">
                    {role.items.map((item) => {
                      return (
                        <li key={item} className="flex gap-3">
                          <CircleCheck className="mt-1 size-4 shrink-0 text-primary" aria-hidden />
                          {item}
                        </li>
                      );
                    })}
                  </ul>
                </li>
              );
            })}
          </ul>
          <p className="mx-auto mt-8 max-w-2xl text-center text-sm text-pretty text-muted-foreground">
            Permissions are ticked per person: create, edit, publish, approve, delete, manage
            accounts, manage the team. More on{" "}
            <Link to="/features/team" className={link}>
              team & roles
            </Link>
            .
          </p>
        </section>

        <section className="pb-24 sm:pb-32">
          <div className="rounded-[2rem] border border-primary/20 bg-linear-160 from-primary/15 via-primary/5 to-transparent p-8 sm:p-14">
            <h2 className="max-w-2xl text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
              More than one location?{" "}
              <span className="text-muted-foreground">Split it the way you run it.</span>
            </h2>
            <p className="mt-4 max-w-xl text-lg text-pretty text-muted-foreground">
              Workspaces are unlimited on every plan, so the layout is your call, not your bill's.
            </p>
            <div className="mt-12 grid gap-4 md:grid-cols-2">
              {splits.map((split) => {
                const Icon = split.icon;

                return (
                  <div key={split.title} className="rounded-[1.5rem] bg-background/60 p-7">
                    <div className="flex flex-wrap gap-2" aria-hidden>
                      {split.groups.map((group, index) => {
                        return (
                          <span
                            key={index}
                            className="flex flex-wrap gap-1.5 rounded-2xl border border-dashed border-primary/40 p-1.5"
                          >
                            {group.map((store) => {
                              return (
                                <span
                                  key={store}
                                  className="flex items-center gap-1.5 rounded-full bg-muted py-1 pr-3 pl-1.5 text-xs"
                                >
                                  <Store className="size-3.5 text-primary" />
                                  {store}
                                </span>
                              );
                            })}
                          </span>
                        );
                      })}
                    </div>
                    <h3 className="mt-8 flex items-center gap-2 font-semibold">
                      <Icon className="size-4 text-primary" aria-hidden />
                      {split.title}
                    </h3>
                    <p className="mt-2 leading-7 text-pretty text-muted-foreground">{split.body}</p>
                  </div>
                );
              })}
            </div>
          </div>
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
            One flat plan. <span className="text-muted-foreground">Every feature.</span>
          </h2>
          <p className="mx-auto mt-4 max-w-xl text-center text-lg text-pretty text-muted-foreground">
            Plans change how many accounts you can connect. Nothing else.
          </p>
          <ul className="mx-auto mt-14 grid max-w-4xl grid-cols-2 gap-3 sm:grid-cols-4">
            {included.map((feature) => {
              const Icon = feature.icon;

              return (
                <li key={feature.path}>
                  <Link
                    to={feature.path}
                    className="group flex h-full flex-col gap-6 rounded-2xl border p-5 transition-colors hover:bg-muted/40"
                  >
                    <Icon className="size-5 text-primary" aria-hidden />
                    <span className="flex items-center justify-between gap-2 font-medium">
                      {feature.title}
                      <ArrowRight
                        className="size-4 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                        aria-hidden
                      />
                    </span>
                  </Link>
                </li>
              );
            })}
          </ul>
          <p className="mx-auto mt-10 max-w-2xl text-center text-pretty text-muted-foreground">
            Comparing options? See Zilfu vs{" "}
            <Link to="/vs/buffer" className={link}>
              Buffer
            </Link>
            ,{" "}
            <Link to="/vs/later" className={link}>
              Later
            </Link>{" "}
            and{" "}
            <Link to="/vs/metricool" className={link}>
              Metricool
            </Link>
            . Managing social for clients?{" "}
            <Link to="/for/agencies" className={link}>
              Zilfu for agencies
            </Link>
            .
          </p>
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Your questions, <span className="text-muted-foreground">answered.</span>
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
