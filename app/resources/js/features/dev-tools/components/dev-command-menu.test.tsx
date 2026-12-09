// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, expect, it, vi } from "vitest";
import { resetInertia, router, setPageProps } from "@/test/inertia";
import { DevCommandMenu } from "./dev-command-menu";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

afterEach(() => {
  sessionStorage.clear();

  return resetInertia();
});

it("opens on ⌘K and resets the tour from its first step", async () => {
  const user = userEvent.setup();

  sessionStorage.setItem("zilfu.product-tour", JSON.stringify({ step: "settings", acted: true }));
  setPageProps({ dev_tools: true });
  render(<DevCommandMenu />);

  expect(screen.queryByText("Reset product tour")).toBeNull();

  await user.keyboard("{Meta>}k{/Meta}");
  await user.click(await screen.findByText("Reset product tour"));

  expect(router.post).toHaveBeenCalledWith("/dev/product-tour/reset", {}, expect.anything());
  expect(sessionStorage.getItem("zilfu.product-tour")).toBeNull();
});
