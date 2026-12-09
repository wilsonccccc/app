import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowRight,
  Eye,
  EyeOff,
  GripVertical,
  Image as ImageIcon,
  Link as LinkIcon,
  Music,
  Play,
  Plus,
  Share2,
  Type,
} from "lucide-react";
import {
  FaInstagram,
  FaPinterestP,
  FaSpotify,
  FaThreads,
  FaTiktok,
  FaYoutube,
} from "react-icons/fa6";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Link in Bio Page Built Into Your Social Media Scheduler | Zilfu";

const description =
  "Turn the one link in your bio into a branded page with links, images, video and music embeds, and social icons that sync themselves. Included on every plan.";

const url = `${siteOrigin}/features/link-in-bio`;

const image = openGraphImage("/features/link-in-bio");

const faq = [
  {
    question: "What is a link in bio?",
    answer:
      "Instagram and TikTok give you one tappable link in your profile. A link in bio page makes that one link lead everywhere: a mobile page with all your links, content and social profiles, in your own branding.",
  },
  {
    question: "What URL will my page have?",
    answer:
      "Each workspace gets its own page at zilfu.app/u/your-name. You pick the name when you set it up and copy the full link in one click.",
  },
  {
    question: "How is it different from Linktree?",
    answer:
      "Linktree is a separate app with a separate bill. Zilfu's bio page is built into the scheduler you already post from, your connected accounts turn into social icons on their own, and every workspace gets its own page.",
  },
  {
    question: "What can I put on the page?",
    answer:
      "Link buttons, headers, text, images with alt text, YouTube, Vimeo, Spotify and SoundCloud embeds that play on the page, and a row of social icons. Drag blocks into any order and hide any block without deleting it.",
  },
  {
    question: "Can I match it to my brand?",
    answer:
      "Yes. Start from one of five themes (Minimal, Bold, Neon, Soft or Classic), then set your background, text and button colours, choose sharp, rounded or pill buttons, and pick from eight fonts. A live phone preview shows every change.",
  },
  {
    question: "Do my social icons appear automatically?",
    answer:
      "Yes. Accounts connected to your workspace show up as icons with no setup. Add the rest by hand, like YouTube, Twitch, Discord, GitHub, a website or an email address, and drag them into order.",
  },
  {
    question: "Can I run pages for several clients or brands?",
    answer:
      "Yes. Every workspace has its own page with its own link, theme and content, right next to that client's calendar.",
  },
  {
    question: "Is it included in my plan?",
    answer: "Yes. Link in bio is on every plan, with nothing extra to pay or unlock.",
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
          { "@type": "ListItem", position: 2, name: "Link in bio", item: url },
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
  shelf: "1764072396689-953cc059db86",
  studio: "1721328004336-c19ee38adcd1",
};

const swatches = [
  { name: "Minimal", color: "bg-white" },
  { name: "Bold", color: "bg-[#ff5a36]" },
  { name: "Soft", color: "bg-[#f3ece3]", picked: true },
  { name: "Neon", color: "bg-[#b6ff3b]" },
  { name: "Classic", color: "bg-[#3b6ea5]" },
];

const links = [
  { title: "Shop the spring line", url: "lumenstudio.co/spring" },
  { title: "Book a pottery class", url: "lumenstudio.co/classes" },
  { title: "Join the newsletter", url: "lumenstudio.co/news" },
];

const blockTypes = [
  { icon: LinkIcon, name: "Link" },
  { icon: Type, name: "Text" },
  { icon: ImageIcon, name: "Image" },
  { icon: FaYoutube, name: "Video", hovered: true },
  { icon: FaSpotify, name: "Music" },
];

function Field({ children, focused = false }: { children: React.ReactNode; focused?: boolean }) {
  return (
    <div
      className={cn(
        "relative truncate rounded-lg border bg-background px-3 py-2 text-xs",
        focused && "border-primary ring-2 ring-primary/20",
      )}
    >
      {children}
    </div>
  );
}

function BlockCard({
  icon: Icon,
  label,
  hidden = false,
  active = false,
  children,
}: {
  icon: React.ComponentType<{ className?: string }>;
  label: string;
  hidden?: boolean;
  active?: boolean;
  children: React.ReactNode;
}) {
  const Visibility = hidden ? EyeOff : Eye;

  return (
    <div
      className={cn(
        "flex gap-2.5 rounded-xl border bg-muted/20 p-3",
        active && "border-primary/40 bg-primary/5",
        hidden && "opacity-50",
      )}
    >
      <GripVertical className="mt-1 size-3.5 shrink-0 text-muted-foreground" />
      <div className="grid min-w-0 flex-1 gap-2">
        <p className="flex items-center gap-1.5 text-[11px] text-muted-foreground">
          <Icon className="size-3" />
          {label}
          <Visibility className="ml-auto size-3.5" />
        </p>
        {children}
      </div>
    </div>
  );
}

// The bio page is drawn in its own warm "Soft" palette, so it stands apart
// from the editor around it.
function Preview() {
  return (
    <div className="relative h-full rounded-xl bg-[#f3ece3] px-6 pt-10 pb-6 text-center text-[#2b2620]">
      <span className="absolute top-3 left-3 flex items-center gap-1.5 rounded-full bg-[#2b2620]/8 px-2 py-0.5 text-[10px] font-medium text-[#2b2620]/70">
        <span className="size-1.5 animate-pulse rounded-full bg-[#3fae5a] motion-reduce:animate-none" />
        Live preview
      </span>
      <img
        src={unsplash(photos.avatar, 160)}
        alt=""
        loading="lazy"
        className="mx-auto size-16 rounded-full object-cover ring-4 ring-white/70"
      />
      <p className="mt-3 font-serif text-xl font-semibold">Lumen Studio</p>
      <p className="mt-0.5 text-xs text-[#2b2620]/65">Handmade ceramics from Athens</p>
      <div className="mt-3 flex justify-center gap-3.5 text-[#2b2620]/75">
        <FaInstagram className="size-4" />
        <FaTiktok className="size-4" />
        <FaPinterestP className="size-4" />
        <FaThreads className="size-4" />
      </div>
      <ul className="mt-6 grid gap-2.5">
        {links.map((link, index) => {
          return (
            <li
              key={link.title}
              className={cn(
                "relative rounded-full bg-[#2b2620] px-4 py-3 text-xs font-medium text-[#f3ece3]",
                index === 0 && "ring-2 ring-primary ring-offset-3 ring-offset-[#f3ece3]",
              )}
            >
              {link.title}
              {index === 0 && (
                <span className="absolute -top-2.5 right-4 rounded-full bg-primary px-2 py-0.5 text-[10px] font-medium text-primary-foreground">
                  Editing
                </span>
              )}
            </li>
          );
        })}
      </ul>
      <div className="mt-2.5 flex items-center gap-3 rounded-2xl bg-white/60 p-2 text-left">
        <img
          src={unsplash(photos.studio, 120)}
          alt=""
          loading="lazy"
          className="size-11 rounded-lg object-cover"
        />
        <div className="min-w-0 flex-1">
          <p className="truncate text-xs font-medium">Studio playlist, vol. 4</p>
          <p className="flex items-center gap-1 text-[10px] text-[#2b2620]/60">
            <FaSpotify className="size-2.5" />
            Spotify
          </p>
        </div>
        <span className="grid size-7 place-items-center rounded-full bg-[#2b2620] text-[#f3ece3]">
          <Play className="size-3 fill-current" />
        </span>
      </div>
      <img
        src={unsplash(photos.shelf, 560)}
        alt=""
        loading="lazy"
        className="mt-2.5 aspect-video w-full rounded-2xl object-cover"
      />
    </div>
  );
}

function AppPreview() {
  return (
    <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3" aria-hidden>
      <div className="max-h-[34rem] overflow-hidden rounded-2xl border bg-background mask-b-from-75% p-4 text-left sm:max-h-[38rem] sm:p-5">
        <div className="flex items-center gap-3">
          <span className="flex min-w-0 items-center gap-2 rounded-lg border px-3 py-1.5 text-xs">
            <LinkIcon className="size-3.5 shrink-0 text-primary" />
            <span className="truncate font-medium">zilfu.app/u/lumenstudio</span>
          </span>
          <div className="ml-auto flex items-center gap-1.5">
            <span className="mr-1 hidden text-[11px] text-muted-foreground sm:inline">Theme</span>
            {swatches.map((swatch) => {
              return (
                <span
                  key={swatch.name}
                  className={cn(
                    "size-5 rounded-full",
                    swatch.color,
                    swatch.picked && "ring-2 ring-primary ring-offset-2 ring-offset-background",
                  )}
                />
              );
            })}
          </div>
          <span className="hidden shrink-0 rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground sm:inline">
            Save
          </span>
        </div>

        <div className="mt-4 grid gap-2.5 md:grid-cols-5">
          <div className="grid content-start gap-2.5 md:col-span-3">
            <div className="flex items-center gap-3 rounded-xl border bg-muted/20 p-3">
              <img
                src={unsplash(photos.avatar, 120)}
                alt=""
                loading="lazy"
                className="size-12 shrink-0 rounded-full object-cover"
              />
              <div className="grid min-w-0 flex-1 gap-2">
                <Field>Lumen Studio</Field>
                <Field>
                  <span className="text-muted-foreground">Handmade ceramics from Athens</span>
                </Field>
              </div>
            </div>

            <BlockCard icon={Share2} label="Social icons">
              <div className="flex items-center gap-2 text-muted-foreground">
                {[FaInstagram, FaTiktok, FaPinterestP, FaThreads].map((Icon, index) => {
                  return (
                    <span
                      key={index}
                      className="grid size-7 place-items-center rounded-full border bg-background"
                    >
                      <Icon className="size-3" />
                    </span>
                  );
                })}
                <span className="ml-1 text-[11px]">Synced from your accounts</span>
              </div>
            </BlockCard>

            <BlockCard icon={LinkIcon} label="Link" active>
              <Field focused>
                Shop the spring line
                <span className="ml-px inline-block h-3.5 w-px translate-y-0.5 animate-pulse bg-primary motion-reduce:animate-none" />
              </Field>
              <Field>
                <span className="text-muted-foreground">lumenstudio.co/spring</span>
              </Field>
            </BlockCard>

            <BlockCard icon={LinkIcon} label="Link">
              <p className="flex items-baseline justify-between gap-3 text-xs">
                <span className="truncate font-medium">Book a pottery class</span>
                <span className="truncate text-[11px] text-muted-foreground">
                  lumenstudio.co/classes
                </span>
              </p>
            </BlockCard>

            <BlockCard icon={Music} label="Music">
              <p className="flex items-center gap-2 truncate text-xs text-muted-foreground">
                <FaSpotify className="size-3.5 shrink-0 text-[#1db954]" />
                open.spotify.com/playlist/studio-vol-4
              </p>
            </BlockCard>

            <BlockCard icon={LinkIcon} label="Link · hidden until December" hidden>
              <p className="truncate text-xs font-medium">Holiday gift guide</p>
            </BlockCard>

            <div className="flex flex-wrap items-center gap-1.5 rounded-xl border border-dashed p-2.5">
              <span className="flex items-center gap-1.5 px-1.5 text-xs text-muted-foreground">
                <Plus className="size-3.5" />
                Add
              </span>
              {blockTypes.map((type) => {
                const Icon = type.icon;

                return (
                  <span
                    key={type.name}
                    className={cn(
                      "flex items-center gap-1.5 rounded-full border bg-background px-2.5 py-1 text-[11px] text-muted-foreground",
                      "hovered" in type &&
                        type.hovered &&
                        "border-primary/50 bg-primary/10 text-foreground",
                    )}
                  >
                    <Icon className="size-3" />
                    {type.name}
                  </span>
                );
              })}
            </div>
          </div>

          <div className="max-md:hidden md:col-span-2">
            <Preview />
          </div>
        </div>
      </div>
    </div>
  );
}

const chores: { when: string; now: React.ReactNode; before: string }[] = [
  {
    when: "Your bio link",
    before: "Paying for a separate link-in-bio app.",
    now: "It's built into your scheduler, on every plan.",
  },
  {
    when: "Social icons",
    before: "Adding every profile link by hand, again.",
    now: "Connected accounts show up as icons on their own.",
  },
  {
    when: "Your brand",
    before: "A page that looks like everyone else's.",
    now: "Your colours, fonts and buttons.",
  },
  {
    when: "Video & music",
    before: "Sending fans off to another app to listen.",
    now: "It plays right on the page.",
  },
  {
    when: "Seasonal links",
    before: "Deleting links you'll need again in May.",
    now: "Hide a block, bring it back later.",
  },
  {
    when: "Clients",
    before: "One more login for every client.",
    now: "A page for every workspace.",
  },
  {
    when: "Editing",
    before: "Guessing how it looks on a phone.",
    now: "A live phone preview while you edit.",
  },
];

const cardShapes = ["sm:col-span-2", "sm:row-span-2", "", "", "", "", "sm:col-span-2"];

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
              cardShapes[index],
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
            <LinkIcon className="size-4" aria-hidden />
            Link in bio
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            One link. <span className="text-muted-foreground">Everything you do.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            Turn the one link in your bio into a page with your shop, your latest video, your
            socials and the rest, styled to match your brand. Included on every plan.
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
              One page. <span className="text-muted-foreground">No extra app.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Cross out the bio-link busywork. Keep the page.
            </p>
          </div>
          <ChoreGrid />
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Before you <span className="text-muted-foreground">claim your link.</span>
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
