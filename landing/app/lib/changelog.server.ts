import { changelogFeed, changelogMarkdown, parseChangelog } from "~/lib/changelog";
import source from "../../../CHANGELOG.md?raw";

// The release workflow writes CHANGELOG.md at the repository root, so the site
// picks up each release when it is rebuilt, without asking GitHub for anything.
const releases = parseChangelog(source);
const markdown = changelogMarkdown(releases);
const feed = changelogFeed(releases);

export function getChangelog() {
  return releases;
}

export function getChangelogMarkdown() {
  return markdown;
}

export function getChangelogFeed() {
  return feed;
}

/** The day of the newest release, for the sitemap. */
export function getChangelogUpdatedAt() {
  return releases[0]?.date ?? null;
}
