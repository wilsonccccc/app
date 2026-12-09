import { Alert, AlertDescription } from "@zilfu/ui/alert";
import { Badge } from "@zilfu/ui/badge";
import { Card, CardContent } from "@zilfu/ui/card";
import { Label } from "@zilfu/ui/label";
import { Textarea } from "@zilfu/ui/textarea";
import { cn } from "@zilfu/ui/utils";
import { useState } from "react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Free Social Media Character Counter — X, Instagram, LinkedIn, TikTok | Zilfu";

const description =
  "Count characters for every social network at once. Live limits for X (280), Instagram (2,200), LinkedIn (3,000), TikTok (4,000), Threads (500), and more — updated for 2026. Free, no signup.";

const url = `${siteOrigin}/tools/character-counter`;

const image = openGraphImage("/tools/character-counter");

const related = [
  {
    slug: "thread-splitter",
    name: "Thread Splitter",
    summary:
      "Split long text into a ready-to-post thread for X or Threads, with smart breaks and optional (1/n) numbering.",
  },
  {
    slug: "hashtag-counter",
    name: "Hashtag Counter",
    summary:
      "Count hashtags against 2026 limits — including Instagram's new 5-hashtag cap — and catch duplicates before posting.",
  },
  {
    slug: "instagram-line-break-generator",
    name: "Instagram Line Break Generator",
    summary:
      "Make caption spacing survive the paste. No more walls of text when Instagram eats your line breaks.",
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
          { "@type": "ListItem", position: 3, name: "Character Counter", item: url },
        ],
      },
    },
  ];
}

const platforms = [
  { name: "X", limit: 280, x: true },
  { name: "Threads", limit: 500 },
  { name: "Pinterest", limit: 500, note: "description" },
  { name: "Instagram", limit: 2200 },
  { name: "LinkedIn", limit: 3000 },
  { name: "TikTok", limit: 4000 },
  { name: "YouTube", limit: 5000, note: "description" },
  { name: "Facebook", limit: 63206 },
];

// X bills every link as 23 characters and most emoji (astral-plane characters) as 2.
function xLength(text: string) {
  let length = 0;

  const rest = text.replace(/https?:\/\/\S+|www\.\S+/g, () => {
    length += 23;

    return "";
  });

  for (const char of rest) {
    length += char.codePointAt(0)! > 0xffff ? 2 : 1;
  }

  return length;
}

function Counter() {
  const [text, setText] = useState("");
  const chars = Array.from(text).length;

  const stats = [
    [chars, "characters"],
    [(text.trim().match(/\S+/g) ?? []).length, "words"],
    [Array.from(text.replace(/\s/g, "")).length, "without spaces"],
  ] as const;

  return (
    <Card>
      <CardContent className="text-left">
        <Label htmlFor="cc-input" className="mb-2">
          Your post
        </Label>
        <Textarea
          id="cc-input"
          className="min-h-40 text-base md:text-base"
          placeholder="Start typing or paste your post here…"
          value={text}
          onChange={(event) => {
            setText(event.target.value);
          }}
        />
        <p className="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-sm text-muted-foreground">
          {stats.map(([value, label]) => {
            return (
              <span key={label}>
                <strong className="font-semibold text-foreground tabular-nums">
                  {value.toLocaleString("en-US")}
                </strong>{" "}
                {label}
              </span>
            );
          })}
        </p>
        <div className="mt-6">
          {platforms.map((platform) => {
            const used = platform.x ? xLength(text) : chars;

            const tone =
              used > platform.limit ? "over" : used > platform.limit * 0.9 ? "warn" : "ok";

            return (
              <div
                key={platform.name}
                className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1.5 border-b py-3 last:border-b-0 sm:grid-cols-[10rem_minmax(0,1fr)_9rem]"
              >
                <span className="text-sm font-medium">
                  {platform.name}
                  {platform.note && (
                    <span className="ml-1 text-xs font-normal text-muted-foreground">
                      ({platform.note})
                    </span>
                  )}
                </span>
                <div className="order-last col-span-2 h-1.5 overflow-hidden rounded-full bg-muted sm:order-none sm:col-span-1">
                  <div
                    className={cn(
                      "h-full rounded-full transition-[width]",
                      tone === "over"
                        ? "bg-destructive"
                        : tone === "warn"
                          ? "bg-amber-400"
                          : "bg-primary",
                    )}
                    style={{ width: `${Math.min(100, (used / platform.limit) * 100)}%` }}
                  />
                </div>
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
                  {used.toLocaleString("en-US")} / {platform.limit.toLocaleString("en-US")}
                </span>
              </div>
            );
          })}
        </div>
        <Alert className="mt-5">
          <AlertDescription>
            X counts links as 23 characters and most emoji as 2 — the X row applies both rules
            automatically, so it can differ from the raw count.
          </AlertDescription>
        </Alert>
      </CardContent>
    </Card>
  );
}

export default function Page() {
  return (
    <>
      <main id="main-content" className="mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
        <section className="pt-16 text-center sm:pt-24">
          <p className="text-sm text-muted-foreground">Free tool · No signup</p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Social media <span className="text-muted-foreground">character counter</span>
          </h1>
          <p className="mx-auto mt-6 max-w-2xl text-lg leading-8 text-pretty text-muted-foreground">
            Type or paste your post once and see how it fits every network's limit — X, Instagram,
            LinkedIn, TikTok, Threads, Facebook, Pinterest, and YouTube. Updated for 2026.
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
