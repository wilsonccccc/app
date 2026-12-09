import { router } from "@inertiajs/react";
import { useConfirmation } from "@/shared/hooks/use-confirmation";
import type { BackofficeDeletionImpact } from "../types";

function plural(count: number, one: string, many = `${one}s`): string {
  return `${count} ${count === 1 ? one : many}`;
}

/** What the cascades take, in the words an admin needs before confirming. */
export function describeDeletion(impact: BackofficeDeletionImpact): string {
  const parts = [`${plural(impact.posts, "post")} they wrote`];

  if (impact.posts_in_other_organizations > 0) {
    parts[0] += ` (${impact.posts_in_other_organizations} in other people's organizations)`;
  }

  if (impact.organizations > 0) {
    parts.push(
      `${plural(impact.organizations, "organization")} with ${plural(impact.spaces, "space")} and ${plural(impact.accounts, "account")}`,
    );
  }

  const lines = [`Permanently deletes ${parts.join(", and ")}.`];

  if (impact.members_losing_access > 0) {
    lines.push(
      `${plural(impact.members_losing_access, "member")} will lose access. Their own accounts stay.`,
    );
  }

  return lines.join(" ");
}

/** Permanently delete a user and everything they own, after confirmation. */
export function useDeleteUser(
  user: { id: number; name: string },
  impact: BackofficeDeletionImpact,
) {
  const { confirm } = useConfirmation();

  const remove = async () => {
    if (
      await confirm({
        message: `Delete ${user.name}?`,
        description: describeDeletion(impact),
        confirmLabel: "Delete",
        destructive: true,
      })
    ) {
      router.delete(`/backoffice/users/${user.id}`);
    }
  };

  return { remove };
}
