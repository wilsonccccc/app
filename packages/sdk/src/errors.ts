export interface ZilfuApiErrorInit {
  status: number;
  statusText?: string;
  url?: string;
  body?: unknown;
}

export class ZilfuApiError extends Error {
  public readonly status: number;
  public readonly statusText: string | undefined;
  public readonly url: string | undefined;
  public readonly body: unknown;
  public readonly errors: Record<string, string[]> | undefined;

  constructor(init: ZilfuApiErrorInit) {
    const message = extractMessage(init);

    super(message);
    this.name = "ZilfuApiError";
    this.status = init.status;
    this.statusText = init.statusText;
    this.url = init.url;
    this.body = init.body;
    this.errors = extractValidationErrors(init.body);
  }
}

function extractMessage(init: ZilfuApiErrorInit): string {
  const body = init.body;

  if (body && typeof body === "object" && "message" in body) {
    const m = (body as { message: unknown }).message;

    if (typeof m === "string" && m.length > 0) {
      return m;
    }
  }

  return `Zilfu API ${init.status}${init.statusText ? ` ${init.statusText}` : ""}`;
}

function extractValidationErrors(body: unknown): Record<string, string[]> | undefined {
  if (!body || typeof body !== "object" || !("errors" in body)) {
    return undefined;
  }

  const errors = (body as { errors: unknown }).errors;

  if (!errors || typeof errors !== "object") {
    return undefined;
  }

  return errors as Record<string, string[]>;
}
