import { useForm } from "@inertiajs/react";
import type { OrganizationRoleKey } from "../types";

/**
 * Invite a teammate by email with a standard role. The invitation is
 * organization-wide: accepting it grants every space the organization holds.
 */
export function useInviteMember(
  organizationId: number,
  defaultRole: OrganizationRoleKey,
  onSent?: () => void,
) {
  const form = useForm<{ email: string; role: OrganizationRoleKey }>({
    email: "",
    role: defaultRole,
  });

  const submit = () => {
    form.post(`/organizations/${organizationId}/invitations`, {
      preserveScroll: true,
      onSuccess: () => {
        form.reset("email");
        onSent?.();
      },
    });
  };

  return { form, submit };
}
