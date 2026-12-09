import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { imageSizes } from "~/data/image-sizes";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Social Media Image Sizes 2026 — Cheat Sheet for Every Platform | Zilfu";

const description =
  "Every social media image size for 2026 in one cheat sheet: Instagram, Facebook, X, LinkedIn, TikTok, Pinterest, YouTube, and Threads — posts, stories, profiles, covers, and video specs.";

const url = `${siteOrigin}/tools/social-media-image-sizes`;

const image = openGraphImage("/tools/social-media-image-sizes");

const related = [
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
  {
    slug: "character-counter",
    name: "Character Counter",
    summary:
      "Check your post against every platform's limit at once — X, Instagram, LinkedIn, TikTok, and more, with X's link rules applied.",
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
          { "@type": "ListItem", position: 3, name: "Social Media Image Sizes", item: url },
        ],
      },
    },
  ];
}

const h2 =
  "mt-14 scroll-mt-24 text-2xl font-semibold tracking-tight text-balance first:mt-0 sm:text-3xl";

const p = "mt-4 text-lg leading-8 text-pretty text-muted-foreground";

const strong = "font-medium text-foreground";

const link =
  "font-medium text-foreground underline decoration-primary/40 underline-offset-4 hover:decoration-primary";

const ratios = [
  { ratio: "1:1", label: "Square", className: "aspect-square w-24" },
  { ratio: "4:5", label: "Portrait", className: "aspect-4/5 w-24" },
  { ratio: "9:16", label: "Story / Reel", className: "aspect-9/16 w-18" },
];

export default function Page() {
  return (
    <>
      <main id="main-content" className="mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
        <section className="pt-16 text-center sm:pt-24">
          <p className="text-sm text-muted-foreground">Free cheat sheet · Updated June 2026</p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Social media <span className="text-muted-foreground">image sizes</span> 2026
          </h1>
          <p className="mx-auto mt-6 max-w-2xl text-lg leading-8 text-pretty text-muted-foreground">
            Every dimension that matters, for every major platform — posts, stories, profile photos,
            covers, and video specs. Bookmark it and stop guessing.
          </p>
          <nav
            aria-label="Platforms"
            className="mx-auto mt-12 flex max-w-3xl flex-wrap justify-center gap-2.5"
          >
            {imageSizes.map((platform) => {
              return (
                <Button key={platform.id} asChild variant="outline" size="sm">
                  <a href={`#${platform.id}`}>{platform.short ?? platform.name}</a>
                </Button>
              );
            })}
          </nav>
        </section>

        <article className="mx-auto max-w-3xl py-24 sm:py-32">
          {imageSizes.map((platform) => {
            return (
              <section key={platform.id}>
                <h2 id={platform.id} className={h2}>
                  {platform.name} image sizes
                </h2>
                {platform.id === "instagram" && (
                  <div className="mt-6 flex flex-wrap items-end gap-5" aria-hidden>
                    {ratios.map((item) => {
                      return (
                        <div key={item.ratio} className="text-center">
                          <div
                            className={`grid place-items-center rounded-lg border-2 border-muted-foreground/50 bg-muted text-xs font-medium text-muted-foreground ${item.className}`}
                          >
                            {item.ratio}
                          </div>
                          <span className="mt-2 block text-xs text-muted-foreground">
                            {item.label}
                          </span>
                        </div>
                      );
                    })}
                  </div>
                )}
                <Table containerClassName="mt-6 rounded-lg border" className="min-w-xl">
                  <TableHeader className="bg-muted/50">
                    <TableRow>
                      <TableHead>Format</TableHead>
                      <TableHead>Size (px)</TableHead>
                      <TableHead>Ratio</TableHead>
                      <TableHead>Notes</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {platform.formats.map((format) => {
                      return (
                        <TableRow key={format.format}>
                          <TableCell className="font-medium">{format.format}</TableCell>
                          <TableCell className="tabular-nums">
                            {format.size ?? `${format.width} × ${format.height}`}
                          </TableCell>
                          <TableCell>{format.ratio}</TableCell>
                          <TableCell className="whitespace-normal text-muted-foreground">
                            {format.notes}
                          </TableCell>
                        </TableRow>
                      );
                    })}
                  </TableBody>
                </Table>
                {platform.id === "instagram" && (
                  <p className={p}>
                    <strong className={strong}>Grid change worth knowing:</strong> since early 2025
                    the profile grid previews posts in 3:4 instead of squares. Keep faces and key
                    text within the middle 3:4 of your 4:5 images so nothing important gets cropped
                    on your profile. Building a puzzle feed? The{" "}
                    <Link to="/tools/instagram-grid-maker" className={link}>
                      Instagram grid maker
                    </Link>{" "}
                    shows that crop live.
                  </p>
                )}
              </section>
            );
          })}
          <p className={p}>
            Need an image in one of these sizes right now? The{" "}
            <Link to="/tools/image-resizer" className={link}>
              image resizer
            </Link>{" "}
            uses these exact presets — upload once, download every format.
          </p>
        </article>

        <section className="pb-24 sm:pb-32" aria-labelledby="more-tools">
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
