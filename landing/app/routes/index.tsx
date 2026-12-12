import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowRight,
  CalendarDays,
  ChartNoAxesColumn,
  Check,
  Clock,
  Code,
  GitPullRequest,
  Link as LinkIcon,
  MessageSquareQuote,
  Plus,
  Server,
  Sparkles,
  SquareTerminal,
  Trophy,
  Users,
  Workflow,
} from "lucide-react";
import { useEffect, useRef, useState } from "react";
import {
  FaFacebookF,
  FaGithub,
  FaInstagram,
  FaLinkedinIn,
  FaPinterestP,
  FaThreads,
  FaTiktok,
  FaXTwitter,
} from "react-icons/fa6";
import { RiOpenaiFill } from "react-icons/ri";
import { SiClaude, SiCursor, SiMake, SiZapier } from "react-icons/si";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, repositoryUrl, siteOrigin } from "~/lib/meta";

const pageTitle = "Social Media Scheduler with No Per-Seat Fees | Zilfu";

const description =
  "Open-source scheduler for Instagram, TikTok, LinkedIn and four more networks, with client approvals and analytics. Unlimited posts and teammates. From $19/month.";

const image = openGraphImage("/");

const plans = [
  { name: "Pro", price: 19 },
  { name: "Business", price: 79 },
  { name: "Scale", price: 179 },
];

const faq = [
  {
    question: "Can I connect more than one account per network?",
    answer:
      "Yes. Connect as many accounts per network as your plan allows, such as two Instagram profiles and three Facebook Pages, and publish to any combination at once. No second subscription, no separate logins.",
  },
  {
    question: "Do you charge per teammate or per seat?",
    answer:
      "No. Every plan includes unlimited teammates and workspaces. Add a freelancer for a week or bring a client in to review without changing the price.",
  },
  {
    question: "How do approvals work?",
    answer:
      "Send a post for approval instead of straight to the queue. A reviewer, whether a client, owner or manager, can approve it or send it back without touching your accounts, billing or settings.",
  },
  {
    question: "Which networks can I publish to?",
    answer:
      "Instagram, TikTok, Facebook, LinkedIn, Pinterest, Threads and X, each with its own settings, like TikTok privacy controls and Pinterest board selection.",
  },
  {
    question: "How much does Zilfu cost?",
    answer:
      "Plans start at $19/month. Every plan includes unlimited posts, teammates and workspaces. Choose Pro for 10 accounts, Business for 100 or Scale for 300.",
  },
  {
    question: "Is Zilfu open source?",
    answer:
      "Yes. The code is public on GitHub under the AGPL-3.0 license. You can read it, change it and run it on your own server. If you offer a changed version to other people as a service, you must share your changes under the same license.",
  },
];

export function meta() {
  return [
    { title: pageTitle },
    { name: "description", content: description },
    { name: "robots", content: "index,follow" },
    { tagName: "link", rel: "canonical", href: `${siteOrigin}/` },
    { property: "og:title", content: pageTitle },
    { property: "og:description", content: description },
    { property: "og:type", content: "website" },
    { property: "og:url", content: `${siteOrigin}/` },
    { property: "og:site_name", content: "Zilfu" },
    { property: "og:image", content: image },
    { name: "twitter:card", content: "summary_large_image" },
    { name: "twitter:title", content: pageTitle },
    { name: "twitter:description", content: description },
    { name: "twitter:image", content: image },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "SoftwareApplication",
        "@id": `${siteOrigin}/#software`,
        name: "Zilfu",
        applicationCategory: "BusinessApplication",
        operatingSystem: "Web",
        url: `${siteOrigin}/`,
        license: "https://www.gnu.org/licenses/agpl-3.0.html",
        sameAs: [repositoryUrl],
        description:
          "Open source. Plan, schedule, and publish social posts across every major network. Every plan includes unlimited posts, team members, and built-in approvals at one flat price, starting at $19/month.",
        offers: {
          "@type": "AggregateOffer",
          priceCurrency: "USD",
          lowPrice: "19",
          highPrice: "179",
          offerCount: plans.length,
          offers: plans.map((plan) => {
            return {
              "@type": "Offer",
              name: plan.name,
              price: String(plan.price),
              priceCurrency: "USD",
              category: "subscription",
              url: `${siteOrigin}/pricing`,
            };
          }),
        },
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
const tiles = [
  "1676125105332-608345abe20e",
  "1764072396689-953cc059db86",
  "1764507768733-667e135d8cb9",
  "1610206349499-c932c3b3aacb",
  "1771523351104-03d9c2cc347c",
  "1721328004336-c19ee38adcd1",
];

function Tile({ tone, className }: { tone: string; className?: string }) {
  return (
    <img
      src={`https://images.unsplash.com/photo-${tone}?w=480&q=70&auto=format&fit=crop`}
      alt=""
      loading="lazy"
      className={cn("block rounded-md bg-muted object-cover", className)}
    />
  );
}

const chip =
  "rounded-full border bg-background/90 px-3 py-1.5 text-xs font-medium shadow-lg shadow-black/30 backdrop-blur";

/** An inline icon chip that sits inside a sentence, sized to its font. */
function InlineChip({
  icon: Icon,
  children,
  to,
}: {
  icon: React.ComponentType<{ className?: string }>;
  children: React.ReactNode;
  to?: string;
}) {
  const content = (
    <>
      <span className="mr-[0.3em] inline-grid size-[1.15em] translate-y-[-0.08em] place-items-center rounded-[0.3em] border bg-muted align-middle text-muted-foreground">
        <Icon className="size-[0.6em]" aria-hidden />
      </span>
      {children}
    </>
  );

  const className =
    "whitespace-nowrap text-foreground decoration-muted-foreground/40 underline-offset-[0.2em] hover:underline";

  if (to) {
    return (
      <Link to={to} className={className}>
        {content}
      </Link>
    );
  }

  return <span className="whitespace-nowrap text-foreground">{content}</span>;
}

function N8nIcon({ className }: { className?: string }) {
  return (
    <svg viewBox="0 0 228 120" fill="currentColor" aria-hidden className={className}>
      <path d="M204 48C192.817 48 183.42 40.3514 180.756 30H153.248C147.382 30 142.376 34.241 141.412 40.0272L140.425 45.9456C139.489 51.5648 136.646 56.4554 132.626 60C136.646 63.5446 139.489 68.4352 140.425 74.0544L141.412 79.9728C142.376 85.759 147.382 90 153.248 90H156.756C159.42 79.6486 168.817 72 180 72C193.255 72 204 82.7452 204 96C204 109.255 193.255 120 180 120C168.817 120 159.42 112.351 156.756 102H153.248C141.516 102 131.504 93.5181 129.575 81.9456L128.588 76.0272C127.624 70.241 122.618 66 116.752 66H107.244C104.58 76.3514 95.183 84 84 84C72.817 84 63.4204 76.3514 60.7561 66H47.2439C44.5796 76.3514 35.183 84 24 84C10.7452 84 0 73.2548 0 60C0 46.7452 10.7452 36 24 36C35.183 36 44.5796 43.6486 47.2439 54H60.7561C63.4204 43.6486 72.817 36 84 36C95.183 36 104.58 43.6486 107.244 54H116.752C122.618 54 127.624 49.759 128.588 43.9728L129.575 38.0544C131.504 26.4819 141.516 18 153.248 18L180.756 18C183.42 7.64864 192.817 0 204 0C217.255 0 228 10.7452 228 24C228 37.2548 217.255 48 204 48ZM204 36C210.627 36 216 30.6274 216 24C216 17.3726 210.627 12 204 12C197.373 12 192 17.3726 192 24C192 30.6274 197.373 36 204 36ZM24 72C30.6274 72 36 66.6274 36 60C36 53.3726 30.6274 48 24 48C17.3726 48 12 53.3726 12 60C12 66.6274 17.3726 72 24 72ZM96 60C96 66.6274 90.6274 72 84 72C77.3726 72 72 66.6274 72 60C72 53.3726 77.3726 48 84 48C90.6274 48 96 53.3726 96 60ZM192 96C192 102.627 186.627 108 180 108C173.373 108 168 102.627 168 96C168 89.3726 173.373 84 180 84C186.627 84 192 89.3726 192 96Z" />
    </svg>
  );
}

const networkLogos = [
  { label: "Instagram", icon: FaInstagram, to: "/channels/instagram" },
  { label: "TikTok", icon: FaTiktok, to: "/channels/tiktok" },
  { label: "Facebook", icon: FaFacebookF, to: "/channels/facebook" },
  { label: "LinkedIn", icon: FaLinkedinIn, to: "/channels/linkedin" },
  { label: "Pinterest", icon: FaPinterestP, to: "/channels/pinterest" },
  { label: "Threads", icon: FaThreads, to: "/channels/threads" },
  { label: "X", icon: FaXTwitter, to: "/channels/x" },
];

const tools = [
  { label: "Claude", icon: SiClaude },
  { label: "ChatGPT", icon: RiOpenaiFill },
  { label: "Codex", icon: RiOpenaiFill },
  { label: "Cursor", icon: SiCursor },
  { label: "n8n", icon: N8nIcon },
  { label: "Zapier", icon: SiZapier },
  { label: "Make", icon: SiMake },
];

const letterDelay = 28;

const letterDuration = 320;

/**
 * Cycles through the tools that can drive Zilfu, as an inline chip. Letters
 * drop out one after another, then the next name falls in the same way.
 */
function RotatingTool() {
  const [index, setIndex] = useState(0);

  const [phase, setPhase] = useState<"shown" | "leaving" | "entering">("shown");

  const current = useRef(0);

  useEffect(() => {
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
      return;
    }

    let swap: number | undefined;

    let frame: number | undefined;

    const timer = window.setInterval(() => {
      setPhase("leaving");

      const leave = letterDuration + tools[current.current].label.length * letterDelay;

      swap = window.setTimeout(() => {
        current.current = (current.current + 1) % tools.length;
        setIndex(current.current);
        setPhase("entering");
        frame = window.requestAnimationFrame(() => {
          frame = window.requestAnimationFrame(() => {
            setPhase("shown");
          });
        });
      }, leave);
    }, 2800);

    return () => {
      window.clearInterval(timer);
      window.clearTimeout(swap);
      if (frame !== undefined) {
        window.cancelAnimationFrame(frame);
      }
    };
  }, []);

  const tool = tools[index];

  const Icon = tool.icon;

  const motion = cn(
    "inline-block ease-[cubic-bezier(0.2,0.7,0.2,1)]",
    phase === "entering"
      ? "-translate-y-[0.35em] opacity-0 blur-[3px] transition-none"
      : "transition-[opacity,translate,filter] duration-320",
    phase === "leaving" && "translate-y-[0.35em] opacity-0 blur-[3px]",
    phase === "shown" && "translate-y-0 opacity-100 blur-0",
  );

  return (
    <>
      <span aria-hidden className="inline-block whitespace-nowrap text-foreground">
        <span className={cn(motion, "mr-[0.3em]")}>
          <span className="inline-grid size-[1.15em] translate-y-[-0.08em] place-items-center rounded-[0.3em] border bg-muted align-middle text-muted-foreground">
            <Icon className={tool.label === "n8n" ? "h-[0.45em] w-[0.8em]" : "size-[0.6em]"} />
          </span>
        </span>
        {[...tool.label].map((letter, position) => {
          return (
            <span
              key={`${tool.label}-${position}`}
              className={motion}
              style={{ transitionDelay: `${(position + 1) * letterDelay}ms` }}
            >
              {letter}
            </span>
          );
        })}
      </span>
      <span className="sr-only">
        {tools
          .map((item) => {
            return item.label;
          })
          .join(", ")}
      </span>
    </>
  );
}

function LogoStrip() {
  return (
    <div className="flex flex-wrap items-center gap-x-10 gap-y-5 text-muted-foreground">
      <div className="flex items-center gap-4">
        <span className="text-xs">Publishes to</span>
        <ul className="flex items-center gap-3.5">
          {networkLogos.map((logo) => {
            const Icon = logo.icon;

            return (
              <li key={logo.label}>
                <Link
                  to={logo.to}
                  title={logo.label}
                  className="block transition-colors hover:text-foreground"
                >
                  <Icon className="size-4" aria-hidden />
                  <span className="sr-only">{logo.label}</span>
                </Link>
              </li>
            );
          })}
        </ul>
      </div>
    </div>
  );
}

function Ctas() {
  return (
    <div className="flex flex-wrap items-center gap-3">
      <Button asChild size="lg" className="px-4">
        <a href={appUrl("/signup")}>Get started</a>
      </Button>
      <Button asChild size="lg" variant="outline" className="px-4">
        <a href="/pricing">See pricing</a>
      </Button>
    </div>
  );
}

function SectionHeading({ title, lead }: { title: React.ReactNode; lead?: string }) {
  return (
    <div className="mx-auto max-w-2xl text-center">
      <h2 className="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">{title}</h2>
      {lead && <p className="mt-4 text-lg text-pretty text-muted-foreground">{lead}</p>}
    </div>
  );
}

const network = {
  instagram: {
    icon: FaInstagram,
    tone: "bg-linear-to-br from-[#f58529] via-[#dd2a7b] to-[#8134af]",
  },
  tiktok: { icon: FaTiktok, tone: "bg-black" },
  linkedin: { icon: FaLinkedinIn, tone: "bg-[#0a66c2]" },
  facebook: { icon: FaFacebookF, tone: "bg-[#0866ff]" },
  pinterest: { icon: FaPinterestP, tone: "bg-[#e60023]" },
  threads: { icon: FaThreads, tone: "bg-black" },
  x: { icon: FaXTwitter, tone: "bg-black" },
};

function NetworkMark({ id, className }: { id: keyof typeof network; className?: string }) {
  const { icon: Icon, tone } = network[id];

  return (
    <span
      className={cn(
        "grid size-5 shrink-0 place-items-center rounded-full text-white ring-2 ring-background",
        tone,
        className,
      )}
    >
      <Icon className="size-2.5" />
    </span>
  );
}

function CalendarVisual() {
  const hand = [
    {
      photo: tiles[4],
      slot: "Mon 9:00",
      net: "instagram" as const,
      turn: "-rotate-12 translate-y-4",
    },
    { photo: tiles[2], slot: "Tue 18:00", net: "tiktok" as const, turn: "-rotate-4" },
    { photo: tiles[5], slot: "Thu 8:30", net: "linkedin" as const, turn: "rotate-4" },
    {
      photo: tiles[0],
      slot: "Sat 10:00",
      net: "pinterest" as const,
      turn: "rotate-12 translate-y-4",
    },
  ];

  return (
    <div className="flex -space-x-6">
      {hand.map((card) => {
        return (
          <div key={card.slot} className={cn("relative w-24 sm:w-28", card.turn)}>
            <Tile
              tone={card.photo}
              className="aspect-4/5 w-full rounded-xl border-2 border-background shadow-xl shadow-black/40"
            />
            <NetworkMark id={card.net} className="absolute top-2 left-2" />
            <span className="absolute -bottom-3 left-1/2 -translate-x-1/2 rounded-full border bg-background px-2 py-0.5 text-[11px] font-medium whitespace-nowrap tabular-nums">
              {card.slot}
            </span>
          </div>
        );
      })}
    </div>
  );
}

const profiles = [
  {
    handle: "@lumen.shop",
    followers: "3.1k",
    cover: tiles[5],
    avatar: tiles[1],
    picked: true,
    turn: "-rotate-8 translate-y-3",
  },
  {
    handle: "@lumenstudio",
    followers: "12.4k",
    cover: tiles[4],
    avatar: tiles[0],
    picked: true,
    turn: "z-10 -translate-y-2",
  },
  {
    handle: "@lumen.kids",
    followers: "1.8k",
    cover: tiles[2],
    avatar: tiles[3],
    picked: false,
    turn: "rotate-8 translate-y-3",
  },
];

function AccountsVisual() {
  return (
    <div className="relative">
      <div className="flex items-center -space-x-6">
        {profiles.map((profile) => {
          return (
            <div key={profile.handle} className={cn("relative", profile.turn)}>
              <div
                className={cn(
                  "w-32 overflow-hidden rounded-xl border bg-background shadow-xl shadow-black/40 sm:w-36",
                  profile.picked ? "border-primary/60" : "opacity-60",
                )}
              >
                <Tile tone={profile.cover} className="aspect-[2/1] w-full rounded-none" />
                <div className="px-3 pb-3">
                  <span className="relative -mt-5 block w-fit">
                    <Tile
                      tone={profile.avatar}
                      className="size-10 rounded-full border-2 border-background"
                    />
                    <NetworkMark id="instagram" className="absolute -right-1 -bottom-0.5 size-4" />
                  </span>
                  <p className="mt-1.5 truncate text-[11px] font-medium">{profile.handle}</p>
                  <p className="text-[10px] text-muted-foreground tabular-nums">
                    {profile.followers} followers
                  </p>
                </div>
              </div>
              <span
                className={cn(
                  "absolute -top-2 -right-2 grid size-5 place-items-center rounded-full ring-2 ring-background",
                  profile.picked ? "bg-primary text-primary-foreground" : "border bg-background",
                )}
              >
                {profile.picked && <Check className="size-3" />}
              </span>
            </div>
          );
        })}
      </div>
      <span
        className={cn(
          chip,
          "absolute -bottom-12 left-1/2 flex -translate-x-1/2 items-center gap-1.5 whitespace-nowrap",
        )}
      >
        <NetworkMark id="instagram" className="size-4" />
        Posting to 2 of 3 accounts
      </span>
    </div>
  );
}

const trail = [
  { mark: "Y", who: "You", what: "sent it for review", tone: "bg-muted text-foreground" },
  { mark: "check", who: "Maya", what: "approved it", tone: "bg-emerald-500 text-white" },
  {
    mark: "clock",
    who: "Scheduled",
    what: "for Fri 9:00",
    tone: "bg-primary text-primary-foreground",
  },
];

function ApproveVisual() {
  return (
    <div className="flex items-center gap-4">
      <Tile
        tone={tiles[1]}
        className="aspect-4/5 w-24 -rotate-3 rounded-xl border-2 border-background shadow-xl shadow-black/40 sm:w-28"
      />
      <ol className="relative w-52 space-y-4 rounded-xl border bg-background p-4 shadow-xl shadow-black/40">
        <span className="absolute top-7 bottom-7 left-[1.85rem] w-px bg-border" />
        {trail.map((step) => {
          return (
            <li key={step.who} className="relative flex items-center gap-3 text-xs">
              <span
                className={cn(
                  "grid size-6 shrink-0 place-items-center rounded-full text-[11px] font-semibold",
                  step.tone,
                )}
              >
                {step.mark === "check" ? (
                  <Check className="size-3.5" />
                ) : step.mark === "clock" ? (
                  <Clock className="size-3.5" />
                ) : (
                  step.mark
                )}
              </span>
              <span>
                <span className="font-medium">{step.who}</span>{" "}
                <span className="text-muted-foreground">{step.what}</span>
              </span>
            </li>
          );
        })}
      </ol>
    </div>
  );
}

// Portraits are hotlinked from Unsplash, as its guidelines ask.
const team = [
  "1494790108377-be9c29b29330",
  "1507003211169-0a1dd7228f2d",
  "1438761681033-6461ffad8d80",
  "1500648767791-00dcc994a43e",
  "1534528741775-53994a69daeb",
  "1506794778202-cad84cf45f1d",
  "1544005313-94ddf0286df2",
];

function TeamVisual() {
  return (
    <div className="relative">
      <div className="flex -space-x-3">
        {team.map((portrait) => {
          return (
            <img
              key={portrait}
              src={`https://images.unsplash.com/photo-${portrait}?w=96&h=96&q=70&auto=format&fit=crop&crop=faces`}
              alt=""
              loading="lazy"
              className="size-12 rounded-full border-2 border-background bg-muted object-cover shadow-xl shadow-black/40"
            />
          );
        })}
        <span className="grid size-12 place-items-center rounded-full border-2 border-dashed border-muted-foreground/40 bg-background text-muted-foreground">
          <Plus className="size-4" />
        </span>
      </div>
      <span className={cn(chip, "absolute -top-10 -left-6 flex -rotate-3 items-center gap-1.5")}>
        <Users className="size-3.5 text-muted-foreground" />
        Unlimited teammates
      </span>
      <span className={cn(chip, "absolute -right-4 -bottom-10 flex rotate-3 items-center gap-1.5")}>
        Per seat <span className="text-primary">$0</span>
      </span>
    </div>
  );
}

function AnalyticsVisual() {
  return (
    <div className="relative">
      <Tile
        tone={tiles[4]}
        className="aspect-4/5 w-32 rounded-xl shadow-xl shadow-black/40 sm:w-36"
      />
      <span className={cn(chip, "absolute top-4 -left-24 flex items-center gap-1.5")}>
        <NetworkMark id="instagram" className="size-4" />
        4.1k reach
      </span>
      <span className={cn(chip, "absolute top-1/2 -right-28 flex items-center gap-1.5")}>
        <NetworkMark id="pinterest" className="size-4" />
        534 saves
        <span className="text-primary">+22%</span>
      </span>
      <span className={cn(chip, "absolute bottom-5 -left-20 flex items-center gap-1.5")}>
        <NetworkMark id="tiktok" className="size-4" />
        14.2k views
      </span>
    </div>
  );
}

const bioLinks = [
  { label: "Shop the spring collection", thumb: tiles[5] },
  { label: "Book a studio class", thumb: tiles[2] },
  { label: "Read the journal", thumb: tiles[4] },
];

function BioVisual() {
  return (
    <div className="relative -rotate-2">
      <div className="w-52 overflow-hidden rounded-3xl border bg-linear-to-b from-[#2b211b] to-background shadow-xl shadow-black/40">
        <Tile tone={tiles[3]} className="aspect-[4/1] w-full rounded-none" />
        <div className="px-3 pb-3">
          <div className="-mt-5 flex items-end gap-2">
            <Tile tone={tiles[0]} className="size-10 rounded-full border-2 border-background" />
            <div className="ml-auto flex gap-2 pb-1 text-muted-foreground">
              <FaInstagram className="size-3" />
              <FaTiktok className="size-3" />
              <FaPinterestP className="size-3" />
            </div>
          </div>
          <p className="mt-1.5 text-xs font-medium">Lumen Studio</p>
          <p className="text-[10px] text-muted-foreground">Handmade ceramics, made slowly</p>
          <ul className="mt-2.5 space-y-1">
            {bioLinks.map((link) => {
              return (
                <li
                  key={link.label}
                  className="flex items-center gap-2 rounded-full bg-[#f3e7dc] p-0.5 pr-3 text-[10px] font-medium text-[#2b211b]"
                >
                  <Tile tone={link.thumb} className="size-5 shrink-0 rounded-full" />
                  <span className="truncate">{link.label}</span>
                </li>
              );
            })}
          </ul>
        </div>
      </div>
      <span className={cn(chip, "absolute -top-4 -right-20 flex rotate-6 items-center gap-1.5")}>
        <LinkIcon className="size-3.5 text-primary" />
        zilfu.link/lumenstudio
      </span>
    </div>
  );
}

const showcase = [
  {
    title: "One calendar for every account",
    body: "Write the post once, tick the accounts it goes to, and it lands on the calendar at its own time.",
    visual: <CalendarVisual />,
  },
  {
    title: "Several accounts per network",
    body: "Two Instagrams, five TikToks, a page per location. Sort them into workspaces by brand or client.",
    visual: <AccountsVisual />,
  },
  {
    title: "Review before anything publishes",
    body: "Send a post to a client or manager. They approve it or send it back, and never touch your accounts.",
    visual: <ApproveVisual />,
  },
  {
    title: "Unlimited teammates and workspaces",
    body: "Bring in the whole team, a freelancer for a month and every client who only wants to look.",
    visual: <TeamVisual />,
  },
  {
    title: "Analytics for every network",
    body: "Reach and engagement for every post, plus what each network counts on its own, like Pinterest saves.",
    visual: <AnalyticsVisual />,
  },
  {
    title: "A page behind your bio link",
    body: "Turn the one link you get into a page of links, images and embeds, themed to match your brand.",
    visual: <BioVisual />,
  },
];

const channels = [
  { id: "instagram" as const, name: "Instagram", body: "Reels, carousels and photos" },
  { id: "tiktok" as const, name: "TikTok", body: "Videos and photo carousels" },
  { id: "linkedin" as const, name: "LinkedIn", body: "Profiles and company pages" },
  { id: "facebook" as const, name: "Facebook", body: "Page posts, photos and Reels" },
  { id: "pinterest" as const, name: "Pinterest", body: "Image and video pins" },
  { id: "threads" as const, name: "Threads", body: "Posts, photos and carousels" },
  { id: "x" as const, name: "X", body: "Posts, images and video" },
];

const agents = [
  {
    icon: Sparkles,
    title: "Via ChatGPT or Claude",
    body: "Connect over MCP and ask in plain language: draft next week's posts, put them on the calendar, or read last month's numbers back.",
    to: "/docs/mcp-overview",
  },
  {
    icon: SquareTerminal,
    title: "Via Claude Code",
    body: "Create and schedule posts without leaving your terminal. The CLI runs the commands and reads the output back.",
    to: "/docs/cli-getting-started",
  },
  {
    icon: MessageSquareQuote,
    title: "Via Codex, Cursor or Zed",
    body: "The MCP server works with any client that speaks the protocol, with the same tools on the same token.",
    to: "/docs/mcp-connecting",
  },
  {
    icon: Workflow,
    title: "Automate everything",
    body: "Every plan includes a documented REST API, so n8n, Make, Zapier or your own script can create and schedule posts.",
    to: "/docs/api-quickstart",
  },
];

const openSource = [
  {
    icon: Code,
    title: "Read the code",
    body: "All of Zilfu is public on GitHub, so you can see how it handles your posts and your accounts.",
    href: repositoryUrl,
  },
  {
    icon: Server,
    title: "Run it yourself",
    body: "The AGPL-3.0 license lets you use, change and host Zilfu on your own server. Offer a changed version as a service and you share your changes too.",
    href: `${repositoryUrl}/blob/main/LICENSE`,
  },
  {
    icon: GitPullRequest,
    title: "Help shape it",
    body: "Report a bug, suggest an idea, fix a docs page or send a pull request. You don't have to write code to help.",
    to: "/docs/contributing",
  },
];

export default function Page() {
  return (
    <>
      <main id="main-content" className="mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
        <section className="pt-16 sm:pt-24">
          <h1 className="sr-only">Zilfu, the social media scheduler</h1>
          <div className="flex flex-wrap items-center gap-x-8 gap-y-3">
            <a
              href={repositoryUrl}
              target="_blank"
              rel="noopener"
              className="group inline-flex items-center gap-2 text-sm text-muted-foreground transition-colors hover:text-foreground"
            >
              <FaGithub className="size-4 text-foreground" aria-hidden />
              <span>
                <span className="font-medium text-foreground">Open source</span> on GitHub
              </span>
              <ArrowRight
                className="size-3.5 transition-transform group-hover:translate-x-0.5"
                aria-hidden
              />
            </a>
            <a
              href="https://www.uneed.best/tool/zilfu"
              target="_blank"
              rel="noopener"
              className="group inline-flex items-center gap-2 text-sm text-muted-foreground transition-colors hover:text-foreground"
            >
              <Trophy className="size-4 text-amber-400" aria-hidden />
              <span>
                Daily winner on <span className="font-medium text-foreground">Uneed</span>
              </span>
              <ArrowRight
                className="size-3.5 transition-transform group-hover:translate-x-0.5"
                aria-hidden
              />
            </a>
          </div>
          <p className="mt-6 max-w-4xl text-[clamp(1.625rem,3.2vw,2.625rem)] leading-[1.3] font-medium tracking-tight text-pretty text-muted-foreground">
            <span className="text-foreground">Sunset on the beach. Your post just went live.</span>{" "}
            The week{" "}
            <span className="whitespace-nowrap">
              sits{" "}
              <InlineChip icon={Check} to="/features/approvals">
                approved
              </InlineChip>
            </span>{" "}
            <span className="whitespace-nowrap">
              on the{" "}
              <InlineChip icon={CalendarDays} to="/features/scheduling">
                calendar
              </InlineChip>
              ,
            </span>{" "}
            <span className="whitespace-nowrap">
              and{" "}
              <InlineChip icon={ChartNoAxesColumn} to="/features/analytics">
                analytics
              </InlineChip>
            </span>{" "}
            keep score. Meet <span className="text-foreground">Zilfu,</span> your social companion,{" "}
            <span className="whitespace-nowrap">
              on call in <RotatingTool />
            </span>
          </p>
          <div className="mt-10">
            <Ctas />
          </div>
          <div className="mt-12">
            <LogoStrip />
          </div>
          <div className="mt-16 rounded-3xl border bg-muted/20 p-2 sm:mt-20 sm:p-3">
            <img
              src="/images/home/app-calendar.webp"
              alt="Zilfu content calendar in dark mode, showing a month of scheduled and published posts across Instagram, TikTok and LinkedIn"
              width={1600}
              height={1000}
              fetchPriority="high"
              decoding="async"
              className="block w-full rounded-2xl border"
            />
          </div>
        </section>

        <section className="mx-auto grid max-w-5xl gap-8 py-24 sm:py-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Made for agencies, businesses{" "}
              <span className="text-muted-foreground">and creators.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              One flat bill, however big the team gets.
            </p>
          </div>
          <p className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
            Agencies get{" "}
            <span className="whitespace-nowrap">
              a <InlineChip icon={Users}>workspace</InlineChip>
            </span>{" "}
            per client, businesses{" "}
            <span className="whitespace-nowrap">
              get{" "}
              <InlineChip icon={Check} to="/features/approvals">
                sign-off
              </InlineChip>
            </span>{" "}
            before anything posts, creators keep every channel on{" "}
            <span className="whitespace-nowrap">
              one{" "}
              <InlineChip icon={CalendarDays} to="/features/scheduling">
                calendar
              </InlineChip>
              .
            </span>{" "}
            Nobody is billed per seat, so{" "}
            <span className="text-foreground">a bigger team never costs you more</span>, and{" "}
            <span className="whitespace-nowrap">
              every plan has{" "}
              <InlineChip icon={ChartNoAxesColumn} to="/features/analytics">
                analytics
              </InlineChip>
              .
            </span>
          </p>
        </section>

        <section className="pb-24 sm:pb-32">
          <SectionHeading
            title={
              <>
                One place for every account,{" "}
                <span className="text-muted-foreground">post and approval.</span>
              </>
            }
            lead="Everything you need to publish, nothing you pay extra for."
          />
          <div className="mx-auto mt-14 grid max-w-5xl gap-4 md:grid-cols-2">
            {showcase.map((item) => {
              return (
                <div key={item.title} className="rounded-2xl border p-3">
                  <div
                    className="grid h-72 place-items-center overflow-hidden rounded-xl border bg-muted/15 bg-[radial-gradient(var(--color-border)_1px,transparent_1px)] bg-size-[18px_18px]"
                    aria-hidden
                  >
                    {item.visual}
                  </div>
                  <div className="p-3 pt-5">
                    <h3 className="font-medium">{item.title}</h3>
                    <p className="mt-1.5 text-[15px] leading-6 text-pretty text-muted-foreground">
                      {item.body}
                    </p>
                  </div>
                </div>
              );
            })}
          </div>
        </section>

        <section className="pb-24 sm:pb-32">
          <SectionHeading
            title={
              <>
                Every network you post to, <span className="text-muted-foreground">covered.</span>
              </>
            }
            lead="Each with its own settings, from TikTok privacy to Pinterest boards."
          />
          <ul className="mx-auto mt-14 grid max-w-5xl grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            {channels.map((channel) => {
              const Icon = network[channel.id].icon;

              return (
                <li key={channel.id}>
                  <Link
                    to={`/channels/${channel.id}`}
                    className="group flex h-full flex-col rounded-2xl border p-5 transition-colors hover:bg-muted/30"
                  >
                    <Icon className="size-6 text-foreground" aria-hidden />
                    <span className="mt-6 font-medium">{channel.name}</span>
                    <span className="mt-1 text-sm text-muted-foreground">{channel.body}</span>
                  </Link>
                </li>
              );
            })}
            <li className="flex flex-col rounded-2xl border border-dashed p-5">
              <Plus className="size-6 text-muted-foreground" aria-hidden />
              <span className="mt-6 font-medium">Coming soon</span>
              <span className="mt-1 text-sm text-muted-foreground">More networks on the way</span>
            </li>
          </ul>
        </section>

        <section className="mx-auto max-w-5xl pb-24 sm:pb-32">
          <figure className="rounded-3xl border p-8 sm:p-12">
            <blockquote className="text-2xl leading-[1.45] font-medium tracking-tight text-pretty text-muted-foreground sm:text-3xl">
              "Huge shoutout to Renny for building Zilfu. I initially started using it for content
              management and scheduling, but ended up using it to power{" "}
              <span className="text-foreground">this entire bio page too.</span> It's honestly one
              of those indie products that deserves way more attention."
            </blockquote>
            <figcaption className="mt-8 flex items-center gap-3">
              <img
                src="/images/home/avatar-vamsi.webp"
                alt=""
                width={44}
                height={44}
                loading="lazy"
                className="size-11 rounded-full"
              />
              <span>
                <span className="block font-medium">Vamsi Krishna</span>
                <a
                  href="https://www.threads.com/@guyrandomcreates/post/DZkU8thGnTj"
                  target="_blank"
                  rel="noopener"
                  className="flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                  <FaThreads className="size-3.5" aria-hidden />
                  @guyrandomcreates
                </a>
              </span>
            </figcaption>
          </figure>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 pb-24 sm:pb-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Let an AI agent <span className="text-muted-foreground">run your social.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              The same tools for your assistant, your terminal and your automations.
            </p>
          </div>
          <ul className="border-t">
            {agents.map((agent) => {
              const Icon = agent.icon;

              return (
                <li key={agent.title} className="flex gap-5 border-b py-6 sm:gap-6 sm:py-7">
                  <Icon className="mt-1.5 size-5 shrink-0 text-muted-foreground" aria-hidden />
                  <p className="text-xl leading-snug font-medium tracking-tight text-pretty text-muted-foreground sm:text-2xl">
                    <Link
                      to={agent.to}
                      className="text-foreground underline-offset-[6px] hover:underline"
                    >
                      {agent.title}.
                    </Link>{" "}
                    {agent.body}
                  </p>
                </li>
              );
            })}
          </ul>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 pb-24 sm:pb-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Open source, <span className="text-muted-foreground">built in the open.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              The scheduler you sign in to is code anyone can read, run and improve.
            </p>
          </div>
          <ul className="border-t">
            {openSource.map((item) => {
              const Icon = item.icon;

              const linkClass = "text-foreground underline-offset-[6px] hover:underline";

              return (
                <li key={item.title} className="flex gap-5 border-b py-6 sm:gap-6 sm:py-7">
                  <Icon className="mt-1.5 size-5 shrink-0 text-muted-foreground" aria-hidden />
                  <p className="text-xl leading-snug font-medium tracking-tight text-pretty text-muted-foreground sm:text-2xl">
                    {item.to ? (
                      <Link to={item.to} className={linkClass}>
                        {item.title}.
                      </Link>
                    ) : (
                      <a href={item.href} target="_blank" rel="noopener" className={linkClass}>
                        {item.title}.
                      </a>
                    )}{" "}
                    {item.body}
                  </p>
                </li>
              );
            })}
          </ul>
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Common <span className="text-muted-foreground">questions.</span>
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
