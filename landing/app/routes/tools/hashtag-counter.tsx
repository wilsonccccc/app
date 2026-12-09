import { Badge } from "@zilfu/ui/badge";
import { Card, CardContent } from "@zilfu/ui/card";
import { Label } from "@zilfu/ui/label";
import { Textarea } from "@zilfu/ui/textarea";
import { cn } from "@zilfu/ui/utils";
import { useState } from "react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Hashtag Counter — Check Hashtag Limits for Instagram, TikTok & More | Zilfu";

const description =
  "Paste your caption and instantly count your hashtags against every platform's 2026 limits — including Instagram's new 5-hashtag cap. Spot duplicates and over-limit posts before you publish. Free, no signup.";

const url = `${siteOrigin}/tools/hashtag-counter`;

const image = openGraphImage("/tools/hashtag-counter");

const related = [
  {
    slug: "character-counter",
    name: "Character Counter",
    summary:
      "Check your post against every platform's limit at once — X, Instagram, LinkedIn, TikTok, and more, with X's link rules applied.",
  },
  {
    slug: "instagram-line-break-generator",
    name: "Instagram Line Break Generator",
    summary:
      "Make caption spacing survive the paste. No more walls of text when Instagram eats your line breaks.",
  },
  {
    slug: "thread-splitter",
    name: "Thread Splitter",
    summary:
      "Split long text into a ready-to-post thread for X or Threads, with smart breaks and optional (1/n) numbering.",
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
          { "@type": "ListItem", position: 2, name: "Free tools", item: `${siteOrigin}/tools` },
          { "@type": "ListItem", position: 3, name: "Hashtag Counter", item: url },
        ],
      },
    },
  ];
}

type Tone = "ok" | "warn" | "over";

const platforms: { name: string; check: (count: number) => [Tone, string] }[] = [
  {
    name: "Instagram",
    check: (count) => {
      return count > 5 ? ["over", `${count} / 5 max — over the limit`] : ["ok", `${count} / 5 max`];
    },
  },
  {
    name: "Threads",
    check: (count) => {
      return count > 1
        ? ["over", `${count} / 1 topic tag — over the limit`]
        : ["ok", `${count} / 1 topic tag`];
    },
  },
  {
    name: "YouTube",
    check: (count) => {
      return count > 60
        ? ["over", `${count} / 60 — all hashtags will be ignored`]
        : [count > 5 ? "warn" : "ok", `${count} (3–5 recommended)`];
    },
  },
  {
    name: "TikTok",
    check: (count) => {
      return [count > 5 ? "warn" : "ok", `${count} (3–5 recommended)`];
    },
  },
  {
    name: "X",
    check: (count) => {
      return [count > 2 ? "warn" : "ok", `${count} (1–2 recommended)`];
    },
  },
  {
    name: "LinkedIn",
    check: (count) => {
      return [count > 5 ? "warn" : "ok", `${count} (~3 recommended)`];
    },
  },
];

function Counter() {
  const [text, setText] = useState("");
  const tags = text.match(/#[\p{L}\p{N}_]+/gu) ?? [];
  const seen = new Set<string>();

  const chips = tags.map((tag) => {
    const key = tag.toLowerCase();
    const duplicate = seen.has(key);

    seen.add(key);

    return { tag, duplicate };
  });

  const stats = [
    [tags.length, "hashtags"],
    [seen.size, "unique"],
    [tags.length - seen.size, "duplicates"],
  ] as const;

  return (
    <Card>
      <CardContent className="text-left">
        <Label htmlFor="hc-input" className="mb-2">
          Your caption
        </Label>
        <Textarea
          id="hc-input"
          className="min-h-40 text-base md:text-base"
          placeholder="Paste your caption with #hashtags here…"
          value={text}
          onChange={(event) => {
            setText(event.target.value);
          }}
        />
        <p className="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-sm text-muted-foreground">
          {stats.map(([value, label]) => {
            return (
              <span key={label}>
                <strong className="font-semibold text-foreground tabular-nums">{value}</strong>{" "}
                {label}
              </span>
            );
          })}
        </p>
        {chips.length > 0 && (
          <div className="mt-4 flex flex-wrap gap-2">
            {chips.map(({ tag, duplicate }, index) => {
              return (
                <Badge key={index} variant={duplicate ? "destructive" : "secondary"}>
                  {tag}
                  {duplicate && " (duplicate)"}
                </Badge>
              );
            })}
          </div>
        )}
        <div className="mt-6">
          {platforms.map((platform) => {
            const [tone, status] = platform.check(tags.length);

            return (
              <div
                key={platform.name}
                className="flex items-center justify-between gap-4 border-b py-3 last:border-b-0"
              >
                <span className="text-sm font-medium">{platform.name}</span>
                <span
                  className={cn(
                    "text-right text-sm tabular-nums",
                    tone === "over"
                      ? "text-destructive"
                      : tone === "warn"
                        ? "text-amber-400"
                        : "text-muted-foreground",
                  )}
                >
                  {status}
                </span>
              </div>
            );
          })}
        </div>
      </CardContent>
    </Card>
  );
}

export default function Page() {
  return (
    <>
      <main id="main-content" className="mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
        <section className="pt-16 text-center sm:pt-24">
          <p className="text-sm text-muted-foreground">
            Free tool · Updated for Instagram's new 5-hashtag limit
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Hashtag <span className="text-muted-foreground">counter</span> & limit checker
          </h1>
          <p className="mx-auto mt-6 max-w-2xl text-lg leading-8 text-pretty text-muted-foreground">
            Paste your caption and see every hashtag counted against each platform's current rules —
            including Instagram's December 2025 cut from 30 hashtags to just 5.
          </p>
          <div className="mx-auto mt-12 max-w-4xl sm:mt-16">
            <Counter />
          </div>
        </section>

        <section className="py-24 sm:py-32" aria-labelledby="more-tools">
          <h2 id="more-tools" className="mb-6 text-xl font-semibold tracking-tight">
            More free tools
          </h2>
          <div className="grid gap-5 md:grid-cols-3">
            {related.map((tool) => {
              return (
                <Link
                  key={tool.slug}
                  to={`/tools/${tool.slug}`}
                  className="group flex h-full flex-col gap-4 rounded-xl border p-6 transition-colors hover:bg-muted/50"
                >
                  <Badge variant="secondary">Free tool</Badge>
                  <h3 className="text-xl leading-7 font-semibold tracking-tight text-pretty group-hover:text-primary">
                    {tool.name}
                  </h3>
                  <p className="text-sm leading-6 text-muted-foreground">{tool.summary}</p>
                </Link>
              );
            })}
          </div>
        </section>
      </main>
      <FinalCta />
    </>
  );
}
