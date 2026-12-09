import { Button } from "@zilfu/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@zilfu/ui/card";
import { CheckIcon, CopyIcon, EyeIcon, EyeOffIcon, RefreshCwIcon } from "lucide-react";
import { useState } from "react";
import { formatDateTime } from "@/shared/lib/dates";
import type { ApiKeyState } from "../use-cases/use-api-key";

/**
 * The key itself. It is the first thing on the screen because it is the only
 * thing most people came for — the API, MCP and the CLI all take this one
 * string, and there is nothing to create before using them.
 */
export function ApiKeyCard({ apiKey }: { apiKey: ApiKeyState }) {
  const [copied, setCopied] = useState(false);

  const onCopy = async () => {
    if (await apiKey.copy()) {
      setCopied(true);
      setTimeout(() => {
        return setCopied(false);
      }, 2000);
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle>Your API key</CardTitle>
        <CardDescription>
          One key for the REST API, MCP, and the CLI. It can do whatever you can do — no more.
        </CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-3">
        <pre
          className="overflow-x-auto rounded-lg border border-input bg-muted/40 px-3 py-2.5 font-mono text-xs leading-relaxed"
          data-testid="api-key-value"
        >
          <code>{apiKey.display}</code>
        </pre>
        <div className="flex flex-wrap items-center gap-2">
          <Button type="button" variant="outline" size="sm" onClick={apiKey.toggle}>
            {apiKey.revealed ? <EyeOffIcon /> : <EyeIcon />}
            {apiKey.revealed ? "Hide" : "Reveal"}
          </Button>
          <Button type="button" variant="outline" size="sm" onClick={onCopy}>
            {copied ? <CheckIcon /> : <CopyIcon />}
            {copied ? "Copied!" : "Copy"}
          </Button>
          <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={apiKey.busy}
            onClick={apiKey.rotate}
          >
            <RefreshCwIcon />
            Rotate
          </Button>
        </div>
        {apiKey.key ? (
          <p className="text-xs text-muted-foreground">
            Created {formatDateTime(apiKey.key.created_at)}
            {apiKey.key.last_used_at
              ? ` · Last used ${formatDateTime(apiKey.key.last_used_at)}`
              : " · Never used"}
          </p>
        ) : (
          /** No key on record — reading one mints it, so Reveal is the way in. */
          <p className="text-xs text-muted-foreground">No key yet. Reveal or copy to create one.</p>
        )}
      </CardContent>
    </Card>
  );
}
