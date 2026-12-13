import { router } from "@inertiajs/react";

/**
 * Turn a feature flag on or off: for one user when `userId` is given, for
 * everyone otherwise.
 */
export function useSetFlag(userId?: number) {
  const setFlag = (name: string, enabled: boolean) => {
    const url =
      userId === undefined
        ? `/backoffice/flags/${name}`
        : `/backoffice/users/${userId}/flags/${name}`;

    return router.post(url, { enabled }, { preserveScroll: true });
  };

  return { setFlag };
}
