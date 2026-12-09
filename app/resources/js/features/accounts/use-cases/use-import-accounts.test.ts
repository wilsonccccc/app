// @vitest-environment jsdom
import { renderHook, act } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { formRequests, resetInertia } from "@/test/inertia";
import { useImportAccounts } from "./use-import-accounts";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

function args(overrides: Partial<Parameters<typeof useImportAccounts>[0]> = {}) {
  return {
    token: "tok-1",
    pages: [{ sid: "page-1" }, { sid: "page-2" }, { sid: "page-3" }],
    unavailableSids: [],
    existingSids: ["page-1"],
    remainingQuota: null,
    ...overrides,
  };
}

describe("useImportAccounts", () => {
  it("preselects active pages the space already imported", () => {
    resetInertia();

    const { result } = renderHook(() => {
      return useImportAccounts(args());
    });

    expect(result.current.selectedSids).toEqual(["page-1"]);
  });

  it("preselects soft-disconnected pages so a reconnect re-imports them", () => {
    resetInertia();

    const { result } = renderHook(() => {
      return useImportAccounts(
        args({
          existingSids: ["page-1", "page-2"],
        }),
      );
    });

    expect(result.current.selectedSids).toEqual(["page-1", "page-2"]);
  });

  it("never preselects pages connected to another space or absent from the provider response", () => {
    resetInertia();

    const { result } = renderHook(() => {
      return useImportAccounts(
        args({
          existingSids: ["page-1", "page-2", "page-gone"],
          unavailableSids: ["page-2"],
        }),
      );
    });

    expect(result.current.selectedSids).toEqual(["page-1"]);
  });

  it("submits the selected sids to the import endpoint", () => {
    resetInertia();

    const { result } = renderHook(() => {
      return useImportAccounts(args());
    });

    act(() => {
      return result.current.toggle("page-2");
    });
    act(() => {
      return result.current.submit({ preventDefault: () => {} } as unknown as React.FormEvent);
    });

    expect(formRequests).toContainEqual(
      expect.objectContaining({
        method: "post",
        url: "/oauth/import/tok-1",
        data: { selected_sids: ["page-1", "page-2"] },
      }),
    );
  });

  it("keeps preselected disconnected pages quota-free", () => {
    resetInertia();

    const { result } = renderHook(() => {
      return useImportAccounts(
        args({
          existingSids: ["page-1", "page-2"],
          remainingQuota: 0,
        }),
      );
    });

    expect(result.current.selectedSids).toEqual(["page-1", "page-2"]);
    expect(result.current.atQuotaCap).toBe(true);
  });

  it("starts empty for a client, who shares only what they tick", () => {
    const { result } = renderHook(() => {
      return useImportAccounts({ ...args(), preselectExisting: false });
    });

    expect(result.current.selectedSids).toEqual([]);
  });
});
