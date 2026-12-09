// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { upcomingRange } from "@zilfu/ui/date-range";
import type { ComponentProps, ReactNode } from "react";
import { beforeEach, expect, it, vi } from "vitest";
import { PostActivity } from "@/features/backoffice";
import { formRequests, resetInertia, router, setPageUrl } from "@/test/inertia";
import Posts from "./posts";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});
vi.mock("@/layouts/backoffice-layout", () => {
  return {
    BackofficeLayout: ({ children }: { children: ReactNode }) => {
      return children;
    },
  };
});
vi.mock("@/features/backoffice/components/published-posts-chart", () => {
  return {
    PublishedPostsChart: ({ statuses }: { statuses: number[] }) => {
      return <div data-testid="chart-statuses">{statuses.join(",")}</div>;
    },
  };
});
vi.mock("@/features/backoffice/components/published-posts-table", () => {
  return {
    PublishedPostsTable: () => {
      return <div>Posts table</div>;
    },
  };
});

const postStatuses = [
  "Scheduled",
  "Published",
  "Error",
  "Draft",
  "Processing",
  "Pending approval",
].map((label, value) => {
  return { label, value };
});

const props = {
  published_per_day: [],
  posts_by_social: [],
  published_posts: {
    data: [],
    meta: {
      from: 1,
      to: 50,
      total: 51,
      current_page: 1,
      last_page: 2,
      per_page: 50,
      path: "/backoffice/posts",
    },
    links: {
      first: "",
      last: "",
      prev: null,
      next: "/backoffice/posts?from=2026-09-01&to=2026-09-30&statuses[]=0&page=2",
    },
  },
  filters: {
    from: "2026-09-01",
    to: "2026-09-30",
    statuses: postStatuses.map((status) => {
      return status.value;
    }),
  },
  status_options: postStatuses,
} satisfies ComponentProps<typeof Posts>;

beforeEach(resetInertia);

it("applies date and status changes immediately", async () => {
  const user = userEvent.setup();

  render(<Posts {...props} />);
  expect(screen.getByText("51")).toBeInTheDocument();
  await user.click(screen.getByRole("button", { name: /Date range \(UTC\)/ }));
  expect(screen.getByRole("button", { name: "Next 7 days" })).toBeInTheDocument();
  await user.click(screen.getByRole("button", { name: "Next 30 days" }));
  const range = upcomingRange(30, "UTC");

  expect(router.get).toHaveBeenLastCalledWith("/backoffice/posts", range, {
    preserveScroll: true,
    preserveState: true,
  });

  await user.click(screen.getByRole("button", { name: /All statuses/ }));
  await user.click(screen.getByRole("menuitemcheckbox", { name: "Error" }));
  expect(router.get).toHaveBeenLastCalledWith(
    "/backoffice/posts",
    { from: props.filters.from, to: props.filters.to, statuses: [2] },
    { preserveScroll: true, preserveState: true },
  );
  expect(screen.queryByRole("button", { name: "Apply filters" })).not.toBeInTheDocument();
});

it("drops the statuses param when every status is picked again", async () => {
  const user = userEvent.setup();

  render(<Posts {...props} filters={{ ...props.filters, statuses: [2] }} />);
  await user.click(screen.getByRole("button", { name: /Error/ }));
  await user.click(screen.getByRole("menuitemcheckbox", { name: "All statuses" }));
  expect(router.get).toHaveBeenLastCalledWith(
    "/backoffice/posts",
    { from: props.filters.from, to: props.filters.to },
    { preserveScroll: true, preserveState: true },
  );
});

it("shows kpis and chart without the posts table, reset only once filtered", () => {
  const { unmount } = render(<Posts {...props} />);

  expect(screen.queryByRole("link", { name: "Reset" })).not.toBeInTheDocument();
  unmount();
  setPageUrl("/backoffice/posts?from=2026-09-01&to=2026-09-30");
  render(
    <Posts
      {...props}
      posts_by_social={[
        {
          social: "instagram",
          count: 4,
          statuses: {
            status_0: 1,
            status_1: 3,
            status_2: 0,
            status_3: 0,
            status_4: 0,
            status_5: 0,
          },
        },
      ]}
    />,
  );
  expect(screen.getByRole("link", { name: "Reset" })).toHaveAttribute("href", "/backoffice/posts");
  expect(screen.getByRole("article", { name: "Instagram: 4 posts" })).toBeInTheDocument();
  expect(screen.getByTestId("chart-statuses")).toHaveTextContent("0,1,2,3,4,5");
  expect(screen.queryByText("Posts table")).not.toBeInTheDocument();
  expect(screen.queryByRole("link", { name: "Next" })).not.toBeInTheDocument();
});

it("applies and resets filters on the organization page", async () => {
  const user = userEvent.setup();

  render(<PostActivity {...props} url="/backoffice/organizations/7" />);
  await user.click(screen.getByRole("button", { name: /Date range \(UTC\)/ }));
  expect(screen.queryByRole("button", { name: "Next 7 days" })).not.toBeInTheDocument();
  await user.click(screen.getByRole("button", { name: "Cancel" }));
  await user.click(screen.getByRole("button", { name: "Apply filters" }));
  expect(formRequests[0].url).toBe("/backoffice/organizations/7");
  expect(screen.getByRole("link", { name: "Reset" })).toHaveAttribute(
    "href",
    "/backoffice/organizations/7",
  );
});

it("keeps the chart and filters while hiding the optional posts table", () => {
  render(<PostActivity {...props} url="/backoffice/organizations/7" showTable={false} />);
  expect(screen.getByTestId("chart-statuses")).toBeInTheDocument();
  expect(screen.getByRole("button", { name: "Apply filters" })).toBeInTheDocument();
  expect(screen.getByText(/Published posts use their publish date/)).toBeInTheDocument();
  expect(screen.queryByText("Matching posts")).not.toBeInTheDocument();
  expect(screen.queryByText("Posts table")).not.toBeInTheDocument();
  expect(screen.queryByRole("link", { name: "Next" })).not.toBeInTheDocument();
});

it("selects an organization account and can return to all accounts", async () => {
  const user = userEvent.setup();

  render(
    <PostActivity
      {...props}
      url="/backoffice/organizations/7"
      showTable={false}
      filters={{ ...props.filters, account_id: "12" }}
      account_options={[
        { value: "12", label: "Studio (instagram) — Main" },
        { value: "13", label: "Studio (threads) — Main" },
      ]}
    />,
  );
  const picker = screen.getByRole("combobox", { name: "Account" });

  expect(picker).toHaveTextContent("Studio (instagram) — Main");
  await user.click(picker);
  await user.click(screen.getByRole("option", { name: "Studio (threads) — Main" }));
  await user.click(screen.getByRole("button", { name: "Apply filters" }));
  expect(formRequests[0]).toEqual({
    method: "get",
    url: "/backoffice/organizations/7",
    data: { ...props.filters, account_id: "13" },
  });
  await user.click(screen.getByRole("combobox", { name: "Account" }));
  await user.click(screen.getByRole("option", { name: "All accounts" }));
  await user.click(screen.getByRole("button", { name: "Apply filters" }));
  expect(formRequests[1].data).toEqual({ ...props.filters, account_id: "" });
});
