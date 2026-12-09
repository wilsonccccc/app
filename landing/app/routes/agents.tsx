import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  ArrowRight,
  Check,
  Copy,
  Plus,
  ShieldCheck,
  SquareTerminal,
  Webhook,
  Code as CodeIcon,
  Sparkles,
} from "lucide-react";
import { useState } from "react";
import {
  FaFacebookF,
  FaInstagram,
  FaLinkedinIn,
  FaPinterestP,
  FaThreads,
  FaTiktok,
  FaXTwitter,
} from "react-icons/fa6";
import { SiClaude, SiCursor, SiGithubactions, SiZedindustries } from "react-icons/si";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { appUrl } from "~/data/docs";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Social Media CLI for AI Agents: Schedule & Publish | Zilfu";

const description =
  "Let your AI agent run your social: sixteen commands to schedule, publish and analyse across 7 networks. Nothing publishes until you approve. Plans from $19/month.";

const url = `${siteOrigin}/agents`;

const image = openGraphImage("/agents");

const install = "npm install -g @zilfu/cli";

const faq = [
  {
    question: "Which AI assistants and agents work with Zilfu?",
    answer:
      "Anything that can run a shell command: Claude Code, an agent framework, a cron job, a CI step. There is no SDK to install and no integration to build. The agent runs a command and reads the output. A hosted MCP server and a REST API are there too, if your agent would rather use one of those.",
  },
  {
    question: "Why a CLI rather than just an API?",
    answer:
      "Because a CLI is the interface most agents already know how to use. No SDK, no generated client, no auth flow to implement. Every command that talks to the API also takes --json, so what comes back parses without scraping a table.",
  },
  {
    question: "Is it safe to let an AI agent post for me?",
    answer:
      "You decide how much rope it gets. Tokens are scoped to your account and revocable any time. Ask the agent for drafts and nothing goes live until you approve, or invite it as a teammate without publish permission and everything it creates goes to the approval queue. Every action shows up in your calendar, so nothing publishes silently.",
  },
  {
    question: "Which plans include the CLI?",
    answer:
      "Every plan, starting at $19/month. All sixteen commands are included, with unlimited posts. Higher tiers raise how many accounts you can connect.",
  },
  {
    question: "How does the agent authenticate?",
    answer:
      "Run zilfu login --web to authorise in the browser, or set the ZILFU_TOKEN environment variable for a headless agent. One token covers every workspace you belong to, and works on the CLI and the API alike.",
  },
  {
    question: "Which social networks can an agent publish to?",
    answer:
      "All seven Zilfu supports: Instagram, TikTok, Facebook, LinkedIn, Pinterest, Threads and X, including multi-account posting, media uploads, and multi-part threads where the network supports them.",
  },
  {
    question: "Can it read analytics back?",
    answer:
      "Yes: per space, per account, or per published post, so an agent can look at what landed last month before it plans next month. A metric the network doesn't report prints as a dash, and null in JSON, rather than a zero your agent would repeat as fact.",
  },
  {
    question: "What about rate limits?",
    answer:
      "The CLI and the API share per-token rate limits sized for real agent workflows, documented in the docs. Building something heavier? Get in touch and we'll work out the right ceiling.",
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
    { property: "og:image:alt", content: "Zilfu, the social media CLI your AI agent can run" },
    { name: "twitter:card", content: "summary_large_image" },
    { name: "twitter:title", content: pageTitle },
    { name: "twitter:description", content: description },
    { name: "twitter:image", content: image },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "SoftwareApplication",
        name: "Zilfu CLI",
        applicationCategory: "DeveloperApplication",
        operatingSystem: "macOS, Linux, Windows",
        url,
        offers: { "@type": "Offer", price: "19", priceCurrency: "USD" },
      },
    },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "BreadcrumbList",
        itemListElement: [
          { "@type": "ListItem", position: 1, name: "Zilfu", item: `${siteOrigin}/` },
          { "@type": "ListItem", position: 2, name: "AI agents CLI", item: url },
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

const tone = {
  $: "text-primary select-none",
  k: "text-[#c792ea]",
  f: "text-[#82aaff]",
  s: "text-[#c3e88d]",
  c: "text-muted-foreground",
  o: "text-muted-foreground",
  ok: "text-[#3fae5a]",
  ask: "text-foreground font-medium",
  t: "",
};

type Line = [keyof typeof tone, string][];

const notRunnable = new Set(["c", "o", "ok", "ask"]);

// The copy button takes the commands only: no comments, no output, no prompt sign.
function runnable(lines: Line[]) {
  return lines
    .filter((line) => {
      return line.length > 0 && !notRunnable.has(line[0][0]);
    })
    .map((line) => {
      return line
        .filter(([kind]) => {
          return kind !== "$";
        })
        .map(([, text]) => {
          return text;
        })
        .join("");
    })
    .join("\n")
    .trim();
}

const scenarios: { id: string; label: string; chrome: string; lines: Line[] }[] = [
  {
    id: "ask",
    label: "Just ask",
    chrome: "Claude Code",
    lines: [
      [["ask", "> Take Friday's changelog, write it up for LinkedIn and X,"]],
      [["ask", "  attach the hero image and schedule both for 6pm."]],
      [],
      [["c", "Claude runs:"]],
      [
        ["$", "$ "],
        ["k", "zilfu"],
        ["t", " accounts list "],
        ["f", "--space"],
        ["t", " 1 "],
        ["f", "--json"],
      ],
      [
        ["$", "$ "],
        ["k", "zilfu"],
        ["t", " media upload "],
        ["f", "--file"],
        ["t", " ./assets/hero.png"],
      ],
      [
        ["$", "$ "],
        ["k", "zilfu"],
        ["t", " posts create "],
        ["f", "--space"],
        ["t", " 1 "],
        ["f", "--account"],
        ["t", " 12 "],
        ["f", "--account"],
        ["t", " 15 \\"],
      ],
      [
        ["t", "    "],
        ["f", "--text"],
        ["s", ' "This week: realtime comments, faster analytics…"'],
        ["t", " \\"],
      ],
      [
        ["t", "    "],
        ["f", "--account-text"],
        ["s", ' 15="Three shipped this week. The long version →"'],
        ["t", " \\"],
      ],
      [
        ["t", "    "],
        ["f", "--at"],
        ["t", " 2026-10-23T18:00:00Z"],
      ],
      [],
      [["o", "id   account_id  status     scheduled_at"]],
      [
        ["o", "502  12          "],
        ["ok", "scheduled"],
        ["o", "  2026-10-23T18:00:00Z"],
      ],
      [
        ["o", "503  15          "],
        ["ok", "scheduled"],
        ["o", "  2026-10-23T18:00:00Z"],
      ],
    ],
  },
  {
    id: "fanout",
    label: "Every account",
    chrome: "Terminal",
    lines: [
      [["c", "# Four accounts, one call. One post each, all at 9am."]],
      [
        ["$", "$ "],
        ["k", "zilfu"],
        ["t", " posts create "],
        ["f", "--space"],
        ["t", " 1 \\"],
      ],
      [
        ["t", "    "],
        ["f", "--account"],
        ["t", " 12 "],
        ["f", "--account"],
        ["t", " 13 "],
        ["f", "--account"],
        ["t", " 15 "],
        ["f", "--account"],
        ["t", " 18 \\"],
      ],
      [
        ["t", "    "],
        ["f", "--text"],
        ["s", ' "Launching today."'],
        ["t", " \\"],
      ],
      [
        ["t", "    "],
        ["f", "--at"],
        ["t", " 2026-10-23T09:00:00Z"],
      ],
      [],
      [["o", "id   account_id  status     scheduled_at"]],
      [
        ["o", "610  12          "],
        ["ok", "scheduled"],
        ["o", "  2026-10-23T09:00:00Z"],
      ],
      [
        ["o", "611  13          "],
        ["ok", "scheduled"],
        ["o", "  2026-10-23T09:00:00Z"],
      ],
      [
        ["o", "612  15          "],
        ["ok", "scheduled"],
        ["o", "  2026-10-23T09:00:00Z"],
      ],
      [
        ["o", "613  18          "],
        ["ok", "scheduled"],
        ["o", "  2026-10-23T09:00:00Z"],
      ],
    ],
  },
  {
    id: "thread",
    label: "Threads",
    chrome: "Terminal",
    lines: [
      [["c", "# A native thread, with a first comment queued behind it."]],
      [
        ["$", "$ "],
        ["k", "zilfu"],
        ["t", " posts create "],
        ["f", "--space"],
        ["t", " 1 "],
        ["f", "--account"],
        ["t", " 12 \\"],
      ],
      [
        ["t", "    "],
        ["f", "--text"],
        ["s", ' "Three things we learned shipping a CLI for agents:"'],
        ["t", " \\"],
      ],
      [
        ["t", "    "],
        ["f", "--reply"],
        ["s", ' "1. Tool names are a UX surface."'],
        ["t", " \\"],
      ],
      [
        ["t", "    "],
        ["f", "--reply"],
        ["s", ' "2. Structured output beats prose."'],
        ["t", " \\"],
      ],
      [
        ["t", "    "],
        ["f", "--comment"],
        ["s", ' "Full write-up in the replies."'],
        ["t", " "],
        ["f", "--comment-delay"],
        ["t", " 2"],
      ],
    ],
  },
  {
    id: "week",
    label: "A week in a loop",
    chrome: "Terminal",
    lines: [
      [["c", "# A week of content, scheduled in four lines of shell."]],
      [
        ["$", "$ "],
        ["k", "for"],
        ["t", " d "],
        ["k", "in"],
        ["t", " 19 20 21 22 23; "],
        ["k", "do"],
      ],
      [
        ["t", "    "],
        ["k", "zilfu"],
        ["t", " posts create "],
        ["f", "--space"],
        ["t", " 1 "],
        ["f", "--account"],
        ["t", " 12 \\"],
      ],
      [
        ["t", "      "],
        ["f", "--text"],
        ["s", ' "Day $d"'],
        ["t", " "],
        ["f", "--at"],
        ["s", ' "2026-10-${d}T09:00:00Z"'],
      ],
      [
        ["t", "  "],
        ["k", "done"],
      ],
    ],
  },
  {
    id: "unattended",
    label: "Cron & CI",
    chrome: ".github/workflows/announce.yml",
    lines: [
      [["c", "# Post when a release ships. A token in a secret, nothing else."]],
      [
        ["f", "on"],
        ["t", ":"],
      ],
      [
        ["t", "  "],
        ["f", "release"],
        ["t", ":"],
      ],
      [
        ["t", "    "],
        ["f", "types"],
        ["t", ": [published]"],
      ],
      [
        ["f", "jobs"],
        ["t", ":"],
      ],
      [
        ["t", "  "],
        ["f", "announce"],
        ["t", ":"],
      ],
      [
        ["t", "    "],
        ["f", "runs-on"],
        ["t", ": ubuntu-latest"],
      ],
      [
        ["t", "    "],
        ["f", "steps"],
        ["t", ":"],
      ],
      [
        ["t", "      - "],
        ["f", "run"],
        ["t", ": npm install -g @zilfu/cli"],
      ],
      [
        ["t", "      - "],
        ["f", "run"],
        ["t", ": "],
        ["k", "zilfu"],
        ["t", " posts create "],
        ["f", "--space"],
        ["t", " 1 "],
        ["f", "--account"],
        ["t", " 12 "],
        ["f", "--text"],
        ["s", ' "${{ github.event.release.tag_name }} is out."'],
      ],
      [
        ["t", "        "],
        ["f", "env"],
        ["t", ":"],
      ],
      [
        ["t", "          "],
        ["f", "ZILFU_TOKEN"],
        ["t", ": ${{ secrets.ZILFU_TOKEN }}"],
      ],
    ],
  },
];

const pending: Line[] = [
  [
    ["$", "$ "],
    ["k", "zilfu"],
    ["t", " posts list "],
    ["f", "--space"],
    ["t", " 1 "],
    ["f", "--status"],
    ["t", " pending_approval"],
  ],
  [],
  [["o", "id   account_id  status            scheduled_at"]],
  [
    ["o", "502  12          "],
    ["ok", "pending_approval"],
    ["o", "  2026-10-23T18:00"],
  ],
  [
    ["o", "503  13          "],
    ["ok", "pending_approval"],
    ["o", "  2026-10-23T18:00"],
  ],
];

function CopyButton({ text, className }: { text: string; className?: string }) {
  const [copied, setCopied] = useState(false);

  async function copy() {
    try {
      await navigator.clipboard.writeText(text);
      setCopied(true);
      setTimeout(() => {
        setCopied(false);
      }, 1800);
    } catch {
      // Clipboard blocked (insecure context, denied permission): don't claim success.
    }
  }

  const Icon = copied ? Check : Copy;

  return (
    <button
      type="button"
      onClick={copy}
      className={cn(
        "flex items-center gap-1.5 rounded-md px-2 py-1 text-[11px] text-muted-foreground transition-colors hover:bg-muted hover:text-foreground",
        className,
      )}
    >
      <Icon className="size-3.5" aria-hidden />
      {copied ? "Copied" : "Copy"}
    </button>
  );
}

function Code({ lines, animate = false }: { lines: Line[]; animate?: boolean }) {
  return (
    <pre className="overflow-x-auto font-mono text-[12.5px] leading-[1.75] whitespace-pre sm:text-sm">
      {lines.map((line, index) => {
        return (
          <div
            key={index}
            className={cn(animate && "animate-line-in motion-reduce:animate-none")}
            style={animate ? { animationDelay: `${index * 45}ms` } : undefined}
          >
            {line.length === 0
              ? " "
              : line.map(([kind, text], part) => {
                  return (
                    <span key={part} className={tone[kind]}>
                      {text}
                    </span>
                  );
                })}
          </div>
        );
      })}
    </pre>
  );
}

function Window({
  chrome,
  copy,
  className,
  children,
}: {
  chrome: React.ReactNode;
  copy?: string;
  className?: string;
  children: React.ReactNode;
}) {
  return (
    <div className={cn("overflow-hidden rounded-2xl border bg-[#0d0f12] text-left", className)}>
      <div className="flex items-center gap-3 border-b px-4 py-2.5">
        <span className="flex gap-1.5" aria-hidden>
          <span className="size-2.5 rounded-full bg-muted-foreground/25" />
          <span className="size-2.5 rounded-full bg-muted-foreground/25" />
          <span className="size-2.5 rounded-full bg-muted-foreground/25" />
        </span>
        <span className="truncate font-mono text-[11px] text-muted-foreground">{chrome}</span>
        {copy && <CopyButton text={copy} className="ml-auto" />}
      </div>
      <div className="p-4 sm:p-5">{children}</div>
    </div>
  );
}

function InstallPill() {
  return (
    <div className="mx-auto flex w-fit max-w-full items-center gap-3 rounded-full border bg-muted/30 py-1.5 pr-1.5 pl-4 font-mono text-sm">
      <span className="text-primary select-none">$</span>
      <span className="truncate">{install}</span>
      <CopyButton text={install} className="rounded-full" />
    </div>
  );
}

function Playground() {
  const [active, setActive] = useState(scenarios[0].id);

  const scenario =
    scenarios.find((item) => {
      return item.id === active;
    }) ?? scenarios[0];

  return (
    <div className="rounded-3xl border bg-muted/20 p-2 sm:p-3">
      <div
        role="tablist"
        aria-label="What an agent can do"
        className="flex gap-1 overflow-x-auto p-1 pb-2 sm:justify-center sm:pb-3"
      >
        {scenarios.map((item) => {
          const selected = item.id === scenario.id;

          return (
            <button
              key={item.id}
              type="button"
              role="tab"
              id={`tab-${item.id}`}
              aria-selected={selected}
              aria-controls="agent-scenario"
              onClick={() => {
                setActive(item.id);
              }}
              className={cn(
                "shrink-0 rounded-full px-3.5 py-1.5 text-sm transition-colors",
                selected
                  ? "bg-foreground text-background"
                  : "text-muted-foreground hover:bg-muted hover:text-foreground",
              )}
            >
              {item.label}
            </button>
          );
        })}
      </div>
      <div id="agent-scenario" role="tabpanel" aria-labelledby={`tab-${scenario.id}`}>
        <Window
          chrome={scenario.chrome}
          copy={scenario.id === "ask" ? undefined : runnable(scenario.lines)}
          className="min-h-96 sm:min-h-108"
        >
          <Code key={scenario.id} lines={scenario.lines} animate />
        </Window>
      </div>
    </div>
  );
}

const clients = [
  { name: "Claude Code", icon: SiClaude, color: "text-[#d97757]" },
  { name: "Cursor", icon: SiCursor, color: "text-foreground" },
  { name: "Zed", icon: SiZedindustries, color: "text-[#4f8eff]" },
  { name: "GitHub Actions", icon: SiGithubactions, color: "text-[#2088ff]" },
  { name: "cron", icon: SquareTerminal, color: "text-muted-foreground" },
];

const chores: { when: string; now: React.ReactNode; before: string }[] = [
  {
    when: "Your stack",
    before: "Deploys automated. Changelog automated. Social still a browser tab.",
    now: "One install, and your agent runs it too.",
  },
  {
    when: "Parsing",
    before: "Scraping a dashboard for what went out.",
    now: "Every command takes --json.",
  },
  {
    when: "Setup",
    before: "An SDK, a client and an OAuth flow.",
    now: "npm install, then zilfu login.",
  },
  {
    when: "Headless",
    before: "A browser session on a server.",
    now: "ZILFU_TOKEN in an env var.",
  },
  {
    when: "Reach",
    before: "One script per network.",
    now: "Seven networks, one command.",
  },
  {
    when: "Honest numbers",
    before: "A zero your agent repeats as fact.",
    now: "A dash when the network doesn't say.",
  },
  {
    when: "Trust",
    before: "Hoping the bot didn't post something weird at 3am.",
    now: "No publish permission, no publishing. It waits for you.",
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

const groups = {
  posts: { label: "Posts", tint: "text-[#82aaff]", ring: "hover:border-[#82aaff]/50" },
  analytics: { label: "Analytics", tint: "text-[#c3e88d]", ring: "hover:border-[#c3e88d]/50" },
  schedule: { label: "Schedule", tint: "text-[#f78c6c]", ring: "hover:border-[#f78c6c]/50" },
  workspace: { label: "Workspaces", tint: "text-[#c792ea]", ring: "hover:border-[#c792ea]/50" },
  auth: { label: "Auth", tint: "text-muted-foreground", ring: "hover:border-foreground/30" },
};

const commands: {
  group: keyof typeof groups;
  noun?: string;
  verb: string;
  summary: string;
  example: string;
}[] = [
  {
    group: "posts",
    noun: "posts",
    verb: "create",
    summary: "Schedule, draft or publish now",
    example: '--space 1 --account 12 --text "Hi"',
  },
  {
    group: "posts",
    noun: "posts",
    verb: "list",
    summary: "The queue, by status and date",
    example: "--space 1 --status pending_approval",
  },
  {
    group: "posts",
    noun: "posts",
    verb: "delete",
    summary: "Pull a post before it goes out",
    example: "--space 1 --post 502",
  },
  {
    group: "posts",
    noun: "media",
    verb: "upload",
    summary: "A local file in, a reusable URL out",
    example: "--file ./hero.png",
  },
  {
    group: "analytics",
    noun: "analytics",
    verb: "overview",
    summary: "One summary row per account",
    example: "--space 1 --json",
  },
  {
    group: "analytics",
    noun: "analytics",
    verb: "account",
    summary: "The full report for one account",
    example: "--space 1 --account 12",
  },
  {
    group: "analytics",
    noun: "analytics",
    verb: "posts",
    summary: "Every published post, ranked",
    example: "--space 1 --account 12 --sort interactions",
  },
  {
    group: "workspace",
    noun: "spaces",
    verb: "list",
    summary: "Every space the token can reach",
    example: "--json",
  },
  {
    group: "schedule",
    noun: "slots",
    verb: "list",
    summary: "Your recurring weekly posting times",
    example: "--space 1",
  },
  {
    group: "schedule",
    noun: "slots",
    verb: "create",
    summary: "Add a time on one or more days",
    example: "--space 1 --days mon,wed,fri --time 09:00",
  },
  {
    group: "schedule",
    noun: "slots",
    verb: "delete",
    summary: "Remove a posting slot",
    example: "--space 1 --slot 7",
  },
  {
    group: "workspace",
    noun: "accounts",
    verb: "list",
    summary: "Connected accounts, with their ids",
    example: "--space 1",
  },
  { group: "auth", verb: "login", summary: "Sign in via browser or token", example: "--web" },
  { group: "auth", verb: "whoami", summary: "Who the current token belongs to", example: "" },
  { group: "auth", verb: "health", summary: "Is the API up? No auth needed", example: "" },
  { group: "auth", verb: "logout", summary: "Forget the stored credentials", example: "" },
];

function CommandBoard() {
  const [query, setQuery] = useState("");

  const needle = query
    .trim()
    .toLowerCase()
    .replace(/^zilfu\s*/, "");

  const matches = commands.filter((command) => {
    return `${command.noun ?? ""} ${command.verb} ${command.summary} ${groups[command.group].label}`
      .toLowerCase()
      .includes(needle);
  });

  return (
    <div>
      <label className="mx-auto flex max-w-md items-center gap-2 rounded-full border bg-[#0d0f12] px-4 py-2.5 font-mono text-sm focus-within:border-primary/60">
        <span className="text-primary select-none">$</span>
        <span className="text-[#c792ea] select-none">zilfu</span>
        <input
          value={query}
          onChange={(event) => {
            setQuery(event.target.value);
          }}
          placeholder="type to filter, try slots"
          aria-label="Filter commands"
          spellCheck={false}
          autoComplete="off"
          className="min-w-0 flex-1 bg-transparent caret-primary outline-none placeholder:text-muted-foreground/50"
        />
        <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
          {matches.length}/16
        </span>
      </label>

      <ul className="mt-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        {commands.map((command) => {
          const group = groups[command.group];
          const name = [command.noun, command.verb].filter(Boolean).join(" ");
          const hidden = !matches.includes(command);

          return (
            <li
              key={name}
              className={cn(
                "group flex min-h-44 flex-col rounded-2xl border border-transparent bg-muted/40 p-5 transition-[opacity,border-color,translate] duration-200 hover:-translate-y-0.5 motion-reduce:transition-none",
                group.ring,
                hidden && "opacity-20 hover:translate-y-0",
              )}
            >
              <p className={cn("font-mono text-xs", group.tint)}>{command.noun ?? "zilfu"}</p>
              <p className="mt-3 text-2xl font-semibold tracking-tight">{command.verb}</p>
              <p className="mt-1 text-sm text-pretty text-muted-foreground">{command.summary}</p>
              <code className="mt-auto block pt-5 font-mono text-[11px] leading-5 text-muted-foreground/70 transition-colors group-hover:text-foreground">
                {command.example || "no flags needed"}
              </code>
            </li>
          );
        })}
      </ul>

      {matches.length === 0 && (
        <p className="mt-6 text-center font-mono text-sm text-muted-foreground" role="status">
          zilfu: no command matches "{query.trim()}". Sixteen is all there is.
        </p>
      )}
    </div>
  );
}

const surfaces = [
  {
    icon: Sparkles,
    title: "Hosted MCP server",
    body: "For agents that speak MCP rather than shell. Fifteen tools over the same ground as the CLI, hosted by us.",
    entry: "app.zilfu.app/mcp/social-media",
    to: "/features/ai-assistant",
  },
  {
    icon: CodeIcon,
    title: "REST API",
    body: "The same endpoints the app runs on. Bearer-token auth, JSON in and out, on every plan.",
    entry: "POST /api/spaces/{space}/posts",
    to: "/features/api",
  },
  {
    icon: Webhook,
    title: "Webhooks",
    body: "Eight signed events as they happen: publishes, failures, new comments, accounts dropping.",
    entry: "post.published · post.failed · +6",
    to: "/docs/webhooks",
  },
];

const networks = [
  { name: "Instagram", path: "/channels/instagram", icon: FaInstagram },
  { name: "TikTok", path: "/channels/tiktok", icon: FaTiktok },
  { name: "LinkedIn", path: "/channels/linkedin", icon: FaLinkedinIn },
  { name: "Facebook", path: "/channels/facebook", icon: FaFacebookF },
  { name: "Pinterest", path: "/channels/pinterest", icon: FaPinterestP },
  { name: "Threads", path: "/channels/threads", icon: FaThreads },
  { name: "X", path: "/channels/x", icon: FaXTwitter },
];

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
        <Link to="/docs/cli-getting-started">Read the CLI docs</Link>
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
            <SquareTerminal className="size-4" aria-hidden />
            AI agents CLI
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            The social media CLI{" "}
            <span className="text-muted-foreground">your AI agent can run.</span>
          </h1>
          <p className="mx-auto mt-6 max-w-xl text-lg leading-8 text-pretty text-muted-foreground">
            One install, and your agent can plan, schedule and measure a whole month across seven
            networks. Nothing goes live until you say so.
          </p>
          <div className="mt-8">
            <InstallPill />
          </div>
          <div className="mt-6">
            <Ctas />
          </div>
          <ul className="mt-10 flex flex-wrap items-center justify-center gap-x-6 gap-y-3 text-sm text-muted-foreground">
            {clients.map((client) => {
              const Icon = client.icon;

              return (
                <li key={client.name} className="flex items-center gap-2">
                  <Icon className={cn("size-4", client.color)} aria-hidden />
                  {client.name}
                </li>
              );
            })}
          </ul>
          <div className="mt-14 sm:mt-16">
            <Playground />
          </div>
        </section>

        <section className="mx-auto grid max-w-5xl gap-10 py-24 sm:py-32 lg:grid-cols-[1fr_2fr] lg:gap-16">
          <div className="lg:sticky lg:top-24 lg:self-start">
            <h2 className="max-w-64 text-2xl leading-tight font-medium tracking-tight text-balance">
              Built for agents. <span className="text-muted-foreground">Readable by you.</span>
            </h2>
            <p className="mt-4 max-w-64 text-muted-foreground">
              Cross out the glue. Keep the control.
            </p>
          </div>
          <ChoreGrid />
        </section>

        <section className="mx-auto grid max-w-5xl items-center gap-10 pb-24 sm:pb-32 lg:grid-cols-[2fr_3fr] lg:gap-14">
          <div>
            <ShieldCheck className="size-6 text-primary" aria-hidden />
            <h2 className="mt-4 text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
              Approvals, <span className="text-muted-foreground">built in.</span>
            </h2>
            <p className="mt-5 max-w-md text-lg leading-8 text-pretty text-muted-foreground">
              Invite your agent as a teammate without publish permission. Everything it creates
              lands in the approval queue, where a person reviews it, comments, or sends it back.
            </p>
            <Link
              to="/features/approvals"
              className="mt-6 inline-flex items-center gap-1.5 text-sm font-medium hover:underline"
            >
              How approvals work
              <ArrowRight className="size-4" aria-hidden />
            </Link>
          </div>
          <Window chrome="Awaiting review" copy={runnable(pending)}>
            <Code lines={pending} />
          </Window>
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Sixteen commands. <span className="text-muted-foreground">That's the whole thing.</span>
          </h2>
          <p className="mx-auto mt-4 max-w-xl text-center text-lg text-pretty text-muted-foreground">
            Small enough for an agent to learn from the help text in one read. Go on, type one.
          </p>
          <div className="mx-auto mt-12 max-w-5xl">
            <CommandBoard />
            <p className="mt-4 text-center text-sm text-muted-foreground">
              Published on npm as{" "}
              <a
                href="https://www.npmjs.com/package/@zilfu/cli"
                target="_blank"
                rel="noopener"
                className="text-foreground hover:underline"
              >
                @zilfu/cli
              </a>
              . Every flag is in the{" "}
              <Link to="/docs/cli-commands" className="text-foreground hover:underline">
                command reference
              </Link>
              .
            </p>
          </div>
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Beyond <span className="text-muted-foreground">the terminal.</span>
          </h2>
          <ul className="mx-auto mt-12 grid max-w-5xl gap-4 md:grid-cols-3">
            {surfaces.map((surface) => {
              const Icon = surface.icon;

              return (
                <li key={surface.title}>
                  <Link
                    to={surface.to}
                    className="group flex h-full flex-col rounded-[1.75rem] bg-muted/40 p-7 transition-colors hover:bg-muted/60"
                  >
                    <Icon className="size-5 text-primary" aria-hidden />
                    <h3 className="mt-5 text-xl font-semibold tracking-tight">{surface.title}</h3>
                    <p className="mt-2 text-muted-foreground">{surface.body}</p>
                    <p className="mt-auto truncate pt-6 font-mono text-xs text-muted-foreground group-hover:text-foreground">
                      {surface.entry}
                    </p>
                  </Link>
                </li>
              );
            })}
          </ul>
          <ul className="mx-auto mt-10 flex max-w-3xl flex-wrap justify-center gap-2">
            {networks.map((network) => {
              const Icon = network.icon;

              return (
                <li key={network.path}>
                  <Link
                    to={network.path}
                    className="flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground"
                  >
                    <Icon className="size-3.5" aria-hidden />
                    {network.name}
                  </Link>
                </li>
              );
            })}
          </ul>
        </section>

        <section className="pb-24 sm:pb-32">
          <h2 className="text-center text-3xl font-semibold tracking-tight sm:text-4xl">
            Before you <span className="text-muted-foreground">hand over the keys.</span>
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
