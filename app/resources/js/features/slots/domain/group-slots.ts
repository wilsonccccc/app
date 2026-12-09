import type { Slot } from "@/shared/types";

/** Group slots by ISO day-of-week (1 = Monday … 7 = Sunday). */
export function groupSlotsByDay(slots: Slot[]): Record<number, Slot[]> {
  return slots.reduce<Record<number, Slot[]>>((acc, slot) => {
    (acc[slot.day_of_week] ??= []).push(slot);

    return acc;
  }, {});
}
