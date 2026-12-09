import { telemetry } from "./telemetry";

/** Fire-and-forget product events; the shared tracker loads PostHog lazily. */
export function capture(name: string, properties?: Record<string, unknown>): void {
  telemetry.capture(name, properties);
}
