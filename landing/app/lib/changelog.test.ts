import { describe, expect, it } from "vitest";
import { changelogFeed, changelogMarkdown, parseChangelog } from "~/lib/changelog";
import { getChangelog } from "~/lib/changelog.server";
import source from "../../../CHANGELOG.md?raw";

const notes = `## [2.0.0](https://github.com/zilfu/app/compare/v1.1.0...v2.0.0) (2026-03-02)

### ⚠ BREAKING CHANGES

* **app:** drop the old api

### Features

* **app:** drop the old api ([#12](https://example.com/12)) ([abc1234](https://example.com/abc1234)), closes [#9](https://example.com/9)
* **cli:** print posts as <json> & tables ([def5678](https://example.com/def5678))

### Dependencies

* **deps:** upgrade the framework ([1111111](https://example.com/1111111))

## [1.0.1](https://github.com/zilfu/app/compare/v1.0.0...v1.0.1) (2026-03-01)

### Refactors

* **landing:** read keys at runtime ([2222222](https://example.com/2222222))

## 1.0.0 (2026-02-28)

### Bug Fixes

* **landing:** add robots.txt ([3333333](https://example.com/3333333))
* keep drafts after sign-out ([4444444](https://example.com/4444444))
`;

describe("parseChangelog", () => {
  it("reads each release with only the sections people can notice", () => {
    expect(parseChangelog(notes)).toEqual([
      {
        version: "2.0.0",
        date: "2026-03-02",
        sections: [
          { title: "Breaking changes", items: ["Drop the old api"] },
          { title: "New", items: ["Drop the old api", "CLI: Print posts as <json> & tables"] },
        ],
      },
      { version: "1.0.1", date: "2026-03-01", sections: [] },
      {
        version: "1.0.0",
        date: "2026-02-28",
        sections: [
          { title: "Fixes", items: ["Website: Add robots.txt", "Keep drafts after sign-out"] },
        ],
      },
    ]);
  });

  it("reads every release in the repository's own changelog", () => {
    const versions = [...source.matchAll(/^## \[?(\d+\.\d+\.\d+)/gm)].map((match) => {
      return match[1];
    });

    expect(versions.length).toBeGreaterThan(0);
    expect(
      getChangelog().map(({ version }) => {
        return version;
      }),
    ).toEqual(versions);
  });
});

describe("changelogMarkdown", () => {
  it("lists every release, and says so when one changed nothing visible", () => {
    const markdown = changelogMarkdown(parseChangelog(notes));

    expect(markdown).toContain(
      "## 2.0.0 (2026-03-02)\n\n### Breaking changes\n\n- Drop the old api",
    );
    expect(markdown).toContain(
      "## 1.0.1 (2026-03-01)\n\nMaintenance and internal improvements.\n\n## 1.0.0 (2026-02-28)",
    );
    expect(markdown).not.toContain("example.com");
  });
});

describe("changelogFeed", () => {
  it("has an entry for each release worth hearing about", () => {
    const feed = changelogFeed(parseChangelog(notes));

    expect(feed.match(/<entry>/g)).toHaveLength(2);
    expect(feed).toContain("<updated>2026-03-02T00:00:00Z</updated>");
    expect(feed).toContain("<id>https://zilfu.app/changelog#v2.0.0</id>");
    expect(feed).not.toContain("1.0.1");
    // Escaped twice: once as HTML, once more as the feed's text.
    expect(feed).toContain(
      "&lt;li&gt;CLI: Print posts as &amp;lt;json&amp;gt; &amp;amp; tables&lt;/li&gt;",
    );
  });

  it("is still a valid feed before the first release", () => {
    expect(changelogFeed([])).toContain("<updated>1970-01-01T00:00:00Z</updated>");
  });
});
