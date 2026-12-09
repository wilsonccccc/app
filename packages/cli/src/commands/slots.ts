import { ZilfuApiError, type SlotResource } from "@zilfu/sdk";
import { defineCommand } from "citty";
import { print } from "../output";
import {
  clientFor,
  globalArgs,
  guard,
  toDaysOfWeek,
  toId,
  toList,
  toSpaceId,
  wantsJson,
} from "./_shared";

const DAY_LABELS = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];

/** Day names `--days` accepts, matched whole rather than by prefix. */
const DAY_NAMES = new Set([
  "mon",
  "monday",
  "tue",
  "tuesday",
  "wed",
  "wednesday",
  "thu",
  "thursday",
  "fri",
  "friday",
  "sat",
  "saturday",
  "sun",
  "sunday",
]);

/** Renders the API's ISO-8601 day number (1 = Monday) as a short name. */
function dayLabel(day: number): string {
  return DAY_LABELS[day - 1] ?? String(day);
}

/**
 * Collects every occurrence of a repeatable flag from raw argv. citty parses
 * options through node:util's `parseArgs` without `multiple: true`, so a flag
 * passed twice arrives in `args` as the *last* value only — `--days mon --days
 * wed` would silently schedule Wednesday alone. Raw argv is the only place the
 * earlier values survive, the same trick `toOptionalBool` uses. Falls back to
 * the parsed value when the flag never appears in this form.
 */
function collectRepeated(name: string, rawArgs: string[], fallback: unknown): unknown {
  const flag = `--${name}`;
  const inline = `${flag}=`;
  const values: string[] = [];

  for (let i = 0; i < rawArgs.length; i += 1) {
    const arg = rawArgs[i]!;

    if (arg === "--") {
      break;
    }

    if (arg === flag) {
      const next = rawArgs[i + 1];

      if (next !== undefined && !next.startsWith("-")) {
        values.push(next);
        i += 1;
      }

      continue;
    }

    if (arg.startsWith(inline)) {
      values.push(arg.slice(inline.length));
    }
  }

  return values.length > 0 ? values : fallback;
}

/**
 * Parses `--days` into the ISO-8601 day numbers the API stores. `toDaysOfWeek`
 * resolves names from their first three characters, so a typo like `monkey`
 * would quietly become Monday and write a real slot; reject anything that is
 * not a number or a whole day name first, then let the shared helper do the
 * conversion, de-duplication and sorting.
 */
function toDayNumbers(value: unknown): number[] {
  const tokens = toList(value)
    .flatMap((entry) => {
      return entry.split(",");
    })
    .map((token) => {
      return token.trim();
    })
    .filter((token) => {
      return token.length > 0;
    });

  for (const token of tokens) {
    const raw = token.toLowerCase();

    if (!/^\d+$/.test(raw) && !DAY_NAMES.has(raw)) {
      throw new Error(
        `Invalid day: ${token}\nUse 1-7 (1 = Monday, 7 = Sunday) or names like mon,wed,fri.`,
      );
    }
  }

  return toDaysOfWeek(tokens);
}

/**
 * Normalises `--time` to the `HH:MM` the API stores. The endpoint only checks
 * the shape (`/^\d{2}:\d{2}$/`), so `9:00` 422s while nonsense like `99:99`
 * would be accepted and stored verbatim — both are worth catching here. Seconds
 * are tolerated only when zero, since a slot has minute granularity.
 */
function toTime(value: unknown): string {
  const raw = String(value ?? "").trim();
  const match = /^(\d{1,2}):(\d{2})(?::(\d{2}))?$/.exec(raw);
  const hour = Number(match?.[1]);
  const minute = Number(match?.[2]);

  if (!match || (match[3] !== undefined && match[3] !== "00") || hour > 23 || minute > 59) {
    throw new Error(
      `Invalid --time value: ${raw}\n` +
        "Pass a 24-hour time as HH:MM, for example 09:00 or 17:30.",
    );
  }

  return `${String(hour).padStart(2, "0")}:${String(minute).padStart(2, "0")}`;
}

/**
 * Two different 403s reach the slot writes and they call for different
 * remedies: the workspace write check rejects a read-only member before any
 * policy runs, while the policy itself only admits owners and managers. Print
 * the matching hint to stderr — `--json` output on stdout stays pipeable — and
 * rethrow the original error so `printError` still receives the typed
 * `ZilfuApiError` with its status, body and any validation map.
 */
function rethrowWithSlotHint(error: unknown): never {
  if (error instanceof ZilfuApiError && error.status === 403) {
    const hint = /^you have read-only access/i.test(error.message)
      ? "Hint: this token has read-only access to the workspace, and slot changes need the owner or manager role."
      : "Hint: adding or removing slots needs the owner or manager role.";

    process.stderr.write(`${hint}\n`);
  }

  throw error;
}

/** Table rows for slots; `--json` keeps the raw numeric `day_of_week`. */
function slotRows(slots: SlotResource[]): Array<Record<string, unknown>> {
  return slots.map((slot) => {
    return {
      id: slot.id,
      day: dayLabel(slot.day_of_week),
      time: slot.time,
    };
  });
}

const SLOT_COLUMNS = ["id", "day", "time"];

const list = defineCommand({
  meta: { name: "list", description: "List the posting slots in a space" },
  args: {
    ...globalArgs,
    space: { type: "string", required: true, description: "The space id" },
  },
  run: ({ args }) => {
    return guard(async () => {
      const space = toSpaceId(args["space"]);
      const api = clientFor(args);
      const res = await api.slots.list({ path: { space } });
      const slots: SlotResource[] = res.data?.data ?? [];

      if (wantsJson(args)) {
        print(slots, { json: true });

        return;
      }

      print(slotRows(slots), { columns: SLOT_COLUMNS });
    });
  },
});

const create = defineCommand({
  meta: {
    name: "create",
    description: "Add a posting slot at one time on one or more days (an existing day is a no-op)",
  },
  args: {
    ...globalArgs,
    space: { type: "string", required: true, description: "The space id" },
    days: {
      type: "string",
      required: true,
      description:
        "Days for this slot — mon,wed,fri or 1,3,5 (1 = Monday, 7 = Sunday); comma-separated or repeatable",
    },
    time: {
      type: "string",
      required: true,
      description: "Time of day in the organization's timezone, as HH:MM (e.g. 09:00)",
    },
  },
  run: ({ args, rawArgs }) => {
    return guard(async () => {
      const space = toSpaceId(args["space"]);
      const days_of_week = toDayNumbers(collectRepeated("days", rawArgs, args["days"]));
      const time = toTime(args["time"]);

      const api = clientFor(args);

      const res = await api.slots
        .create({ path: { space }, body: { days_of_week, time } })
        .catch(rethrowWithSlotHint);

      // The spec types this response as an open map because the controller
      // returns an Inertia-or-JSON union; at runtime it is a 201 carrying one
      // resource per requested day — existing slots included, since the
      // endpoint upserts rather than duplicating.
      const slots = (res.data as { data?: SlotResource[] } | undefined)?.data ?? [];

      if (wantsJson(args)) {
        print(slots, { json: true });

        return;
      }

      print(slotRows(slots), { columns: SLOT_COLUMNS });
    });
  },
});

const del = defineCommand({
  meta: {
    name: "delete",
    description: "Remove a posting slot (ids come from `slots list`)",
  },
  args: {
    ...globalArgs,
    space: { type: "string", required: true, description: "The space id" },
    slot: { type: "string", required: true, description: "The slot id" },
  },
  run: ({ args }) => {
    return guard(async () => {
      const space = toSpaceId(args["space"]);
      const slot = toId(args["slot"], "slot");
      const api = clientFor(args);

      // 204, so there is no body to read — success is the absence of a throw.
      await api.slots.delete({ path: { space, slot } }).catch(rethrowWithSlotHint);

      if (wantsJson(args)) {
        print({ deleted: true, id: slot }, { json: true });

        return;
      }

      process.stdout.write(`Deleted slot ${slot}.\n`);
    });
  },
});

export const slots = defineCommand({
  meta: {
    name: "slots",
    description: "Manage a space's recurring posting schedule",
  },
  subCommands: { list, create, delete: del },
});
