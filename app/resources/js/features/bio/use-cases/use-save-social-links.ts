import { router } from "@inertiajs/react";
import { useSpace } from "@/shared/hooks/use-space";
import type { BioBlock } from "../types";

export type SocialLink = {
  platform: string;
  url: string;
  account_id: number | null;
};

/**
 * Persist the social-icons block: updates it in place, creates it with the
 * first link, and deletes it when the last link is removed.
 */
export function useSaveSocialLinks() {
  const { space } = useSpace();

  const save = (
    socialBlock: BioBlock | undefined,
    links: SocialLink[],
    opts?: { onError?: (errors: Record<string, string>) => void },
  ) => {
    const options = { preserveScroll: true, onError: opts?.onError };

    if (links.length === 0) {
      // Removing the last icon drops the whole block so nothing renders on the bio page.
      if (socialBlock) {
        router.delete(`/spaces/${space?.id}/bio/blocks/${socialBlock.id}`, options);
      }

      return;
    }

    if (socialBlock) {
      router.put(
        `/spaces/${space?.id}/bio/blocks/${socialBlock.id}`,
        { content: { links } },
        options,
      );
    } else {
      router.post(
        `/spaces/${space?.id}/bio/blocks`,
        { type: "social_icons", content: { links } },
        options,
      );
    }
  };

  return { save };
}
