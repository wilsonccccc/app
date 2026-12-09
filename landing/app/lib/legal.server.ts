import matter from "gray-matter";
import { renderMarkdown } from "~/lib/markdown.server";

const sources = import.meta.glob<string>("../../content/legal/*.md", {
  query: "?raw",
  import: "default",
  eager: true,
});

export function getLegalPage(slug: "privacy" | "terms") {
  const source = sources[`../../content/legal/${slug}.md`];
  const { data, content } = matter(source);
  const { title, description } = data;

  const updatedAt =
    data.updated_at instanceof Date ? data.updated_at.toISOString().slice(0, 10) : data.updated_at;

  if (
    typeof title !== "string" ||
    typeof description !== "string" ||
    typeof updatedAt !== "string" ||
    !/^\d{4}-\d{2}-\d{2}$/.test(updatedAt)
  ) {
    throw new Error(`Invalid legal front matter in ${slug}.md`);
  }

  return {
    slug,
    title,
    description,
    updatedAt,
    html: renderMarkdown(content, { outboundLinks: true }).html,
    updatedLabel: new Date(`${updatedAt}T00:00:00Z`).toLocaleDateString("en-US", {
      month: "long",
      day: "numeric",
      year: "numeric",
      timeZone: "UTC",
    }),
  };
}
