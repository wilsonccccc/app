import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@zilfu/ui/card";
import type { ApiKeyState } from "../use-cases/use-api-key";
import { CopyBlock } from "./copy-block";

/** Quoted: the key carries a `|`, which an unquoted shell reads as a pipe. */
const command = (key: string) => {
  return `npx @zilfu/cli login --token "${key}"`;
};

/**
 * The CLI is not an MCP client, so it sits outside the picker — but it takes
 * the same key, which is the whole point worth making here.
 */
export function CliSetupCard({ apiKey }: { apiKey: ApiKeyState }) {
  return (
    <Card>
      <CardHeader>
        <CardTitle>Command line</CardTitle>
        <CardDescription>
          The Zilfu CLI signs in with the same key. It lists spaces, accounts, posts and analytics,
          and creates posts, media and slots.
        </CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-4">
        <CopyBlock
          label="CLI"
          value={command(apiKey.display)}
          onCopy={() => {
            return apiKey.copy(command);
          }}
        />
        <p className="text-xs text-muted-foreground">
          Not installed yet?{" "}
          <a
            href="https://zilfu.app/docs/cli-getting-started"
            target="_blank"
            rel="noreferrer"
            className="font-medium text-foreground underline underline-offset-4"
          >
            Install and authenticate
          </a>
          .
        </p>
      </CardContent>
    </Card>
  );
}
