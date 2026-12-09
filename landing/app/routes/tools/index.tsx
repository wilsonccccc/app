import { Badge } from "@zilfu/ui/badge";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Free Social Media Tools — Counters, Calculators & Generators | Zilfu";

const description =
  "Free tools for social media managers: character counter, Instagram font and line break generators, engagement rate calculator, hashtag counter, thread splitter, UTM builder, image resizer, Instagram grid maker, and the 2026 image size cheat sheet. No signup required.";

const url = `${siteOrigin}/tools`;

const image = openGraphImage("/tools");

const tools = [
  {
    slug: "character-counter",
    name: "Character Counter",
    summary:
      "Check your post against every platform's limit at once — X, Instagram, LinkedIn, TikTok, and more, with X's link rules applied.",
  },
  {
    slug: "instagram-font-generator",
    name: "Instagram Font Generator",
    summary:
      "Turn plain text into 𝐛𝐨𝐥𝐝, 𝘪𝘵𝘢𝘭𝘪𝘤, 𝓈𝒸𝓇𝒾𝓅𝓉, and 20+ fancy styles for bios, captions, and comments. Copy-paste ready.",
  },
  {
    slug: "instagram-line-break-generator",
    name: "Instagram Line Break Generator",
    summary:
      "Make caption spacing survive the paste. No more walls of text when Instagram eats your line breaks.",
  },
  {
    slug: "engagement-rate-calculator",
    name: "Engagement Rate Calculator",
    summary:
      "Calculate engagement by followers, reach, or impressions — with per-platform benchmarks that tell you if it's good.",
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
  {
    slug: "utm-builder",
    name: "UTM Builder",
    summary:
      "Build clean campaign tracking URLs with presets for Instagram, Facebook, X, LinkedIn, and email.",
  },
  {
    slug: "social-media-image-sizes",
    name: "Social Media Image Sizes",
    summary:
      "The 2026 cheat sheet: every post, story, profile, and cover dimension for all eight major platforms.",
  },
  {
    slug: "image-resizer",
    name: "Image Resizer",
    summary:
      "Resize one image for every network — crop with a focal point or fit with a blurred background. Nothing gets uploaded.",
  },
  {
    slug: "instagram-grid-maker",
    name: "Instagram Grid Maker",
    summary:
      "Split a photo into a 3×3, 3×2, or 3×1 puzzle grid or carousel slides, with a live profile preview and posting order built in.",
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
          { "@type": "ListItem", position: 2, name: "Free tools", item: url },
        ],
      },
    },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "CollectionPage",
        name: pageTitle,
        url,
        mainEntity: {
          "@type": "ItemList",
          itemListElement: tools.map((tool, index) => {
            return {
              "@type": "ListItem",
              position: index + 1,
              name: tool.name,
              url: `${url}/${tool.slug}`,
            };
          }),
        },
      },
    },
  ];
}

export default function Page() {
  return (
    <>
      <main id="main-content" className="mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
        <section className="pt-16 text-center sm:pt-24">
          <p className="text-sm text-muted-foreground">Free · No signup · Runs in your browser</p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Free tools for <span className="text-muted-foreground">social media managers</span>
          </h1>
          <p className="mx-auto mt-6 max-w-2xl text-lg leading-8 text-pretty text-muted-foreground">
            Counters, calculators, and generators we built for our own workflow — now free for
            yours. No account, no paywall, your text never leaves your browser.
          </p>
        </section>

        <section
          aria-label="Tools"
          className="grid gap-5 pt-16 pb-24 sm:pb-32 md:grid-cols-2 xl:grid-cols-3"
        >
          {tools.map((tool) => {
            return (
              <Link
                key={tool.slug}
                to={`/tools/${tool.slug}`}
                className="group flex h-full flex-col gap-4 rounded-xl border p-6 transition-colors hover:bg-muted/50"
              >
                <Badge variant="secondary">Free tool</Badge>
                <h2 className="text-xl leading-7 font-semibold tracking-tight text-pretty group-hover:text-primary">
                  {tool.name}
                </h2>
                <p className="text-sm leading-6 text-muted-foreground">{tool.summary}</p>
              </Link>
            );
          })}
        </section>
      </main>
      <FinalCta />
    </>
  );
}
