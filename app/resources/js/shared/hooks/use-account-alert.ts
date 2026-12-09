import { usePage } from "@inertiajs/react";
import { type AccountAlert, accountAlertFor } from "@/shared/lib/account-alerts";
import { usePermissions } from "./use-permissions";

/**
 * What is wrong with this space's connections, for whoever can act on it.
 *
 * Gated on the permission because the only answer to the alert is the Accounts
 * panel, and to everyone else that is a permanent warning about a repair they
 * are not allowed to make.
 */
export function useAccountAlert(): AccountAlert | undefined {
  const { account_alerts } = usePage().props;
  const { canManageAccounts } = usePermissions();

  return canManageAccounts ? accountAlertFor(account_alerts) : undefined;
}
