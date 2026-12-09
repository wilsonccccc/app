import { ZilfuApiError } from "./errors";
import { createClient, createConfig } from "./generated/client";
import { client as generatedClient } from "./generated/client.gen";
import { ZilfuApi } from "./generated/sdk.gen";

/** API URL embedded in the specification used to build this SDK. */
export const DEFAULT_API_BASE_URL = generatedClient.getConfig().baseUrl!;

export type ZilfuToken = string | (() => string | Promise<string>);
export type ZilfuFetch = typeof globalThis.fetch;

export interface CreateZilfuClientOptions {
  /** Base URL of the Zilfu API. Defaults to the URL embedded at build time. */
  baseUrl?: string;
  /** API token (string) or a function returning one (sync or async). */
  token: ZilfuToken;
  /** Custom fetch implementation, e.g. `undici.fetch` or a wrapped fetch. */
  fetch?: ZilfuFetch;
  /** Default headers merged into every request. */
  headers?: Record<string, string>;
}

export type ZilfuClient = ZilfuApi;

export function createZilfuClient(opts: CreateZilfuClientOptions): ZilfuClient {
  const client = createClient(
    createConfig({
      baseUrl: opts.baseUrl ?? DEFAULT_API_BASE_URL,
      fetch: opts.fetch,
      headers: { accept: "application/json", ...opts.headers },
      auth: opts.token,
      throwOnError: true,
    }),
  );

  client.interceptors.error.use((error, response) => {
    return new ZilfuApiError({
      status: response?.status ?? 0,
      statusText: response?.statusText,
      url: response?.url,
      body: error,
    });
  });

  return new ZilfuApi({ client });
}
