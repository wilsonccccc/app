import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@zilfu/ui/empty";
import { WebhookIcon } from "lucide-react";

/** Shown when the space has no webhooks configured yet. */
export function WebhooksEmpty() {
  return (
    <Empty className="border bg-muted/50">
      <EmptyHeader>
        <EmptyMedia variant="icon">
          <WebhookIcon />
        </EmptyMedia>
        <EmptyTitle>No webhooks yet</EmptyTitle>
        <EmptyDescription>
          Add a webhook to receive HTTP notifications when events occur.
        </EmptyDescription>
      </EmptyHeader>
    </Empty>
  );
}
