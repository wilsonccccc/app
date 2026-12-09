import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import { Card, CardContent } from "@zilfu/ui/card";
import { FieldLegend, FieldSet } from "@zilfu/ui/field";
import { Label } from "@zilfu/ui/label";
import { Textarea } from "@zilfu/ui/textarea";
import { ToggleGroup, ToggleGroupItem } from "@zilfu/ui/toggle-group";
import { Check, Copy } from "lucide-react";
import { useState } from "react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Free Thread Splitter for X & Threads — Turn Long Text Into a Thread | Zilfu";

const description =
  "Paste long text and split it into a ready-to-post thread for X (280 characters) or Threads (500) — smart breaks at paragraphs and sentences, optional 1/n numbering, copy each post in a click. Free, no signup.";

const url = `${siteOrigin}/tools/thread-splitter`;

const image = openGraphImage("/tools/thread-splitter");

const related = [
  {
    slug: "character-counter",
    name: "Character Counter",
    summary:
      "Check your post against every platform's limit at once — X, Instagram, LinkedIn, TikTok, and more, with X's link rules applied.",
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
          { "@type": "ListItem", position: 3, name: "Thread Splitter", item: url },
        ],
      },
    },
  ];
}

const platforms = [
  { id: "x", label: "X (280)", limit: 280 },
  { id: "threads", label: "Threads (500)", limit: 500 },
] as const;

type Platform = (typeof platforms)[number]["id"];

// On X every link costs 23 and astral-plane characters (most emoji) cost 2.
function measure(text: string, platform: Platform) {
  if (platform !== "x") {
    return Array.from(text).length;
  }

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

// Paragraphs first, then sentences, then words, and a hard slice only for a
// single word longer than a post.
function split(text: string, max: number, platform: Platform) {
  const length = (value: string) => {
    return measure(value, platform);
  };

  const hardSlice = (word: string) => {
    const parts: string[] = [];
    let current = "";

    for (const char of word) {
      if (current && length(current + char) > max) {
        parts.push(current);
        current = "";
      }

      current += char;
    }

    return current ? [...parts, current] : parts;
  };

  const pack = (units: string[], separator: string, fallback: (unit: string) => string[]) => {
    const chunks: string[] = [];
    let current = "";

    for (const unit of units) {
      if (length(unit) > max) {
        if (current) {
          chunks.push(current);
          current = "";
        }

        chunks.push(...fallback(unit));
        continue;
      }

      const candidate = current ? current + separator + unit : unit;

      if (length(candidate) > max) {
        chunks.push(current);
        current = unit;
      } else {
        current = candidate;
      }
    }

    return current ? [...chunks, current] : chunks;
  };

  const paragraphs = text
    .split(/\n{2,}/)
    .map((paragraph) => {
      return paragraph.trim();
    })
    .filter(Boolean);

  return pack(paragraphs, "\n\n", (paragraph) => {
    return pack(paragraph.split(/(?<=[.!?…])\s+/), " ", (sentence) => {
      return pack(sentence.split(/\s+/), " ", hardSlice);
    });
  });
}

function Splitter() {
  const [text, setText] = useState("");
  const [platform, setPlatform] = useState<Platform>("x");
  const [numbering, setNumbering] = useState(true);
  const [copied, setCopied] = useState<number | null>(null);

  const limit = platforms.find((item) => {
    return item.id === platform;
  })!.limit;

  // Room for a " (12/34)" suffix when numbering.
  const posts = text.trim()
    ? split(text.trim(), Math.max(40, limit - (numbering ? 8 : 0)), platform)
    : [];

  const thread = posts.map((post, index) => {
    return numbering && posts.length > 1 ? `${post} (${index + 1}/${posts.length})` : post;
  });

  const copy = (value: string, key: number) => {
    void navigator.clipboard.writeText(value).then(() => {
      setCopied(key);
      setTimeout(() => {
        setCopied((current) => {
          return current === key ? null : current;
        });
      }, 1500);
    });
  };

  return (
    <Card>
      <CardContent className="text-left">
        <div className="mb-6 flex flex-wrap gap-x-7 gap-y-4">
          <FieldSet className="gap-0">
            <FieldLegend variant="label">Platform</FieldLegend>
            <ToggleGroup
              type="single"
              variant="outline"
              spacing={2}
              className="flex-wrap"
              value={platform}
              onValueChange={(value) => {
                if (value) {
                  setPlatform(value as Platform);
                }
              }}
            >
              {platforms.map((item) => {
                return (
                  <ToggleGroupItem key={item.id} value={item.id}>
                    {item.label}
                  </ToggleGroupItem>
                );
              })}
            </ToggleGroup>
          </FieldSet>
          <FieldSet className="gap-0">
            <FieldLegend variant="label">Numbering</FieldLegend>
            <ToggleGroup
              type="single"
              variant="outline"
              spacing={2}
              className="flex-wrap"
              value={numbering ? "on" : "off"}
              onValueChange={(value) => {
                if (value) {
                  setNumbering(value === "on");
                }
              }}
            >
              <ToggleGroupItem value="on">Add (1/n)</ToggleGroupItem>
              <ToggleGroupItem value="off">None</ToggleGroupItem>
            </ToggleGroup>
          </FieldSet>
        </div>

        <Label htmlFor="ts-input" className="mb-2">
          Your long text
        </Label>
        <Textarea
          id="ts-input"
          className="min-h-52 text-base md:text-base"
          placeholder="Paste your long-form text here and watch it become a thread…"
          value={text}
          onChange={(event) => {
            setText(event.target.value);
          }}
        />
        <p className="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-sm text-muted-foreground">
          <span>
            <strong className="font-semibold text-foreground tabular-nums">
              {Array.from(text).length.toLocaleString("en-US")}
            </strong>{" "}
            characters
          </span>
          <span>
            <strong className="font-semibold text-foreground tabular-nums">{thread.length}</strong>{" "}
            posts
          </span>
        </p>

        <div className="mt-6">
          <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={!thread.length}
            onClick={() => {
              copy(thread.join("\n\n"), -1);
            }}
          >
            {copied === -1 ? <Check aria-hidden /> : <Copy aria-hidden />}
            {copied === -1 ? "Copied!" : "Copy whole thread"}
          </Button>
        </div>
        <div className="mt-4 grid gap-2.5">
          {thread.map((post, index) => {
            return (
              <div
                key={index}
                className="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-4 rounded-lg border bg-background/40 px-4 py-3"
              >
                <div className="min-w-0">
                  <span className="mb-1 block text-[0.6875rem] font-medium tracking-wider text-muted-foreground uppercase">
                    Post {index + 1} · {measure(post, platform)} / {limit}
                  </span>
                  <span className="text-sm leading-6 wrap-anywhere whitespace-pre-wrap">
                    {post}
                  </span>
                </div>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => {
                    copy(post, index);
                  }}
                >
                  {copied === index ? <Check aria-hidden /> : <Copy aria-hidden />}
                  {copied === index ? "Copied!" : "Copy"}
                </Button>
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
          <p className="text-sm text-muted-foreground">Free tool · No signup</p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Thread <span className="text-muted-foreground">splitter</span>
          </h1>
          <p className="mx-auto mt-6 max-w-2xl text-lg leading-8 text-pretty text-muted-foreground">
            Paste anything — an essay, a blog post, your shower thoughts — and get it split into a
            clean thread for X or Threads. Breaks land at paragraphs and sentences, never mid-word.
          </p>
          <div className="mx-auto mt-12 max-w-4xl sm:mt-16">
            <Splitter />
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
