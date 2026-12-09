import { useCallback, useMemo, useRef, useState } from "react";
import { $fetch } from "@/shared/lib/api";
import type { PostMode } from "../domain/post-composer";
import type { AvailableSlot } from "../types";

/** What a composer needs to seed its schedule when the sheet opens. */
export type ScheduleSeed = {
  mode: PostMode;
  at: Date | undefined;
};

/**
 * The "when does this go out" half of the composer: the mode radio, the date
 * picker behind `schedule`, and the queue slot behind `slot`.
 *
 * The queue is fetched on demand rather than up front — most posts never touch
 * slot mode, and the list is only meaningful once it is being looked at.
 */
export function useComposerSchedule(
  spaceId: number | string,
  /**
   * The schedule to paint on the very first frame. The open-effect seeds it
   * again, but a composer mounted already open would otherwise show an empty
   * date picker for one frame before that effect runs.
   */
  initialSeed: () => ScheduleSeed,
) {
  const [initial] = useState(initialSeed);
  const [mode, setMode] = useState<PostMode>(initial.mode);
  const [scheduledAt, setScheduledAt] = useState<Date | undefined>(initial.at);
  const [availableSlots, setAvailableSlots] = useState<AvailableSlot[]>([]);
  const [selectedSlotMs, setSelectedSlotMs] = useState<string>("");

  /**
   * The last moment this composer was actually aimed at.
   *
   * Leaving schedule mode clears the picker, and coming back used to leave it
   * cleared — an empty picker under a button still reading "Schedule". That
   * submits `at: undefined`, which PostCreator reads as publish-now and sends
   * the post to every selected account on the spot.
   */
  const lastMoment = useRef<Date | undefined>(initial.at);

  const chooseAt = useCallback((date: Date | undefined) => {
    if (date) {
      lastMoment.current = date;
    }

    setScheduledAt(date);
  }, []);

  const reset = useCallback((seed: ScheduleSeed) => {
    lastMoment.current = seed.at;
    setMode(seed.mode);
    setScheduledAt(seed.at);
    setAvailableSlots([]);
    setSelectedSlotMs("");
  }, []);

  const onModeChange = useCallback(
    (value: string) => {
      const next = value as PostMode;

      setMode(next);

      if (next === "draft" || next === "publish") {
        setScheduledAt(undefined);
      }

      // Back to where it was pointed, so the picker is never empty on arrival.
      if (next === "schedule") {
        setScheduledAt(lastMoment.current ?? new Date());
      }

      // The fetched list stays: the When list shows the next slot whichever
      // mode is on. Only the pick goes with the mode.
      if (next !== "slot") {
        setSelectedSlotMs("");

        return;
      }

      $fetch<{ data: AvailableSlot[] }>(`/spaces/${spaceId}/queue`)
        .then((json) => {
          setAvailableSlots(json.data);
          setSelectedSlotMs(json.data.length > 0 ? String(json.data[0].timestamp_ms) : "");
        })
        .catch((e) => {
          return console.error("Failed to fetch queue", e);
        });
    },
    [spaceId],
  );

  /**
   * Fetch the queue without switching to it — so the When list can name the
   * next slot before the writer has chosen slot mode.
   */
  const loadSlots = useCallback(() => {
    $fetch<{ data: AvailableSlot[] }>(`/spaces/${spaceId}/queue`)
      .then((json) => {
        return setAvailableSlots(json.data);
      })
      .catch((e) => {
        return console.error("Failed to fetch queue", e);
      });
  }, [spaceId]);

  /** The timestamp the post is aimed at, or undefined for draft and publish-now. */
  const computeAt = useCallback((): number | undefined => {
    if (mode === "schedule" && scheduledAt) {
      return scheduledAt.getTime();
    }

    if (mode === "slot" && selectedSlotMs) {
      return parseInt(selectedSlotMs);
    }

    return undefined;
  }, [mode, scheduledAt, selectedSlotMs]);

  /**
   * Why this schedule cannot be submitted as it stands, if it cannot.
   *
   * `computeAt` answers `undefined` for four different situations — draft,
   * publish-now, and the two ways of choosing a moment without choosing one —
   * and the server cannot tell them apart: a missing `at` on a non-draft is
   * publish-now by definition. So the refusal has to be made here, before the
   * payload is built, or an unanswered "when" silently becomes "right now".
   */
  const issue = useMemo((): string | null => {
    if (mode === "schedule" && !scheduledAt) {
      return "Pick a date and time for this post, or choose Publish Now.";
    }

    if (mode === "slot" && !selectedSlotMs) {
      return availableSlots.length === 0
        ? "There are no posting times to slot this into. Add them in Settings, or pick another option."
        : "Pick one of the available slots, or choose another option.";
    }

    return null;
  }, [mode, scheduledAt, selectedSlotMs, availableSlots.length]);

  return {
    mode,
    scheduledAt,
    setScheduledAt: chooseAt,
    issue,
    availableSlots,
    selectedSlotMs,
    setSelectedSlotMs,
    onModeChange,
    loadSlots,
    computeAt,
    reset,
  };
}
