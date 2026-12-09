export const statusVariant: Record<string, "default" | "secondary" | "outline" | "destructive"> = {
  published: "default",
  draft: "secondary",
  scheduled: "outline",
  error: "destructive",
  processing: "secondary",
  "awaiting approval": "secondary",
};

export const statusLabel: Record<string, string> = {
  0: "Scheduled",
  1: "Published",
  2: "Error",
  3: "Draft",
  4: "Processing",
  5: "Awaiting Approval",
};

export const EDITABLE_STATUSES = new Set(["0", "2", "3"]); // Scheduled, Error, Draft
export const DELETABLE_STATUSES = new Set(["0", "1", "2", "3"]); // Scheduled, Published, Error, Draft
export const RETRYABLE_STATUSES = new Set(["2"]); // Error
export const VIEWABLE_STATUSES = new Set(["1"]); // Published
export const PENDING_STATUS = "5"; // Pending Approval
