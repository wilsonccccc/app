import { router } from "@inertiajs/react";

/** Remove a recurring weekly slot. */
export function useDeleteSlot(spaceId: number) {
  const remove = (slotId: number) => {
    router.delete(`/spaces/${spaceId}/slots/${slotId}`, { preserveScroll: true });
  };

  return { remove };
}
