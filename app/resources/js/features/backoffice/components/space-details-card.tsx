import { Card, CardContent, CardHeader, CardTitle } from "@zilfu/ui/card";
import { formatDate } from "@/shared/lib/dates";
import type { BackofficeSpace } from "../types";

function Detail({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div className="flex flex-col gap-0.5">
      <dt className="text-xs font-medium text-muted-foreground">{label}</dt>
      <dd className="text-sm">{value}</dd>
    </div>
  );
}

/** Owner and lifecycle details for a backoffice space. */
export function SpaceDetailsCard({ space }: { space: BackofficeSpace }) {
  return (
    <Card>
      <CardHeader>
        <CardTitle>Details</CardTitle>
      </CardHeader>
      <CardContent>
        <dl className="grid grid-cols-2 gap-4 sm:grid-cols-3">
          <Detail label="Owner" value={space.owner?.name ?? "—"} />
          <Detail label="Owner email" value={space.owner?.email ?? "—"} />
          <Detail label="Created" value={formatDate(space.created_at)} />
        </dl>
      </CardContent>
    </Card>
  );
}
