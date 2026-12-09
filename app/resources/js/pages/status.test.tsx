// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import { beforeEach, expect, it, vi } from "vitest";
import type { PlatformProviderStatus } from "@/shared/types";
import { usePoll } from "@/test/inertia";
import Status from "./status";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

const providers: PlatformProviderStatus[] = [
  {
    id: "meta",
    name: "Meta",
    status: "degraded",
    status_url: "https://metastatus.com/graph-api",
    platforms: ["Threads", "Instagram", "Facebook"],
    notices: [],
    checked_at: "2026-09-10T12:00:00+00:00",
  },
  {
    id: "pinterest",
    name: "Pinterest",
    status: "operational",
    status_url: "https://www.pintereststatus.com/",
    platforms: ["Pinterest"],
    notices: [],
    checked_at: "2026-09-10T12:01:00+00:00",
  },
  {
    id: "linkedin",
    name: "LinkedIn",
    status: "unknown",
    status_url: "https://www.linkedin-apistatus.com/",
    platforms: ["LinkedIn"],
    notices: [],
    checked_at: null,
  },
  {
    id: "x",
    name: "X",
    status: "operational",
    status_url: "https://developer.x.com/status",
    platforms: ["X"],
    notices: ["Media uploads telemetry is degraded."],
    checked_at: "2026-09-10T12:02:00+00:00",
  },
];

beforeEach(() => {
  usePoll.mockClear();
});

it("shows the cached provider data and refreshes it in place", () => {
  render(<Status providers={providers} />);

  expect(
    screen.getByRole("heading", { name: "A provider incident is affecting publishing" }),
  ).toBeInTheDocument();
  expect(screen.getByText("Threads, Instagram, Facebook")).toBeInTheDocument();
  expect(screen.getByText("Provider disruption")).toBeInTheDocument();
  expect(screen.getAllByText("Operational")).toHaveLength(2);
  expect(screen.getByText("Status unavailable")).toBeInTheDocument();
  expect(screen.getByText("Awaiting a fresh check")).toBeInTheDocument();
  expect(screen.getByText("Media uploads telemetry is degraded.")).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Open Meta status page" })).toHaveAttribute(
    "href",
    "https://metastatus.com/graph-api",
  );
  expect(usePoll).toHaveBeenCalledWith(60_000, { only: ["providers"] });
});

it("keeps endpoint telemetry informational when X declares itself operational", () => {
  render(
    <Status
      providers={providers.filter((provider) => {
        return provider.id === "x";
      })}
    />,
  );

  expect(
    screen.getByRole("heading", { name: "All monitored APIs are operational" }),
  ).toBeInTheDocument();
  expect(screen.getByText("Media uploads telemetry is degraded.")).toBeInTheDocument();
  expect(screen.queryByText("Provider disruption")).not.toBeInTheDocument();
});
