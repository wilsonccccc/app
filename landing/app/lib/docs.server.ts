import matter from "gray-matter";
import { absoluteUrl, renderMarkdown } from "~/lib/markdown.server";

const sources = import.meta.glob<string>("../../content/docs/*.md", {
  query: "?raw",
  import: "default",
  eager: true,
});

function readDocument(path: string, source: string) {
  const slug = path.split("/").pop()!.replace(/\.md$/, "");
  const { data, content } = matter(source);
  const { title, description, section, order } = data;

  const updatedAt =
    data.updated_at instanceof Date ? data.updated_at.toISOString().slice(0, 10) : data.updated_at;

  if (
    typeof title !== "string" ||
    typeof description !== "string" ||
    typeof section !== "string" ||
    typeof order !== "number" ||
    !Number.isFinite(order) ||
    typeof updatedAt !== "string" ||
    !/^\d{4}-\d{2}-\d{2}$/.test(updatedAt) ||
    !Number.isFinite(Date.parse(updatedAt))
  ) {
    throw new Error(`Invalid documentation front matter in ${slug}.md`);
  }

  const { html, toc } = renderMarkdown(content);

  return {
    slug,
    title,
    description,
    section,
    order,
    updatedAt,
    content: content.trim(),
    html,
    toc,
    updatedLabel: new Date(`${updatedAt}T00:00:00Z`).toLocaleDateString("en-US", {
      month: "short",
      day: "numeric",
      year: "numeric",
      timeZone: "UTC",
    }),
  };
}

const documents = Object.entries(sources).map(([path, source]) => {
  return readDocument(path, source);
});

const pages = documents
  .map(({ slug, title, description, section, order }) => {
    return {
      slug,
      title,
      description,
      section,
      order,
      href: `/docs/${slug}`,
    };
  })
  .toSorted((a, b) => {
    return a.order - b.order || a.title.localeCompare(b.title);
  });

export function getDocsNavigation() {
  return [
    ...new Set(
      pages.map((page) => {
        return page.section;
      }),
    ),
  ].map((title) => {
    return {
      title,
      pages: pages.filter((page) => {
        return page.section === title;
      }),
    };
  });
}

function findDocument(slug: string) {
  const document = documents.find((page) => {
    return page.slug === slug;
  });

  if (!document) {
    throw new Response("Documentation page not found", { status: 404 });
  }

  return document;
}

export function getDocsPage(slug: string) {
  // The source is served at /docs/{slug}.md, so the page does not carry it too.
  const { content: _content, ...doc } = findDocument(slug);

  const position = pages.findIndex((page) => {
    return page.slug === slug;
  });

  return {
    doc,
    docsSections: getDocsNavigation(),
    previous: pages[position - 1] ?? null,
    next: pages[position + 1] ?? null,
  };
}

/**
 * The page as agents read it: a contents list up top, and links that still work
 * once the text has left the site. Links to other guides lead to their Markdown.
 */
function toMarkdown({ title, description, toc, content }: (typeof documents)[number]) {
  const contents = toc.map(({ id, title: heading, level }) => {
    return `${level === 3 ? "    " : ""}- [${heading}](#${id})`;
  });

  const body = content.replace(/\]\((\/[^)\s]*)\)/g, (_link, href: string) => {
    const [, slug, hash = ""] = href.match(/^\/docs\/([\w-]+)(#.*)?$/) ?? [];

    const isGuide = documents.some((page) => {
      return page.slug === slug;
    });

    return `](${absoluteUrl(isGuide ? `/docs/${slug}.md${hash}` : href)})`;
  });

  return [`# ${title}`, `> ${description}`, contents.join("\n"), body]
    .filter(Boolean)
    .join("\n\n")
    .concat("\n");
}

export function getDocsMarkdown(slug: string) {
  return toMarkdown(findDocument(slug));
}

/** Every guide in reading order, for /llms-full.txt. */
export function getAllDocsMarkdown() {
  return pages
    .map(({ slug }) => {
      return getDocsMarkdown(slug);
    })
    .join("\n---\n\n");
}

export function getDocsSitemapEntries() {
  return documents.map(({ slug, updatedAt }) => {
    return { slug, updatedAt };
  });
}
