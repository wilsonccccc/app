import { router } from "@inertiajs/react";
import { useConfirmation } from "@/shared/hooks/use-confirmation";
import type { Webhook } from "../types";

/**
 * Issue a new signing secret for a webhook endpoint, after confirmation.
 *
 * There is no overlap period — the next delivery is signed with the new secret
 * — so the confirmation exists to stop someone rotating a live endpoint before
 * they are ready to update it. The new secret comes back as flash data and is
 * shown once, the same way a freshly created one is.
 */
export function useRotateWebhook(spaceId: number) {
  const { confirm } = useConfirmation();

  const rotate = async (webhook: Webhook) => {
    if (
      await confirm({
        message: "Issue a new signing secret?",
        description:
          "The current secret stops verifying immediately. Any endpoint checking signatures will reject deliveries until you give it the new one.",
        confirmLabel: "Rotate",
        destructive: true,
      })
    ) {
      router.post(`/spaces/${spaceId}/webhooks/${webhook.id}/rotate`, undefined, {
        preserveScroll: true,
      });
    }
  };

  return { rotate };
}
