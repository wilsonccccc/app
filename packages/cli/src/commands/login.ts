import { createZilfuClient, DEFAULT_API_BASE_URL } from "@zilfu/sdk";
import { defineCommand } from "citty";
import { writeConfig } from "../config";
import { promptSecret } from "../prompt";
import { loginViaBrowser } from "../web-auth";
import { guard } from "./_shared";

export const login = defineCommand({
  meta: { name: "login", description: "Authenticate and store your API token" },
  args: {
    web: {
      type: "boolean",
      description: "Authorize in the browser instead of pasting a token",
    },
    token: {
      type: "string",
      description: "API token (skips the interactive prompt)",
    },
    "base-url": {
      type: "string",
      description: "API base URL to store (defaults to the production API)",
    },
  },
  run: ({ args }) => {
    return guard(async () => {
      const baseUrl =
        typeof args["base-url"] === "string" && args["base-url"]
          ? args["base-url"]
          : process.env.ZILFU_BASE_URL;

      const token =
        args["web"] === true
          ? await loginViaBrowser(baseUrl ?? DEFAULT_API_BASE_URL)
          : await promptToken(typeof args["token"] === "string" ? args["token"] : "");

      const api = createZilfuClient({ token, baseUrl });
      const res = await api.session.get();
      const user = res.data?.data;

      const path = writeConfig({ token, ...(baseUrl ? { baseUrl } : {}) });

      process.stdout.write(
        `Logged in as ${user?.name ?? "?"} <${user?.email ?? "?"}>.\n` +
          `Credentials stored at ${path}\n`,
      );
    });
  },
});

/** Resolve a token from the flag or an interactive hidden prompt. */
async function promptToken(flagToken: string): Promise<string> {
  let token = flagToken;

  if (!token) {
    if (!process.stdin.isTTY) {
      throw new Error(
        "No token provided. Pass --token <token>, use --web, or run in an interactive terminal.",
      );
    }

    process.stdout.write("Copy your API key from Settings -> REST APIs.\n");
    token = await promptSecret("Zilfu API key: ");
  }

  token = token.trim();
  if (!token) {
    throw new Error("A token is required.");
  }

  return token;
}
