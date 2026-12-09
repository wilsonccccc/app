import { createZilfuClient, type ZilfuClient } from "@zilfu/sdk";
import { readConfig } from "./config";

/** Raised when a command needs auth but no token could be resolved. */
export class MissingTokenError extends Error {
  constructor() {
    super(
      "No API token found.\n" +
        "Run `zilfu login`, set ZILFU_TOKEN, or pass --token <token>.\n" +
        "Copy your API key from Settings → REST APIs.",
    );
    this.name = "MissingTokenError";
  }
}

export interface GlobalFlags {
  token?: string;
  baseUrl?: string;
}

export interface ResolveOptions {
  /** When false, build a client even without a token (e.g. `health`). */
  requireToken?: boolean;
}

/** Token precedence: explicit flag → env → stored config. */
export function resolveToken(flags: GlobalFlags): string | undefined {
  return flags.token ?? process.env.ZILFU_TOKEN ?? readConfig().token;
}

/** Base-URL precedence: flag → env → config (SDK default if all unset). */
export function resolveBaseUrl(flags: GlobalFlags): string | undefined {
  return flags.baseUrl ?? process.env.ZILFU_BASE_URL ?? readConfig().baseUrl;
}

export function resolveClient(flags: GlobalFlags, opts: ResolveOptions = {}): ZilfuClient {
  const token = resolveToken(flags);

  if (!token && opts.requireToken !== false) {
    throw new MissingTokenError();
  }

  return createZilfuClient({
    token: token ?? "",
    baseUrl: resolveBaseUrl(flags),
    headers: { "X-Zilfu-Client": "cli" },
  });
}
