import { Button } from "@zilfu/ui/button";
import { ChevronLeft, ChevronRight } from "lucide-react";
import { redirect } from "react-router";
import { CopyMarkdownButton } from "~/components/copy-markdown-button";
import { DocsSidebar, DocsToc } from "~/components/docs-nav";
import { MarkdownContent } from "~/components/markdown-content";
import { getDocsPage } from "~/lib/docs.server";
import { openGraphImage } from "~/lib/meta";
import type { Route } from "./+types/show";

export function loader({ params, request }: Route.LoaderArgs) {
  const page = getDocsPage(params.slug);

  // Agents such as Claude Code ask for Markdown by name; browsers never do.
  if (request.headers.get("Accept")?.includes("text/markdown")) {
    throw redirect(`/docs/${params.slug}.md`, { headers: { Vary: "Accept" } });
  }

  return page;
}

export function headers() {
  return { Vary: "Accept" };
}

export const meta: Route.MetaFunction = ({ loaderData }) => {
  if (!loaderData) {
    return [{ title: "Zilfu Docs" }];
  }

  const { doc } = loaderData;
  const url = `https://zilfu.app/docs/${doc.slug}`;

  return [
    { title: `${doc.title} — Zilfu Docs` },
    { name: "description", content: doc.description },
    { tagName: "link", rel: "canonical", href: url },
    { tagName: "link", rel: "alternate", type: "text/markdown", href: `${url}.md` },
    { property: "og:title", content: `${doc.title} — Zilfu Docs` },
    { property: "og:description", content: doc.description },
    { property: "og:image", content: openGraphImage(`/docs/${doc.slug}`) },
    { property: "og:image:width", content: "1200" },
    { property: "og:image:height", content: "630" },
    { name: "twitter:card", content: "summary_large_image" },
    { name: "twitter:image", content: openGraphImage(`/docs/${doc.slug}`) },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "TechArticle",
        headline: doc.title,
        description: doc.description,
        dateModified: doc.updatedAt,
        inLanguage: "en",
        mainEntityOfPage: url,
      },
    },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "BreadcrumbList",
        itemListElement: [
          { "@type": "ListItem", position: 1, name: "Zilfu", item: "https://zilfu.app/" },
          { "@type": "ListItem", position: 2, name: "Docs", item: "https://zilfu.app/docs" },
          { "@type": "ListItem", position: 3, name: doc.title, item: url },
        ],
      },
    },
  ];
};

export default function Page({ loaderData }: Route.ComponentProps) {
  const { doc, docsSections, previous, next } = loaderData;

  return (
    <main
      id="main-content"
      className="mx-auto grid w-full max-w-7xl items-start gap-6 px-4 py-6 sm:px-6 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-10 lg:px-8 lg:py-10 xl:grid-cols-[14rem_minmax(0,1fr)_13rem]"
    >
      <DocsSidebar sections={docsSections} current={doc.slug} currentTitle={doc.title} />
      <article className="min-w-0 lg:pt-2">
        <header className="mb-8 border-b pb-8">
          <nav
            className="mb-4 flex items-center gap-1.5 text-sm text-muted-foreground"
            aria-label="Breadcrumb"
          >
            <a href="/docs" className="transition-colors hover:text-foreground">
              Docs
            </a>
            <ChevronRight className="size-3.5 shrink-0 opacity-60" aria-hidden />
            <span>{doc.section}</span>
          </nav>
          <h1 className="text-3xl leading-tight font-semibold tracking-tight text-balance wrap-anywhere text-foreground sm:text-4xl">
            {doc.title}
          </h1>
          <p className="mt-3 text-lg leading-7 text-pretty text-muted-foreground">
            {doc.description}
          </p>
          <div className="mt-5 flex flex-wrap items-center gap-x-3 gap-y-2">
            <CopyMarkdownButton href={`/docs/${doc.slug}.md`} />
            <Button asChild variant="ghost" size="sm">
              <a href={`/docs/${doc.slug}.md`}>View as Markdown</a>
            </Button>
            <p className="text-xs text-muted-foreground">
              Updated <time dateTime={doc.updatedAt}>{doc.updatedLabel}</time>
            </p>
          </div>
        </header>
        {/*
         Typography's palette points at the design tokens, so prose follows light and
         dark like everything else. 15px on a 28px line keeps the measure near 75
         characters in the three-column layout without narrowing the card.
        */}
        <MarkdownContent html={doc.html} />
        {(previous || next) && (
          <nav
            className="mt-12 grid gap-3 border-t pt-8 sm:grid-cols-2"
            aria-label="Documentation pages"
          >
            {previous && (
              <a
                className="flex items-center gap-3 rounded-lg px-4 py-3 ring-1 ring-foreground/10 transition-colors hover:bg-muted"
                href={previous.href}
                rel="prev"
              >
                <ChevronLeft className="size-4 shrink-0 text-muted-foreground" aria-hidden />
                <span>
                  <span className="block text-xs text-muted-foreground">Previous</span>
                  <span className="mt-0.5 block text-sm font-medium text-foreground">
                    {previous.title}
                  </span>
                </span>
              </a>
            )}
            {next && (
              <a
                className="flex items-center justify-end gap-3 rounded-lg px-4 py-3 text-right ring-1 ring-foreground/10 transition-colors hover:bg-muted sm:only:col-start-2"
                href={next.href}
                rel="next"
              >
                <span>
                  <span className="block text-xs text-muted-foreground">Next</span>
                  <span className="mt-0.5 block text-sm font-medium text-foreground">
                    {next.title}
                  </span>
                </span>
                <ChevronRight className="size-4 shrink-0 text-muted-foreground" aria-hidden />
              </a>
            )}
          </nav>
        )}
      </article>
      <DocsToc toc={doc.toc} />
    </main>
  );
}
