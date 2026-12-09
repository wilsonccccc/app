import { MarkdownContent } from "~/components/markdown-content";
import { getLegalPage } from "~/lib/legal.server";
import { createMeta } from "~/lib/meta";
import type { Route } from "./+types/privacy";

export function loader() {
  return getLegalPage("privacy");
}

export const meta: Route.MetaFunction = ({ loaderData }) => {
  if (!loaderData) {
    return [{ title: "Zilfu" }];
  }

  return createMeta({
    title: `${loaderData.title} — Zilfu`,
    description: loaderData.description,
    path: "/privacy",
  });
};

export default function Page({ loaderData }: Route.ComponentProps) {
  return (
    <main id="main-content" className="mx-auto w-full max-w-3xl px-4 py-10 sm:px-6 lg:py-14">
      <article>
        <header className="mb-8 border-b pb-8">
          <h1 className="text-3xl leading-tight font-semibold tracking-tight text-balance sm:text-4xl">
            {loaderData.title}
          </h1>
          <p className="mt-5 text-xs text-muted-foreground">
            Last updated <time dateTime={loaderData.updatedAt}>{loaderData.updatedLabel}</time>
          </p>
        </header>
        <MarkdownContent html={loaderData.html} />
      </article>
    </main>
  );
}
