import { router } from "@inertiajs/react";
import { defaultSort } from "../domain/post-sort";
import type { SortOption, StatusTab } from "../types";

/** Apply tab/account/sort filters via a partial reload that resets the merged posts list. */
export function usePostFilters(filters: {
  tab: StatusTab;
  account_ids: string[];
  sort: SortOption;
}) {
  const applyFilters = (next: { tab?: StatusTab; account_ids?: string[]; sort?: SortOption }) => {
    const tab = next.tab ?? filters.tab;
    const accountIds = next.account_ids ?? filters.account_ids;
    // Defaults differ per tab, so a sort matching the current tab's default was
    // never an explicit choice — dropping it hands the tab being switched to its
    // own default rather than carrying the old one over.
    const chosen = filters.sort === defaultSort(filters.tab) ? undefined : filters.sort;
    const sort = next.sort ?? chosen ?? defaultSort(tab);
    const params: Record<string, string | string[]> = { tab };

    if (accountIds.length > 0) {
      params.account_ids = accountIds;
    }

    // The default stays out of the URL so a plain /posts link is the plain view.
    if (sort !== defaultSort(tab)) {
      params.sort = sort;
    }

    router.get("/posts", params, {
      preserveState: true,
      preserveScroll: true,
      only: ["posts", "filters", "counts"],
      // posts is a merge prop; reset clears the accumulated infinite-scroll pages
      // so a tab/account switch shows fresh page 1 instead of appending.
      reset: ["posts"],
    });
  };

  return { applyFilters };
}
