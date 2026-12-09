import matter from "gray-matter";
import { funnelLinks } from "~/data/blog";
import { renderMarkdown } from "~/lib/markdown.server";
import { openGraphImage } from "~/lib/meta";

const sources = import.meta.glob<string>("../../content/blog/*.md", {
  query: "?raw",
  import: "default",
  eager: true,
});

function requiredString(value: unknown, field: string, slug: string): string {
  if (typeof value !== "string" || !value.trim()) {
    throw new Error(`Invalid ${field} in ${slug}.md`);
  }

  return value;
}

function dateValue(value: unknown, field: string, slug: string): string {
  const date = value instanceof Date ? value.toISOString().slice(0, 10) : value;

  if (
    typeof date !== "string" ||
    !/^\d{4}-\d{2}-\d{2}$/.test(date) ||
    !Number.isFinite(Date.parse(date)) ||
    new Date(date).toISOString().slice(0, 10) !== date
  ) {
    throw new Error(`Invalid ${field} in ${slug}.md`);
  }

  return date;
}

function dateLabel(date: string): string {
  return new Date(`${date}T00:00:00Z`).toLocaleDateString("en-US", {
    month: "short",
    day: "numeric",
    year: "numeric",
    timeZone: "UTC",
  });
}

function stringList(value: unknown, field: string, slug: string): string[] {
  if (value == null) {
    return [];
  }

  if (
    !Array.isArray(value) ||
    value.some((item) => {
      return typeof item !== "string";
    })
  ) {
    throw new Error(`Invalid ${field} in ${slug}.md`);
  }

  return value;
}

function readArticle(path: string, source: string) {
  const slug = path.split("/").pop()!.replace(/\.md$/, "");
  const { data, content } = matter(source);
  const title = requiredString(data.title, "title", slug);
  const excerpt = requiredString(data.excerpt, "excerpt", slug);
  const category = requiredString(data.category ?? "Guide", "category", slug);
  const publishedAt = dateValue(data.published_at, "published_at", slug);
  const updatedAt = data.updated_at == null ? null : dateValue(data.updated_at, "updated_at", slug);
  const readMinutes = data.read_minutes ?? 0;

  if (typeof readMinutes !== "number" || !Number.isInteger(readMinutes) || readMinutes < 0) {
    throw new Error(`Invalid read_minutes in ${slug}.md`);
  }

  const author: { name: string; title?: string; bio?: string; url?: string } = {
    name: requiredString(data.author?.name ?? "Zilfu", "author.name", slug),
  };

  for (const key of ["title", "bio", "url"] as const) {
    if (data.author?.[key] != null) {
      author[key] = requiredString(data.author[key], `author.${key}`, slug);
    }
  }

  const markdownOptions = { outboundLinks: true, stripHtml: true };
  const { html, toc } = renderMarkdown(content, markdownOptions);

  if (data.faq != null && !Array.isArray(data.faq)) {
    throw new Error(`Invalid faq in ${slug}.md`);
  }

  const faq = ((data.faq ?? []) as unknown[]).map((item) => {
    if (!item || typeof item !== "object" || !("q" in item) || !("a" in item)) {
      throw new Error(`Invalid faq entry in ${slug}.md`);
    }

    const question = requiredString(item.q, "faq.q", slug);
    const answer = requiredString(item.a, "faq.a", slug);
    const rendered = renderMarkdown(answer, markdownOptions);

    return { question, html: rendered.html, text: rendered.text };
  });

  if (faq.length) {
    toc.push({ level: 2, id: "faq", title: "Frequently asked questions" });
  }

  const funnel = stringList(data.funnel, "funnel", slug).map((route) => {
    const link = Object.hasOwn(funnelLinks, route) ? funnelLinks[route] : undefined;

    if (!link) {
      throw new Error(`Unknown funnel route ${route} in ${slug}.md`);
    }

    return link;
  });

  return {
    slug,
    title,
    image: openGraphImage(`/blog/${slug}`),
    excerpt,
    category,
    readMinutes,
    publishedAt,
    publishedLabel: dateLabel(publishedAt),
    updatedAt,
    updatedLabel: updatedAt ? dateLabel(updatedAt) : null,
    author,
    html,
    toc,
    faq,
    funnel,
    relatedSlugs: stringList(data.related, "related", slug),
  };
}

const articles = Object.entries(sources)
  .map(([path, source]) => {
    return readArticle(path, source);
  })
  .toSorted((a, b) => {
    return b.publishedAt.localeCompare(a.publishedAt) || a.slug.localeCompare(b.slug);
  });

function summary(article: (typeof articles)[number]) {
  const { slug, title, excerpt, category, readMinutes, publishedAt, publishedLabel } = article;

  return { slug, title, excerpt, category, readMinutes, publishedAt, publishedLabel };
}

export function getBlogArticles() {
  return articles.map(summary);
}

export function getBlogSitemapEntries() {
  return articles.map(({ slug, publishedAt, updatedAt }) => {
    return { slug, updatedAt: updatedAt ?? publishedAt };
  });
}

export function getBlogPage(slug: string) {
  const article = articles.find((candidate) => {
    return candidate.slug === slug;
  });

  if (!article || !/^[a-z0-9-]+$/.test(slug)) {
    throw new Response("Article not found", { status: 404 });
  }

  const candidates = [
    ...article.relatedSlugs.map((relatedSlug) => {
      return articles.find((candidate) => {
        return candidate.slug === relatedSlug;
      });
    }),
    ...articles.filter((candidate) => {
      return candidate.category === article.category;
    }),
    ...articles,
  ];

  const picked = new Set([slug]);

  const related = candidates
    .filter((candidate) => {
      if (!candidate || picked.has(candidate.slug)) {
        return false;
      }

      picked.add(candidate.slug);

      return true;
    })
    .slice(0, 3)
    .map((candidate) => {
      return summary(candidate!);
    });

  return { article, related };
}
