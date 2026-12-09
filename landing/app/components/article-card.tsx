import { Link } from "react-router";
import type { getBlogArticles } from "~/lib/blog.server";

type ArticleSummary = ReturnType<typeof getBlogArticles>[number];

export function ArticleCard({ article }: { article: ArticleSummary }) {
  return (
    <Link
      to={`/blog/${article.slug}`}
      className="group flex h-full flex-col gap-4 rounded-xl border p-6 transition-colors hover:bg-muted/50"
    >
      <span className="w-fit rounded-md bg-muted px-2 py-1 text-xs font-medium text-muted-foreground">
        {article.category}
      </span>
      <h3 className="text-xl leading-7 font-semibold tracking-tight text-pretty group-hover:text-primary">
        {article.title}
      </h3>
      <p className="text-sm leading-6 text-muted-foreground">{article.excerpt}</p>
      <p className="mt-auto pt-2 text-xs text-muted-foreground">
        <time dateTime={article.publishedAt}>{article.publishedLabel}</time>
        <span aria-hidden> · </span>
        {article.readMinutes} min read
      </p>
    </Link>
  );
}
