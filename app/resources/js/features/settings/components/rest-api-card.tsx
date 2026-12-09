import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@zilfu/ui/card";
import type { ApiKeyState } from "../use-cases/use-api-key";
import { CopyBlock } from "./copy-block";

const request = (apiUrl: string, key: string) => {
  return `curl ${apiUrl}/spaces \\\n  -H "Authorization: Bearer ${key}" \\\n  -H "Accept: application/json"`;
};

/**
 * The API itself: a base URL and one request that works as pasted, so the
 * first call is a copy rather than a read of the reference.
 *
 * `/spaces` is the call to lead with — almost every other endpoint is scoped
 * to a space, so this is the one that hands you the id the rest of them need.
 */
export function RestApiCard({ apiUrl, apiKey }: { apiUrl: string; apiKey: ApiKeyState }) {
  return (
    <Card>
      <CardHeader>
        <CardTitle>REST API</CardTitle>
        <CardDescription>
          Everything the dashboard does — spaces, accounts, posts, media, slots, analytics — on
          every plan. Send the key above as a Bearer token.
        </CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-4">
        <div className="flex flex-col gap-1.5">
          <span className="text-xs font-medium text-muted-foreground">Base URL</span>
          <CopyBlock label="Base URL" value={apiUrl} />
        </div>

        <div className="flex flex-col gap-1.5">
          <span className="text-xs text-muted-foreground">Your first request.</span>
          <CopyBlock
            label="Example request"
            value={request(apiUrl, apiKey.display)}
            onCopy={() => {
              return apiKey.copy((plain) => {
                return request(apiUrl, plain);
              });
            }}
          />
        </div>

        <p className="text-xs text-muted-foreground">
          Every endpoint, with request and response shapes, is in the{" "}
          <a
            href="/docs/api"
            target="_blank"
            rel="noreferrer"
            className="font-medium text-foreground underline underline-offset-4"
          >
            API reference
          </a>
          . New to it? Start with the{" "}
          <a
            href="/docs/api-quickstart"
            target="_blank"
            rel="noreferrer"
            className="font-medium text-foreground underline underline-offset-4"
          >
            quickstart
          </a>
          .
        </p>
      </CardContent>
    </Card>
  );
}
