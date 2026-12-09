import { DocsSidebar } from "~/components/docs-nav";
import { getDocsNavigation } from "~/lib/docs.server";
import { openGraphImage } from "~/lib/meta";
import type { Route } from "./+types/index";

export function loader() {
  return { docsSections: getDocsNavigation() };
}

export const meta: Route.MetaFunction = ({ loaderData }) => {
  return [
    {
      title: "Zilfu Docs — guides, API reference, and MCP",
    },
    {
      name: "description",
      content:
        "Everything you need to schedule with Zilfu: getting-started guides, the REST API reference, the CLI, and the MCP server for AI assistants.",
    },
    {
      tagName: "link",
      rel: "canonical",
      href: "https://zilfu.app/docs",
    },
    {
      tagName: "link",
      rel: "alternate",
      type: "text/plain",
      title: "Every guide in one file, for AI agents",
      href: "https://zilfu.app/llms-full.txt",
    },
    {
      property: "og:title",
      content: "Zilfu Docs — guides, API reference, and MCP",
    },
    { property: "og:image", content: openGraphImage("/docs") },
    { property: "og:image:width", content: "1200" },
    { property: "og:image:height", content: "630" },
    { name: "twitter:card", content: "summary_large_image" },
    { name: "twitter:image", content: openGraphImage("/docs") },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "BreadcrumbList",
        itemListElement: [
          { "@type": "ListItem", position: 1, name: "Zilfu", item: "https://zilfu.app/" },
          { "@type": "ListItem", position: 2, name: "Docs", item: "https://zilfu.app/docs" },
        ],
      },
    },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "CollectionPage",
        name: "Zilfu Docs",
        description: "Guides, API reference, and MCP documentation for Zilfu.",
        inLanguage: "en",
        mainEntity: {
          "@type": "ItemList",
          itemListElement: (loaderData?.docsSections ?? [])
            .flatMap((section) => {
              return section.pages;
            })
            .map((page, index) => {
              return {
                "@type": "ListItem",
                position: index + 1,
                name: page.title,
                url: `https://zilfu.app/docs/${page.slug}`,
              };
            }),
        },
      },
    },
  ];
};

export default function Page({ loaderData }: Route.ComponentProps) {
  const { docsSections } = loaderData;

  return (
    <main
      id="main-content"
      className="mx-auto grid w-full max-w-7xl items-start gap-6 px-4 py-6 sm:px-6 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-10 lg:px-8 lg:py-10"
    >
      <DocsSidebar sections={docsSections} current="" currentTitle="Overview" />
      <article className="min-w-0">
        <header className="mb-8 pb-2">
          <h1 className="text-3xl leading-tight font-semibold tracking-tight text-balance text-foreground sm:text-4xl">
            Zilfu docs
          </h1>
          <p className="mt-3 max-w-2xl text-lg leading-7 text-pretty text-muted-foreground">
            Guides for scheduling and publishing, the REST API reference, and the MCP server that
            lets AI assistants post on your behalf.
          </p>
        </header>
        {docsSections.map((section) => {
          return (
            <section key={section.title} className="[&+&]:mt-10">
              <h2 className="px-1 text-sm font-medium text-muted-foreground">{section.title}</h2>
              <div className="mt-3 grid gap-4 sm:grid-cols-2">
                {section.pages.map((page) => {
                  return (
                    <a
                      key={page.slug}
                      href={page.href}
                      className="flex flex-col gap-1.5 rounded-xl border p-5 transition-colors hover:bg-muted/50"
                    >
                      <span className="text-base leading-normal font-medium">{page.title}</span>
                      <span className="text-sm leading-6 text-muted-foreground">
                        {page.description}
                      </span>
                    </a>
                  );
                })}
              </div>
            </section>
          );
        })}
        <section className="[&+&]:mt-10">
          <h2 className="px-1 text-sm font-medium text-muted-foreground">Reference</h2>
          <div className="mt-3 grid gap-4 sm:grid-cols-2">
            <a
              href="/docs/api"
              className="flex flex-col gap-1.5 rounded-xl border p-5 transition-colors hover:bg-muted/50"
            >
              <span className="text-base leading-normal font-medium">API reference</span>
              <span className="text-sm leading-6 text-muted-foreground">
                Every endpoint with parameters, response shapes, and a request runner.
              </span>
            </a>
            <a
              href="/docs/api.json"
              className="flex flex-col gap-1.5 rounded-xl border p-5 transition-colors hover:bg-muted/50"
            >
              <span className="text-base leading-normal font-medium">OpenAPI document</span>
              <span className="text-sm leading-6 text-muted-foreground">
                The raw specification the reference and the TypeScript SDK are built from.
              </span>
            </a>
          </div>
        </section>
      </article>
    </main>
  );
}
