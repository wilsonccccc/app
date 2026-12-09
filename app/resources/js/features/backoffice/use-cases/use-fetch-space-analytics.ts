import { router } from "@inertiajs/react";

/** Queue an analytics fetch for all of the space's connected accounts. */
export function useFetchSpaceAnalytics(spaceId: number) {
  const fetchAnalytics = () => {
    return router.post(`/backoffice/spaces/${spaceId}/fetch-analytics`, undefined, {
      preserveScroll: true,
    });
  };

  return { fetchAnalytics };
}
