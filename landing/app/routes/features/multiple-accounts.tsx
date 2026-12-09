import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import { ArrowRight, Check, LayoutGrid, MousePointer2, Plus } from "lucide-react";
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

const pageTitle = "Manage Multiple Social Media Accounts per Network | Zilfu";

const description =
  "Connect several Facebook Pages, multiple X profiles and two LinkedIn organizations in one workspace, then pick which ones each post goes to. No social sets, no per-account fees.";

const url = `${siteOrigin}/features/multiple-accounts`;

const image = openGraphImage("/features/multiple-accounts");

const faq = [
  {
    question: "Can I connect more than one account on the same network?",
    answer:
      "Yes. Connect as many accounts per network as you need, like several Facebook Pages, multiple X profiles or two LinkedIn organizations, all in one workspace with no social-set fee.",
  },
  {
    question: "Is there an extra charge for a second Instagram or Facebook account?",
    answer:
      "No. Your plan caps the total number of connected accounts (10 on Pro, 100 on Business, 300 on Scale), not how many sit on one network.",
  },
  {
    question: "Which networks can I connect?",
    answer: "Threads, Instagram, TikTok, Facebook, Pinterest, LinkedIn and X.",
  },
  {
    question: "How do I choose which accounts a post goes to?",
    answer:
      "Tick them in the composer. Write once and send to several, and each account gets its own copy you can edit or approve on its own.",
  },
  {
    question: "Can I pick which Facebook Pages or LinkedIn organizations to connect?",
    answer:
      "Yes. When you connect Facebook or LinkedIn you choose exactly which Pages or organizations to bring in, and each one shows up as its own account.",
  },
  {
    question: "Does reconnecting an account use up a slot?",
    answer:
      "No. Reconnecting an account that's already there is free. Only adding a new account counts toward your plan.",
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
          { "@type": "ListItem", position: 2, name: "Multiple accounts", item: url },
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
  lumen: "1771523351104-03d9c2cc347c",
  kiln: "1764072396689-953cc059db86",
  atlas: "1495474472287-4d71bcdd2085",
  north: "1485965120184-e220f721d03e",
};

const connected = [
  { photo: photos.lumen, name: "Lumen Studio", icon: FaInstagram },
  { photo: photos.kiln, name: "Kiln & Co", icon: FaInstagram },
  { photo: photos.atlas, name: "Atlas Coffee", icon: FaInstagram },
  { photo: photos.lumen, name: "Lumen Studio", icon: FaLinkedinIn },
  { photo: photos.north, name: "Northwind Bikes", icon: FaLinkedinIn },
  { photo: photos.kiln, name: "Kiln & Co", icon: FaXTwitter },
  { photo: photos.atlas, name: "Atlas Coffee", icon: FaXTwitter },
  { photo: photos.north, name: "Northwind Bikes", icon: FaTiktok },
  { photo: photos.lumen, name: "Lumen Studio", icon: FaThreads },
  { photo: photos.kiln, name: "Kiln & Co", icon: FaPinterestP },
  { photo: photos.atlas, name: "Atlas Coffee", icon: FaTiktok },
  { photo: photos.north, name: "Northwind Bikes", icon: FaXTwitter },
];

const pages = [
  { photo: photos.lumen, name: "Lumen Studio", meta: "12.4k followers", on: true },
  { photo: photos.atlas, name: "Atlas Coffee Roasters", meta: "8.1k followers", on: true },
  { photo: photos.north, name: "Northwind Bikes", meta: "21.7k followers", on: true },
  { photo: photos.kiln, name: "Kiln & Co Shop", meta: "3.9k followers", on: true },
  { photo: photos.atlas, name: "Atlas Café Athens", meta: "2.2k followers", on: true },
  { photo: photos.lumen, name: "Lumen Studio (test page)", meta: "4 followers" },
];

function Photo({ id, className }: { id: string; className?: string }) {
  return (
    <img
      src={unsplash(id, 96)}
      alt=""
      loading="lazy"
      className={cn("size-9 shrink-0 rounded-full bg-muted object-cover", className)}
    />
  );
}

function AccountsBehind() {
  return (
    <div className="pointer-events-none select-none" aria-hidden>
      <div className="flex items-center gap-3 rounded-xl border bg-muted/20 px-3 py-2.5">
        <span className="text-xs">
          <span className="font-medium tabular-nums">12</span>
          <span className="text-muted-foreground"> of 100 accounts</span>
        </span>
        <span className="ml-auto rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground">
          Connect account
        </span>
      </div>
      <ul className="mt-2.5 grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-4">
        {connected.concat(connected).map((account, index) => {
          const Icon = account.icon;

          return (
            <li key={index} className="flex items-center gap-2.5 rounded-xl border bg-muted/20 p-3">
              <span className="relative">
                <Photo id={account.photo} />
                <span className="absolute -right-1 -bottom-1 grid size-4.5 place-items-center rounded-full border-2 border-background bg-muted">
                  <Icon className="size-2.5" />
                </span>
              </span>
              <span className="truncate text-xs font-medium">{account.name}</span>
            </li>
          );
        })}
      </ul>
    </div>
  );
}

function ConnectDialog() {
  const count = pages.filter((page) => {
    return page.on;
  }).length;

  return (
    <div className="w-full max-w-md rounded-2xl border bg-background p-5 shadow-2xl shadow-black/70">
      <div className="flex items-center gap-3">
        <span className="grid size-9 place-items-center rounded-xl bg-[#1877f2] text-white">
          <FaFacebookF className="size-4" />
        </span>
        <div>
          <p className="text-sm font-medium">Choose Pages to connect</p>
          <p className="text-[11px] text-muted-foreground">Each Page becomes its own account</p>
        </div>
      </div>
      <ul className="mt-4 grid gap-1.5">
        {pages.map((page) => {
          return (
            <li
              key={page.name}
              className={cn(
                "flex items-center gap-3 rounded-xl border px-3 py-2",
                page.on ? "border-primary/40 bg-primary/10" : "text-muted-foreground",
              )}
            >
              <Photo id={page.photo} className={cn("size-8", !page.on && "opacity-50")} />
              <span className="min-w-0 flex-1">
                <span className="block truncate text-xs font-medium">{page.name}</span>
                <span className="block text-[11px] text-muted-foreground">{page.meta}</span>
              </span>
              <span
                className={cn(
                  "grid size-4.5 shrink-0 place-items-center rounded border",
                  page.on && "border-primary bg-primary text-primary-foreground",
                )}
              >
                {page.on && <Check className="size-3" />}
              </span>
            </li>
          );
        })}
      </ul>
      <div className="mt-4 flex items-center gap-3">
        <span className="text-[11px] text-muted-foreground">
          Uses {count} of your 88 free slots
        </span>
        <span className="relative ml-auto rounded-lg bg-primary px-3.5 py-2 text-xs font-medium text-primary-foreground">
          Connect {count} Pages
          <MousePointer2 className="absolute -right-2 -bottom-4 size-5 fill-foreground text-background drop-shadow-lg" />
        </span>
      </div>
    </div>
  );
}

function AppPreview() {
  return (
    <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3" aria-hidden>
      <div className="relative max-h-[34rem] overflow-hidden rounded-2xl border bg-background p-4 text-left sm:max-h-[36rem] sm:p-5">
        <div className="opacity-40 blur-[1px]">
          <AccountsBehind />
        </div>
        <div className="absolute inset-0 grid place-items-center bg-background/40 p-4">
          <ConnectDialog />
        </div>
      </div>
    </div>
  );
}

const chores: { when: string; now: React.ReactNode; before: string }[] = [
  {
    when: "Second account",
    before: "Paying again for a second Instagram.",
    now: "As many per network as your plan holds.",
  },
  {
    when: "Switching",
    before: "Logging out and back in to post as the other brand.",
    now: "Every account is one row. Tick the ones each post goes to.",
  },
  {
    when: "Social sets",
    before: "Buying a “social set” for every brand.",
    now: "No sets. Just accounts.",
  },
  {
    when: "Pages & orgs",
    before: "Connecting Pages one login at a time.",
    now: "Pick every Page or org in one go.",
  },
  {
    when: "Cross-posting",
    before: "Pasting one post into five accounts.",
    now: "Write once, send to many.",
  },
  {
    when: "Reconnecting",
    before: "Losing a slot every time you reconnect.",
    now: "Reconnects are always free.",
  },
  {
    when: "Your plan",
    before: "Counting how many accounts each network allows.",
    now: "10, 100 or 300 in total. Spread them however you like.",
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
            <LayoutGrid className="size-4" aria-hidden />
            Multiple accounts
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Every brand, every account. <span className="text-muted-foreground">One place.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Connect several Facebook Pages, multiple X profiles and two LinkedIn organizations side
            by side, and pick which ones each post goes to. No social sets, no per-account fees.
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
              More accounts. <span className="text-muted-foreground">Fewer logins.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Cross out the account juggling. Keep every brand.
            </p>
          </div>
          <ChoreGrid />
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Before you <span className="text-muted-foreground">connect them all.</span>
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
