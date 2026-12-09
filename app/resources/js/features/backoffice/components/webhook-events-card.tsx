import { Badge } from "@zilfu/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@zilfu/ui/card";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import { Fragment, useState } from "react";
import { formatDateTime } from "@/shared/lib/dates";
import type { BackofficeWebhookEvent } from "../types";

const kindBadge: Record<BackofficeWebhookEvent["kind"], { label: string; className: string }> = {
  received: {
    label: "Received",
    className: "bg-emerald-500/10 text-emerald-600 dark:text-emerald-400",
  },
  invalid_signature: { label: "Bad signature", className: "bg-destructive/10 text-destructive" },
  verification: { label: "Handshake", className: "bg-sky-500/10 text-sky-600 dark:text-sky-400" },
  sync_caught: {
    label: "Sync caught",
    className: "bg-amber-500/10 text-amber-600 dark:text-amber-400",
  },
};

/** Recent inbound webhook events with expandable payloads. */
export function WebhookEventsCard({ events }: { events: BackofficeWebhookEvent[] }) {
  const [expanded, setExpanded] = useState<number | null>(null);

  return (
    <Card size="sm">
      <CardHeader>
        <CardTitle className="text-sm">Recent events</CardTitle>
      </CardHeader>
      <CardContent>
        {events.length === 0 ? (
          <p className="text-sm text-muted-foreground">
            No events recorded yet. Rows appear here as soon as a webhook hits the app.
          </p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Time</TableHead>
                <TableHead>Platform</TableHead>
                <TableHead>Kind</TableHead>
                <TableHead className="text-right">Items</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {events.map((event) => {
                const badge = kindBadge[event.kind];

                return (
                  <Fragment key={event.id}>
                    <TableRow
                      className="cursor-pointer"
                      onClick={() => {
                        return setExpanded(expanded === event.id ? null : event.id);
                      }}
                    >
                      <TableCell className="whitespace-nowrap">
                        {formatDateTime(event.created_at)}
                      </TableCell>
                      <TableCell className="capitalize">{event.platform}</TableCell>
                      <TableCell>
                        <Badge className={badge.className}>{badge.label}</Badge>
                      </TableCell>
                      <TableCell className="text-right tabular-nums">
                        {event.events_count}
                      </TableCell>
                    </TableRow>
                    {expanded === event.id && (
                      <TableRow>
                        <TableCell colSpan={4}>
                          <pre className="max-h-96 overflow-auto rounded-md bg-muted p-3 font-mono text-xs leading-relaxed">
                            {event.payload === null ? "—" : JSON.stringify(event.payload, null, 2)}
                          </pre>
                        </TableCell>
                      </TableRow>
                    )}
                  </Fragment>
                );
              })}
            </TableBody>
          </Table>
        )}
      </CardContent>
    </Card>
  );
}
