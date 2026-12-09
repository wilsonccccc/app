import { router } from "@inertiajs/react";
import { useConfirmation } from "@/shared/hooks/use-confirmation";
import type { OrganizationInvitation, OrganizationMember, OrganizationRoleKey } from "../types";

/**
 * Mutations for the team-settings page: members, roles, invitations.
 *
 * All of them act on the organization, so a permission change or a removal
 * applies to every space it holds rather than to the one being viewed.
 */
export function useTeamActions(organization: { id: number; name: string }, spaceCount: number) {
  const { confirm } = useConfirmation();
  const everySpace = spaceCount === 1 ? "the workspace" : `all ${spaceCount} workspaces`;

  const setMemberRole = (member: OrganizationMember, role: OrganizationRoleKey) => {
    router.patch(
      `/organizations/${organization.id}/members/${member.id}`,
      { role },
      { preserveScroll: true },
    );
  };

  const removeMember = async (member: OrganizationMember) => {
    if (
      await confirm({
        message: `Remove ${member.name || member.email}?`,
        description: `They immediately lose access to ${everySpace}.`,
        confirmLabel: "Remove",
        destructive: true,
      })
    ) {
      router.delete(`/organizations/${organization.id}/members/${member.id}`, {
        preserveScroll: true,
      });
    }
  };

  const leaveOrganization = async () => {
    if (
      await confirm({
        message: `Leave "${organization.name}"?`,
        description: `You lose access to ${everySpace} until you are invited again.`,
        confirmLabel: "Leave",
        destructive: true,
      })
    ) {
      router.post(`/organizations/${organization.id}/members/leave`);
    }
  };

  const revokeInvitation = async (invitation: OrganizationInvitation) => {
    if (
      await confirm({
        message: `Revoke invitation to ${invitation.email}?`,
        description: "The invitation link stops working.",
        confirmLabel: "Revoke",
        destructive: true,
      })
    ) {
      router.delete(`/organizations/${organization.id}/invitations/${invitation.id}`, {
        preserveScroll: true,
      });
    }
  };

  const resendInvitation = (invitation: OrganizationInvitation) => {
    router.post(
      `/organizations/${organization.id}/invitations/${invitation.id}/resend`,
      undefined,
      {
        preserveScroll: true,
      },
    );
  };

  return {
    setMemberRole,
    removeMember,
    leaveOrganization,
    revokeInvitation,
    resendInvitation,
  };
}
