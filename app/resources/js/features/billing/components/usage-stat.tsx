import { cn } from "@/shared/lib/utils";

export function UsageStat({
  label,
  used,
  limit,
}: {
  label: string;
  used: number;
  limit: number | null;
}) {
  const unlimited = limit === null;
  const atLimit = !unlimited && used >= (limit ?? 0);

  return (
    <div className="flex min-w-0 flex-col gap-1">
      <span className="text-[11px] font-medium tracking-wider text-muted-foreground uppercase">
        {label}
      </span>
      <div className="flex items-baseline gap-1.5">
        <span
          className={cn(
            "text-2xl font-semibold tabular-nums tracking-tight",
            atLimit && "text-destructive",
          )}
        >
          {used}
        </span>
        <span className="text-sm text-muted-foreground tabular-nums">
          / {unlimited ? "∞" : limit}
        </span>
      </div>
    </div>
  );
}
