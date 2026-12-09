// @vitest-environment jsdom

import { act, renderHook } from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { resetInertia, router, setPageProps, setPageUrl } from "@/test/inertia";
import { useCreatePostDialog } from "./use-create-post-dialog";

const replace = vi.hoisted(() => {
  return vi.fn();
});

vi.mock("@inertiajs/react", async () => {
  const inertia = await import("@/test/inertia");

  return { ...inertia, router: { ...inertia.router, replace } };
});

afterEach(() => {
  resetInertia();
  replace.mockClear();
});

function setup(url: string, canCreate = true) {
  setPageUrl(url);
  setPageProps({
    auth: {
      spaces: [{ id: 1, name: "Workspace", permissions: canCreate ? ["create_posts"] : [] }],
    },
    current_space_id: 1,
  });

  return renderHook(() => {
    return useCreatePostDialog();
  });
}

it("opens and closes the composer without losing the current post filters", () => {
  const { result, rerender } = setup("/posts?tab=all&account_ids%5B%5D=12");

  expect(result.current[0]).toBe(false);
  act(() => {
    return result.current[1](true);
  });
  expect(replace).toHaveBeenCalledWith({
    url: "/posts?tab=all&account_ids%5B%5D=12&compose=1",
    preserveState: true,
    preserveScroll: true,
  });

  setPageUrl("/posts?tab=all&account_ids%5B%5D=12&compose=1");
  rerender();
  expect(result.current[0]).toBe(true);
  act(() => {
    return result.current[1](false);
  });
  expect(replace).toHaveBeenLastCalledWith({
    url: "/posts?tab=all&account_ids%5B%5D=12",
    preserveState: true,
    preserveScroll: true,
  });

  setPageUrl("/posts?tab=all&account_ids%5B%5D=12");
  rerender();
  expect(result.current[0]).toBe(false);
});

it("loads Posts and its composer data when opening from another page", () => {
  const { result } = setup("/analytics?period=30");

  act(() => {
    return result.current[1](true);
  });
  expect(router.visit).toHaveBeenCalledWith("/posts?compose=1");
  expect(replace).not.toHaveBeenCalled();
});

it("opens direct composer links for creators", () => {
  const { result } = setup("/posts?compose=1");

  expect(result.current[0]).toBe(true);
});

it("does not open the composer without permission, even through a direct link", () => {
  const { result } = setup("/posts?compose=1", false);

  expect(result.current[0]).toBe(false);
  act(() => {
    return result.current[1](true);
  });
  expect(replace).not.toHaveBeenCalled();
  expect(router.visit).not.toHaveBeenCalled();
});
