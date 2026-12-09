import { usePage } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { PlusIcon } from "lucide-react";
import { useState } from "react";
import { cn } from "@/shared/lib/utils";
import type { Space } from "@/shared/types";
import type { Webhook } from "../types";
import { useDeleteWebhook } from "../use-cases/use-delete-webhook";
import { useRotateWebhook } from "../use-cases/use-rotate-webhook";
import { useToggleWebhook } from "../use-cases/use-toggle-webhook";
import { CreateWebhookDialog } from "./create-webhook-dialog";
import { WebhookSecretAlert } from "./webhook-secret-alert";
import { WebhooksEmpty } from "./webhooks-empty";
import { WebhooksTable } from "./webhooks-table";

export interface WebhooksContentProps {
  space: Pick<Space, "id" | "name">;
  webhooks: { data: Webhook[] };
  embedded?: boolean;
}

export function WebhooksContent({ space, webhooks, embedded = false }: WebhooksContentProps) {
  const { flash } = usePage().props;
  const [open, setOpen] = useState(false);
  const { toggle: onToggleActive } = useToggleWebhook(space.id);
  const { rotate: onRotate } = useRotateWebhook(space.id);
  const { remove: onDelete } = useDeleteWebhook(space.id);

  return (
    <div
      className={cn(
        "flex w-full flex-col gap-6 pb-12",
        !embedded && "mx-auto max-w-6xl pt-4 md:pt-12",
      )}
    >
      <div className="flex items-center justify-between gap-4">
        {!embedded && (
          <div className="hidden md:block">
            <h1 className="text-lg font-semibold">Webhooks</h1>
            <p className="text-sm text-muted-foreground">
              Send HTTP POST requests when events occur in your space.
            </p>
          </div>
        )}
        <Button
          size="sm"
          className="ml-auto"
          onClick={() => {
            return setOpen(true);
          }}
        >
          <PlusIcon />
          Add Webhook
        </Button>
      </div>

      {flash.new_webhook_secret && <WebhookSecretAlert secret={flash.new_webhook_secret} />}

      {webhooks.data.length === 0 ? (
        <WebhooksEmpty />
      ) : (
        <WebhooksTable
          webhooks={webhooks.data}
          onToggleActive={onToggleActive}
          onRotate={onRotate}
          onDelete={onDelete}
        />
      )}

      <CreateWebhookDialog spaceId={space.id} open={open} onOpenChange={setOpen} />
    </div>
  );
}
