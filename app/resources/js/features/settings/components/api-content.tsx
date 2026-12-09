import { cn } from "@/shared/lib/utils";
import type { ApiKey, Token } from "../types";
import { useApiKey } from "../use-cases/use-api-key";
import { AdditionalTokens } from "./additional-tokens";
import { ApiKeyCard } from "./api-key-card";
import { RestApiCard } from "./rest-api-card";
import { SdkCard } from "./sdk-card";

export interface ApiContentProps {
  apiKey: ApiKey | null;
  tokens: Token[];
  apiUrl: string;
  embedded?: boolean;
}

/**
 * The API surface: the same key as the agents section — one credential covers
 * the REST API, MCP and the CLI — then the two ways to call it, and the extra
 * tokens for the machines you want to revoke one at a time.
 */
export function ApiContent({ apiKey, tokens, apiUrl, embedded = false }: ApiContentProps) {
  const key = useApiKey(apiKey);

  return (
    <div
      className={cn("flex flex-col gap-6 pb-12", !embedded && "mx-auto max-w-2xl pt-4 md:pt-12")}
    >
      <ApiKeyCard apiKey={key} />

      <RestApiCard apiUrl={apiUrl} apiKey={key} />

      <SdkCard apiUrl={apiUrl} />

      <AdditionalTokens tokens={tokens} />

      <p className="text-xs text-muted-foreground">
        Rate limits, webhook events and the rest are documented at{" "}
        <a
          href="https://zilfu.app/docs/api-quickstart"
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
