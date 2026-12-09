import { Alert, AlertDescription } from "@zilfu/ui/alert";
import { Badge } from "@zilfu/ui/badge";
import { Card, CardContent } from "@zilfu/ui/card";
import { FieldLegend, FieldSet } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { Label } from "@zilfu/ui/label";
import { ToggleGroup, ToggleGroupItem } from "@zilfu/ui/toggle-group";
import { useState } from "react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Engagement Rate Calculator — Instagram, TikTok, X & More (Free) | Zilfu";

const description =
  "Calculate your engagement rate by followers, reach, or impressions — with benchmarks for Instagram, TikTok, X, Facebook, and LinkedIn so you know if your number is good. Free, no signup.";

const url = `${siteOrigin}/tools/engagement-rate-calculator`;

const image = openGraphImage("/tools/engagement-rate-calculator");

const related = [
  {
    slug: "utm-builder",
    name: "UTM Builder",
    summary:
      "Build clean campaign tracking URLs with presets for Instagram, Facebook, X, LinkedIn, and email.",
  },
  {
    slug: "character-counter",
    name: "Character Counter",
    summary:
      "Check your post against every platform's limit at once — X, Instagram, LinkedIn, TikTok, and more, with X's link rules applied.",
  },
  {
    slug: "social-media-image-sizes",
    name: "Social Media Image Sizes",
    summary:
      "The 2026 cheat sheet: every post, story, profile, and cover dimension for all eight major platforms.",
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
          { "@type": "ListItem", position: 3, name: "Engagement Rate Calculator", item: url },
        ],
      },
    },
  ];
}

const platforms = [
  { id: "instagram", name: "Instagram" },
  { id: "tiktok", name: "TikTok" },
  { id: "x", name: "X" },
  { id: "facebook", name: "Facebook" },
  { id: "linkedin", name: "LinkedIn" },
] as const;

type Platform = (typeof platforms)[number]["id"];

const modes = [
  { id: "followers", name: "Followers", label: "Followers" },
  { id: "reach", name: "Reach", label: "Reach (unique viewers)" },
  { id: "impressions", name: "Impressions", label: "Impressions (total views)" },
] as const;

type Mode = (typeof modes)[number]["id"];

// Rule-of-thumb [low, average, good] thresholds, by reach.
const benchmarks: Record<Platform, [number, number, number]> = {
  instagram: [1, 3, 6],
  tiktok: [3, 8, 15],
  x: [0.5, 1, 2],
  facebook: [0.5, 1, 2],
  linkedin: [2, 5, 8],
};

// The benchmarks above are by reach; in followers mode, show published by-follower
// medians instead of an inverted verdict.
const followerMedians: Record<Platform, string> = {
  instagram:
    "Brand median by followers is ~0.36–0.48% (RivalIQ, Socialinsider 2025) — clear ~0.5% and you beat the median.",
  tiktok:
    "Brand average by followers is ~3.7% (Socialinsider 2025) — TikTok runs far higher than other platforms.",
  x: "Brand average by followers is ~0.12% (Socialinsider 2025).",
  facebook: "Brand average by followers is ~0.15% (Socialinsider 2025).",
  linkedin:
    "LinkedIn by-follower medians are not widely published — track against your own posts over time.",
};

function Calculator() {
  const [platform, setPlatform] = useState<Platform>("instagram");
  const [mode, setMode] = useState<Mode>("followers");
  const [values, setValues] = useState({ base: "", likes: "", comments: "", extra: "" });

  const base = parseFloat(values.base);

  const engagements =
    (parseFloat(values.likes) || 0) +
    (parseFloat(values.comments) || 0) +
    (parseFloat(values.extra) || 0);

  const rate = base > 0 && engagements > 0 ? (engagements / base) * 100 : null;

  const name = platforms.find((item) => {
    return item.id === platform;
  })!.name;

  let verdict: { tone: "bad" | "warn" | "good" | "info"; text: string } | null = null;

  if (rate !== null) {
    if (mode === "reach") {
      const [low, average, good] = benchmarks[platform];

      verdict =
        rate < low
          ? { tone: "bad", text: `Below average by reach for ${name}` }
          : rate < average
            ? { tone: "warn", text: `Around average by reach for ${name}` }
            : rate < good
              ? { tone: "good", text: `Good by reach for ${name}` }
              : { tone: "good", text: `Excellent by reach for ${name} 🎉` };
    } else if (mode === "followers") {
      verdict = { tone: "info", text: followerMedians[platform] };
    } else {
      verdict = {
        tone: "info",
        text: "By-impressions rates run lowest of the three — track it against your own posts over time.",
      };
    }
  }

  const fields = [
    {
      key: "base",
      label: modes.find((item) => {
        return item.id === mode;
      })!.label,
      placeholder: "10,000",
    },
    { key: "likes", label: "Likes", placeholder: "250" },
    { key: "comments", label: "Comments", placeholder: "30" },
    { key: "extra", label: "Saves + shares", optional: true, placeholder: "15" },
  ] as const;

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
                    {item.name}
                  </ToggleGroupItem>
                );
              })}
            </ToggleGroup>
          </FieldSet>
          <FieldSet className="gap-0">
            <FieldLegend variant="label">Calculate by</FieldLegend>
            <ToggleGroup
              type="single"
              variant="outline"
              spacing={2}
              className="flex-wrap"
              value={mode}
              onValueChange={(value) => {
                if (value) {
                  setMode(value as Mode);
                }
              }}
            >
              {modes.map((item) => {
                return (
                  <ToggleGroupItem key={item.id} value={item.id}>
                    {item.name}
                  </ToggleGroupItem>
                );
              })}
            </ToggleGroup>
          </FieldSet>
        </div>

        <div className="grid gap-5 sm:grid-cols-2">
          {fields.map((field) => {
            return (
              <div key={field.key}>
                <Label htmlFor={`er-${field.key}`} className="mb-2">
                  {field.label}
                  {"optional" in field && (
                    <span className="font-normal text-muted-foreground"> (optional)</span>
                  )}
                </Label>
                <Input
                  id={`er-${field.key}`}
                  type="number"
                  min="0"
                  className="h-11 text-base md:text-base"
                  placeholder={field.placeholder}
                  value={values[field.key]}
                  onChange={(event) => {
                    setValues({ ...values, [field.key]: event.target.value });
                  }}
                />
              </div>
            );
          })}
        </div>

        <div
          className="mt-8 rounded-2xl border bg-background/40 px-6 py-8 text-center"
          aria-live="polite"
        >
          <div className="text-5xl font-semibold tracking-tight tabular-nums">
            {rate === null ? "—" : `${rate >= 100 ? Math.round(rate) : rate.toFixed(2)}%`}
          </div>
          <div className="mt-2 text-sm text-muted-foreground">engagement rate</div>
          {verdict &&
            (verdict.tone === "info" ? (
              <Alert className="mx-auto mt-5 max-w-xl">
                <AlertDescription>{verdict.text}</AlertDescription>
              </Alert>
            ) : (
              <Badge
                className="mt-5"
                variant={
                  verdict.tone === "bad"
                    ? "destructive"
                    : verdict.tone === "warn"
                      ? "secondary"
                      : "default"
                }
              >
                {verdict.text}
              </Badge>
            ))}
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
            Engagement rate <span className="text-muted-foreground">calculator</span>
          </h1>
          <p className="mx-auto mt-6 max-w-2xl text-lg leading-8 text-pretty text-muted-foreground">
            Drop in a post's numbers and get its engagement rate instantly — by followers, reach, or
            impressions — plus a benchmark that tells you whether it's actually good for your
            platform.
          </p>
          <div className="mx-auto mt-12 max-w-4xl sm:mt-16">
            <Calculator />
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
