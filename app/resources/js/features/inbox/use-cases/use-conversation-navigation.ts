import { router } from "@inertiajs/react";
import { COUNT_PROPS } from "../domain/reload";
import type { InboxFilters } from "../types";

/**
 * The selected conversation lives in the URL (/inbox/{id}) so it can be
 * shared, bookmarked, and closed with the browser back button. Partial
 * visits keep the loaded list intact.
 *
 * Every navigation carries the whole filter set plus the current page:
 * dropping either would silently reset the list on the first row click.
 */
export function useConversationNavigation(filters: InboxFilters, page: number) {
  const query = (over: Partial<InboxFilters> & { page?: number } = {}) => {
    const params = new URLSearchParams();

    params.set("tab", over.tab ?? filters.tab);
    (over.account_ids ?? filters.account_ids).forEach((id) => {
      return params.append("account_ids[]", id);
    });

    const nextPage = over.page ?? page;

    if (nextPage > 1) {
      params.set("page", String(nextPage));
    }

    return params.toString();
  };

  const openConversation = (id: number) => {
    router.visit(`/inbox/${id}?${query()}`, {
      only: ["selected"],
      preserveState: true,
      preserveScroll: true,
    });
  };

  const closeConversation = () => {
    router.visit(`/inbox?${query()}`, {
      only: ["selected", ...COUNT_PROPS],
      preserveState: true,
      preserveScroll: true,
    });
  };

  const applyFilters = (over: Partial<InboxFilters>) => {
    router.get(
      // A new tab or account filter starts at page 1 — its page N may not exist.
      `/inbox?${query({ ...over, page: 1 })}`,
      {},
      {
        preserveState: true,
        preserveScroll: true,
        only: ["comments", "filters", "selected", ...COUNT_PROPS],
        reset: ["comments"],
      },
    );
  };

  const goToPage = (nextPage: number) => {
    router.get(
      `/inbox?${query({ page: nextPage })}`,
      {},
      {
        preserveState: true,
        preserveScroll: true,
        only: ["comments", "filters"],
        reset: ["comments"],
      },
    );
  };

  return { openConversation, closeConversation, applyFilters, goToPage };
}
