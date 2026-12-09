import { router } from "@inertiajs/react";
import { useSpace } from "@/shared/hooks/use-space";
import type { BioBlock } from "../types";

/** Remove a block from the bio page. */
export function useDeleteBioBlock() {
  const { space } = useSpace();

  const remove = (block: BioBlock) => {
    router.delete(`/spaces/${space?.id}/bio/blocks/${block.id}`, { preserveScroll: true });
  };

  return { remove };
}
