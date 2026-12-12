import { Button } from "@zilfu/ui/button";
import { Rss } from "lucide-react";
import { CopyMarkdownButton } from "~/components/copy-markdown-button";
import { changelogDescription, maintenanceNote, releaseUrl } from "~/lib/changelog";
import { getChangelog } from "~/lib/changelog.server";
import { createMeta, siteOrigin } from "~/lib/meta";
import type { Route } from "./+types/index";

export function loader() {
  return { releases: getChangelog() };
}

export const meta: Route.MetaFunction = ({ loaderData }) => {
  return [
    ...createMeta({
      title: "Changelog — Zilfu",
      description: changelogDescription,
      path: "/changelog",
    }),
    {
      tagName: "link",
      rel: "alternate",
      type: "application/atom+xml",
      title: "Zilfu changelog",
      href: `${siteOrigin}/changelog.xml`,
    },
    {
      tagName: "link",
      rel: "alternate",
      type: "text/markdown",
      title: "The changelog as Markdown, for AI agents",
      href: `${siteOrigin}/changelog.md`,
    },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "CollectionPage",
        name: "Changelog — Zilfu",
        url: `${siteOrigin}/changelog`,
        mainEntity: {
          "@type": "ItemList",
          itemListElement: (loaderData?.releases ?? []).map(({ version }, index) => {
            return {
              "@type": "ListItem",
              position: index + 1,
              name: `Zilfu ${version}`,
              url: releaseUrl(version),
            };
          }),
        },
      },
    },
  ];
};

function dateLabel(date: string) {
  return new Date(`${date}T00:00:00Z`).toLocaleDateString("en-US", {
    month: "short",
    day: "numeric",
    year: "numeric",
    timeZone: "UTC",
  });
}

export default function Page({ loaderData }: Route.ComponentProps) {
  const { releases } = loaderData;

  return (
    <main
      id="main-content"
      className="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6 lg:px-8 lg:py-16"
    >
      <header className="mb-12">
        <p className="mb-4 text-sm font-medium text-muted-foreground">Changelog</p>
        <h1 className="text-4xl leading-tight font-semibold tracking-tight text-balance sm:text-5xl">
          What's new in Zilfu.
        </h1>
        <p className="mt-5 text-lg leading-8 text-pretty text-muted-foreground">
          New features and fixes in each release, newest first. Follow along in a feed reader, or
          hand the Markdown to your AI assistant.
        </p>
        <div className="mt-6 flex flex-wrap items-center gap-x-3 gap-y-2">
          <Button asChild variant="outline" size="sm">
            <a href="/changelog.xml">
              <Rss aria-hidden />
              Subscribe to the feed
            </a>
          </Button>
          <CopyMarkdownButton href="/changelog.md" />
          <Button asChild variant="ghost" size="sm">
            <a href="/changelog.md">View as Markdown</a>
          </Button>
        </div>
      </header>
      <div className="grid gap-10">
        {releases.map(({ version, date, sections }) => {
          return (
            <article
              key={version}
              id={`v${version}`}
              aria-labelledby={`v${version}-title`}
              className="grid scroll-mt-24 gap-x-8 gap-y-3 border-t pt-8 sm:grid-cols-[9rem_1fr]"
            >
              <header>
                <h2 id={`v${version}-title`} className="text-lg font-semibold tracking-tight">
                  <a className="hover:text-primary" href={`#v${version}`}>
                    {version}
                  </a>
                </h2>
                <time className="text-sm text-muted-foreground" dateTime={date}>
                  {dateLabel(date)}
                </time>
              </header>
              <div className="grid gap-5">
                {sections.map(({ title, items }) => {
                  return (
                    <section key={title}>
                      <h3 className="text-sm font-medium text-muted-foreground">{title}</h3>
                      <ul className="mt-2 grid list-disc gap-1.5 pl-5 leading-7 marker:text-muted-foreground/70">
                        {items.map((item) => {
                          return <li key={item}>{item}</li>;
                        })}
                      </ul>
                    </section>
                  );
                })}
                {sections.length === 0 && (
                  <p className="leading-7 text-muted-foreground">{maintenanceNote}</p>
                )}
              </div>
            </article>
          );
        })}
        {releases.length === 0 && <p className="text-muted-foreground">No releases yet.</p>}
      </div>
    </main>
  );
}
