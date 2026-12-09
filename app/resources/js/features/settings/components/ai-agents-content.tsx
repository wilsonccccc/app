import { cn } from "@/shared/lib/utils";
import type { ApiKey } from "../types";
import { useApiKey } from "../use-cases/use-api-key";
import { AgentSetupCard } from "./agent-setup-card";
import { ApiKeyCard } from "./api-key-card";
import { CliSetupCard } from "./cli-setup-card";
import { ConnectorSetupCard } from "./connector-setup-card";

export interface AiAgentsContentProps {
  apiKey: ApiKey | null;
  mcpUrl: string;
  embedded?: boolean;
}

/**
 * MCP and the CLI: the two ways something other than a browser drives the
 * queue.
 *
 * Claude leads because it is the only one that needs nothing — it signs in
 * through OAuth rather than carrying a key. Everything under it does need the
 * key, so the key card comes next and every snippet below is signed with it.
 */
export function AiAgentsContent({ apiKey, mcpUrl, embedded = false }: AiAgentsContentProps) {
  const key = useApiKey(apiKey);

  return (
    <div
      className={cn("flex flex-col gap-6 pb-12", !embedded && "mx-auto max-w-2xl pt-4 md:pt-12")}
    >
      <ConnectorSetupCard mcpUrl={mcpUrl} />

      <ApiKeyCard apiKey={key} />

      <AgentSetupCard mcpUrl={mcpUrl} apiKey={key} />

      <CliSetupCard apiKey={key} />

      <p className="text-xs text-muted-foreground">
        Every tool an agent can call is listed at{" "}
        <a
          href="https://zilfu.app/docs/mcp-tools"
          target="_blank"
          rel="noreferrer"
          className="font-medium text-foreground underline underline-offset-4"
        >
          zilfu.app/docs
        </a>
        .
      </p>
    </div>
  );
}
