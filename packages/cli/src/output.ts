import { ZilfuApiError } from "@zilfu/sdk";

export interface PrintOptions {
  /** Print pretty JSON instead of a human-readable table/record. */
  json?: boolean;
  /** Column order for array output. Inferred from the first row when omitted. */
  columns?: string[];
}

function formatCell(value: unknown): string {
  if (value === null || value === undefined) {
    return "";
  }

  if (typeof value === "object") {
    return JSON.stringify(value);
  }

  return String(value);
}

function inferColumns(rows: Array<Record<string, unknown>>): string[] {
  const first = rows[0] ?? {};

  return Object.keys(first).filter((key) => {
    const value = first[key];

    return value === null || typeof value !== "object";
  });
}

function printTable(rows: Array<Record<string, unknown>>, columns?: string[]): void {
  if (rows.length === 0) {
    process.stdout.write("No results.\n");

    return;
  }

  const cols = columns ?? inferColumns(rows);

  const widths = cols.map((col) => {
    return Math.max(
      col.length,
      ...rows.map((row) => {
        return formatCell(row[col]).length;
      }),
    );
  });

  const line = (cells: string[]): string => {
    return `${cells
      .map((cell, i) => {
        return cell.padEnd(widths[i]!);
      })
      .join("  ")
      .replace(/\s+$/, "")}\n`;
  };

  process.stdout.write(line(cols));
  process.stdout.write(
    line(
      cols.map((_, i) => {
        return "-".repeat(widths[i]!);
      }),
    ),
  );
  for (const row of rows) {
    process.stdout.write(
      line(
        cols.map((col) => {
          return formatCell(row[col]);
        }),
      ),
    );
  }
}

function printRecord(record: Record<string, unknown>): void {
  const keys = Object.keys(record);

  if (keys.length === 0) {
    process.stdout.write("(empty)\n");

    return;
  }

  const width = Math.max(
    ...keys.map((key) => {
      return key.length;
    }),
  );

  for (const key of keys) {
    process.stdout.write(`${key.padEnd(width)}  ${formatCell(record[key])}\n`);
  }
}

/** Renders command output as JSON (`--json`) or a human-readable view. */
export function print(data: unknown, opts: PrintOptions = {}): void {
  if (opts.json) {
    process.stdout.write(`${JSON.stringify(data, null, 2)}\n`);

    return;
  }

  if (Array.isArray(data)) {
    printTable(data as Array<Record<string, unknown>>, opts.columns);

    return;
  }

  if (data && typeof data === "object") {
    printRecord(data as Record<string, unknown>);

    return;
  }

  process.stdout.write(`${formatCell(data)}\n`);
}

/** Prints an error to stderr (with Laravel validation details) and exits 1. */
export function printError(error: unknown): never {
  if (error instanceof ZilfuApiError) {
    process.stderr.write(`Error ${error.status}: ${error.message}\n`);
    if (error.errors) {
      for (const [field, messages] of Object.entries(error.errors)) {
        for (const message of messages) {
          process.stderr.write(`  - ${field}: ${message}\n`);
        }
      }
    }
  } else if (error instanceof Error) {
    process.stderr.write(`${error.message}\n`);
  } else {
    process.stderr.write(`${String(error)}\n`);
  }

  return process.exit(1);
}
