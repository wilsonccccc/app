import { expect, it } from "vitest";
import { approvalUrl } from "./use-approval-navigation";

it("keeps the queue page in a review side-panel URL", () => {
  expect(approvalUrl({ tab: "waiting", account_ids: ["7"] }, 42, {}, 3)).toBe(
    "/approvals/42?tab=waiting&account_ids%5B%5D=7&page=3",
  );
});

it("returns to page one when filters change", () => {
  expect(
    approvalUrl(
      { tab: "waiting", account_ids: ["7"] },
      undefined,
      { tab: "approved", account_ids: [], page: 1 },
      3,
    ),
  ).toBe("/approvals?tab=approved");
});
