import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowRight,
  Briefcase,
  CalendarClock,
  CalendarDays,
  ChartNoAxesColumn,
  CircleCheck,
  Code,
  Eye,
  FileText,
  Inbox,
  LayoutGrid,
  Link as LinkIcon,
  ListChecks,
  Mail,
  MessageSquare,
  MessageSquareText,
  Palette,
  PenLine,
  Plus,
  RefreshCw,
  Send,
  ShieldCheck,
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

const pageTitle = "Social Media Management for Agencies — One Workspace per Client | Zilfu";

const description =
  "Zilfu is the social media scheduler built for agencies: one workspace per client, unlimited members and reviewers, client approvals, and flat pricing from $19/mo.";

const url = `${siteOrigin}/for/agencies`;

const image = openGraphImage("/for/agencies");

const faq = [
  {
    question: "Can I keep each client's accounts separate?",
    answer:
      "Yes. Give every client their own workspace (unlimited workspaces are included on every plan) and switch between them in a click. Each workspace holds only that client's accounts, posts and settings.",
  },
  {
    question: "Do you charge per teammate or per client reviewer?",
    answer:
      "No. Every Zilfu plan includes unlimited team members and client reviewers. You pay for the plan, never per seat.",
  },
  {
    question: "Do I need my client's passwords to connect their accounts?",
    answer:
      "No. Send them a client link and they sign in on Instagram, Facebook, TikTok, LinkedIn, Threads or Pinterest themselves. The accounts land in their workspace; the client needs no Zilfu account, and you get an email when they connect. Included on every paid plan.",
  },
  {
    question: "Can clients approve posts before they publish?",
    answer:
      "Yes. Send a post for sign-off and it holds its schedule in a Pending state without publishing. An approver, a teammate or an invited client, approves it or requests changes with a note. Approvals are included on every plan, starting at $19/month.",
  },
  {
    question: "Will a client reviewer see my other clients?",
    answer:
      "Membership covers your whole team, so an invited reviewer can see every workspace you own. Tick only Approve posts and they can't create, edit, publish or delete anything, and billing stays hidden. If a client mustn't see the others, keep them in a separate Zilfu account.",
  },
  {
    question: "My client has multiple accounts on the same network. Is that extra?",
    answer:
      'No. A workspace holds as many accounts per network as you connect, including several Instagram or Facebook profiles. There are no per-network "social set" limits; your plan only caps the total number of connected accounts.',
  },
  {
    question: "How much does Zilfu cost for an agency?",
    answer:
      "Flat tiers: Pro is $19/month for up to 10 connected accounts, Business is $79/month for up to 100, and Scale is $179/month for up to 300. All three include approvals, unlimited workspaces and teammates, analytics, and the API.",
  },
  {
    question: "Do you offer white-label client reports?",
    answer:
      "Yes. Send a client a report link that carries your agency's name, logo, accent color and footer, with Zilfu's branding switched off. The client opens it without an account, a login, or a seat, and can save it as a PDF. What we don't offer is a white-label dashboard on your own domain: the report you send is branded, the app your team works in isn't.",
  },
  {
    question: "Which networks does Zilfu support?",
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
          { "@type": "ListItem", position: 2, name: "For agencies", item: url },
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
        <a href="#price">Price your agency</a>
      </Button>
    </div>
  );
}

// A drawn diagram, not a screenshot: one agency fanning out to client
// workspaces, each holding however many accounts per network it really has.
const roster: { name: string; color: string; accounts: [IconType, number][] }[] = [
  {
    name: "Kiln & Co",
    color: "bg-[#ff5a36]",
    accounts: [
      [FaFacebookF, 3],
      [FaInstagram, 2],
    ],
  },
  {
    name: "Atlas Coffee",
    color: "bg-[#3b6ea5]",
    accounts: [
      [FaInstagram, 1],
      [FaTiktok, 1],
      [FaPinterestP, 1],
    ],
  },
  {
    name: "Northwind",
    color: "bg-[#2d8a4f]",
    accounts: [
      [FaLinkedinIn, 2],
      [FaXTwitter, 1],
    ],
  },
  {
    name: "Lumen Studio",
    color: "bg-[#c9a27e]",
    accounts: [
      [FaInstagram, 2],
      [FaThreads, 1],
      [FaTiktok, 1],
    ],
  },
];

function Roster() {
  return (
    <figure className="mx-auto max-w-4xl" aria-hidden>
      <div className="mx-auto flex w-fit items-center gap-3 rounded-full border bg-background py-2 pr-5 pl-2 shadow-sm">
        <span className="grid size-9 place-items-center rounded-full bg-primary text-primary-foreground">
          <Briefcase className="size-4" />
        </span>
        <span className="text-left text-sm leading-tight">
          <span className="block font-medium">Your agency</span>
          <span className="text-muted-foreground">One login · one bill</span>
        </span>
      </div>

      <svg
        viewBox="0 0 400 60"
        preserveAspectRatio="none"
        className="hidden h-14 w-full text-border sm:block"
        fill="none"
        stroke="currentColor"
        strokeWidth="1.5"
      >
        {[50, 150, 250, 350].map((x) => {
          return (
            <path key={x} d={`M200 0 C200 36 ${x} 24 ${x} 60`} vectorEffect="non-scaling-stroke" />
          );
        })}
      </svg>

      <ul className="mt-6 grid grid-cols-2 gap-3 sm:mt-0 sm:grid-cols-4">
        {roster.map((client) => {
          const total = client.accounts.reduce((sum, [, count]) => {
            return sum + count;
          }, 0);

          return (
            <li key={client.name} className="rounded-2xl border bg-background p-4 text-left">
              <span className="flex items-center gap-2">
                <span
                  className={cn(
                    "grid size-6 shrink-0 place-items-center rounded-full text-[11px] font-semibold text-white",
                    client.color,
                  )}
                >
                  {client.name[0]}
                </span>
                <span className="truncate text-sm font-medium">{client.name}</span>
              </span>
              <span className="mt-4 flex flex-wrap gap-1.5">
                {client.accounts.flatMap(([Icon, count], group) => {
                  return Array.from({ length: count }, (_, index) => {
                    return (
                      <span
                        key={`${group}-${index}`}
                        className="grid size-7 place-items-center rounded-lg bg-muted text-muted-foreground"
                      >
                        <Icon className="size-3.5" />
                      </span>
                    );
                  });
                })}
              </span>
              <span className="mt-4 block text-xs text-muted-foreground">
                {total} accounts · 1 workspace
              </span>
            </li>
          );
        })}
      </ul>
    </figure>
  );
}

const pains = [
  "My client has three Facebook Pages and my tool wants a separate set for each.",
  "I added one freelancer for a busy month and got charged per user.",
  "My client sent me their Instagram password over WhatsApp, then changed it a week later.",
  "My client insists on signing off first, and the tools that do that cost triple.",
];

// Mirrors Plan::accountLimit() and Plan::monthlyPriceCents() in app/.
const plans = [
  { name: "Pro", limit: 10, price: 19 },
  { name: "Business", limit: 100, price: 79 },
  { name: "Scale", limit: 300, price: 179 },
];

// A native range input restyled: the input's own background is the track,
// painted up to the thumb so the fill follows the value.
function Slider({
  icon: Icon,
  label,
  value,
  min,
  max,
  onChange,
}: {
  icon: React.ComponentType<{ className?: string }>;
  label: string;
  value: number;
  min: number;
  max: number;
  onChange: (value: number) => void;
}) {
  const fill = ((value - min) / (max - min)) * 100;

  return (
    <label className="flex items-center gap-4">
      <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-muted text-muted-foreground">
        <Icon className="size-4" />
      </span>
      <span className="min-w-0 flex-1">
        <span className="flex items-baseline justify-between gap-4">
          <span className="text-sm text-muted-foreground">{label}</span>
          <span className="text-xl font-semibold tracking-tight tabular-nums">{value}</span>
        </span>
        <input
          type="range"
          min={min}
          max={max}
          value={value}
          onChange={(event) => {
            onChange(Number(event.target.value));
          }}
          style={{
            background: `linear-gradient(to right, var(--primary) ${fill}%, var(--muted) ${fill}%)`,
          }}
          className="mt-3 h-1.5 w-full cursor-pointer appearance-none rounded-full outline-none focus-visible:ring-2 focus-visible:ring-primary/40 focus-visible:ring-offset-4 focus-visible:ring-offset-background [&::-moz-range-thumb]:size-5 [&::-moz-range-thumb]:rounded-full [&::-moz-range-thumb]:border-2 [&::-moz-range-thumb]:border-primary [&::-moz-range-thumb]:bg-white [&::-moz-range-track]:bg-transparent [&::-webkit-slider-thumb]:size-5 [&::-webkit-slider-thumb]:appearance-none [&::-webkit-slider-thumb]:rounded-full [&::-webkit-slider-thumb]:border-2 [&::-webkit-slider-thumb]:border-primary [&::-webkit-slider-thumb]:bg-white [&::-webkit-slider-thumb]:shadow-[0_0_0_6px_color-mix(in_oklab,var(--primary)_20%,transparent)] [&::-webkit-slider-thumb]:transition-transform active:[&::-webkit-slider-thumb]:scale-110"
        />
      </span>
    </label>
  );
}

// Three equal segments, one per plan, so Pro's ten accounts aren't a sliver
// beside Scale's three hundred. The active segment fills by how far in you are.
function TierMeter({ accounts }: { accounts: number }) {
  return (
    <div>
      <div className="flex gap-1.5">
        {plans.map((plan, index) => {
          const floor = index === 0 ? 0 : plans[index - 1].limit;
          const fill = Math.min(1, Math.max(0, (accounts - floor) / (plan.limit - floor))) * 100;
          const active = accounts > floor && accounts <= plan.limit;

          return (
            <div key={plan.name} className="flex-1">
              <div className="h-2 overflow-hidden rounded-full bg-muted">
                <div
                  className={cn(
                    "h-full rounded-full transition-[width] duration-300 motion-reduce:transition-none",
                    active ? "bg-primary" : "bg-primary/40",
                  )}
                  style={{ width: `${fill}%` }}
                />
              </div>
              <p
                className={cn(
                  "mt-2 flex gap-1.5 text-xs tabular-nums",
                  active ? "font-medium text-foreground" : "text-muted-foreground",
                )}
              >
                {plan.name}
                <span className="font-normal text-muted-foreground">≤ {plan.limit}</span>
              </p>
            </div>
          );
        })}
      </div>
    </div>
  );
}

function Calculator() {
  const [clients, setClients] = useState(8);
  const [perClient, setPerClient] = useState(4);
  const [team, setTeam] = useState(6);
  const [reviewers, setReviewers] = useState(8);

  const accounts = clients * perClient;

  const plan = plans.find((candidate) => {
    return accounts <= candidate.limit;
  });

  const lines: [string, string][] = [
    [`${clients} client workspaces`, "$0"],
    [`${accounts} connected accounts, any network mix`, plan ? "Included" : "—"],
    [`${team} teammates`, "$0"],
    [`${reviewers} client reviewers`, "$0"],
    ["Approvals, analytics, branded reports, API", "$0"],
    ["Posts scheduled", "Unlimited"],
  ];

  return (
    <div className="grid overflow-hidden rounded-[2rem] border lg:grid-cols-2">
      <div className="p-7 sm:p-10">
        <p className="text-sm font-medium">Counts toward your plan</p>
        <div className="mt-6 space-y-7">
          <Slider
            icon={Briefcase}
            label="Clients"
            value={clients}
            min={1}
            max={40}
            onChange={setClients}
          />
          <Slider
            icon={LayoutGrid}
            label="Accounts per client"
            value={perClient}
            min={1}
            max={15}
            onChange={setPerClient}
          />
        </div>
        <div className="mt-7 rounded-2xl border border-dashed p-4">
          <p className="mb-3 flex items-baseline justify-between gap-4 text-sm">
            <span className="text-muted-foreground">Connected accounts</span>
            <span className="font-semibold tabular-nums">{accounts}</span>
          </p>
          <TierMeter accounts={accounts} />
        </div>

        <p className="mt-10 flex items-center justify-between gap-4 border-t pt-8 text-sm font-medium">
          Free, however many
          <span className="rounded-full bg-primary/10 px-2.5 py-0.5 text-xs text-primary">
            $0 per seat
          </span>
        </p>
        <div className="mt-6 space-y-7">
          <Slider
            icon={Users}
            label="Teammates and freelancers"
            value={team}
            min={1}
            max={50}
            onChange={setTeam}
          />
          <Slider
            icon={Eye}
            label="Client reviewers"
            value={reviewers}
            min={0}
            max={50}
            onChange={setReviewers}
          />
        </div>
      </div>
      <div className="flex flex-col bg-muted/40 p-7 sm:p-10" aria-live="polite">
        <p className="text-sm font-medium text-muted-foreground">Your monthly bill</p>
        <ul className="mt-5 border-t border-dashed">
          {lines.map(([item, cost]) => {
            return (
              <li
                key={item}
                className="flex items-baseline justify-between gap-4 border-b border-dashed py-3 text-sm"
              >
                <span>{item}</span>
                <span className="shrink-0 font-medium text-primary tabular-nums">{cost}</span>
              </li>
            );
          })}
        </ul>

        {plan ? (
          <div className="mt-auto flex flex-wrap items-end justify-between gap-4 pt-10">
            <div>
              <p className="text-sm text-muted-foreground">
                {plan.name} plan, up to {plan.limit} accounts
              </p>
              <p className="mt-1 text-sm text-muted-foreground tabular-nums">
                ≈ ${(plan.price / clients).toFixed(2)} per client
              </p>
            </div>
            <p className="text-5xl font-semibold tracking-tight tabular-nums sm:text-6xl">
              ${plan.price}
              <span className="text-base font-normal text-muted-foreground">/mo</span>
            </p>
          </div>
        ) : (
          <div className="mt-auto pt-10">
            <p className="text-2xl font-semibold tracking-tight">Over 300 accounts?</p>
            <p className="mt-2 text-muted-foreground">
              Scale tops out at 300.{" "}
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

const onboarding = [
  {
    icon: LinkIcon,
    title: "One link",
    body: "Create it in the client's workspace and send it however you talk to them. It works for 48 hours.",
  },
  {
    icon: ShieldCheck,
    title: "No password, no login",
    body: "They sign in on the network itself. No Zilfu account, no seat.",
  },
  {
    icon: ListChecks,
    title: "They choose",
    body: "They tick which Facebook Pages or LinkedIn organizations to share. The rest stay private.",
  },
  {
    icon: Mail,
    title: "You hear about it",
    body: "An email lands the moment their accounts arrive, ready to schedule.",
  },
];

const signOff = [
  { icon: PenLine, title: "Draft", body: "Your team writes it and picks the slot." },
  {
    icon: Send,
    title: "Send for sign-off",
    body: "It holds its schedule in Pending and won't publish.",
  },
  {
    icon: MessageSquareText,
    title: "Client decides",
    body: "Approve, or request changes with a note.",
  },
  {
    icon: CalendarClock,
    title: "Goes live on time",
    body: "Approved posts publish in their slot.",
  },
];

const sides = [
  {
    icon: Users,
    who: "Your team",
    headline: "Everything they need, ticked per person.",
    items: [
      "Create, edit, publish and delete posts",
      "Connect accounts and set weekly time slots",
      "Manage the team, if you let them",
      "One invite covers every workspace",
    ],
  },
  {
    icon: Eye,
    who: "Your client",
    headline: "Sign-off, and nothing they can break.",
    items: [
      "Tick Approve posts and nothing else",
      "No create, edit, publish or delete",
      "Billing stays hidden",
      "Reports open without a login",
    ],
  },
];

const report = [
  {
    icon: Palette,
    title: "Your name on it",
    body: "Your logo, accent color and footer, with Zilfu's branding switched off.",
  },
  {
    icon: ShieldCheck,
    title: "No login, no seat",
    body: "The client opens a link and can save it as a PDF for their own deck.",
  },
  {
    icon: CalendarDays,
    title: "Rolling or fixed",
    body: "A rolling window recomputes on every view. Fixed dates keep March reading as March.",
  },
  {
    icon: RefreshCw,
    title: "Rebrand once",
    body: "Change your logo and every link already in a client's inbox updates with it.",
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
          <p className="text-sm text-muted-foreground">Zilfu for agencies</p>
          <h1 className="mx-auto mt-5 max-w-4xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Every client. One login. <span className="text-muted-foreground">One flat bill.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            A workspace per client, with as many accounts per network as they actually have.
            Unlimited teammates and client reviewers, sign-off before anything publishes, and
            pricing that never counts heads.
          </p>
          <div className="mt-10">
            <Ctas />
          </div>
          <div className="mt-16 sm:mt-20">
            <Roster />
          </div>
          <p className="mx-auto mt-14 max-w-3xl text-left leading-7 text-pretty text-muted-foreground sm:text-center">
            Zilfu is a social media scheduling tool built for agencies: each client gets one
            workspace that holds every account they own, including multiple accounts on the same
            network, at no extra charge. Every plan includes client approvals and unlimited team
            members, starting at $19/month, with no per-seat or per-social-set fees. Plans scale by
            connected accounts (10, 100 or 300), with unlimited posting on every tier. Clients can
            connect their own accounts through a link, without sharing a password.
          </p>
        </section>

        <section className="py-24 sm:py-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
            The agency tax. <span className="text-muted-foreground">You've paid it.</span>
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
          <p className="mx-auto mt-10 max-w-xl text-center text-lg text-pretty">
            Every one of those is a line on someone else's invoice.{" "}
            <span className="text-muted-foreground">Here's ours.</span>
          </p>
        </section>

        <section id="price" className="scroll-mt-24 pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
            Price your agency.{" "}
            <span className="text-muted-foreground">Only one number counts.</span>
          </h2>
          <p className="mx-auto mt-4 max-w-xl text-center text-lg text-pretty text-muted-foreground">
            Plans scale by connected accounts. Add all the people you like and watch the total stay
            put.
          </p>
          <div className="mt-14">
            <Calculator />
          </div>
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
            Clients connect their own accounts.{" "}
            <span className="text-muted-foreground">No passwords.</span>
          </h2>
          <p className="mx-auto mt-4 max-w-xl text-center text-lg text-pretty text-muted-foreground">
            Send a link instead of asking for a login. Instagram, Facebook, TikTok, LinkedIn,
            Threads and Pinterest.
          </p>
          <ul className="mt-14 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {onboarding.map((item) => {
              const Icon = item.icon;

              return (
                <li key={item.title} className="rounded-[1.75rem] border p-7">
                  <span className="grid size-10 place-items-center rounded-xl bg-primary/10 text-primary">
                    <Icon className="size-5" aria-hidden />
                  </span>
                  <h3 className="mt-6 font-semibold tracking-tight">{item.title}</h3>
                  <p className="mt-2 text-sm leading-6 text-pretty text-muted-foreground">
                    {item.body}
                  </p>
                </li>
              );
            })}
          </ul>
          <p className="mx-auto mt-8 max-w-2xl text-center text-sm text-pretty text-muted-foreground">
            When a client's connection expires, send a new link: reconnecting takes no extra plan
            slot.{" "}
            <Link to="/features/client-links" className={link}>
              How client links work
            </Link>
            .
          </p>
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
            Nothing goes out{" "}
            <span className="text-muted-foreground">until the client says so.</span>
          </h2>
          <ol className="mt-14 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {signOff.map((step, index) => {
              const Icon = step.icon;

              return (
                <li key={step.title} className="relative rounded-[1.75rem] border p-7">
                  <span className="grid size-10 place-items-center rounded-xl bg-primary/10 text-primary">
                    <Icon className="size-5" aria-hidden />
                  </span>
                  <h3 className="mt-6 font-semibold tracking-tight">{step.title}</h3>
                  <p className="mt-2 text-sm leading-6 text-pretty text-muted-foreground">
                    {step.body}
                  </p>
                  {index < signOff.length - 1 && (
                    <ArrowRight
                      className="absolute top-1/2 -right-3.5 z-10 hidden size-5 -translate-y-1/2 rounded-full bg-background text-muted-foreground lg:block"
                      aria-hidden
                    />
                  )}
                </li>
              );
            })}
          </ol>

          <div className="mt-4 grid gap-4 md:grid-cols-2">
            {sides.map((side) => {
              const Icon = side.icon;

              return (
                <div key={side.who} className="rounded-[1.75rem] bg-muted/40 p-7 sm:p-10">
                  <p className="flex items-center gap-2 text-sm font-semibold text-primary">
                    <Icon className="size-4" aria-hidden />
                    {side.who}
                  </p>
                  <p className="mt-4 text-2xl/[1.2] font-semibold tracking-tight text-balance">
                    {side.headline}
                  </p>
                  <ul className="mt-6 space-y-2.5 text-muted-foreground">
                    {side.items.map((item) => {
                      return (
                        <li key={item} className="flex gap-3">
                          <CircleCheck className="mt-1 size-4 shrink-0 text-primary" aria-hidden />
                          {item}
                        </li>
                      );
                    })}
                  </ul>
                </div>
              );
            })}
          </div>
          <p className="mx-auto mt-8 max-w-2xl text-center text-sm text-pretty text-muted-foreground">
            Membership covers your whole team, so a reviewer can see every workspace you own. Keep a
            client who mustn't see the others in a separate account. How permissions work:{" "}
            <Link to="/features/team" className={link}>
              team & roles
            </Link>
            .
          </p>
        </section>

        <section className="pb-24 sm:pb-32">
          <div className="relative overflow-hidden rounded-[2rem] border border-primary/20 bg-linear-160 from-primary/15 via-primary/5 to-transparent p-8 sm:p-14">
            <span className="grid size-11 place-items-center rounded-xl bg-primary text-primary-foreground">
              <FileText className="size-5" aria-hidden />
            </span>
            <h2 className="mt-6 max-w-2xl text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
              Month-end goes out <span className="text-muted-foreground">under your name.</span>
            </h2>
            <p className="mt-4 max-w-xl text-lg text-pretty text-muted-foreground">
              Send each client a branded report link with their accounts and posts. On every plan.
            </p>
            <ul className="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
              {report.map((item) => {
                const Icon = item.icon;

                return (
                  <li key={item.title}>
                    <span className="grid size-10 place-items-center rounded-xl bg-primary/10 text-primary">
                      <Icon className="size-5" aria-hidden />
                    </span>
                    <h3 className="mt-4 font-semibold">{item.title}</h3>
                    <p className="mt-2 text-sm leading-6 text-pretty text-muted-foreground">
                      {item.body}
                    </p>
                  </li>
                );
              })}
            </ul>
            <p className="mt-12 border-t border-primary/15 pt-6 text-sm text-pretty text-muted-foreground">
              The report is white-label. The app your team works in isn't, and there's no custom
              domain.
            </p>
          </div>
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
            Everything else, <span className="text-muted-foreground">already included.</span>
          </h2>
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
            Weighing it up? Compare Zilfu with{" "}
            <Link to="/vs/metricool" className={link}>
              Metricool
            </Link>
            ,{" "}
            <Link to="/vs/later" className={link}>
              Later
            </Link>{" "}
            and{" "}
            <Link to="/vs/buffer" className={link}>
              Buffer
            </Link>
            . Running your own brand?{" "}
            <Link to="/for/business" className={link}>
              Zilfu for business
            </Link>
            .
          </p>
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Agency questions, <span className="text-muted-foreground">answered.</span>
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
