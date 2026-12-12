import type { MetaDescriptor } from "react-router";

export const siteOrigin = "https://zilfu.app";

export const repositoryUrl = "https://github.com/zilfu/app";

export function openGraphImage(path: string) {
  const name = path === "/" ? "home" : path.replace(/^\/|\/$/g, "");

  return `${siteOrigin}/images/og/${name}.png`;
}

export function createMeta({
  title,
  description,
  path,
  image = openGraphImage(path),
  type = "website",
}: {
  title: string;
  description: string;
  path: string;
  image?: string;
  type?: "website" | "article";
}): MetaDescriptor[] {
  const url = `${siteOrigin}${path}`;

  return [
    { title },
    { name: "description", content: description },
    { name: "robots", content: "index,follow" },
    { tagName: "link", rel: "canonical", href: url },
    { property: "og:title", content: title },
    { property: "og:description", content: description },
    { property: "og:type", content: type },
    { property: "og:url", content: url },
    { property: "og:site_name", content: "Zilfu" },
    { property: "og:locale", content: "en_US" },
    { property: "og:image", content: image },
    { property: "og:image:width", content: "1200" },
    { property: "og:image:height", content: "630" },
    { property: "og:image:alt", content: title },
    { name: "twitter:card", content: "summary_large_image" },
    { name: "twitter:title", content: title },
    { name: "twitter:description", content: description },
    { name: "twitter:image", content: image },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@graph": [
          {
            "@type": "Organization",
            "@id": `${siteOrigin}/#organization`,
            name: "Zilfu",
            url: `${siteOrigin}/`,
            logo: `${siteOrigin}/apple-touch-icon.png`,
            email: "info@zilfu.app",
            sameAs: [repositoryUrl],
            description:
              "Zilfu is an open-source social media scheduling and publishing platform for agencies, businesses, and creators — plan, schedule, approve, and publish to Instagram, TikTok, LinkedIn, Threads, Pinterest, Facebook, and X from one workspace.",
          },
          {
            "@type": "WebSite",
            "@id": `${siteOrigin}/#website`,
            name: "Zilfu",
            url: `${siteOrigin}/`,
            inLanguage: "en",
            publisher: { "@id": `${siteOrigin}/#organization` },
          },
        ],
      },
    },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "BreadcrumbList",
        itemListElement: [
          { "@type": "ListItem", position: 1, name: "Zilfu", item: `${siteOrigin}/` },
          { "@type": "ListItem", position: 2, name: "Blog", item: `${siteOrigin}/blog` },
          ...(type === "article"
            ? [{ "@type": "ListItem", position: 3, name: title, item: url }]
            : []),
        ],
      },
    },
  ];
}
