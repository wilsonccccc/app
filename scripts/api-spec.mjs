import { spawnSync } from "node:child_process";
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join, resolve } from "node:path";
import { fileURLToPath } from "node:url";

const root = fileURLToPath(new URL("../", import.meta.url));

function run(command, args, env) {
  const result = spawnSync(command, args, { cwd: root, env, stdio: "inherit" });

  if (result.error) {
    throw result.error;
  }

  if (result.status !== 0) {
    throw new Error(`${command} ${args.join(" ")} failed (${result.status}).`);
  }
}

export function validateApiSpec(directory = root, appUrl) {
  const raw = readFileSync(join(directory, "openapi.json"), "utf8");
  const spec = JSON.parse(raw);
  const server = spec.servers?.[0]?.url;

  if (!server || !/^https?:\/\//.test(server) || !Object.keys(spec.paths ?? {}).length) {
    throw new Error("The generated API specification must contain a server URL and API paths.");
  }

  if (appUrl && server !== `${appUrl.replace(/\/+$/, "")}/api`) {
    throw new Error(`API specification server ${server} does not match application URL ${appUrl}.`);
  }

  if (readFileSync(join(directory, "app/public/openapi.json"), "utf8") !== raw) {
    throw new Error("The root and public API specifications must be identical.");
  }

  return spec;
}

export function exportApiSpec() {
  const directory = mkdtempSync(join(tmpdir(), "zilfu-api-spec-"));
  const database = join(directory, "schema.sqlite");
  const appUrl = process.env.APP_URL || process.env.VITE_APP_URL;

  const env = {
    ...process.env,
    ...(appUrl ? { APP_URL: appUrl } : {}),
    APP_ENV: "testing",
    APP_DEBUG: "false",
    APP_CONFIG_CACHE: join(directory, "config.php"),
    APP_ROUTES_CACHE: join(directory, "routes.php"),
    // Never introspect or migrate the application's configured database.
    DB_URL: "",
    DB_CONNECTION: "sqlite",
    DB_DATABASE: database,
    CACHE_STORE: "array",
    SESSION_DRIVER: "array",
    QUEUE_CONNECTION: "sync",
    LOG_CHANNEL: "stderr",
  };

  try {
    writeFileSync(database, "");
    run("php", ["app/artisan", "migrate", "--force", "--no-interaction", "--quiet"], env);
    run("composer", ["--working-dir=app", "spec:export"], env);
    validateApiSpec(root, appUrl);
  } finally {
    rmSync(directory, { recursive: true, force: true });
  }
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  // CI and Docker reuse the artifact exported before SDK and image builds.
  // Standalone local SDK/landing builds export from the current Laravel source.
  if (process.argv.includes("--ensure") && process.env.API_SPEC_PREGENERATED === "1") {
    validateApiSpec(root, process.env.APP_URL || process.env.VITE_APP_URL);
  } else {
    exportApiSpec();
  }
}
