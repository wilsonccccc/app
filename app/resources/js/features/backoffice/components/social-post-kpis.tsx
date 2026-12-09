import { Badge } from "@zilfu/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@zilfu/ui/card";
import { cn } from "@/shared/lib/utils";
import { useSocials } from "@/shared/platforms/use-socials";
import { postStatuses } from "../post-statuses";
import type { BackofficePostSocialSummary } from "../types";

export function SocialPostKpis({
  stats,
  statuses,
}: {
  stats: BackofficePostSocialSummary[];
  statuses: number[];
}) {
  const { socials } = useSocials();

  const selectedStatuses = postStatuses.filter((status) => {
    return statuses.includes(status.value);
  });

  if (stats.length === 0) {
    return null;
  }

  return (
    <section aria-label="Posts by social media">
      <div className="grid gap-3 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4">
        {stats.map((stat) => {
          const social = socials.find((platform) => {
            return platform.id === stat.social;
          });

          const breakdown = selectedStatuses.filter((status) => {
            return (stat.statuses[`status_${status.value}`] ?? 0) > 0;
          });

          const name = social?.name ?? stat.social;
          const postLabel = stat.count === 1 ? "post" : "posts";

          return (
            <Card
              key={stat.social}
              size="sm"
              role="article"
              aria-label={`${name}: ${stat.count.toLocaleString()} ${postLabel}`}
              className="gap-3"
            >
              <CardHeader className="gap-3">
                <CardTitle className="flex min-w-0 items-center gap-2.5">
                  {social ? (
                    <social.icon className={cn("size-5 shrink-0", social.color)} />
                  ) : (
                    <span className="w-5 shrink-0 text-center text-xs font-medium uppercase">
                      {stat.social.charAt(0)}
                    </span>
                  )}
                  <span className="truncate">{name}</span>
                </CardTitle>

                <div className="flex items-baseline gap-1.5">
                  <span className="font-mono text-3xl leading-none font-semibold tracking-tight tabular-nums">
                    {stat.count.toLocaleString()}
                  </span>
                  <span className="text-xs text-muted-foreground">{postLabel}</span>
                </div>
              </CardHeader>

              <CardContent>
                <dl className="flex flex-wrap gap-1.5">
                  {breakdown.map((status) => {
                    return (
                      <Badge key={status.value} variant="secondary" asChild>
                        <div>
                          <span
                            className="size-1.5 shrink-0 rounded-full"
                            style={{ backgroundColor: status.color }}
                          />
                          <dt className="font-normal text-muted-foreground">{status.label}</dt>
                          <dd className="font-mono tabular-nums">
                            {stat.statuses[`status_${status.value}`].toLocaleString()}
                          </dd>
                        </div>
                      </Badge>
                    );
                  })}
                </dl>
              </CardContent>
            </Card>
          );
        })}
      </div>
    </section>
  );
}
