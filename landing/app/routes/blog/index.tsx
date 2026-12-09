import { ArticleCard } from "~/components/article-card";
import { getBlogArticles } from "~/lib/blog.server";
import { createMeta } from "~/lib/meta";
import type { Route } from "./+types/index";

export function loader() {
  return { articles: getBlogArticles() };
}

export const meta: Route.MetaFunction = ({ loaderData }) => {
  return [
    ...createMeta({
      title: "Blog — Zilfu",
      description:
        "Notes, playbooks, and product thinking on posting better — from the team building Zilfu.",
      path: "/blog",
      image: "https://zilfu.app/images/og/blog.png",
    }),
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "CollectionPage",
        name: "Blog — Zilfu",
        url: "https://zilfu.app/blog",
        mainEntity: {
          "@type": "ItemList",
          itemListElement: (loaderData?.articles ?? []).map((article, index) => {
            return {
              "@type": "ListItem",
              position: index + 1,
              name: article.title,
              url: `https://zilfu.app/blog/${article.slug}`,
            };
          }),
        },
      },
    },
  ];
};

export default function Page({ loaderData }: Route.ComponentProps) {
  return (
    <main
      id="main-content"
      className="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 lg:px-8 lg:py-16"
    >
      <header className="mb-12 max-w-2xl">
        <p className="mb-4 text-sm font-medium text-muted-foreground">From the team</p>
        <h1 className="text-4xl leading-tight font-semibold tracking-tight text-balance sm:text-5xl">
          Notes on posting better.
        </h1>
        <p className="mt-5 text-lg leading-8 text-pretty text-muted-foreground">
          Playbooks, platform changes, and the occasional opinion. Written by humans who actually
          use the product.
        </p>
      </header>
      <section aria-label="Articles" className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        {loaderData.articles.map((article) => {
          return <ArticleCard key={article.slug} article={article} />;
        })}
        {loaderData.articles.length === 0 && (
          <p className="text-muted-foreground">No articles yet.</p>
        )}
      </section>
    </main>
  );
}
