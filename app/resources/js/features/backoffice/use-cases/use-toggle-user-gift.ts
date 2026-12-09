import { router } from "@inertiajs/react";
import { useConfirmation } from "@/shared/hooks/use-confirmation";

/** Gift or revoke a free plan for the user after confirmation. */
export function useToggleUserGift(user: { id: number; name: string; is_gifted: boolean }) {
  const { confirm } = useConfirmation();

  const toggle = async () => {
    if (
      await confirm({
        message: user.is_gifted
          ? `Revoke ${user.name}'s gifted plan?`
          : `Gift ${user.name} a plan?`,
        description: user.is_gifted
          ? "They will fall back to their paid or free plan limits."
          : "This grants unlimited accounts and posts at no charge.",
        confirmLabel: user.is_gifted ? "Revoke" : "Gift plan",
        destructive: user.is_gifted,
      })
    ) {
      router.post(`/backoffice/users/${user.id}/gift`, undefined, {
        preserveScroll: true,
      });
    }
  };

  return { toggle };
}
