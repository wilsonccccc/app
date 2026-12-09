// @vitest-environment jsdom

import { renderHook } from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { useAccountAlert } from "@/shared/hooks/use-account-alert";
import { resetInertia, setPageProps } from "@/test/inertia";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

function alertFor({
  disconnected = [] as string[],
  degraded = [] as string[],
  permissions = ["manage_accounts"],
  isOwner = false,
} = {}) {
  setPageProps({
    auth: {
      user: { id: 1, name: "Ada", email: "ada@example.com" },
      spaces: [{ id: 1, name: "Space", is_owner: isOwner, permissions }],
    },
    current_space_id: 1,
    account_alerts: { disconnected, degraded },
  });

  return renderHook(() => {
    return useAccountAlert();
  }).result.current;
}

afterEach(resetInertia);

it("says nothing while every connection is healthy", () => {
  expect(alertFor()).toBeUndefined();
});

it("stays quiet for a member who cannot reconnect anything", () => {
  expect(alertFor({ disconnected: ["7"], permissions: ["create_posts"] })).toBeUndefined();
});

it("reaches the owner without an explicit permission", () => {
  expect(alertFor({ disconnected: ["7"], permissions: [], isOwner: true })).toBeDefined();
});

it("counts accounts, not capabilities, when a permission is missing", () => {
  expect(alertFor({ degraded: ["7:first_comment", "7:inbox"] })).toEqual({
    tone: "warning",
    summary: "1 account is missing a permission",
  });
});

it("lets a dead connection outrank a degraded one", () => {
  expect(alertFor({ disconnected: ["7"], degraded: ["9:inbox"] })).toEqual({
    tone: "error",
    summary: "1 account needs to be reconnected",
  });
});

it("agrees in number once more than one account is hurt", () => {
  expect(alertFor({ disconnected: ["7", "8"] })).toMatchObject({
    summary: "2 accounts need to be reconnected",
  });
  expect(alertFor({ degraded: ["7:inbox", "8:inbox"] })).toMatchObject({
    summary: "2 accounts are missing a permission",
  });
});
