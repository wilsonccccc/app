import { cn } from "@zilfu/ui/utils";

export function MarkdownContent({ html }: { html: string }) {
  return (
    <div
      className={cn(
        "prose max-w-none text-[0.9375rem] leading-7 wrap-anywhere",
        "[--tw-prose-body:color-mix(in_oklab,var(--color-foreground)_90%,transparent)] [--tw-prose-headings:var(--color-foreground)] [--tw-prose-bold:var(--color-foreground)] [--tw-prose-links:var(--color-primary)] [--tw-prose-code:var(--color-foreground)] [--tw-prose-pre-code:var(--color-foreground)] [--tw-prose-pre-bg:color-mix(in_oklab,var(--color-muted)_60%,transparent)] [--tw-prose-bullets:color-mix(in_oklab,var(--color-muted-foreground)_70%,transparent)] [--tw-prose-counters:var(--color-muted-foreground)] [--tw-prose-quotes:var(--color-foreground)] [--tw-prose-quote-borders:var(--color-border)] [--tw-prose-hr:var(--color-border)] [--tw-prose-th-borders:var(--color-border)] [--tw-prose-td-borders:var(--color-border)]",
        "prose-headings:scroll-mt-24 prose-headings:font-semibold prose-h2:mt-12 prose-h2:mb-2 prose-h2:text-xl prose-h2:leading-8 prose-h2:tracking-tight prose-h3:mt-8 prose-h3:mb-2 prose-h3:text-base",
        "prose-a:font-medium prose-a:decoration-primary/30 prose-a:underline-offset-4 prose-a:transition-colors prose-a:hover:decoration-primary",
        "prose-li:my-1",
        "prose-img:w-full prose-img:rounded-xl prose-img:bg-[#fffcf7] prose-img:p-5",
        "prose-code:rounded-sm prose-code:bg-muted prose-code:px-1.5 prose-code:py-0.5 prose-code:text-[0.8125rem] prose-code:font-normal prose-code:ring-1 prose-code:ring-foreground/5 prose-code:before:content-none prose-code:after:content-none",
        "prose-pre:rounded-lg prose-pre:px-4 prose-pre:py-3.5 prose-pre:text-[0.8125rem] prose-pre:leading-6 prose-pre:ring-1 prose-pre:ring-foreground/10 [&_pre_code]:rounded-none [&_pre_code]:bg-transparent [&_pre_code]:p-0 [&_pre_code]:ring-0",
        "prose-table:my-0 prose-table:min-w-sm prose-table:text-sm prose-th:bg-muted/50 prose-th:px-4 prose-th:py-2.5 prose-th:text-xs prose-th:font-medium prose-th:whitespace-nowrap prose-th:text-muted-foreground prose-td:px-4 prose-td:py-2.5",
        // Blockquotes are the docs' callouts, drawn like the app's Alert.
        "prose-blockquote:rounded-lg prose-blockquote:border prose-blockquote:bg-muted/40 prose-blockquote:px-4 prose-blockquote:py-3 prose-blockquote:text-sm prose-blockquote:leading-6 prose-blockquote:font-normal prose-blockquote:not-italic [&_blockquote_p]:my-0 [&_blockquote_p]:before:content-none [&_blockquote_p]:after:content-none [&_blockquote_p+p]:mt-3",
      )}
      dangerouslySetInnerHTML={{ __html: html }}
    />
  );
}
