import { describe, expect, it } from "vitest";
import { groupSlotsByDay } from "./group-slots";

describe("groupSlotsByDay", () => {
  it("buckets slots under their day of week", () => {
    const grouped = groupSlotsByDay([
      { id: 1, day_of_week: 1, time: "09:00" },
      { id: 2, day_of_week: 1, time: "17:00" },
      { id: 3, day_of_week: 5, time: "12:00" },
    ]);

    expect(
      grouped[1].map((s) => {
        return s.id;
      }),
    ).toEqual([1, 2]);
    expect(
      grouped[5].map((s) => {
        return s.id;
      }),
    ).toEqual([3]);
    expect(grouped[2]).toBeUndefined();
  });

  it("returns an empty record for no slots", () => {
    expect(groupSlotsByDay([])).toEqual({});
  });
});
