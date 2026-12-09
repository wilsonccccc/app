import { Card, CardContent } from "@zilfu/ui/card";
import { cn } from "@/shared/lib/utils";

/**
 * Big-number stat card for the backoffice detail pages. `tone` is for a figure
 * that has gone wrong — a quota at its cap — and nothing else, so the colour
 * keeps meaning something in a row of tiles.
 */
export function UserStatCard({
  label,
  value,
  tone = "default",
}: {
  label: string;
  value: React.ReactNode;
  tone?: "default" | "destructive";
}) {
  return (
    <Card size="sm">
      <CardContent className="flex flex-col gap-0.5">
        <span
          className={cn(
            "text-2xl font-semibold tabular-nums",
            tone === "destructive" && "text-destructive",
          )}
        >
          {value}
        </span>
        <span className="text-xs text-muted-foreground">{label}</span>
      </CardContent>
    </Card>
  );
}
