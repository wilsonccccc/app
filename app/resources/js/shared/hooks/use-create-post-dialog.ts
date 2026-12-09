import { router, usePage } from "@inertiajs/react";
import { usePermissions } from "./use-permissions";

/** Share the existing Posts composer with the sidebar, including visits from other pages. */
export function useCreatePostDialog() {
  const { url } = usePage();
  const { canCreate } = usePermissions();
  const current = new URL(url, "https://app.local");
  const isPostsPage = current.pathname === "/posts";
  const open = canCreate && isPostsPage && current.searchParams.get("compose") === "1";

  const setOpen = (next: boolean) => {
    if (next && !canCreate) {
      return;
    }

    if (!next && !open) {
      return;
    }

    if (!isPostsPage) {
      router.visit("/posts?compose=1");

      return;
    }

    if (next) {
      current.searchParams.set("compose", "1");
    } else {
      current.searchParams.delete("compose");
    }

    router.replace({
      url: `${current.pathname}${current.search}${current.hash}`,
      preserveState: true,
      preserveScroll: true,
    });
  };

  return [open, setOpen] as const;
}
