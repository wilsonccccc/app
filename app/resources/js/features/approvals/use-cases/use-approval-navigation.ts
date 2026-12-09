import { router } from "@inertiajs/react";
import type { ApprovalFilters, ApprovalTab } from "../types";

type NavigationFilters = Partial<ApprovalFilters> & { page?: number };

function query(filters: ApprovalFilters, page: number, over: NavigationFilters = {}): string {
  const params = new URLSearchParams();

  params.set("tab", over.tab ?? filters.tab);

  for (const id of over.account_ids ?? filters.account_ids) {
    params.append("account_ids[]", id);
  }

  const nextPage = over.page ?? page;

  if (nextPage > 1) {
    params.set("page", String(nextPage));
  }

  return params.toString();
}

export function approvalUrl(
  filters: ApprovalFilters,
  reviewId?: number,
  over: NavigationFilters = {},
  page = 1,
): string {
  const path = reviewId ? `/approvals/${reviewId}` : "/approvals";

  return `${path}?${query(filters, page, over)}`;
}

export function useApprovalNavigation(filters: ApprovalFilters, page: number) {
  const openReview = (id: number) => {
    return router.visit(approvalUrl(filters, id, {}, page), {
      only: ["selected"],
      preserveScroll: true,
      preserveState: true,
    });
  };

  const closeReview = () => {
    return router.visit(approvalUrl(filters, undefined, {}, page), {
      only: ["selected", "reviews", "counts", "approval_waiting"],
      preserveScroll: true,
      preserveState: true,
    });
  };

  const applyFilters = (over: { tab?: ApprovalTab; account_ids?: string[] }) => {
    return router.get(
      approvalUrl(filters, undefined, { ...over, page: 1 }),
      {},
      {
        only: ["reviews", "selected", "filters", "counts", "approval_waiting"],
        preserveScroll: true,
        preserveState: true,
      },
    );
  };

  const goToPage = (nextPage: number) => {
    return router.get(
      approvalUrl(filters, undefined, { page: nextPage }),
      {},
      {
        only: ["reviews", "selected", "filters"],
        preserveScroll: true,
        preserveState: true,
      },
    );
  };

  return { applyFilters, closeReview, goToPage, openReview };
}
