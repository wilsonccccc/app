// @vitest-environment jsdom
import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { resetInertia, router } from "@/test/inertia";
import { SlotsContent } from "./slots-content";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

const props = {
  space: { id: 3, name: "My Space", timezone: "UTC" },
  slots: { data: [{ id: 11, day_of_week: 1, time: "09:00" }] },
  availableSlots: [],
};

describe("SlotsContent add/delete flow", () => {
  beforeEach(() => {
    resetInertia();
  });

  it("adds slots for the selected days at the chosen time", async () => {
    const user = userEvent.setup();

    render(<SlotsContent {...props} />);

    await user.click(screen.getByRole("button", { name: "Mon" }));
    await user.click(screen.getByRole("button", { name: "Wed" }));
    await user.click(screen.getByRole("button", { name: "Add" }));

    expect(router.post).toHaveBeenCalledWith(
      "/spaces/3/slots",
      { days_of_week: [1, 3], time: "09:00" },
      expect.anything(),
    );
  });

  it("keeps Add disabled until a day is selected", () => {
    render(<SlotsContent {...props} />);

    expect(screen.getByRole("button", { name: "Add" })).toBeDisabled();
    expect(router.post).not.toHaveBeenCalled();
  });

  it("deletes a slot from its chip", async () => {
    const user = userEvent.setup();

    render(<SlotsContent {...props} />);

    const chip = screen.getByText("09:00");

    await user.click(within(chip).getByRole("button"));

    expect(router.delete).toHaveBeenCalledWith("/spaces/3/slots/11", expect.anything());
  });
});
