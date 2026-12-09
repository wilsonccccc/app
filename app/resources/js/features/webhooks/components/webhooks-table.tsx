import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import { RefreshCwIcon, TrashIcon } from "lucide-react";
import { formatDateTime } from "@/shared/lib/dates";
import type { Webhook } from "../types";

interface Props {
  webhooks: Webhook[];
  onToggleActive: (webhook: Webhook) => void;
  onRotate: (webhook: Webhook) => void;
  onDelete: (webhook: Webhook) => void;
}

/** Configured webhook endpoints with enable/disable, rotate, and delete actions. */
export function WebhooksTable({ webhooks, onToggleActive, onRotate, onDelete }: Props) {
  return (
    <Table className="[&_td]:py-2 [&_td:first-child]:pl-0 [&_th:first-child]:pl-0 [&_thead_tr]:hover:bg-transparent">
      <TableHeader>
        <TableRow>
          <TableHead>URL</TableHead>
          <TableHead>Events</TableHead>
          <TableHead>Status</TableHead>
          <TableHead>Created</TableHead>
          <TableHead className="w-32" />
        </TableRow>
      </TableHeader>
      <TableBody>
        {webhooks.map((webhook) => {
          return (
            <TableRow key={webhook.id}>
              <TableCell className="max-w-xs truncate text-sm font-medium">{webhook.url}</TableCell>
              <TableCell>
                <div className="flex flex-wrap gap-1">
                  {webhook.events.map((event) => {
                    return (
                      <Badge key={event} variant="secondary">
                        {event}
                      </Badge>
                    );
                  })}
                </div>
              </TableCell>
              <TableCell>
                <Badge variant={webhook.is_active ? "default" : "outline"}>
                  {webhook.is_active ? "Active" : "Inactive"}
                </Badge>
              </TableCell>
              <TableCell className="text-sm text-muted-foreground">
                {formatDateTime(webhook.created_at)}
              </TableCell>
              <TableCell>
                <div className="flex items-center gap-1">
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => {
                      return onToggleActive(webhook);
                    }}
                  >
                    {webhook.is_active ? "Disable" : "Enable"}
                  </Button>
                  <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    aria-label="Issue a new signing secret"
                    onClick={() => {
                      return onRotate(webhook);
                    }}
                  >
                    <RefreshCwIcon />
                  </Button>
                  <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    onClick={() => {
                      return onDelete(webhook);
                    }}
                  >
                    <TrashIcon />
                  </Button>
                </div>
              </TableCell>
            </TableRow>
          );
        })}
      </TableBody>
    </Table>
  );
}
