import { router } from "@inertiajs/react";

/** Log in as the given user for support/debugging. */
export function useImpersonateUser(userId: number) {
  const impersonate = () => {
    return router.post(`/backoffice/users/${userId}/impersonate`);
  };

  return { impersonate };
}
