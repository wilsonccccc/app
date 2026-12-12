import { siteOrigin } from "~/lib/meta";

export type ChangelogSection = { title: string; items: string[] };

export type Release = {
  version: string;
  /** The release day, as YYYY-MM-DD. */
  date: string;
  /** Only what people who use Zilfu can notice. Empty for a maintenance release. */
  sections: ChangelogSection[];
};

export const changelogTitle = "Zilfu changelog";

export const changelogDescription =
  "New features and fixes in each release of Zilfu, the social media scheduler. Newest first.";

export const maintenanceNote = "Maintenance and internal improvements.";

// The release notes' headings that matter to people using Zilfu, in reading order,
// under the names the page shows. Refactors and dependency updates are left out.
const sectionTitles = new Map([
  ["BREAKING CHANGES", "Breaking changes"],
  ["Features", "New"],
  ["Bug Fixes", "Fixes"],
  ["Performance", "Performance"],
]);

// Commit scopes worth naming. A change to the product itself needs no label.
const scopeLabels: Record<string, string> = { landing: "Website", sdk: "SDK", cli: "CLI" };

/** One line of the release notes as a sentence, without its commit and issue links. */
function readItem(line: string) {
  const [, scope, rest] = line.match(/^\*\*([^*]+):\*\*\s*(.*)$/) ?? [null, null, line];

  const text = rest
    .replace(/,?\s*closes\s+\[#.*$/, "")
    .replace(/(?:\s*\(\[[^\]]+\]\([^)]*\)\))+$/, "")
    .trim();

  const label = scope ? scopeLabels[scope] : null;
  const sentence = text.charAt(0).toUpperCase() + text.slice(1);

  return label ? `${label}: ${sentence}` : sentence;
}

/** Read the CHANGELOG.md that each release writes, newest release first. */
export function parseChangelog(source: string): Release[] {
  // Each release with its notes as written: heading to lines.
  const releases: { version: string; date: string; notes: Map<string, string[]> }[] = [];
  let items: string[] | null = null;

  for (const line of source.split("\n")) {
    const release = line.match(
      /^#{1,3} \[?(\d+\.\d+\.\d+)\]?(?:\([^)]*\))? \((\d{4}-\d{2}-\d{2})\)\s*$/,
    );

    if (release) {
      releases.push({ version: release[1], date: release[2], notes: new Map() });
      items = null;
      continue;
    }

    const notes = releases.at(-1)?.notes;
    const heading = line.match(/^### (?:⚠ )?(.+?)\s*$/);

    if (notes && heading) {
      items = notes.get(heading[1]) ?? [];
      notes.set(heading[1], items);
      continue;
    }

    const item = line.match(/^[*-] (.+)$/);

    if (item && items) {
      items.push(readItem(item[1]));
    }
  }

  return releases.map(({ version, date, notes }) => {
    const sections = [...sectionTitles].flatMap(([heading, title]) => {
      const lines = notes.get(heading);

      return lines?.length ? [{ title, items: lines }] : [];
    });

    return { version, date, sections };
  });
}

export function releaseUrl(version: string) {
  return `${siteOrigin}/changelog#v${version}`;
}

/** The changelog as agents read it, at /changelog.md. */
export function changelogMarkdown(releases: Release[]) {
  return [
    `# ${changelogTitle}`,
    `> ${changelogDescription} This page is also an Atom feed at ${siteOrigin}/changelog.xml.`,
    ...releases.map(({ version, date, sections }) => {
      return [
        `## ${version} (${date})`,
        ...(sections.length
          ? sections.map(({ title, items }) => {
              return [
                `### ${title}`,
                items
                  .map((item) => {
                    return `- ${item}`;
                  })
                  .join("\n"),
              ].join("\n\n");
            })
          : [maintenanceNote]),
      ].join("\n\n");
    }),
  ]
    .join("\n\n")
    .concat("\n");
}

function escapeXml(text: string) {
  return text
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;");
}

/** An Atom feed of the releases worth hearing about: maintenance releases are skipped. */
export function changelogFeed(releases: Release[]) {
  const entries = releases.filter(({ sections }) => {
    return sections.length > 0;
  });

  // Atom needs a time even for an empty feed; the epoch says "never updated".
  const updated = `${entries[0]?.date ?? "1970-01-01"}T00:00:00Z`;

  return [
    '<?xml version="1.0" encoding="utf-8"?>',
    '<feed xmlns="http://www.w3.org/2005/Atom">',
    `  <title>${escapeXml(changelogTitle)}</title>`,
    `  <subtitle>${escapeXml(changelogDescription)}</subtitle>`,
    `  <id>${siteOrigin}/changelog</id>`,
    `  <link href="${siteOrigin}/changelog"/>`,
    `  <link rel="self" type="application/atom+xml" href="${siteOrigin}/changelog.xml"/>`,
    `  <updated>${updated}</updated>`,
    "  <author><name>Zilfu</name></author>",
    ...entries.flatMap(({ version, date, sections }) => {
      const html = sections
        .map(({ title, items }) => {
          const list = items
            .map((item) => {
              return `<li>${escapeXml(item)}</li>`;
            })
            .join("");

          return `<h3>${escapeXml(title)}</h3><ul>${list}</ul>`;
        })
        .join("");

      return [
        "  <entry>",
        `    <title>Zilfu ${version}</title>`,
        `    <id>${releaseUrl(version)}</id>`,
        `    <link href="${releaseUrl(version)}"/>`,
        `    <updated>${date}T00:00:00Z</updated>`,
        `    <content type="html">${escapeXml(html)}</content>`,
        "  </entry>",
      ];
    }),
    "</feed>",
    "",
  ].join("\n");
}
