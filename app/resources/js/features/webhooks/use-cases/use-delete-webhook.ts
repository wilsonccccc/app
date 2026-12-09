import { router } from "@inertiajs/react";
import { useConfirmation } from "@/shared/hooks/use-confirmation";
import type { Webhook } from "../types";

/** Delete a webhook endpoint after confirmation. */
export function useDeleteWebhook(spaceId: number) {
  const { confirm } = useConfirmation();

  const remove = async (webhook: Webhook) => {
    if (
      await confirm({
        message: "Delete this webhook?",
        description: "The endpoint stops receiving events immediately.",
        confirmLabel: "Delete",
        destructive: true,
      })
    ) {
      router.delete(`/spaces/${spaceId}/webhooks/${webhook.id}`, { preserveScroll: true });
    }
  };

  return { remove };
}
