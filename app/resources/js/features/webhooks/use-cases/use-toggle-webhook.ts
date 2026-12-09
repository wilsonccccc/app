import { router } from "@inertiajs/react";
import type { Webhook } from "../types";

/** Enable or disable a webhook endpoint. */
export function useToggleWebhook(spaceId: number) {
  const toggle = (webhook: Webhook) => {
    router.put(
      `/spaces/${spaceId}/webhooks/${webhook.id}`,
      {
        is_active: !webhook.is_active,
      },
      { preserveScroll: true },
    );
  };

  return { toggle };
}
