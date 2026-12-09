import { describe, expect, it } from "vitest";
import { isPostDraggable, isPostEditable, scheduledAtOnDay } from "./posts-calendar";

describe("scheduledAtOnDay", () => {
  it("moves the date while preserving the local publishing time", () => {
    const original = new Date(2026, 7, 20, 13, 45, 30, 125);
    const targetDay = new Date(2026, 7, 27);

    const result = scheduledAtOnDay(original.toISOString(), targetDay);

    expect(result).not.toBeNull();
    expect(result?.getFullYear()).toBe(2026);
    expect(result?.getMonth()).toBe(7);
    expect(result?.getDate()).toBe(27);
    expect(result?.getHours()).toBe(13);
    expect(result?.getMinutes()).toBe(45);
    expect(result?.getSeconds()).toBe(30);
    expect(result?.getMilliseconds()).toBe(125);
  });

  it("does not create a schedule when the post has no valid scheduled time", () => {
    expect(scheduledAtOnDay(null, new Date(2026, 7, 27))).toBeNull();
    expect(scheduledAtOnDay("not-a-date", new Date(2026, 7, 27))).toBeNull();
  });
});

describe("isPostDraggable", () => {
  // "0" is Scheduled, which EDITABLE_STATUSES allows; "1" is Published.
  const scheduled = { status: "0", scheduled_at: "2026-08-27T09:00:00Z" };
  const options = { canEdit: true, inPast: false, moving: false };

  it("lets an editable, scheduled post on a future day be moved", () => {
    expect(isPostDraggable(scheduled, options)).toBe(true);
  });

  /**
   * The day it sits on refuses every drop, so dragging it could only ever end
   * where it began.
   */
  it("refuses to pick up a post whose day has passed", () => {
    expect(isPostDraggable(scheduled, { ...options, inPast: true })).toBe(false);
  });

  it("still counts that post as editable, since opening a past post is fair", () => {
    expect(isPostEditable(scheduled, true)).toBe(true);
  });

  it("refuses a post nobody may edit, one already moving, or one with no date", () => {
    expect(isPostDraggable(scheduled, { ...options, canEdit: false })).toBe(false);
    expect(isPostDraggable(scheduled, { ...options, moving: true })).toBe(false);
    expect(isPostDraggable({ ...scheduled, scheduled_at: null }, options)).toBe(false);
  });

  it("refuses a published post, which is not editable to begin with", () => {
    expect(isPostDraggable({ ...scheduled, status: "1" }, options)).toBe(false);
    expect(isPostEditable({ status: "1" }, true)).toBe(false);
  });
});
