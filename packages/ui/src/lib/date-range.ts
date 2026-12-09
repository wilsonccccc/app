/** Today, as the requested timezone sees it. */
export function todayIn(timezone: string): string {
  return new Intl.DateTimeFormat("en-CA", { timeZone: timezone }).format(new Date());
}

/** Calendar arithmetic in UTC keeps the browser's timezone and DST out of date-only values. */
export function shiftDays(day: string, delta: number): string {
  const date = new Date(`${day}T00:00:00Z`);

  date.setUTCDate(date.getUTCDate() + delta);

  return date.toISOString().slice(0, 10);
}

/** An inclusive rolling window ending today in the requested timezone. */
export function presetRange(days: number, timezone: string): { from: string; to: string } {
  const to = todayIn(timezone);

  return { from: shiftDays(to, -(days - 1)), to };
}

/** An inclusive rolling window starting today in the requested timezone. */
export function upcomingRange(days: number, timezone: string): { from: string; to: string } {
  const from = todayIn(timezone);

  return { from, to: shiftDays(from, days - 1) };
}

/** A `YYYY-MM-DD` as the local midnight `react-day-picker` selects in. */
export function parseDay(day: string): Date {
  return new Date(`${day}T00:00:00`);
}

/** The current Monday-first calendar week through today. */
export function weekToDate(timezone: string): { from: string; to: string } {
  const to = todayIn(timezone);
  const weekday = new Date(`${to}T00:00:00Z`).getUTCDay();

  return { from: shiftDays(to, -((weekday + 6) % 7)), to };
}

/** The current calendar month through today. */
export function monthToDate(timezone: string): { from: string; to: string } {
  const to = todayIn(timezone);

  return { from: `${to.slice(0, 7)}-01`, to };
}
