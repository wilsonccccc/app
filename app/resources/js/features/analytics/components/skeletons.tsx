import { Card, CardContent, CardHeader } from "@zilfu/ui/card";
import { Skeleton } from "@zilfu/ui/skeleton";

function CardSkeleton({ body }: { body: string }) {
  return (
    <Card>
      <CardHeader>
        <Skeleton className="h-5 w-32" />
        <Skeleton className="h-4 w-56" />
      </CardHeader>
      <CardContent>
        <Skeleton className={`w-full rounded-xl ${body}`} />
      </CardContent>
    </Card>
  );
}

export function KpiSkeleton() {
  return (
    <div className="grid grid-cols-1 gap-3 sm:[grid-template-columns:repeat(auto-fit,minmax(11rem,1fr))]">
      {[1, 2, 3, 4, 5, 6].map((i) => {
        return <Skeleton key={i} className="h-[5.5rem] w-full rounded-xl" />;
      })}
    </div>
  );
}

export function ChartSkeleton() {
  return <CardSkeleton body="h-80" />;
}

export function AudienceSkeleton() {
  return <CardSkeleton body="h-64" />;
}

export function HeatmapSkeleton() {
  return <CardSkeleton body="h-56" />;
}

/**
 * The whole report arrives as one deferred prop, so it gets one placeholder
 * shaped like everything that prop feeds.
 */
export function ReportSkeleton() {
  return (
    <div className="flex flex-col gap-8">
      <KpiSkeleton />
      <ChartSkeleton />
      <AudienceSkeleton />
      <HeatmapSkeleton />
    </div>
  );
}

/**
 * The posts arrive as their own deferred prop — and again on every sort and
 * every page — so the placeholder is a table's worth of rows rather than the
 * grid of cards this replaced. A card-shaped fallback under a table header is
 * a layout jump on every click.
 */
export function PostsTableSkeleton() {
  return (
    <Card className="py-0">
      <CardContent className="flex flex-col gap-3 p-4">
        {[1, 2, 3, 4, 5, 6, 7, 8].map((i) => {
          return <Skeleton key={i} className="h-9 w-full rounded-md" />;
        })}
      </CardContent>
    </Card>
  );
}
