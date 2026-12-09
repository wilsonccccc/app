// @vitest-environment jsdom

import { render, screen, within } from "@testing-library/react";
import { expect, it } from "vitest";
import { SocialPostKpis } from "./social-post-kpis";

const emptyStatuses = {
  status_0: 0,
  status_1: 0,
  status_2: 0,
  status_3: 0,
  status_4: 0,
  status_5: 0,
};

it("shows each social total with its non-zero status breakdown", () => {
  render(
    <SocialPostKpis
      statuses={[0, 1, 2, 3, 4, 5]}
      stats={[
        {
          social: "instagram",
          count: 7,
          statuses: { ...emptyStatuses, status_0: 2, status_1: 5 },
        },
        {
          social: "x",
          count: 3,
          statuses: { ...emptyStatuses, status_2: 3 },
        },
      ]}
    />,
  );

  expect(screen.queryByText("Posts by social media")).not.toBeInTheDocument();
  expect(screen.queryByText(/Totals and status mix/)).not.toBeInTheDocument();

  const instagram = within(screen.getByRole("article", { name: "Instagram: 7 posts" }));

  expect(instagram.getByText("Scheduled")).toBeInTheDocument();
  expect(instagram.getByText("2")).toBeInTheDocument();
  expect(instagram.getByText("Published")).toBeInTheDocument();
  expect(instagram.getByText("5")).toBeInTheDocument();
  expect(instagram.queryByText("Error")).not.toBeInTheDocument();

  const x = within(screen.getByRole("article", { name: "X: 3 posts" }));

  expect(x.getByText("Error")).toBeInTheDocument();
  expect(x.getAllByText("3")).toHaveLength(2);
});

it("renders no KPI section when no social has matching posts", () => {
  render(<SocialPostKpis statuses={[0, 1, 2, 3, 4, 5]} stats={[]} />);

  expect(screen.queryByRole("region", { name: "Posts by social media" })).not.toBeInTheDocument();
});
