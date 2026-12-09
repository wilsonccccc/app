import { resolveClient, type ResolveOptions } from "../client";
import { printError } from "../output";

/**
 * Global flags spread into every leaf command's `args`. Defined `as const` so
 * citty keeps the literal `type` values; values are read loosely via the
 * helpers below, so we don't depend on citty's arg-type inference.
 */
export const globalArgs = {
  token: {
    type: "string",
    description: "API token (overrides ZILFU_TOKEN and stored config)",
  },
  "base-url": {
    type: "string",
    description: "API base URL (overrides ZILFU_BASE_URL and stored config)",
  },
  json: {
    type: "boolean",
    description: "Output raw JSON instead of a table",
  },
} as const;

type Args = Record<string, unknown>;

function readString(value: unknown): string | undefined {
  return typeof value === "string" && value.length > 0 ? value : undefined;
}

/** Builds an authenticated SDK client from a command's parsed args. */
export function clientFor(args: Args, opts?: ResolveOptions) {
  return resolveClient(
    { token: readString(args["token"]), baseUrl: readString(args["base-url"]) },
    opts,
  );
}

export function wantsJson(args: Args): boolean {
  return args["json"] === true;
}

/** Coerces an argument to a positive integer resource id. */
export function toId(value: unknown, label: string): number {
  const id = Number(value);

  if (!Number.isInteger(id) || id <= 0) {
    throw new Error(`Invalid ${label} id: ${String(value)}`);
  }

  return id;
}

/** Coerces a `--space` argument to a positive integer space id. */
export function toSpaceId(value: unknown): number {
  return toId(value, "space");
}

/**
 * Normalises a repeatable flag to a list. mri collects a flag passed more than
 * once into an array and leaves a single use as a bare string, so both shapes
 * reach us for the same argument.
 */
export function toList(value: unknown): string[] {
  if (value === undefined || value === null) {
    return [];
  }

  const values = Array.isArray(value) ? value : [value];

  return values
    .map((entry) => {
      return String(entry);
    })
    .filter((entry) => {
      return entry.length > 0;
    });
}

/**
 * Parses `--at` into the epoch milliseconds the API expects. Accepts epoch
 * milliseconds directly or anything `Date` can parse, so both `1784311200000`
 * and `2026-08-14T18:00:00Z` work.
 */
export function toEpochMs(value: unknown): number {
  const raw = String(value);

  if (/^\d+$/.test(raw)) {
    return Number(raw);
  }

  const parsed = Date.parse(raw);

  if (Number.isNaN(parsed)) {
    throw new Error(
      `Invalid --at value: ${raw}\n` +
        "Pass epoch milliseconds or an ISO 8601 timestamp, e.g. 2026-08-14T18:00:00Z.",
    );
  }

  return parsed;
}

/**
 * Validates a `--from`/`--to` window bound. The API takes a date string and
 * clamps the window itself, so this only rejects input that is not a date at
 * all — matching AnalyticsReportRequest, which does the same server-side.
 */
export function toDate(value: unknown, flag: string): string {
  const raw = String(value);

  if (Number.isNaN(Date.parse(raw))) {
    throw new Error(`Invalid --${flag} value: ${raw}\nPass a date, for example 2026-07-01.`);
  }

  return raw;
}

const DAY_NUMBERS: Record<string, number> = {
  mon: 1,
  tue: 2,
  wed: 3,
  thu: 4,
  fri: 5,
  sat: 6,
  sun: 7,
};

/**
 * Parses `--days` into the ISO-8601 day numbers the API stores, where 1 is
 * Monday and 7 is Sunday (QueueController offsets from startOfWeek(MONDAY)).
 * Accepts names or numbers, comma-separated or repeated, and de-duplicates —
 * the endpoint upserts per day, so a repeat is harmless but noisy.
 */
export function toDaysOfWeek(value: unknown): number[] {
  const tokens = toList(value).flatMap((entry) => {
    return entry.split(",");
  });

  const days = new Set<number>();

  for (const token of tokens) {
    const raw = token.trim().toLowerCase();

    if (raw.length === 0) {
      continue;
    }

    const day = /^\d+$/.test(raw) ? Number(raw) : DAY_NUMBERS[raw.slice(0, 3)];

    if (day === undefined || !Number.isInteger(day) || day < 1 || day > 7) {
      throw new Error(
        `Invalid day: ${token.trim()}\n` +
          "Use 1-7 (1 = Monday, 7 = Sunday) or names like mon,wed,fri.",
      );
    }

    days.add(day);
  }

  if (days.size === 0) {
    throw new Error("Pass at least one day via --days.");
  }

  return [...days].toSorted((a, b) => {
    return a - b;
  });
}

/**
 * Reads a boolean flag as a tri-state. citty defaults declared booleans to
 * false, which would send `false` for every platform toggle the caller never
 * mentioned; the raw argv is the only place the difference between "absent"
 * and "explicitly --no-x" survives.
 */
export function toOptionalBool(args: Args, name: string, rawArgs: string[]): boolean | undefined {
  const mentioned = rawArgs.some((arg) => {
    return arg === `--${name}` || arg === `--no-${name}` || arg.startsWith(`--${name}=`);
  });

  return mentioned ? args[name] === true : undefined;
}

/** Runs a command body, routing any thrown error through `printError`. */
export async function guard(fn: () => Promise<void> | void): Promise<void> {
  try {
    await fn();
  } catch (error) {
    printError(error);
  }
}
