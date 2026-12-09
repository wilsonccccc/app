// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, expect, it, vi } from "vitest";
import { formRequests, resetInertia, setFormErrors } from "@/test/inertia";
import OrganizationSettings from "./organization";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

const props = {
  branding: { name: "Agency", logo_url: null, accent: null, footer: null, hide_zilfu: false },
  timezone: "Europe/Rome",
  can_manage_organization: true,
  can_view_members: true,
};

beforeEach(resetInertia);

it("saves the selected timezone with the organization form", async () => {
  const user = userEvent.setup();

  render(<OrganizationSettings {...props} />);
  expect(screen.getByRole("combobox", { name: "Timezone" })).toHaveTextContent("Europe/Rome");
  await user.click(screen.getByRole("combobox", { name: "Timezone" }));
  await user.type(screen.getByPlaceholderText("Search timezone..."), "Makassar");
  await user.click(screen.getByRole("option", { name: /Asia\/Makassar/ }));
  expect(formRequests).toHaveLength(0);
  await user.click(screen.getByRole("button", { name: "Save changes" }));
  expect(formRequests).toEqual([
    expect.objectContaining({
      method: "put",
      url: "/settings/organization",
      data: expect.objectContaining({ name: "Agency", timezone: "Asia/Makassar" }),
    }),
  ]);
});

it("allows selecting UTC and displays server validation errors", async () => {
  const user = userEvent.setup();

  render(<OrganizationSettings {...props} />);
  await user.click(screen.getByRole("combobox", { name: "Timezone" }));
  await user.click(screen.getByRole("option", { name: "(UTC+00:00) UTC" }));
  setFormErrors({ timezone: "Choose a valid timezone." });
  await user.click(screen.getByRole("button", { name: "Save changes" }));
  expect(formRequests[0].data.timezone).toBe("UTC");
  expect(screen.getByText("Choose a valid timezone.")).toBeInTheDocument();
});
