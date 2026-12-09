import { Badge } from "@zilfu/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@zilfu/ui/card";
import { formatDateTime } from "@/shared/lib/dates";
import type { BackofficeWebhookPlatform } from "../types";

const statusBadge: Record<
  BackofficeWebhookPlatform["status"],
  { label: string; className: string }
> = {
  ok: { label: "OK", className: "bg-emerald-500/10 text-emerald-600 dark:text-emerald-400" },
  warn: { label: "Quiet", className: "bg-amber-500/10 text-amber-600 dark:text-amber-400" },
  dead: { label: "Dead", className: "bg-destructive/10 text-destructive" },
  unknown: { label: "No data", className: "bg-muted text-muted-foreground" },
};

function Stat({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div className="flex items-center justify-between text-sm">
      <span className="text-muted-foreground">{label}</span>
      <span className="font-medium tabular-nums">{value}</span>
    </div>
  );
}

/** Inbound webhook health summary for a single platform. */
export function WebhookPlatformCard({ platform }: { platform: BackofficeWebhookPlatform }) {
  const badge = statusBadge[platform.status];

  return (
    <Card size="sm">
      <CardHeader>
        <div className="flex items-center justify-between">
          <CardTitle className="text-sm capitalize">{platform.platform}</CardTitle>
          <Badge className={badge.className}>{badge.label}</Badge>
        </div>
      </CardHeader>
      <CardContent className="flex flex-col gap-1.5">
        <Stat label="Last received" value={formatDateTime(platform.last_received_at)} />
        <Stat
          label="Received (24h / 7d)"
          value={`${platform.received_24h} / ${platform.received_7d}`}
        />
        <Stat label="Bad signatures (24h)" value={platform.invalid_signature_24h} />
        <Stat
          label="Missed by webhook (7d)"
          value={
            platform.sync_caught_7d > 0 ? (
              <span className="text-destructive">{platform.sync_caught_7d}</span>
            ) : (
              0
            )
          }
        />
        <Stat label="Last handshake" value={formatDateTime(platform.last_verification_at)} />
      </CardContent>
    </Card>
  );
}
