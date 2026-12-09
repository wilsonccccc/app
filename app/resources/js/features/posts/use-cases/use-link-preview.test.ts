// @vitest-environment jsdom

import { act, renderHook, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { useLinkPreview } from "./use-link-preview";

const { fetchMock } = vi.hoisted(() => {
  return { fetchMock: vi.fn() };
});

vi.mock("@/shared/lib/api", () => {
  return { $fetch: fetchMock };
});

const PREVIEW = {
  url: "https://vercel.com/blog",
  title: "Blog – Vercel",
  description: "Blog posts from the Vercel team.",
  image: "https://assets.vercel.com/card.png",
  site_name: "Vercel",
};

beforeEach(() => {
  vi.useFakeTimers({ shouldAdvanceTime: true });
  fetchMock.mockReset();
  fetchMock.mockResolvedValue({ preview: PREVIEW });
});

afterEach(() => {
  vi.useRealTimers();
});

it("resolves the first url in the body into a card", async () => {
  const { result } = renderHook(() => {
    return useLinkPreview("read this https://vercel.com/blog");
  });

  await act(async () => {
    vi.advanceTimersByTime(900);
  });

  await waitFor(() => {
    return expect(result.current.preview).toEqual(PREVIEW);
  });
  expect(fetchMock).toHaveBeenCalledOnce();
  expect(fetchMock.mock.calls[0][1].query).toEqual({ url: "https://vercel.com/blog" });
});

it("does not fetch when the body has no url", async () => {
  const { result } = renderHook(() => {
    return useLinkPreview("no links here");
  });

  await act(async () => {
    vi.advanceTimersByTime(900);
  });

  expect(fetchMock).not.toHaveBeenCalled();
  expect(result.current.preview).toBeNull();
  expect(result.current.loading).toBe(false);
});

it("does not fetch a hostname that is still being typed", async () => {
  const { rerender } = renderHook(
    ({ body }) => {
      return useLinkPreview(body);
    },
    {
      initialProps: { body: "https://ver" },
    },
  );

  for (const body of ["https://verc", "https://vercel", "https://vercel."]) {
    rerender({ body });
    await act(async () => {
      vi.advanceTimersByTime(900);
    });
  }

  expect(fetchMock).not.toHaveBeenCalled();
});

it("answers a url it has already resolved without asking again", async () => {
  const { result, rerender } = renderHook(
    ({ body }) => {
      return useLinkPreview(body);
    },
    {
      initialProps: { body: "https://vercel.com/blog" },
    },
  );

  await act(async () => {
    vi.advanceTimersByTime(900);
  });
  await waitFor(() => {
    return expect(result.current.preview).toEqual(PREVIEW);
  });

  // Backspace onto a different url, then restore the original.
  rerender({ body: "https://vercel.com/blo" });
  rerender({ body: "https://vercel.com/blog" });

  await act(async () => {
    vi.advanceTimersByTime(900);
  });

  expect(fetchMock).toHaveBeenCalledOnce();
  expect(result.current.preview).toEqual(PREVIEW);
});

it("leaves the card on screen while its replacement loads", async () => {
  const { result, rerender } = renderHook(
    ({ body }) => {
      return useLinkPreview(body);
    },
    {
      initialProps: { body: "https://vercel.com/blog" },
    },
  );

  await act(async () => {
    vi.advanceTimersByTime(900);
  });
  await waitFor(() => {
    return expect(result.current.preview).toEqual(PREVIEW);
  });

  rerender({ body: "https://laravel.com/docs" });

  expect(result.current.preview).toEqual(PREVIEW);
  expect(result.current.loading).toBe(false);
});

it("clears the card when the url leaves the body", async () => {
  const { result, rerender } = renderHook(
    ({ body }) => {
      return useLinkPreview(body);
    },
    {
      initialProps: { body: "https://vercel.com/blog" },
    },
  );

  await act(async () => {
    vi.advanceTimersByTime(900);
  });
  await waitFor(() => {
    return expect(result.current.preview).toEqual(PREVIEW);
  });

  rerender({ body: "no link any more" });

  expect(result.current.preview).toBeNull();
  expect(result.current.loading).toBe(false);
});
