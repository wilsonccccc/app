// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, expect, it, vi } from "vitest";
import { resetInertia, router, setPageProps } from "@/test/inertia";
import VerifyEmail from "./verify-email";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

beforeEach(resetInertia);

it("names the address the link went to and asks for a new one on request", async () => {
  render(<VerifyEmail email="jane@example.com" />);

  expect(screen.getByRole("heading", { level: 1, name: "Check your email" })).toBeInTheDocument();
  expect(screen.getByText("jane@example.com")).toBeInTheDocument();

  await userEvent.click(screen.getByRole("button", { name: "Send a new link" }));

  expect(router.post).toHaveBeenCalledWith(
    "/email/verification-notification",
    {},
    expect.objectContaining({ preserveScroll: true }),
  );
});

it("confirms a resent link", () => {
  setPageProps({ flash: { success: "We sent you a new link." } });

  render(<VerifyEmail email="jane@example.com" />);

  expect(screen.getByRole("status")).toHaveTextContent("We sent you a new link.");
});
