import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import { exportApiSpec } from "./api-spec.mjs";

// Invoked with Node's --env-file=app/.env.production so the exported URL and
// Docker Compose use the same configuration. The exporter isolates its database.
exportApiSpec();
execFileSync(
  "docker",
  ["compose", "--env-file", "app/.env.production", "build", "app", "landing", "postgres"],
  { cwd: fileURLToPath(new URL("../", import.meta.url)), stdio: "inherit" },
);
