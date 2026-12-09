// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import type { Media } from "@/shared/types";
import { ComposerMedia } from "./composer-media";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

function media(name: string, overrides: Partial<Media> = {}): Media {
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
    ...overrides,
  };
}

describe("ComposerMedia", () => {
  it("shows a thumbnail per attachment, in order", () => {
    render(<ComposerMedia media={[media("first"), media("second")]} onRemove={vi.fn()} />);

    const tiles = screen.getAllByRole("button", { name: /Remove/ });

    expect(
      tiles.map((tile) => {
        return tile.textContent;
      }),
    ).toEqual(["Remove first", "Remove second"]);
  });

  it("reports the attachment to drop when its remove button is pressed", async () => {
    const onRemove = vi.fn();

    render(<ComposerMedia media={[media("first"), media("second")]} onRemove={onRemove} />);

    await userEvent.click(screen.getByRole("button", { name: "Remove second" }));

    expect(onRemove).toHaveBeenCalledWith("https://cdn.test/second.jpg");
  });

  it("offers no remove button on a post that can no longer be edited", () => {
    render(<ComposerMedia media={[media("first")]} />);

    expect(screen.queryByRole("button", { name: /Remove/ })).not.toBeInTheDocument();
  });

  /**
   * The strip lives inside the content field. A tile that took focus on click
   * left the caret nowhere and handed the keyboard to dnd-kit, so the next
   * space typed lifted the thumbnail instead of reaching the post.
   */
  it("leaves the caret where it was when a tile is pressed", async () => {
    render(
      <>
        <textarea aria-label="Content" defaultValue="drafting" />
        <ComposerMedia media={[media("first"), media("second")]} onReorder={vi.fn()} />
      </>,
    );

    const textarea = screen.getByLabelText("Content");

    textarea.focus();

    await userEvent.click(screen.getAllByLabelText(/Drag to reorder/)[0]);

    expect(document.activeElement).toBe(textarea);
  });

  it("marks the attachment that cannot be published, and only that one", () => {
    render(
      <ComposerMedia
        media={[media("fine"), media("wide")]}
        issues={{ "https://cdn.test/wide.jpg": "wide is 4000×3000px" }}
        onRemove={vi.fn()}
      />,
    );

    expect(screen.getAllByTitle("wide is 4000×3000px")).toHaveLength(1);
    expect(screen.getByText("wide is 4000×3000px")).toBeInTheDocument();
  });

  it("makes the tiles draggable only once there is an order to change", () => {
    const { unmount } = render(<ComposerMedia media={[media("only")]} onReorder={vi.fn()} />);

    expect(screen.queryByLabelText(/Drag to reorder/)).not.toBeInTheDocument();
    unmount();

    render(<ComposerMedia media={[media("first"), media("second")]} onReorder={vi.fn()} />);
    expect(screen.getAllByLabelText(/Drag to reorder/)).toHaveLength(2);
  });
});
