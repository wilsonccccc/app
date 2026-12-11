import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import { exportApiSpec } from "./api-spec.mjs";

// Builds the app image from this checkout, for self-hosters running changed code.
// Invoked with Node's --env-file=.env so the API contract carries your APP_URL.
// Then set ZILFU_IMAGE=zilfu/app and ZILFU_VERSION=local in .env.
exportApiSpec();
execFileSync(
  "docker",
  ["build", "--file", "app/Dockerfile", "--target", "runtime", "--tag", "zilfu/app:local", "."],
  { cwd: fileURLToPath(new URL("../", import.meta.url)), stdio: "inherit" },
);
