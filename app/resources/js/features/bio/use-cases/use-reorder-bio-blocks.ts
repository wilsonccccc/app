import { router } from "@inertiajs/react";
import { useSpace } from "@/shared/hooks/use-space";

/** Persist a new display order for the bio page's content blocks. */
export function useReorderBioBlocks() {
  const { space } = useSpace();

  const reorder = (blockIds: number[], opts?: { onError?: () => void }) => {
    router.post(
      `/spaces/${space?.id}/bio/blocks/reorder`,
      { blocks: blockIds },
      { preserveScroll: true, onError: opts?.onError },
    );
  };

  return { reorder };
}
