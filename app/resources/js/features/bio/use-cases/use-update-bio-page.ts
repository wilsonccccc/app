import { router } from "@inertiajs/react";
import { useSpace } from "@/shared/hooks/use-space";
import type { BioPage } from "../types";

/** Persist bio page attributes (settings, theme, publish state, ...). */
export function useUpdateBioPage() {
  const { space } = useSpace();

  const update = (data: Partial<BioPage>) => {
    router.put(`/spaces/${space?.id}/bio`, data, { preserveScroll: true });
  };

  return { update };
}
