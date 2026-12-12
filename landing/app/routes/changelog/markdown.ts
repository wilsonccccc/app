import { getChangelogMarkdown } from "~/lib/changelog.server";

// The changelog as Markdown, for agents: the page's own address plus ".md".
export function loader() {
  return new Response(getChangelogMarkdown(), {
    headers: {
      "Content-Type": "text/markdown; charset=utf-8",
      "Cache-Control": "public, max-age=3600",
    },
  });
}
