import { router } from "@inertiajs/react";
import { useConfirmation } from "@/shared/hooks/use-confirmation";

/** Permanently delete several users after confirmation. The server skips yourself and payers. */
export function useDeleteUsers() {
  const { confirm } = useConfirmation();

  const removeMany = async (ids: number[], options: { onSuccess?: () => void } = {}) => {
    const noun = ids.length === 1 ? "user" : "users";

    if (
      await confirm({
        message: `Delete ${ids.length} ${noun}?`,
        description:
          "This permanently removes their spaces, accounts, posts and media. Users on a paid plan are skipped.",
        confirmLabel: "Delete",
        destructive: true,
      })
    ) {
      router.delete("/backoffice/users", {
        data: { ids },
        preserveScroll: true,
        onSuccess: options.onSuccess,
      });
    }
  };

  return { removeMany };
}
