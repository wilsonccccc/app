import { ArrowLeft, ArrowRight } from "lucide-react";
import { Link } from "react-router";
import { ArticleCard } from "~/components/article-card";
import { DocsToc } from "~/components/docs-nav";
import { MarkdownContent } from "~/components/markdown-content";
import { appUrl } from "~/data/docs";
import { getBlogPage } from "~/lib/blog.server";
import { createMeta, siteOrigin } from "~/lib/meta";
import type { Route } from "./+types/show";

export function loader({ params }: Route.LoaderArgs) {
  return getBlogPage(params.slug);
}

export const meta: Route.MetaFunction = ({ loaderData }) => {
  if (!loaderData) {
    return [{ title: "Article not found — Zilfu" }, { name: "robots", content: "noindex" }];
  }

  const { article } = loaderData;
  const url = `${siteOrigin}/blog/${article.slug}`;

  return [
    ...createMeta({
      title: article.title,
      description: article.excerpt,
      path: `/blog/${article.slug}`,
      image: article.image,
      type: "article",
    }),
    { property: "article:published_time", content: `${article.publishedAt}T00:00:00Z` },
    ...(article.updatedAt
      ? [{ property: "article:modified_time", content: `${article.updatedAt}T00:00:00Z` }]
      : []),
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "Article",
        headline: article.title,
        description: article.excerpt,
        image: article.image,
        datePublished: `${article.publishedAt}T00:00:00Z`,
        dateModified: `${article.updatedAt ?? article.publishedAt}T00:00:00Z`,
        articleSection: article.category,
        inLanguage: "en",
        author: {
          "@type": "Person",
          name: article.author.name,
          ...(article.author.url ? { url: article.author.url } : {}),
          ...(article.author.bio ? { description: article.author.bio } : {}),
        },
        publisher: { "@id": `${siteOrigin}/#organization` },
        isPartOf: { "@id": `${siteOrigin}/#website` },
        mainEntityOfPage: { "@type": "WebPage", "@id": url },
      },
    },
    ...(article.faq.length
      ? [
          {
            "script:ld+json": {
              "@context": "https://schema.org",
              "@type": "FAQPage",
              mainEntity: article.faq.map((item) => {
                return {
                  "@type": "Question",
                  name: item.question,
                  acceptedAnswer: { "@type": "Answer", text: item.text },
                };
              }),
            },
          },
        ]
      : []),
  ];
};

export default function Page({ loaderData }: Route.ComponentProps) {
  const { article, related } = loaderData;

  return (
    <main
      id="main-content"
      className="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6 lg:px-8 lg:py-14"
    >
      <div className="grid items-start gap-12 xl:grid-cols-[minmax(0,1fr)_13rem]">
        <article className="min-w-0">
          <header className="mb-8 border-b pb-8">
            <Link
              to="/blog"
              className="mb-6 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
            >
              <ArrowLeft className="size-4" aria-hidden /> Back to the blog
            </Link>
            <p className="mb-3 text-sm font-medium text-primary">{article.category}</p>
            <h1 className="text-3xl leading-tight font-semibold tracking-tight text-balance wrap-anywhere sm:text-4xl lg:text-5xl">
              {article.title}
            </h1>
            <div className="mt-6 flex flex-wrap items-center gap-x-3 gap-y-2 text-xs leading-5 text-muted-foreground">
              <span>
                <strong className="font-medium text-foreground">{article.author.name}</strong>
                {article.author.title && `, ${article.author.title}`}
              </span>
              <span aria-hidden>·</span>
              <time dateTime={article.publishedAt}>{article.publishedLabel}</time>
              {article.updatedAt && article.updatedAt !== article.publishedAt && (
                <>
                  <span aria-hidden>·</span>
                  <span>
                    Updated <time dateTime={article.updatedAt}>{article.updatedLabel}</time>
                  </span>
                </>
              )}
              <span aria-hidden>·</span>
              <span>{article.readMinutes} min read</span>
            </div>
          </header>
          <MarkdownContent html={article.html} />
          {article.faq.length > 0 && (
            <section className="mt-12 border-t pt-8" aria-labelledby="faq">
              <h2 id="faq" className="scroll-mt-24 text-2xl font-semibold tracking-tight">
                Frequently asked questions
              </h2>
              <div className="mt-6 grid gap-8">
                {article.faq.map((item) => {
                  return (
                    <div key={item.question}>
                      <h3 className="mb-3 text-base font-semibold">{item.question}</h3>
                      <MarkdownContent html={item.html} />
                    </div>
                  );
                })}
              </div>
            </section>
          )}
          {article.funnel.length > 0 && (
            <aside className="mt-12 border-t pt-8" aria-label="Do it in Zilfu">
              <h2 className="text-sm font-medium text-muted-foreground">Do it in Zilfu</h2>
              <div className="mt-4 grid gap-3 sm:grid-cols-2">
                {article.funnel.map((link) => {
                  return (
                    <a
                      key={link.href}
                      href={link.href}
                      className="rounded-lg border p-4 transition-colors hover:bg-muted/50"
                    >
                      <h3 className="text-sm font-medium">
                        {link.anchor} <span aria-hidden>→</span>
                      </h3>
                      <p className="mt-2 text-sm leading-6 text-muted-foreground">{link.blurb}</p>
                    </a>
                  );
                })}
              </div>
            </aside>
          )}
        </article>
        <DocsToc toc={article.toc} />
      </div>
      {related.length > 0 && (
        <section className="mt-16 border-t pt-10" aria-labelledby="related-articles">
          <h2 id="related-articles" className="mb-6 text-xl font-semibold tracking-tight">
            Keep reading
          </h2>
          <div className="grid gap-5 md:grid-cols-3">
            {related.map((sibling) => {
              return <ArticleCard key={sibling.slug} article={sibling} />;
            })}
          </div>
        </section>
      )}
      <section className="my-16 rounded-2xl border bg-muted/30 px-6 py-12 text-center">
        <h2 className="text-3xl font-semibold tracking-tight text-balance">
          Your whole social, handled.
        </h2>
        <p className="mt-4 text-sm leading-7 text-muted-foreground">
          Plan, approve and publish every account from one place.
          <br />
          Start for free. No credit card required.
        </p>
        <a
          href={appUrl("/signup")}
          className="mt-6 inline-flex items-center gap-2 rounded-md bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground hover:bg-primary/90"
        >
          Start for free <ArrowRight className="size-4" aria-hidden />
        </a>
      </section>
    </main>
  );
}
