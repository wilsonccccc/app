// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import { expect, it } from "vitest";
import { LinkPreviewCard } from "./link-preview-card";

const PREVIEW = {
  url: "https://vercel.com/blog",
  title: "Blog – Vercel",
  description: "Blog posts from the Vercel team and community.",
  image: "https://assets.vercel.com/card.png",
  site_name: "Vercel",
};

it("renders the card metadata", () => {
  const { container } = render(<LinkPreviewCard preview={PREVIEW} />);

  expect(screen.getByText("Blog – Vercel")).toBeInTheDocument();
  expect(screen.getByText("Vercel")).toBeInTheDocument();
  expect(screen.getByText(PREVIEW.description)).toBeInTheDocument();
  expect(container.querySelector("img")).toHaveAttribute("src", PREVIEW.image);
});

it("falls back to the url when the page has no title", () => {
  render(<LinkPreviewCard preview={{ ...PREVIEW, title: null }} />);

  expect(screen.getByText(PREVIEW.url)).toBeInTheDocument();
});

it("offers no controls, since nothing here changes what gets published", () => {
  render(<LinkPreviewCard preview={PREVIEW} />);

  expect(screen.queryByRole("button")).not.toBeInTheDocument();
});
