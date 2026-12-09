import { cn } from "@zilfu/ui/utils";
import { ChevronRight } from "lucide-react";
import { useEffect, useState } from "react";
import type { getDocsNavigation } from "~/lib/docs.server";

type DocsSections = ReturnType<typeof getDocsNavigation>;
type Heading = { id: string; title: string; level: number };

function DocsNavList({
  sections,
  current,
  variant,
}: {
  sections: DocsSections;
  current: string;
  variant: "rail" | "disclosure";
}) {
  return (
    <div className={cn("grid gap-4", variant === "disclosure" && "border-t p-2")}>
      {sections.map((section) => {
        return (
          <div key={section.title}>
            <p className="flex h-8 items-center px-2 text-xs font-medium text-muted-foreground">
              {section.title}
            </p>
            <ul className="grid list-none gap-0.5">
              {section.pages.map((page) => {
                const active = page.slug === current;

                return (
                  <li key={page.slug}>
                    <a
                      href={page.href}
                      className="flex min-h-8 items-center rounded-md px-2 py-1.5 text-sm text-foreground/75 transition-colors hover:bg-muted hover:text-foreground data-active:bg-muted data-active:font-medium data-active:text-foreground"
                      data-active={active || undefined}
                      aria-current={active ? "page" : undefined}
                    >
                      {page.title}
                    </a>
                  </li>
                );
              })}
            </ul>
          </div>
        );
      })}
    </div>
  );
}

/**
 * Rendered twice on purpose: a disclosure below `lg`, where the nav would
 * otherwise push the article a screen down, and a plain sticky rail above it.
 * Only one is ever displayed, so assistive tech sees a single nav.
 */
export function DocsSidebar({
  sections,
  current,
  currentTitle,
}: {
  sections: DocsSections;
  current: string;
  currentTitle: string;
}) {
  return (
    <nav
      className="no-scrollbar min-w-0 lg:sticky lg:top-24 lg:max-h-[calc(100svh-8rem)] lg:overflow-y-auto"
      aria-label="Documentation"
    >
      <details className="group rounded-lg border lg:hidden">
        <summary className="flex h-12 cursor-pointer list-none items-center gap-2 px-4 text-sm select-none [&::-webkit-details-marker]:hidden">
          <span className="text-muted-foreground">Docs</span>
          <span className="min-w-0 flex-1 truncate font-medium">{currentTitle}</span>
          <ChevronRight
            className="size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-90"
            aria-hidden
          />
        </summary>
        <DocsNavList sections={sections} current={current} variant="disclosure" />
      </details>
      <div className="hidden lg:block">
        <DocsNavList sections={sections} current={current} variant="rail" />
      </div>
    </nav>
  );
}

export function DocsToc({ toc }: { toc: Heading[] }) {
  const [activeId, setActiveId] = useState(toc[0]?.id);

  useEffect(() => {
    const headings = toc
      .map((heading) => {
        return document.getElementById(heading.id);
      })
      .filter((element) => {
        return element !== null;
      });

    // The active heading is the last one scrolled past the top band, so a
    // short section stays highlighted until the next heading takes over.
    const update = () => {
      const passed = headings.filter((element) => {
        return element.getBoundingClientRect().top <= 120;
      });

      setActiveId((passed.at(-1) ?? headings[0])?.id);
    };

    update();
    window.addEventListener("scroll", update, { passive: true });

    return () => {
      window.removeEventListener("scroll", update);
    };
  }, [toc]);

  if (toc.length === 0) {
    return null;
  }

  return (
    <aside
      className="sticky top-24 no-scrollbar hidden max-h-[calc(100svh-8rem)] overflow-y-auto xl:block"
      aria-label="On this page"
    >
      <p className="flex h-8 items-center px-2 text-xs font-medium text-muted-foreground">
        On this page
      </p>
      <ul className="mt-1 grid list-none border-l">
        {toc.map((heading) => {
          return (
            <li key={heading.id}>
              <a
                href={`#${heading.id}`}
                className={cn(
                  "-ml-px block border-l border-transparent py-1 text-sm leading-6 text-muted-foreground transition-colors hover:text-foreground data-active:border-primary data-active:font-medium data-active:text-foreground",
                  heading.level === 3 ? "pl-6" : "pl-3",
                )}
                data-active={heading.id === activeId || undefined}
              >
                {heading.title}
              </a>
            </li>
          );
        })}
      </ul>
    </aside>
  );
}
