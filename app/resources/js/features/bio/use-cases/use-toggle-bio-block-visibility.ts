import { router } from "@inertiajs/react";
import { useSpace } from "@/shared/hooks/use-space";
import type { BioBlock } from "../types";

/** Show or hide a block on the public bio page. */
export function useToggleBioBlockVisibility() {
  const { space } = useSpace();

  const toggle = (block: BioBlock) => {
    router.put(
      `/spaces/${space?.id}/bio/blocks/${block.id}`,
      { is_visible: !block.is_visible },
      { preserveScroll: true },
    );
  };

  return { toggle };
}
