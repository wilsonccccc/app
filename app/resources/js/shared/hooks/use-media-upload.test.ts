// @vitest-environment jsdom
import { act, renderHook } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import type { Media } from "@/shared/types";
import { useMediaUpload } from "./use-media-upload";

function media(name: string): Media {
  return {
    id: 0,
    type: "image",
    url: `https://cdn.test/${name}.jpg`,
    name,
    mime: "image/jpeg",
    width: 1080,
    height: 1080,
    size: 1000,
    alt: null,
    order: 0,
  };
}

function names(list: Media[]) {
  return list.map((m) => {
    return m.name;
  });
}

describe("useMediaUpload reorder", () => {
  it("moves an attachment to its new position", () => {
    const { result } = renderHook(() => {
      return useMediaUpload();
    });

    act(() => {
      return result.current.initialize([media("a"), media("b"), media("c")]);
    });
    act(() => {
      return result.current.reorder(2, 0);
    });

    expect(names(result.current.media)).toEqual(["c", "a", "b"]);
  });

  it("leaves the list alone for a move that goes nowhere or off the end", () => {
    const { result } = renderHook(() => {
      return useMediaUpload();
    });

    act(() => {
      return result.current.initialize([media("a"), media("b")]);
    });
    const before = result.current.media;

    act(() => {
      return result.current.reorder(1, 1);
    });
    act(() => {
      return result.current.reorder(0, 5);
    });
    act(() => {
      return result.current.reorder(-1, 0);
    });

    expect(result.current.media).toBe(before);
  });
});
