import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@zilfu/ui/card";
import { CopyBlock } from "./copy-block";

const INSTALL = "npm install @zilfu/sdk";

/**
 * The key is read from the environment here rather than pasted in, which is
 * the opposite of the terminal snippets: this one is going into a file that
 * may well be committed.
 */
const usage = (apiUrl: string) => {
  return `import { createZilfuClient } from "@zilfu/sdk";\n\nconst zilfu = createZilfuClient({\n  baseUrl: "${apiUrl}",\n  token: process.env.ZILFU_TOKEN!,\n});\n\nconst spaces = await zilfu.spaces.list();`;
};

export function SdkCard({ apiUrl }: { apiUrl: string }) {
  return (
    <Card>
      <CardHeader>
        <CardTitle>TypeScript SDK</CardTitle>
        <CardDescription>
          @zilfu/sdk is generated from the same OpenAPI document as the reference and republished
          whenever it changes, so a current version matches the current endpoints.
        </CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-4">
        <div className="flex flex-col gap-1.5">
          <span className="text-xs text-muted-foreground">Install it.</span>
          <CopyBlock label="Install" value={INSTALL} />
        </div>

        <div className="flex flex-col gap-1.5">
          <span className="text-xs text-muted-foreground">
            Then point it at your key from the environment.
          </span>
          <CopyBlock label="SDK example" value={usage(apiUrl)} />
        </div>

        <p className="text-xs text-muted-foreground">
          Types, options and every method are on{" "}
          <a
            href="https://www.npmjs.com/package/@zilfu/sdk"
            target="_blank"
            rel="noreferrer"
            className="font-medium text-foreground underline underline-offset-4"
          >
            npm
          </a>
          .
        </p>
      </CardContent>
    </Card>
  );
}
