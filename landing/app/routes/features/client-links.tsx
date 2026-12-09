import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowRight,
  Ban,
  ChevronRight,
  Clock,
  Copy,
  Plus,
  RefreshCw,
  Send,
  ShieldCheck,
} from "lucide-react";
import type { IconType } from "react-icons";
import {
  FaFacebookF,
  FaInstagram,
  FaLinkedinIn,
  FaPinterestP,
  FaThreads,
  FaTiktok,
} from "react-icons/fa6";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Client Links — Clients Connect Their Own Social Accounts | Zilfu";

const description =
  "Send your client a link. They sign in on Instagram, Facebook, TikTok, LinkedIn, Threads or Pinterest themselves, and the accounts land in their workspace. No passwords shared.";

const url = `${siteOrigin}/features/client-links`;

const image = openGraphImage("/features/client-links");

const faq = [
  {
    question: "What is a client link?",
    answer:
      "A link you create in a client's workspace and send to them. They open it, pick a network, and sign in on that network's own screen. The account then appears in the workspace, ready to schedule, without the client ever giving you their password.",
  },
  {
    question: "Does my client need a Zilfu account?",
    answer:
      "No. The link is all they need. They never create a login, never take a seat, and never see your dashboard.",
  },
  {
    question: "Do I ever see their password?",
    answer:
      "No. The client types it on Instagram's, Facebook's or TikTok's own sign-in screen, not on Zilfu. The network then gives Zilfu permission to post, the same way it does when you connect your own account.",
  },
  {
    question: "Which networks can a client connect?",
    answer:
      "Instagram, Facebook, TikTok, LinkedIn, Threads and Pinterest. When one login reaches several Facebook Pages or LinkedIn organizations, the client ticks the ones to share and the rest stay private.",
  },
  {
    question: "What does my client see?",
    answer:
      "A short page with your agency's name, who invited them, the networks they can connect and when the link expires. After connecting, they see exactly which accounts they shared. Nothing about your other clients or your posts.",
  },
  {
    question: "How long does a link work?",
    answer:
      "48 hours. You can revoke it sooner, and creating a new link replaces the old one, so a workspace only ever has one link out at a time.",
  },
  {
    question: "Will I know when it's used?",
    answer:
      "Yes. Whoever created the link gets an email each time the client connects through it, listing the accounts that arrived.",
  },
  {
    question: "What if a client's connection expires later?",
    answer:
      "Send them a new link. Connecting an account the workspace already has refreshes it, and it doesn't take up another slot on your plan.",
  },
  {
    question: "Is it included in my plan?",
    answer:
      "Yes, on every paid plan, starting at $19/month. Accounts a client connects count toward your plan's account limit like any other.",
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
          { "@type": "ListItem", position: 2, name: "Client links", item: url },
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

const networks: { name: string; icon: IconType }[] = [
  { name: "Instagram", icon: FaInstagram },
  { name: "Facebook", icon: FaFacebookF },
  { name: "TikTok", icon: FaTiktok },
  { name: "LinkedIn", icon: FaLinkedinIn },
  { name: "Threads", icon: FaThreads },
  { name: "Pinterest", icon: FaPinterestP },
];

// Both panels are drawn from the real screens: the agency's accounts settings
// and the page the client opens. Copy matches the app word for word.
function AgencyPanel() {
  return (
    <div className="grid content-start gap-2.5">
      <p className="px-1 text-[11px] text-muted-foreground">Your side · Accounts</p>
      <div className="rounded-xl border bg-muted/20 p-4">
        <div className="flex gap-3">
          <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary">
            <Send className="size-3.5" />
          </span>
          <div className="min-w-0 flex-1">
            <p className="text-sm font-medium">Don't have the login? Ask your client.</p>
            <p className="mt-0.5 text-xs leading-5 text-muted-foreground">
              Send them a link. They sign in on each platform themselves and the accounts appear
              here. No passwords shared.
            </p>
            <div className="mt-3 flex items-center gap-1 rounded-lg border bg-background py-1 pr-1 pl-3">
              <span className="min-w-0 flex-1 truncate font-mono text-[11px] text-muted-foreground">
                app.zilfu.app/connect/k3Q9vXbT2mLp8RwZ
              </span>
              <span className="flex items-center gap-1 rounded-md bg-muted px-2 py-1 text-[11px] font-medium">
                <Copy className="size-3" />
                Copy
              </span>
              <span className="mx-0.5 h-4 w-px bg-border" />
              <RefreshCw className="mx-1 size-3 text-muted-foreground" />
              <Ban className="mx-1 size-3 text-muted-foreground" />
            </div>
            <p className="mt-2 flex items-center gap-1.5 text-[11px] text-muted-foreground">
              <span className="size-1.5 shrink-0 rounded-full bg-emerald-500" />
              Active, expires in 48h. Share it only with your client.
            </p>
          </div>
        </div>
      </div>
      <div className="rounded-xl border bg-muted/20 p-4">
        <p className="text-[11px] text-muted-foreground">Email to you, minutes later</p>
        <p className="mt-2 text-sm font-medium">Your client connected 2 accounts to Atlas Coffee</p>
        <ul className="mt-2 space-y-1 text-xs text-muted-foreground">
          <li className="flex items-center gap-2">
            <FaInstagram className="size-3.5" />
            Atlas Coffee Roasters (Instagram)
          </li>
          <li className="flex items-center gap-2">
            <FaFacebookF className="size-3.5" />
            Atlas Coffee (Facebook)
          </li>
        </ul>
      </div>
    </div>
  );
}

function ClientPage() {
  return (
    <div className="grid content-start gap-2.5">
      <p className="px-1 text-[11px] text-muted-foreground">Your client's side</p>
      <div className="rounded-xl border bg-muted/20 p-4">
        <div className="flex items-center gap-2">
          <span className="grid size-7 place-items-center rounded-lg bg-primary/10 text-xs font-semibold text-primary">
            B
          </span>
          <p className="text-xs text-muted-foreground">
            <span className="font-medium text-foreground">Brightwave Studio</span> invited you
          </p>
        </div>
        <p className="mt-3 text-base leading-tight font-semibold tracking-tight">
          Connect your accounts to Brightwave Studio
        </p>
        <p className="mt-1 text-xs text-muted-foreground">Pick where your account is</p>
        <ul className="mt-3 grid gap-1.5">
          {networks.slice(0, 4).map((network) => {
            const Icon = network.icon;

            return (
              <li
                key={network.name}
                className="flex items-center gap-2.5 rounded-lg border bg-background px-3 py-2 text-xs font-medium"
              >
                <Icon className="size-3.5" />
                <span className="flex-1">{network.name}</span>
                <ChevronRight className="size-3.5 text-muted-foreground/60" />
              </li>
            );
          })}
        </ul>
        <div className="mt-3 flex flex-wrap gap-1.5">
          <span className="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] text-muted-foreground">
            <ShieldCheck className="size-3 text-emerald-600 dark:text-emerald-400" />
            Password never shared
          </span>
          <span className="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] text-muted-foreground">
            <Clock className="size-3" />
            Link expires Fri 27 Nov, 14:00
          </span>
        </div>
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
            <AgencyPanel />
          </div>
          <div className="max-md:hidden md:col-span-2">
            <ClientPage />
          </div>
        </div>
      </div>
    </div>
  );
}

const chores: { when: string; now: string; before: string }[] = [
  {
    when: "The password",
    before: "Asking a client to text you their Instagram password.",
    now: "They sign in on Instagram themselves. You never see it.",
  },
  {
    when: "Login codes",
    before: "Waiting on a two-factor code from a client in a meeting.",
    now: "Nothing to forward. The code goes to the person signing in.",
  },
  {
    when: "Their account",
    before: "Setting up a login for a client who'll use it once.",
    now: "No account, no seat. Just the link.",
  },
  {
    when: "Pages",
    before: "Walking a client through adding you as a Page admin.",
    now: "They tick the Pages to share. The rest stay private.",
  },
  {
    when: "Knowing",
    before: "Asking “did you connect it yet?” for the third time.",
    now: "An email tells you the moment they do.",
  },
  {
    when: "Broken connections",
    before: "Chasing a client to fix a login that expired.",
    now: "Send a new link. Reconnecting takes no extra plan slot.",
  },
  {
    when: "The bill",
    before: "Paying for an onboarding tool on top of your scheduler.",
    now: "Included on every paid plan, in the same app.",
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
            <Send className="size-4" aria-hidden />
            Client links
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Send a link. <span className="text-muted-foreground">Your client connects.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Your client signs in on Instagram, Facebook, TikTok, LinkedIn, Threads or Pinterest
            themselves, and the accounts land in their workspace. No password changes hands.
          </p>
          <div className="mt-10">
            <Ctas />
          </div>
          <div className="mt-16 sm:mt-20">
            <AppPreview />
          </div>
          <ul className="mx-auto mt-12 flex max-w-2xl flex-wrap items-center justify-center gap-x-6 gap-y-3 text-sm text-muted-foreground">
            {networks.map((network) => {
              const Icon = network.icon;

              return (
                <li key={network.name} className="flex items-center gap-2">
                  <Icon className="size-4" aria-hidden />
                  {network.name}
                </li>
              );
            })}
          </ul>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 py-24 sm:py-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Client onboarding, <span className="text-muted-foreground">minus the passwords.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Everything you used to do to get access, done by one link.
            </p>
          </div>
          <ChoreGrid />
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Before you <span className="text-muted-foreground">send the link.</span>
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
