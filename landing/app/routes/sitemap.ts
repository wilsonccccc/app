import { EnumChangefreq, SitemapStream, streamToPromise, type SitemapItemLoose } from "sitemap";
import { getBlogSitemapEntries } from "~/lib/blog.server";
import { getChangelogUpdatedAt } from "~/lib/changelog.server";
import { getDocsSitemapEntries } from "~/lib/docs.server";
import { getLegalPage } from "~/lib/legal.server";
import { siteOrigin } from "~/lib/meta";

const { WEEKLY: weekly, MONTHLY: monthly } = EnumChangefreq;

type Page = [url: string, lastmod: string, priority: number, changefreq: EnumChangefreq];

// Hand-maintained pages. Markdown-backed
// pages are added below from their front matter, which knows when each changed.
const pages: Page[] = [
  ["/", "2026-08-23", 1.0, weekly],
  ["/pricing", "2026-08-12", 0.9, weekly],
  ["/for/agencies", "2026-08-12", 0.9, weekly],
  ["/for/business", "2026-08-12", 0.9, weekly],
  ["/agents", "2026-08-12", 0.7, weekly],
  ["/vs", "2026-08-12", 0.8, weekly],
  ["/vs/buffer", "2026-08-12", 0.8, weekly],
  ["/vs/hootsuite", "2026-08-12", 0.8, weekly],
  ["/vs/later", "2026-08-12", 0.8, weekly],
  ["/vs/metricool", "2026-08-12", 0.8, weekly],
  ["/vs/sendible", "2026-08-12", 0.8, weekly],
  ["/vs/sprout-social", "2026-08-12", 0.8, weekly],
  ["/vs/pallyy", "2026-08-12", 0.8, weekly],
  ["/vs/agorapulse", "2026-08-12", 0.8, weekly],
  ["/vs/planoly", "2026-08-12", 0.8, weekly],
  ["/vs/loomly", "2026-08-12", 0.8, weekly],
  ["/vs/socialbee", "2026-08-12", 0.8, weekly],
  ["/vs/publer", "2026-08-12", 0.8, weekly],
  ["/vs/socialpilot", "2026-08-12", 0.8, weekly],
  ["/vs/vista-social", "2026-08-12", 0.8, weekly],
  ["/vs/planable", "2026-08-12", 0.8, weekly],
  ["/features/link-in-bio", "2026-08-12", 0.8, weekly],
  ["/features/first-comment", "2026-08-12", 0.8, weekly],
  ["/features/client-links", "2026-11-25", 0.8, weekly],
  ["/features/inbox", "2026-08-12", 0.8, weekly],
  ["/features/approvals", "2026-08-12", 0.8, weekly],
  ["/features/scheduling", "2026-08-12", 0.8, weekly],
  ["/features/analytics", "2026-08-12", 0.8, weekly],
  ["/features/team", "2026-08-12", 0.8, weekly],
  ["/features/multiple-accounts", "2026-08-12", 0.8, weekly],
  ["/features/api", "2026-08-12", 0.8, weekly],
  ["/features/ai-assistant", "2026-08-12", 0.8, weekly],
  ["/channels/facebook", "2026-08-12", 0.7, weekly],
  ["/channels/instagram", "2026-08-12", 0.7, weekly],
  ["/channels/threads", "2026-08-12", 0.7, weekly],
  ["/channels/tiktok", "2026-08-12", 0.7, weekly],
  ["/channels/linkedin", "2026-08-12", 0.7, weekly],
  ["/channels/pinterest", "2026-08-12", 0.7, weekly],
  ["/channels/x", "2026-08-12", 0.7, weekly],
  ["/tools", "2026-08-12", 0.8, weekly],
  ["/tools/character-counter", "2026-10-19", 0.7, monthly],
  ["/tools/instagram-font-generator", "2026-08-08", 0.7, monthly],
  ["/tools/instagram-line-break-generator", "2026-10-19", 0.7, monthly],
  ["/tools/engagement-rate-calculator", "2026-10-19", 0.7, monthly],
  ["/tools/hashtag-counter", "2026-10-19", 0.7, monthly],
  ["/tools/thread-splitter", "2026-10-19", 0.7, monthly],
  ["/tools/utm-builder", "2026-10-19", 0.7, monthly],
  ["/tools/social-media-image-sizes", "2026-10-19", 0.7, monthly],
  ["/tools/image-resizer", "2026-10-19", 0.7, monthly],
  ["/tools/instagram-grid-maker", "2026-10-19", 0.7, monthly],
  ["/docs", "2026-07-27", 0.8, weekly],
  ["/blog", "2026-08-01", 0.6, weekly],
];

function links(): SitemapItemLoose[] {
  const changelogUpdatedAt = getChangelogUpdatedAt();

  return [
    ...pages.map(([url, lastmod, priority, changefreq]) => {
      return { url, lastmod, priority, changefreq };
    }),
    ...(["privacy", "terms"] as const).map((slug) => {
      return {
        url: `/${slug}`,
        lastmod: getLegalPage(slug).updatedAt,
        priority: 0.3,
        changefreq: monthly,
      };
    }),
    // Listed once there is a release to show, dated by the newest one.
    ...(changelogUpdatedAt
      ? [{ url: "/changelog", lastmod: changelogUpdatedAt, priority: 0.6, changefreq: weekly }]
      : []),
    ...getDocsSitemapEntries().map(({ slug, updatedAt }) => {
      return {
        url: `/docs/${slug}`,
        lastmod: updatedAt,
        priority: 0.7,
        changefreq: monthly,
      };
    }),
    ...getBlogSitemapEntries().map(({ slug, updatedAt }) => {
      return {
        url: `/blog/${slug}`,
        lastmod: updatedAt,
        priority: 0.5,
        changefreq: monthly,
      };
    }),
  ];
}

let xml: Promise<string> | undefined;

export function loader() {
  xml ??= (() => {
    const stream = new SitemapStream({
      hostname: siteOrigin,
      xmlns: { news: false, xhtml: false, image: false, video: false },
    });

    for (const link of links()) {
      stream.write(link);
    }

    stream.end();

    return streamToPromise(stream).then(String);
  })();

  return xml.then((body) => {
    return new Response(body, {
      headers: {
        "Content-Type": "application/xml; charset=utf-8",
        "Cache-Control": "public, max-age=3600",
      },
    });
  });
}
