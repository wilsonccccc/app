import { chmodSync, existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { homedir } from "node:os";
import { join } from "node:path";

/** Persisted CLI credentials. Written by `zilfu login`, read on every command. */
export interface CliConfig {
  token?: string;
  baseUrl?: string;
}

/** XDG (or `%APPDATA%` on Windows) directory holding the config file. */
function configDir(): string {
  if (process.platform === "win32") {
    const appData = process.env.APPDATA ?? join(homedir(), "AppData", "Roaming");

    return join(appData, "zilfu");
  }

  const base = process.env.XDG_CONFIG_HOME ?? join(homedir(), ".config");

  return join(base, "zilfu");
}

export function configPath(): string {
  return join(configDir(), "config.json");
}

export function readConfig(): CliConfig {
  try {
    const parsed: unknown = JSON.parse(readFileSync(configPath(), "utf8"));

    if (parsed && typeof parsed === "object") {
      return parsed as CliConfig;
    }
  } catch {
    // Missing or unreadable config → fall back to defaults.
  }

  return {};
}

/** Writes the config file (creating its directory) with `0600` permissions. */
export function writeConfig(config: CliConfig): string {
  mkdirSync(configDir(), { recursive: true });
  const path = configPath();

  writeFileSync(path, `${JSON.stringify(config, null, 2)}\n`, { mode: 0o600 });
  chmodSync(path, 0o600);

  return path;
}

/** Removes the config file. Returns `true` if a file was actually deleted. */
export function clearConfig(): boolean {
  const path = configPath();

  if (existsSync(path)) {
    rmSync(path);

    return true;
  }

  return false;
}
