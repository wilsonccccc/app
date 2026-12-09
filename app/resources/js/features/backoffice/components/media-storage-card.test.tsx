// @vitest-environment jsdom

import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, expect, it } from "vitest";
import { MediaStorageCard } from "./media-storage-card";

afterEach(cleanup);

it("shows readable storage totals and the approximation note", () => {
  render(
    <MediaStorageCard storage={{ files_count: 1234, bytes: 1500000000, unknown_size_count: 2 }} />,
  );

  expect(screen.getByText("1,234")).toBeTruthy();
  expect(screen.getByText("1.5 GB")).toBeTruthy();
  expect(screen.getByText(/Approximate S3 usage/).textContent).toContain("Reused files count once");
  expect(screen.getByText(/2 files have no recorded size/)).toBeTruthy();
});

it("shows zero storage without a missing-size warning for an empty organization", () => {
  render(<MediaStorageCard storage={{ files_count: 0, bytes: 0, unknown_size_count: 0 }} />);

  expect(screen.getByText("0 B")).toBeTruthy();
  expect(screen.queryByText(/files have no recorded size/)).toBeNull();
});
