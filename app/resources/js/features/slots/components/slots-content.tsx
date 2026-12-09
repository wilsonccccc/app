import { usePage } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@zilfu/ui/card";
import { Input } from "@zilfu/ui/input";
import { XIcon } from "lucide-react";
import { useState } from "react";
import { useFormSubmission } from "@/shared/hooks/use-form-submission";
import { cn } from "@/shared/lib/utils";
import type { Slot, Space } from "@/shared/types";
import { groupSlotsByDay } from "../domain/group-slots";
import { useAddSlots } from "../use-cases/use-add-slots";
import { useDeleteSlot } from "../use-cases/use-delete-slot";
import { UpcomingSlots } from "./upcoming-slots";

const SHORT_DAY_LABELS: Record<string, string> = {
  "1": "Mon",
  "2": "Tue",
  "3": "Wed",
  "4": "Thu",
  "5": "Fri",
  "6": "Sat",
  "7": "Sun",
};

interface AvailableSlot {
  datetime: string;
  timestamp_ms: number;
  label: string;
}

export interface SlotsContentProps {
  space: Pick<Space, "id" | "name" | "timezone">;
  slots: { data: Slot[] };
  availableSlots?: AvailableSlot[];
}

/**
 * Posting times, as the Settings sheet shows them.
 *
 * There used to be a standalone `/slots` page too, and an `embedded` flag to
 * tell the two apart — it dropped the page's own centred column and skipped the
 * `Deferred` wrapper, since the sheet's props arrive resolved. The page is gone
 * and the sheet is the only caller, so the flag was a constant.
 */
export function SlotsContent({ space, slots, availableSlots }: SlotsContentProps) {
  const { flash } = usePage().props;
  const [selectedDays, setSelectedDays] = useState<string[]>([]);
  const [time, setTime] = useState("09:00");
  const { add: addSlots, error: slotError } = useAddSlots(space.id);
  const { remove: deleteSlot } = useDeleteSlot(space.id);

  const toggleDay = (day: string) => {
    setSelectedDays((current) => {
      return current.includes(day)
        ? current.filter((value) => {
            return value !== day;
          })
        : [...current, day];
    });
  };

  const grouped = groupSlotsByDay(slots.data);

  const onAdd = useFormSubmission(() => {
    addSlots(selectedDays, time, {
      onSuccess: () => {
        return setSelectedDays([]);
      },
    });
  });

  return (
    <div className="flex flex-col gap-6 pb-12">
      {flash.success && (
        <div className="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-950 dark:text-green-200">
          {flash.success}
        </div>
      )}
      {flash.error && (
        <div className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
          {flash.error}
        </div>
      )}

      <Card>
        <CardHeader>
          <CardTitle>Add Slot</CardTitle>
          <CardDescription>
            Pick days and a time to create recurring weekly slots. Times use your organization’s
            timezone ({space.timezone ?? "UTC"}).
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={onAdd} className="flex flex-col gap-3">
            <div className="grid grid-cols-7 gap-1">
              {Object.entries(SHORT_DAY_LABELS).map(([value, label]) => {
                const selected = selectedDays.includes(value);

                return (
                  <button
                    key={value}
                    type="button"
                    onClick={() => {
                      return toggleDay(value);
                    }}
                    className={cn(
                      "rounded-md border py-1.5 text-xs font-medium transition-colors",
                      selected
                        ? "border-primary bg-primary/5 text-primary"
                        : "border-input text-muted-foreground",
                    )}
                  >
                    {label}
                  </button>
                );
              })}
            </div>
            <div className="flex gap-2">
              <Input
                type="time"
                value={time}
                onChange={(event) => {
                  return setTime(event.target.value);
                }}
                className="flex-1"
              />
              <Button type="submit" disabled={selectedDays.length === 0}>
                Add
              </Button>
            </div>
            {slotError && <p className="text-sm text-destructive">{slotError}</p>}
          </form>
        </CardContent>
        <CardHeader>
          <CardTitle>Slots</CardTitle>
          <CardDescription>Your configured weekly time slots.</CardDescription>
        </CardHeader>
        <CardContent>
          {Object.keys(grouped).length === 0 ? (
            <p className="text-sm text-muted-foreground">No slots configured yet.</p>
          ) : (
            <div className="flex flex-col gap-2">
              {Object.entries(grouped)
                .toSorted(([first], [second]) => {
                  return Number(first) - Number(second);
                })
                .map(([dayKey, daySlots]) => {
                  return (
                    <div key={dayKey} className="flex items-center gap-3">
                      <span className="w-10 shrink-0 text-xs font-medium text-muted-foreground">
                        {SHORT_DAY_LABELS[dayKey]}
                      </span>
                      <div className="flex flex-wrap gap-1">
                        {daySlots
                          .toSorted((first, second) => {
                            return first.time.localeCompare(second.time);
                          })
                          .map((slot) => {
                            return (
                              <span
                                key={slot.id}
                                className="inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-xs"
                              >
                                {slot.time}
                                <button
                                  type="button"
                                  onClick={() => {
                                    return deleteSlot(slot.id);
                                  }}
                                  className="rounded-full p-0.5 text-muted-foreground hover:text-foreground"
                                >
                                  <XIcon className="h-3 w-3" />
                                </button>
                              </span>
                            );
                          })}
                      </div>
                    </div>
                  );
                })}
            </div>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Upcoming</CardTitle>
          <CardDescription>Next available time slots for scheduling posts.</CardDescription>
        </CardHeader>
        <CardContent>
          <UpcomingSlots availableSlots={availableSlots ?? []} />
        </CardContent>
      </Card>
    </div>
  );
}
