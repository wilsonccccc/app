// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { expect, it, vi } from "vitest";
import type { OrganizationRoleKey, OrganizationRoleOption } from "../types";
import { MemberPermissionsPopover } from "./member-permissions-popover";

const roles: OrganizationRoleOption[] = [
  { value: "creator", label: "Creator", description: "Creates and edits posts." },
  { value: "publisher", label: "Publisher", description: "Publishes posts." },
  { value: "approver", label: "Approver", description: "Approves posts." },
  { value: "manager", label: "Manager", description: "Manages the team." },
];

function open(role: OrganizationRoleKey | null, onSave: (role: OrganizationRoleKey) => void) {
  render(
    <MemberPermissionsPopover
      idPrefix="member-1"
      label="Role for zoe@example.com"
      role={role}
      roles={roles}
      onSave={onSave}
    />,
  );

  return userEvent.setup();
}

it("switches a member from Creator to Approver as one saved change", async () => {
  const onSave = vi.fn();
  const user = open("creator", onSave);

  await user.click(screen.getByRole("button", { name: "Role for zoe@example.com" }));
  await user.click(await screen.findByRole("radio", { name: /^Approver/ }));
  await user.keyboard("{Escape}");

  expect(onSave).toHaveBeenCalledTimes(1);
  expect(onSave).toHaveBeenCalledWith("approver");
});

it("replaces legacy permissions with a standard role", async () => {
  const onSave = vi.fn();
  const user = open(null, onSave);

  await user.click(screen.getByRole("button", { name: "Role for zoe@example.com" }));
  expect(screen.getByText(/do not match a standard role/)).toBeInTheDocument();
  expect(screen.queryByText(/Customize permissions/)).not.toBeInTheDocument();
  await user.click(screen.getByRole("radio", { name: /^Publisher/ }));
  await user.keyboard("{Escape}");

  expect(onSave).toHaveBeenCalledWith("publisher");
});

it("leaves legacy permissions unchanged until a role is selected", async () => {
  const onSave = vi.fn();
  const user = open(null, onSave);

  await user.click(screen.getByRole("button", { name: "Role for zoe@example.com" }));
  await user.keyboard("{Escape}");

  expect(onSave).not.toHaveBeenCalled();
});

it("saves nothing when the selected role stays unchanged", async () => {
  const onSave = vi.fn();
  const user = open("creator", onSave);

  await user.click(screen.getByRole("button", { name: "Role for zoe@example.com" }));
  await user.keyboard("{Escape}");

  expect(onSave).not.toHaveBeenCalled();
});
