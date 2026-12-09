import type { ReactNode } from "react";

export type Fact = { label: string; value: ReactNode };

/** Label-over-value pairs for the detail pages' facts column and panels. */
export function FactList({ title, facts }: { title?: string; facts: Fact[] }) {
  return (
    <div className="flex flex-col gap-3">
      {title && (
        <h2 className="text-xs font-medium tracking-[0.1em] text-muted-foreground uppercase">
          {title}
        </h2>
      )}
      <dl className="flex flex-col gap-3">
        {facts.map((fact) => {
          return (
            <div key={fact.label} className="flex flex-col gap-0.5">
              <dt className="text-xs text-muted-foreground">{fact.label}</dt>
              <dd className="min-w-0 text-sm break-words">{fact.value}</dd>
            </div>
          );
        })}
      </dl>
    </div>
  );
}
