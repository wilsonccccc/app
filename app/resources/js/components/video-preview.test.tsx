// @vitest-environment jsdom
import { act, fireEvent, render } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { VideoPreview } from "./video-preview";

afterEach(() => {
  return vi.unstubAllGlobals();
});

describe("VideoPreview", () => {
  it("waits until near the viewport before requesting a video, then disconnects", () => {
    let notify: IntersectionObserverCallback;
    const disconnect = vi.fn();
    const observe = vi.fn();

    vi.stubGlobal(
      "IntersectionObserver",
      class {
        constructor(callback: IntersectionObserverCallback) {
          notify = callback;
        }
        observe = observe;
        disconnect = disconnect;
      },
    );
    const { container, unmount } = render(<VideoPreview src="/clip.mp4" />);

    expect(observe).toHaveBeenCalled();
    expect(container.querySelector("video")).toBeNull();
    act(() => {
      return notify(
        [{ isIntersecting: false } as IntersectionObserverEntry],
        {} as IntersectionObserver,
      );
    });
    expect(container.querySelector("video")).toBeNull();
    act(() => {
      return notify(
        [{ isIntersecting: true } as IntersectionObserverEntry],
        {} as IntersectionObserver,
      );
    });
    const video = container.querySelector("video")!;

    expect(video.getAttribute("src")).toBe("/clip.mp4");
    expect(video.muted).toBe(true);
    expect(video.playsInline).toBe(true);
    expect(video.preload).toBe("metadata");
    expect(video.autoplay).toBe(false);
    expect(video.controls).toBe(false);
    expect(disconnect).toHaveBeenCalled();
    unmount();
    expect(disconnect).toHaveBeenCalledTimes(2);
  });

  it("requests a frame without playback, and falls back on failure", () => {
    vi.stubGlobal("IntersectionObserver", undefined);
    const { container, rerender } = render(<VideoPreview src="/clip.mp4" />);
    const video = container.querySelector("video")!;

    Object.defineProperty(video, "duration", { value: 0.1 });
    const play = vi.spyOn(video, "play");

    fireEvent.loadedMetadata(video);
    expect(video.currentTime).toBe(0.05);
    expect(play).not.toHaveBeenCalled();
    fireEvent.error(video);
    expect(container.querySelector("video")).toBeNull();
    expect(container.querySelector("svg")).not.toBeNull();
    rerender(<VideoPreview src="/replacement.mp4" />);
    expect(container.querySelector("video")?.getAttribute("src")).toBe("/replacement.mp4");
  });
});
