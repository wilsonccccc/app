import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@zilfu/ui/card";
import { CopyBlock } from "./copy-block";

/**
 * Claude connects by signing in, not by carrying a key.
 *
 * It is the one client here that speaks OAuth: pasting the endpoint into
 * Claude sends the person through Zilfu's own approval screen, and the token
 * that comes back belongs to that browser rather than to a string they copied.
 * So this card deliberately shows no key — the setup card below is for the
 * clients that still need one.
 */
export function ConnectorSetupCard({ mcpUrl }: { mcpUrl: string }) {
  return (
    <Card>
      <CardHeader>
        <CardTitle>Add Zilfu to Claude</CardTitle>
        <CardDescription>
          Claude connects to Zilfu as a connector. You approve it once in the browser — no key to
          copy, and you can revoke it from Claude at any time.
        </CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-4">
        <div className="flex flex-col gap-1.5">
          <span className="text-xs font-medium text-muted-foreground">MCP endpoint</span>
          {/* Labelled apart from the identical block on the setup card below —
              two copy buttons reading "Copy MCP endpoint" on one page leaves a
              screen reader no way to tell which is which. */}
          <CopyBlock label="MCP endpoint for Claude" value={mcpUrl} />
        </div>

        <ol className="flex list-decimal flex-col gap-1.5 pl-4 text-xs text-muted-foreground">
          <li>In Claude, open Settings → Connectors → Add custom connector.</li>
          <li>Paste the endpoint above and add it.</li>
          <li>Click Connect, then approve on the Zilfu screen that opens.</li>
        </ol>
      </CardContent>
    </Card>
  );
}
