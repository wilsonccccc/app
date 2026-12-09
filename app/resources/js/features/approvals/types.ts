export type ApprovalTab = "waiting" | "changes_requested" | "approved";

export type ApprovalFilters = {
  tab: ApprovalTab;
  account_ids: string[];
};
