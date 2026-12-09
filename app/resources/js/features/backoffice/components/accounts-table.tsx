import { Link } from "@inertiajs/react";
import { Badge } from "@zilfu/ui/badge";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import { AccountAvatar } from "@/components/account-avatar";
import { DATA_TABLE_HEADER_CLASS } from "@/components/data-table";
import { formatDate, relativeTime } from "@/shared/lib/dates";
import type { BackofficeAccountRow, BackofficeAccountStatus } from "../types";
import { SECTION_TABLE_CLASS } from "./detail-section";

const STATUS: Record<
  BackofficeAccountStatus,
  { label: string; variant: "secondary" | "destructive" | "outline"; title: string }
> = {
  connected: { label: "Connected", variant: "secondary", title: "Can publish." },
  parked: {
    label: "Parked",
    variant: "outline",
    title: "Over the plan's account limit: kept, but cannot publish until the plan allows it.",
  },
  disconnected: {
    label: "Disconnected",
    variant: "destructive",
    title: "The platform revoked access; the owner must reconnect it.",
  },
};

/** Social accounts with the state that decides whether they can publish. */
export function AccountsTable({
  accounts,
  showSpace = true,
}: {
  accounts: BackofficeAccountRow[];
  showSpace?: boolean;
}) {
  return (
    <Table className={SECTION_TABLE_CLASS}>
      <TableHeader className={DATA_TABLE_HEADER_CLASS}>
        <TableRow>
          <TableHead>Account</TableHead>
          {showSpace && <TableHead>Space</TableHead>}
          <TableHead>Status</TableHead>
          <TableHead className="text-right">Published 30d</TableHead>
          <TableHead>Analytics</TableHead>
          <TableHead>Connected</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        {accounts.map((account) => {
          const status = STATUS[account.status];

          return (
            <TableRow key={account.id}>
              <TableCell>
                <div className="flex min-w-0 items-center gap-2.5">
                  <AccountAvatar
                    social={account.social}
                    src={account.avatar}
                    name={account.display_name}
                    size="xs"
                    announceNetwork
                  />
                  <div className="flex min-w-0 flex-col">
                    <span className="truncate text-sm font-medium">{account.display_name}</span>
                    <span className="truncate text-xs text-muted-foreground">
                      @{account.handler}
                    </span>
                  </div>
                </div>
              </TableCell>
              {showSpace && (
                <TableCell className="text-sm">
                  <Link href={`/backoffice/spaces/${account.space.id}`} className="hover:underline">
                    {account.space.name}
                  </Link>
                </TableCell>
              )}
              <TableCell>
                <Badge variant={status.variant} title={status.title} className="font-normal">
                  {status.label}
                </Badge>
              </TableCell>
              <TableCell className="text-right text-sm text-muted-foreground tabular-nums">
                {account.published_last_30_days}
              </TableCell>
              <TableCell className="text-sm text-muted-foreground">
                {account.analytics_fetched_at
                  ? relativeTime(account.analytics_fetched_at)
                  : "Never"}
              </TableCell>
              <TableCell className="text-sm text-muted-foreground">
                {formatDate(account.connected_at)}
              </TableCell>
            </TableRow>
          );
        })}
      </TableBody>
    </Table>
  );
}
