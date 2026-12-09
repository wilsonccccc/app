import { defineConfig } from "@hey-api/openapi-ts";

const RENAMES: Record<string, string> = {
  index: "list",
  store: "create",
  show: "get",
  destroy: "delete",
  avatar: "uploadAvatar",
};

function camel(s: string): string {
  return (
    RENAMES[s] ??
    s.replace(/-([a-z])/g, (_, c: string) => {
      return c.toUpperCase();
    })
  );
}

export default defineConfig({
  input: "../../openapi.json",
  output: {
    path: "./src/generated",
    postProcess: [],
  },
  plugins: [
    "@hey-api/typescript",
    "@hey-api/client-fetch",
    {
      name: "@hey-api/sdk",
      operations: {
        strategy: "single",
        containerName: "ZilfuApi",
        nesting(operation: { operationId?: string; method: string }): string[] {
          const id = operation.operationId ?? "";

          if (!id.includes(".")) {
            return [id || operation.method.toLowerCase(), "check"];
          }

          const parts = id.split(".");

          if (parts.length === 2) {
            return [parts[0]!, camel(parts[1]!)];
          }

          return [...parts.slice(0, -1), camel(parts[parts.length - 1]!)];
        },
      },
    },
  ],
});
