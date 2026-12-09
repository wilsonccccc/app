import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowRight,
  Check,
  ChevronDown,
  Lock,
  Mail,
  MousePointer2,
  Plus,
  Users,
} from "lucide-react";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Team Collaboration with Unlimited Members and Permissions | Zilfu";

const description =
  "Invite teammates, clients and freelancers with exactly the access they need. Unlimited members and workspaces on every plan, never per seat. From $19/month.";

const url = `${siteOrigin}/features/team`;

const image = openGraphImage("/features/team");

const faq = [
  {
    question: "Does Zilfu charge per team member?",
    answer:
      "No. Every plan includes unlimited team members and workspaces. The price depends on the plan, never on the number of people.",
  },
  {
    question: "Can I give a client sign-off without edit access?",
    answer:
      "Yes. Tick Approve posts and nothing else. They can review and approve what's queued but can't create, edit, publish or delete, and billing stays hidden. Membership covers the whole team, so they see every workspace you own; keep a client who mustn't see the others in a separate account.",
  },
  {
    question: "Are roles fixed?",
    answer:
      "No. Permissions are set per person: create, edit, publish, approve and delete posts, manage accounts and manage the team. Tick exactly what each member needs.",
  },
  {
    question: "Which workspaces does a member get?",
    answer:
      "All of them. A member joins your team, not a single workspace, so one invitation covers every workspace you own, including any you create later.",
  },
  {
    question: "Can someone other than the owner manage the team?",
    answer:
      "Yes. Give a member the manage-team permission and they can invite, remove and re-permission others. Only the owner can change a workspace's settings or delete it.",
  },
  {
    question: "Is team collaboration included in every plan?",
    answer: "Yes. Unlimited members, workspaces and permissions are on every plan, from $19/month.",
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
          { "@type": "ListItem", position: 2, name: "Team", item: url },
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

const permissions = ["Create", "Edit", "Publish", "Approve", "Delete", "Accounts", "Team"];

// Each member's ticks, in the same order as the permission columns.
const members: {
  name: string;
  email: string;
  face: string;
  tag: string;
  ticks: boolean[];
  owner?: boolean;
  client?: boolean;
}[] = [
  {
    name: "Maya Lund",
    email: "maya@lumenstudio.co",
    face: "1494790108377-be9c29b29330",
    tag: "Owner",
    ticks: [true, true, true, true, true, true, true],
    owner: true,
  },
  {
    name: "Alex Moreau",
    email: "alex@lumenstudio.co",
    face: "1500648767791-00dcc994a43e",
    tag: "Manager",
    ticks: [true, true, true, true, true, true, true],
  },
  {
    name: "Jules Park",
    email: "jules@lumenstudio.co",
    face: "1534528741775-53994a69daeb",
    tag: "Content",
    ticks: [true, true, true, false, false, false, false],
  },
  {
    name: "Daniel Ortiz",
    email: "daniel@kilnandco.com",
    face: "1507003211169-0a1dd7228f2d",
    tag: "Client",
    ticks: [false, false, false, true, false, false, false],
    client: true,
  },
  {
    name: "Priya Shah",
    email: "priya@freelance.design",
    face: "1517841905240-472988babdf9",
    tag: "Freelancer",
    ticks: [true, true, false, false, false, false, false],
  },
  {
    name: "Leo Brandt",
    email: "leo@lumenstudio.co",
    face: "1506794778202-cad84cf45f1d",
    tag: "View only",
    ticks: [false, false, false, false, false, false, false],
  },
];

const workspaces = [
  { name: "Lumen Studio", color: "bg-[#c9a27e]" },
  { name: "Kiln & Co", color: "bg-[#ff5a36]" },
  { name: "Atlas Coffee", color: "bg-[#3b6ea5]" },
  { name: "Northwind", color: "bg-[#2d8a4f]" },
];

function Tick({ on, locked }: { on: boolean; locked?: boolean }) {
  return (
    <span
      className={cn(
        "mx-auto grid size-5 place-items-center rounded-md border",
        on ? "border-primary bg-primary text-primary-foreground" : "bg-background",
        locked && "border-muted-foreground/30 bg-muted text-muted-foreground",
      )}
    >
      {on && <Check className="size-3" />}
    </span>
  );
}

function AppPreview() {
  return (
    <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3" aria-hidden>
      <div className="max-h-[32rem] overflow-hidden rounded-2xl border bg-background mask-b-from-65% p-4 text-left sm:max-h-[35rem] sm:p-5">
        <div className="grid gap-2.5 md:grid-cols-5">
          <div className="flex items-center gap-2 rounded-xl border bg-muted/20 p-2 pl-3 md:col-span-3">
            <Mail className="size-3.5 shrink-0 text-muted-foreground" />
            <span className="truncate text-xs">
              sam@kilnandco.com
              <span className="ml-px inline-block h-3.5 w-px translate-y-0.5 animate-pulse bg-primary motion-reduce:animate-none" />
            </span>
            <span className="ml-auto hidden shrink-0 items-center gap-1 rounded-lg border bg-background px-2.5 py-1.5 text-xs sm:flex">
              Approve only
              <ChevronDown className="size-3 text-muted-foreground" />
            </span>
            <span className="relative shrink-0 rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground max-sm:ml-auto">
              Send invite
              <MousePointer2 className="absolute -right-2 -bottom-4 size-5 fill-foreground text-background drop-shadow-lg" />
            </span>
          </div>
          <div className="flex items-center gap-3 rounded-xl border bg-muted/20 px-3 py-2 md:col-span-2">
            <span className="flex -space-x-2">
              {members.map((member) => {
                return (
                  <img
                    key={member.name}
                    src={unsplash(member.face, 64)}
                    alt=""
                    loading="lazy"
                    className="size-6 rounded-full object-cover ring-2 ring-background"
                  />
                );
              })}
            </span>
            <span className="ml-auto text-right text-[11px] leading-4 text-muted-foreground">
              Cost per seat
              <span className="block text-sm font-semibold text-primary tabular-nums">$0</span>
            </span>
          </div>
        </div>

        <div className="mt-2.5 flex flex-wrap items-center gap-1.5 rounded-xl border bg-muted/20 px-3 py-2.5 text-[11px] text-muted-foreground">
          One invite covers every workspace:
          {workspaces.map((workspace) => {
            return (
              <span
                key={workspace.name}
                className="flex items-center gap-1.5 rounded-full border bg-background py-0.5 pr-2.5 pl-0.5 text-foreground"
              >
                <span
                  className={cn(
                    "grid size-4 place-items-center rounded-full text-[9px] font-semibold text-white",
                    workspace.color,
                  )}
                >
                  {workspace.name[0]}
                </span>
                {workspace.name}
              </span>
            );
          })}
        </div>

        <div className="mt-2.5 overflow-hidden rounded-xl border bg-muted/20">
          <div className="grid grid-cols-[minmax(0,1fr)_repeat(7,2.5rem)] gap-x-1 px-3 pt-2.5 text-[10px] font-medium text-muted-foreground sm:grid-cols-[minmax(0,1fr)_repeat(7,3.75rem)]">
            <span />
            <span className="col-span-5 border-b border-primary/40 pb-1 text-center">Posts</span>
            <span className="col-span-2 border-b border-primary/40 pb-1 text-center">
              Workspace
            </span>
          </div>
          <div className="grid grid-cols-[minmax(0,1fr)_repeat(7,2.5rem)] items-center gap-x-1 border-b px-3 py-2 text-[10px] text-muted-foreground sm:grid-cols-[minmax(0,1fr)_repeat(7,3.75rem)]">
            <span>Member</span>
            {permissions.map((permission) => {
              return (
                <span key={permission} className="truncate text-center">
                  {permission}
                </span>
              );
            })}
          </div>
          <ul>
            {members.map((member) => {
              return (
                <li
                  key={member.name}
                  className={cn(
                    "grid grid-cols-[minmax(0,1fr)_repeat(7,2.5rem)] items-center gap-x-1 border-b px-3 py-2.5 last:border-b-0 sm:grid-cols-[minmax(0,1fr)_repeat(7,3.75rem)]",
                    member.client && "bg-primary/10",
                  )}
                >
                  <span className="flex min-w-0 items-center gap-2.5">
                    <img
                      src={unsplash(member.face, 96)}
                      alt=""
                      loading="lazy"
                      className="size-8 shrink-0 rounded-full object-cover"
                    />
                    <span className="min-w-0">
                      <span className="flex items-center gap-1.5 text-xs font-medium">
                        <span className="truncate">{member.name}</span>
                        <span
                          className={cn(
                            "hidden shrink-0 rounded-full px-1.5 py-px text-[10px] font-normal sm:inline",
                            member.client
                              ? "bg-primary text-primary-foreground"
                              : "bg-muted text-muted-foreground",
                          )}
                        >
                          {member.tag}
                        </span>
                        {member.owner && <Lock className="size-3 text-muted-foreground" />}
                      </span>
                      <span className="block truncate text-[11px] text-muted-foreground">
                        {member.email}
                      </span>
                    </span>
                  </span>
                  {member.ticks.map((on, index) => {
                    return <Tick key={index} on={on} locked={member.owner} />;
                  })}
                </li>
              );
            })}
          </ul>
        </div>
      </div>
    </div>
  );
}

const chores: { when: string; now: React.ReactNode; before: string }[] = [
  {
    when: "Seats",
    before: "Paying per seat every time someone joins.",
    now: "Unlimited teammates on every plan.",
  },
  {
    when: "Client sign-off",
    before: "Giving a client full access just so they can approve.",
    now: "Tick Approve posts and nothing else. They sign off, they can't post.",
  },
  {
    when: "Roles",
    before: "Squeezing people into fixed roles.",
    now: "Tick exactly what each person can do.",
  },
  {
    when: "Brands",
    before: "One invite per brand, again and again.",
    now: "One invite covers every workspace.",
  },
  {
    when: "Freelancers",
    before: "Paying a month to add someone for a week.",
    now: "Add them, remove them, same bill.",
  },
  {
    when: "Admin",
    before: "Waiting on the owner to add people.",
    now: "Let a teammate manage the team.",
  },
  {
    when: "Timezones",
    before: "Every workspace on a different clock.",
    now: "One organisation timezone, shared by every workspace.",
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
            <Users className="size-4" aria-hidden />
            Team & permissions
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Bring the whole team.{" "}
            <span className="text-muted-foreground">Pay for none of them.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Invite teammates, clients and freelancers, and tick exactly what each one can do.
            Unlimited members and workspaces on every plan, never per seat.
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
              More people. <span className="text-muted-foreground">Same bill.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Cross out the seat maths. Keep the team.
            </p>
          </div>
          <ChoreGrid />
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Before you <span className="text-muted-foreground">invite the team.</span>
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
