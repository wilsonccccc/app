import { Alert, AlertDescription } from "@zilfu/ui/alert";
import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import { Card, CardContent } from "@zilfu/ui/card";
import { Label } from "@zilfu/ui/label";
import { Textarea } from "@zilfu/ui/textarea";
import { Check, Copy } from "lucide-react";
import { useState } from "react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Instagram Line Break Generator — Add Spaces to Captions & Bios | Zilfu";

const description =
  "Instagram removing your line breaks? Paste your caption, get a copy-ready version with clean spacing that actually survives posting. Works for captions, bios, and comments. Free, no signup.";

const url = `${siteOrigin}/tools/instagram-line-break-generator`;

const image = openGraphImage("/tools/instagram-line-break-generator");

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
          { "@type": "ListItem", position: 3, name: "Instagram Line Break Generator", item: url },
        ],
      },
    },
  ];
}

// U+2800, a blank braille pattern: Instagram keeps a line holding it, so the spacing survives.
const invisible = "⠀";

function format(text: string) {
  if (!text.trim()) {
    return "";
  }

  return text
    .split("\n")
    .map((line) => {
      const trimmed = line.replace(/\s+$/g, "");

      return trimmed === "" ? invisible : trimmed;
    })
    .join("\n")
    .replace(new RegExp(`^(${invisible}\\n)+`), "")
    .replace(new RegExp(`(\\n${invisible})+$`), "");
}

function Generator() {
  const [text, setText] = useState("");
  const [copied, setCopied] = useState(false);
  const output = format(text);

  return (
    <Card>
      <CardContent className="text-left">
        <div className="grid gap-6 md:grid-cols-2">
          <div>
            <Label htmlFor="lb-input" className="mb-2">
              Write your caption (blank lines where you want space)
            </Label>
            <Textarea
              id="lb-input"
              className="min-h-56 text-base md:text-base"
              placeholder={
                "First line of my caption\n\nA new paragraph after a blank line.\n\n\nEven more space before this one.\n\n#hashtags #down #here"
              }
              value={text}
              onChange={(event) => {
                setText(event.target.value);
              }}
            />
          </div>
          <div>
            <Label htmlFor="lb-output" className="mb-2">
              Instagram-ready caption
            </Label>
            <Textarea
              id="lb-output"
              className="min-h-56 text-base md:text-base"
              readOnly
              placeholder="Your formatted caption appears here…"
              value={output}
            />
            <div className="mt-3 flex flex-wrap items-center gap-4">
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={!output}
                onClick={() => {
                  void navigator.clipboard.writeText(output).then(() => {
                    setCopied(true);
                    setTimeout(() => {
                      setCopied(false);
                    }, 1500);
                  });
                }}
              >
                {copied ? <Check aria-hidden /> : <Copy aria-hidden />}
                {copied ? "Copied!" : "Copy caption"}
              </Button>
              <span className="text-sm text-muted-foreground">
                <strong className="font-semibold text-foreground tabular-nums">
                  {Array.from(output).length.toLocaleString("en-US")}
                </strong>{" "}
                / 2,200 characters
              </span>
            </div>
          </div>
        </div>
        <Alert className="mt-5">
          <AlertDescription>
            How it works: Instagram drops line breaks when a line ends in a space, and collapses
            empty lines. This tool trims invisible trailing spaces and anchors each blank line with
            an invisible character, so your spacing survives the paste.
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
            Instagram <span className="text-muted-foreground">line break</span> generator
          </h1>
          <p className="mx-auto mt-6 max-w-2xl text-lg leading-8 text-pretty text-muted-foreground">
            Write your caption with the spacing you want. We make the line breaks stick when you
            paste it into Instagram — no more captions collapsing into a wall of text.
          </p>
          <div className="mx-auto mt-12 max-w-4xl sm:mt-16">
            <Generator />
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
