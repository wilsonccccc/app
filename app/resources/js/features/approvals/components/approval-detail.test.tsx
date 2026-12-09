// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, expect, it, vi } from "vitest";
import type { PostReview } from "@/shared/types";
import { resetInertia, router, setPageProps } from "@/test/inertia";
import { ApprovalDetail } from "./approval-detail";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

const review = (publishNow = true): PostReview => {
  return {
    id: 9,
    post_id: 42,
    decision: null,
    publish_now: publishNow,
    requested_at: "2026-09-08T04:00:00Z",
    decided_at: null,
    scheduled_at: publishNow ? null : "2026-09-10T01:00:00Z",
    requested_by: { id: 2, name: "Maya Chen" },
    decided_by: null,
    comments: [],
    rounds: [],
    post: {
      id: 42,
      content: "Sneak peek: our new cold brew arrives next week.",
      status: "5",
      order: 0,
      scheduled_at: publishNow ? null : "2026-09-10T01:00:00Z",
      published_at: null,
      metadata: null,
      type: "text",
      analytics: null,
      cluster_id: "cluster-1",
      account_id: 7,
      account: {
        id: 7,
        sid: "atlas",
        social: "instagram",
        display_name: "Atlas Coffee",
        handler: "atlascoffee",
        avatar: null,
        is_active: true,
        quota_parked_at: null,
        disconnected_at: null,
      },
      children: [],
      media: [],
      scheduled_comments: [],
    },
  } as PostReview;
};

beforeEach(() => {
  resetInertia();
  setPageProps({
    auth: {
      user: {
        id: 1,
        name: "Reviewer",
        email: "reviewer@example.com",
        email_verified_at: null,
        is_admin: false,
        is_app_owner: false,
      },
      spaces: [
        {
          id: 3,
          name: "Atlas",
          is_owner: false,
          role: "approver",
          permissions: ["approve_posts"],
        },
      ],
    },
    current_space_id: 3,
  });
});

it("states the publishing consequence before an immediate approval", async () => {
  render(
    <ApprovalDetail
      review={review()}
      spaceId={3}
      canApprove
      canComment
      canEdit={false}
      canPublish={false}
      isRequester={false}
      onClose={vi.fn()}
      onDecision={vi.fn()}
      onEdit={vi.fn()}
    />,
  );

  expect(screen.getByText("Publishes immediately after approval")).toBeInTheDocument();
  expect(screen.getByRole("list", { name: "Approval activity" })).toBeInTheDocument();
  expect(screen.getByRole("button", { name: "Approve & publish now" })).toBeInTheDocument();
  expect(screen.getByRole("button", { name: "Request changes" })).toBeDisabled();
  expect(screen.getAllByRole("textbox")).toHaveLength(1);

  await userEvent.click(screen.getByRole("button", { name: "Approve & publish now" }));
  expect(screen.getByRole("heading", { name: "Publish this post now?" })).toBeInTheDocument();
});

it("uses the same feedback for a note or a change request", async () => {
  render(
    <ApprovalDetail
      review={review(false)}
      spaceId={3}
      canApprove
      canComment
      canEdit={false}
      canPublish={false}
      isRequester={false}
      onClose={vi.fn()}
      onDecision={vi.fn()}
      onEdit={vi.fn()}
    />,
  );

  await userEvent.type(screen.getByPlaceholderText("Write a comment…"), "Lead with the recipe");
  await userEvent.click(screen.getByRole("button", { name: "Request changes" }));

  expect(router.post).toHaveBeenCalledWith(
    "/spaces/3/reviews/42/request-changes",
    { comment: "Lead with the recipe" },
    expect.objectContaining({ preserveScroll: true, preserveState: true }),
  );
});

it("posts one shared comment without a visibility choice", async () => {
  render(
    <ApprovalDetail
      review={review(false)}
      spaceId={3}
      canApprove
      canComment
      canEdit
      canPublish={false}
      isRequester={false}
      onClose={vi.fn()}
      onDecision={vi.fn()}
      onEdit={vi.fn()}
    />,
  );

  await userEvent.type(screen.getByLabelText("Comment"), "Share this with the reviewer");
  await userEvent.click(screen.getByRole("button", { name: "Post comment" }));

  expect(screen.queryByText("Visible to team")).not.toBeInTheDocument();
  expect(screen.queryByText("Everyone in review")).not.toBeInTheDocument();
  expect(router.post).toHaveBeenCalledWith(
    "/spaces/3/reviews/42/comments",
    { body: "Share this with the reviewer" },
    expect.objectContaining({ preserveScroll: true, preserveState: true }),
  );
});

it.each([
  { canPublish: true, label: "Edit post", absentLabel: "Edit and resubmit" },
  { canPublish: false, label: "Edit and resubmit", absentLabel: "Edit post" },
])("labels a returned post action as $label when publish access is $canPublish", (scenario) => {
  render(
    <ApprovalDetail
      review={{ ...review(false), decision: "changes_requested" }}
      spaceId={3}
      canApprove
      canComment
      canEdit
      canPublish={scenario.canPublish}
      isRequester={false}
      onClose={vi.fn()}
      onDecision={vi.fn()}
      onEdit={vi.fn()}
    />,
  );

  expect(screen.getByRole("button", { name: scenario.label })).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: scenario.absentLabel })).not.toBeInTheDocument();
});
