// @vitest-environment jsdom
import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { ConfirmationProvider } from "@/components/confirmation-provider";
import type { Media } from "@/shared/types";
import { resetInertia } from "@/test/inertia";
import { MediaPickerDialog } from "./media-picker-dialog";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

const request = vi.hoisted(() => {
  return vi.fn();
});

vi.mock("@/shared/lib/api", () => {
  return { $fetch: request };
});

function media(overrides: Partial<Media> = {}): Media {
  return {
    id: 12,
    type: "image",
    url: "https://cdn.test/holiday.jpg",
    name: "holiday.jpg",
    mime: "image/jpeg",
    width: 1080,
    height: 1080,
    size: 1000,
    alt: null,
    order: 0,
    ...overrides,
  };
}

function renderPicker({
  item = media(),
  value = [],
  persistedMediaUrls = [],
  onSelect = vi.fn(),
}: {
  item?: Media;
  value?: Media[];
  persistedMediaUrls?: string[];
  onSelect?: (media: Media[]) => void;
} = {}) {
  request.mockImplementation((url: string, options?: { method?: string }) => {
    if (options?.method === "DELETE") {
      return Promise.resolve({ deleted: true });
    }

    return Promise.resolve({ data: [item], links: { next: null } });
  });

  render(
    <ConfirmationProvider>
      <MediaPickerDialog
        open
        onOpenChange={vi.fn()}
        spaceId={4}
        value={value}
        persistedMediaUrls={persistedMediaUrls}
        onSelect={onSelect}
      />
    </ConfirmationProvider>,
  );

  return { onSelect };
}

async function confirmDelete(name = "holiday.jpg") {
  await userEvent.click(await screen.findByRole("button", { name: `Delete ${name}` }));
  await userEvent.click(screen.getByRole("button", { name: /^Delete$/ }));
}

describe("MediaPickerDialog", () => {
  beforeEach(() => {
    resetInertia();
    request.mockReset();
  });

  it("deletes an asset from the library after confirmation", async () => {
    renderPicker();

    await userEvent.click(await screen.findByRole("button", { name: "Delete holiday.jpg" }));

    expect(screen.getByText("Delete this media?")).toBeInTheDocument();
    expect(
      screen.getByText(
        "It will be removed from your library. Existing posts using it won't be changed.",
      ),
    ).toBeInTheDocument();

    await userEvent.click(screen.getByRole("button", { name: /^Delete$/ }));

    await waitFor(() => {
      return expect(request).toHaveBeenCalledWith("/spaces/4/media/12", { method: "DELETE" });
    });
    expect(screen.queryByRole("button", { name: "Delete holiday.jpg" })).not.toBeInTheDocument();
  });

  it("also removes a deleted unsaved asset from the current draft", async () => {
    const item = media();
    const onSelect = vi.fn();

    renderPicker({ item, value: [item], onSelect });

    await userEvent.click(await screen.findByRole("button", { name: "Delete holiday.jpg" }));
    expect(
      screen.getByText(
        "It will be removed from your library and the current draft. Existing posts using it won't be changed.",
      ),
    ).toBeInTheDocument();
    await userEvent.click(screen.getByRole("button", { name: /^Delete$/ }));

    await waitFor(() => {
      return expect(onSelect).toHaveBeenCalledWith([]);
    });
  });

  it("keeps media attached to an existing post when its library entry is deleted", async () => {
    const item = media();
    const onSelect = vi.fn();

    renderPicker({
      item,
      value: [item],
      persistedMediaUrls: [item.url],
      onSelect,
    });

    await confirmDelete();

    await waitFor(() => {
      return expect(request).toHaveBeenCalledWith("/spaces/4/media/12", { method: "DELETE" });
    });
    expect(onSelect).not.toHaveBeenCalled();
  });

  it("keeps the asset visible and explains a failed deletion", async () => {
    renderPicker();
    await screen.findByRole("button", { name: "Delete holiday.jpg" });
    request.mockRejectedValueOnce(new Error("network down"));

    await confirmDelete();

    expect(
      await screen.findByText("That media couldn't be deleted. Please try again."),
    ).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Delete holiday.jpg" })).toBeInTheDocument();
  });
});
