import { getChangelogFeed } from "~/lib/changelog.server";

// The changelog as an Atom feed, for feed readers and anything that watches one.
export function loader() {
  return new Response(getChangelogFeed(), {
    headers: {
      "Content-Type": "application/atom+xml; charset=utf-8",
      "Cache-Control": "public, max-age=3600",
    },
  });
}
