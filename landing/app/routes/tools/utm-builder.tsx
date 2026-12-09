import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import { Card, CardContent } from "@zilfu/ui/card";
import { FieldLegend, FieldSet } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { Label } from "@zilfu/ui/label";
import { Textarea } from "@zilfu/ui/textarea";
import { ToggleGroup, ToggleGroupItem } from "@zilfu/ui/toggle-group";
import { Check, Copy } from "lucide-react";
import { useState } from "react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Free UTM Builder — Create Campaign Tracking URLs in Seconds | Zilfu";

const description =
  "Build UTM tracking links for Google Analytics with one-click presets for Instagram, Facebook, X, LinkedIn, and email. Live preview, copy-ready, no signup — free UTM generator.";

const url = `${siteOrigin}/tools/utm-builder`;

const image = openGraphImage("/tools/utm-builder");

const related = [
  {
    slug: "character-counter",
    name: "Character Counter",
    summary:
      "Check your post against every platform's limit at once — X, Instagram, LinkedIn, TikTok, and more, with X's link rules applied.",
  },
  {
    slug: "engagement-rate-calculator",
    name: "Engagement Rate Calculator",
    summary:
      "Calculate engagement by followers, reach, or impressions — with per-platform benchmarks that tell you if it's good.",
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
          { "@type": "ListItem", position: 3, name: "UTM Builder", item: url },
        ],
      },
    },
  ];
}

const presets = [
  { label: "Instagram bio", source: "instagram", medium: "social", content: "bio-link" },
  { label: "Instagram story", source: "instagram", medium: "social", content: "story" },
  { label: "Facebook post", source: "facebook", medium: "social", content: "" },
  { label: "X post", source: "x", medium: "social", content: "" },
  { label: "LinkedIn post", source: "linkedin", medium: "social", content: "" },
  { label: "Newsletter", source: "newsletter", medium: "email", content: "" },
];

const fields = [
  {
    key: "utm_source",
    label: "Campaign source",
    hint: "where the traffic comes from",
    placeholder: "instagram",
    required: true,
  },
  { key: "utm_medium", label: "Campaign medium", hint: "the channel type", placeholder: "social" },
  {
    key: "utm_campaign",
    label: "Campaign name",
    hint: "the promotion or push",
    placeholder: "spring-launch",
  },
  {
    key: "utm_content",
    label: "Campaign content",
    hint: "variant or placement",
    placeholder: "bio-link",
  },
  {
    key: "utm_term",
    label: "Campaign term",
    hint: "paid keywords (rarely needed)",
    placeholder: "",
  },
] as const;

type Param = (typeof fields)[number]["key"];

function build(raw: string, params: Record<Param, string>) {
  if (!raw.trim() || !params.utm_source.trim()) {
    return { output: "", invalid: false };
  }

  let target: URL;

  try {
    target = new URL(/^https?:\/\//i.test(raw.trim()) ? raw.trim() : `https://${raw.trim()}`);
  } catch {
    return { output: "", invalid: true };
  }

  for (const [param, value] of Object.entries(params)) {
    // Lowercase and dash-separate, so "Instagram" and "instagram" don't split the data.
    const clean = value.trim().toLowerCase().replace(/\s+/g, "-");

    if (clean) {
      target.searchParams.set(param, clean);
    } else {
      target.searchParams.delete(param);
    }
  }

  return { output: target.toString(), invalid: false };
}

function Builder() {
  const [address, setAddress] = useState("");
  const [preset, setPreset] = useState<string | null>(null);
  const [copied, setCopied] = useState(false);

  const [params, setParams] = useState<Record<Param, string>>({
    utm_source: "",
    utm_medium: "",
    utm_campaign: "",
    utm_content: "",
    utm_term: "",
  });

  const { output, invalid } = build(address, params);

  return (
    <Card>
      <CardContent className="text-left">
        <FieldSet className="gap-0">
          <FieldLegend variant="label">Quick presets</FieldLegend>
          <ToggleGroup
            type="single"
            variant="outline"
            spacing={2}
            className="flex-wrap"
            value={preset ?? ""}
            onValueChange={(value) => {
              const item = presets.find((candidate) => {
                return candidate.label === value;
              });

              if (!item) {
                return;
              }

              setPreset(item.label);
              setParams({
                ...params,
                utm_source: item.source,
                utm_medium: item.medium,
                utm_content: item.content,
              });
            }}
          >
            {presets.map((item) => {
              return (
                <ToggleGroupItem key={item.label} value={item.label}>
                  {item.label}
                </ToggleGroupItem>
              );
            })}
          </ToggleGroup>
        </FieldSet>

        <div className="mt-6">
          <Label htmlFor="utm-url" className="mb-2">
            Website URL <span className="text-destructive">*</span>
          </Label>
          <Input
            id="utm-url"
            type="url"
            className="h-11 text-base md:text-base"
            placeholder="https://example.com/landing-page"
            autoComplete="off"
            value={address}
            onChange={(event) => {
              setAddress(event.target.value);
            }}
          />
        </div>

        <div className="mt-5 grid gap-5 sm:grid-cols-2">
          {fields.map((field) => {
            return (
              <div key={field.key}>
                <Label htmlFor={field.key} className="mb-2">
                  {field.label}
                  {"required" in field && <span className="text-destructive"> *</span>}
                  <span className="font-normal text-muted-foreground"> — {field.hint}</span>
                </Label>
                <Input
                  id={field.key}
                  className="h-11 text-base md:text-base"
                  placeholder={field.placeholder}
                  autoComplete="off"
                  value={params[field.key]}
                  onChange={(event) => {
                    setParams({ ...params, [field.key]: event.target.value });
                  }}
                />
              </div>
            );
          })}
        </div>

        <div className="mt-6">
          <Label htmlFor="utm-output" className="mb-2">
            Your tracking URL
          </Label>
          <Textarea
            id="utm-output"
            className="min-h-24 font-mono text-[0.8125rem] md:text-[0.8125rem]"
            readOnly
            placeholder="Fill in the URL and source to generate your link…"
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
              {copied ? "Copied!" : "Copy URL"}
            </Button>
            {invalid && (
              <span className="text-sm text-muted-foreground">
                That URL doesn't look valid yet.
              </span>
            )}
          </div>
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
            UTM <span className="text-muted-foreground">builder</span>
          </h1>
          <p className="mx-auto mt-6 max-w-2xl text-lg leading-8 text-pretty text-muted-foreground">
            Build campaign tracking URLs your analytics can actually read. Fill the fields — or hit
            a preset — and copy a clean, encoded UTM link in seconds.
          </p>
          <div className="mx-auto mt-12 max-w-4xl sm:mt-16">
            <Builder />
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
