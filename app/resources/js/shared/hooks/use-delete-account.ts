import { router } from "@inertiajs/react";
import type { Account } from "@/shared/types";
import { useConfirmation } from "./use-confirmation";

/**
 * Delete a connected social account after confirmation.
 *
 * Shared rather than feature-local: the account roster exists twice now — once
 * as the shell's sidebar column, once as the Accounts settings panel — and both
 * offer this. Only the id and the name in the prompt are needed, so the lean
 * `SidebarAccount` satisfies it as readily as a full resource.
 */
export function useDeleteAccount(spaceId: number) {
  const { confirm } = useConfirmation();

  const remove = async (account: Pick<Account, "id" | "display_name">) => {
    if (
      await confirm({
        message: `Delete "${account.display_name}"?`,
        description:
          "The account and its posts are permanently deleted. Content already published remains on the platform.",
        confirmLabel: "Delete",
        destructive: true,
      })
    ) {
      router.delete(`/spaces/${spaceId}/accounts/${account.id}`);
    }
  };

  return { remove };
}
