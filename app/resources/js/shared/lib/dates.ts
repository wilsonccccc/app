import { DateTime } from "luxon";

/** ISO datetime → locale medium date ("Jun 13, 2026"); em dash when missing. */
export function formatDate(iso: string | null | undefined): string {
  return iso ? DateTime.fromISO(iso).toLocaleString(DateTime.DATE_MED) : "—";
}

/** ISO datetime → locale medium date + time ("Jun 13, 2026, 12:00 PM"); em dash when missing. */
export function formatDateTime(iso: string | null | undefined): string {
  return iso ? DateTime.fromISO(iso).toLocaleString(DateTime.DATETIME_MED) : "—";
}

/** ISO datetime or date-only string → compact day label ("Jun 13") for chart axes and dense lists. */
export function formatShortDate(iso: string): string {
  return DateTime.fromISO(iso).toLocaleString({ month: "short", day: "numeric" });
}

/**
 * ISO datetime → "Today, 12:00 PM" / "Tomorrow, 9:00 AM" when it lands on one of
 * those two days, otherwise whatever `formatDateTime` gives; em dash when missing.
 *
 * Someone scrolling a schedule is looking for what goes out imminently, and two
 * words read faster than a date they have to compare against today's.
 */
export function formatCalendarDateTime(iso: string | null | undefined): string {
  if (!iso) {
    return "—";
  }

  const datetime = DateTime.fromISO(iso);
  const days = datetime.startOf("day").diff(DateTime.now().startOf("day"), "days").days;

  // NaN for an unparseable input, which falls through to the plain format.
  if (days !== 0 && days !== 1) {
    return formatDateTime(iso);
  }

  const day = days === 0 ? "Today" : "Tomorrow";

  return `${day}, ${datetime.toLocaleString(DateTime.TIME_SIMPLE)}`;
}

/**
 * ISO datetime → 24-hour clock time in UTC ("14:05").
 *
 * UTC on purpose, for lists bucketed by UTC day: rendering the time in the
 * reader's own zone under a UTC day heading puts an 01:00 UTC row under
 * yesterday's date showing "21:00", which reads as a bug in the grouping.
 */
export function formatUtcTime(iso: string): string {
  return DateTime.fromISO(iso, { zone: "utc" }).toFormat("HH:mm");
}

/** ISO datetime → compact date + time without the year ("Jun 13, 12:00 PM"). */
export function formatShortDateTime(iso: string): string {
  return DateTime.fromISO(iso).toLocaleString({
    month: "short",
    day: "numeric",
    hour: "numeric",
    minute: "2-digit",
  });
}

/** Compact age ("now", "45m ago", "5h ago", "3d ago"), falling back to a locale date beyond a week; empty when missing. */
export function relativeTime(iso: string | null): string {
  if (!iso) {
    return "";
  }

  const mins = Math.round(-DateTime.fromISO(iso).diffNow().as("minutes"));

  if (mins < 1) {
    return "now";
  }

  if (mins < 60) {
    return `${mins}m ago`;
  }

  const hours = Math.round(mins / 60);

  if (hours < 24) {
    return `${hours}h ago`;
  }

  const days = Math.round(hours / 24);

  if (days < 7) {
    return `${days}d ago`;
  }

  return formatDate(iso);
}
