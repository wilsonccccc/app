---
title: Connect an assistant
description: Connect Claude, Claude Code, Cursor, Codex, VS Code, Gemini CLI, or any MCP client to Zilfu.
section: AI agents
order: 510
updated_at: 2026-12-13
---

Every assistant connects to the same address:

```
https://app.zilfu.app/mcp/social-media
```

Claude signs you in through the browser. Every other client uses your API key.

## Before you start

You need a Zilfu account with an active plan or trial. For any client other than the Claude app, you also need your API key:

1. Open [Settings → AI agents](/settings/ai-agents).
2. Choose your client. Zilfu shows the setup with your key already filled in.
3. Copy it into the client.

The sections below show the same setups, with `YOUR_KEY` in place of the key.

> Treat the key like a password. Anyone who has it can act as you in every workspace. If it leaks, choose **Rotate** in [Settings → REST APIs](/settings/api) to replace it at once.

## Claude (web, desktop, and mobile)

1. In Claude, open **Settings → Connectors → Add custom connector**.
2. Paste `https://app.zilfu.app/mcp/social-media` and add it. Leave the OAuth fields empty.
3. Choose **Connect**, sign in to Zilfu if asked, and approve the request.

You can disconnect it from the same screen at any time.

## Claude Code

Run this in your terminal:

```bash
claude mcp add --transport http zilfu \
  https://app.zilfu.app/mcp/social-media \
  --header "Authorization: Bearer YOUR_KEY"
```

Start `claude` and type `/mcp`. You should see `zilfu` in the list.

## Cursor

Add this to `~/.cursor/mcp.json`, or to `.cursor/mcp.json` for one project:

```json
{
  "mcpServers": {
    "zilfu": {
      "url": "https://app.zilfu.app/mcp/social-media",
      "headers": { "Authorization": "Bearer YOUR_KEY" }
    }
  }
}
```

## Codex

Add this to `~/.codex/config.toml`:

```toml
[mcp_servers.zilfu]
url = "https://app.zilfu.app/mcp/social-media"

[mcp_servers.zilfu.http_headers]
Authorization = "Bearer YOUR_KEY"
```

## VS Code and Copilot

Add this to `.vscode/mcp.json`. The top-level key is `servers`, not `mcpServers`:

```json
{
  "servers": {
    "zilfu": {
      "type": "http",
      "url": "https://app.zilfu.app/mcp/social-media",
      "headers": { "Authorization": "Bearer YOUR_KEY" }
    }
  }
}
```

## Gemini CLI

Add this to `~/.gemini/settings.json`. The address goes in `httpUrl`:

```json
{
  "mcpServers": {
    "zilfu": {
      "httpUrl": "https://app.zilfu.app/mcp/social-media",
      "headers": { "Authorization": "Bearer YOUR_KEY" }
    }
  }
}
```

## Windsurf

Add this to `~/.codeium/windsurf/mcp_config.json`. The address goes in `serverUrl`:

```json
{
  "mcpServers": {
    "zilfu": {
      "serverUrl": "https://app.zilfu.app/mcp/social-media",
      "headers": { "Authorization": "Bearer YOUR_KEY" }
    }
  }
}
```

## Warp

Open **Settings → AI → MCP Servers → Add** and paste:

```json
{
  "zilfu": {
    "url": "https://app.zilfu.app/mcp/social-media",
    "headers": { "Authorization": "Bearer YOUR_KEY" }
  }
}
```

## Amp

Add this to your Amp `settings.json`:

```json
{
  "amp.mcpServers": {
    "zilfu": {
      "url": "https://app.zilfu.app/mcp/social-media",
      "headers": { "Authorization": "Bearer YOUR_KEY" }
    }
  }
}
```

## Other clients

Any MCP client that can send a header works. Use the address above over **streamable HTTP**, with the header `Authorization: Bearer YOUR_KEY`.

If a client only supports local (`stdio`) servers, run Zilfu through the `mcp-remote` proxy:

```json
{
  "mcpServers": {
    "zilfu": {
      "command": "npx",
      "args": [
        "-y",
        "mcp-remote",
        "https://app.zilfu.app/mcp/social-media",
        "--header",
        "Authorization: Bearer YOUR_KEY"
      ]
    }
  }
}
```

Browser sign-in is available to Claude only. Clients that require it and cannot send a key, such as ChatGPT connectors, cannot connect yet.

## Check that it works

Ask the assistant:

> List my Zilfu workspaces.

It should reply with the workspaces in your account. Then try one of the [example prompts](/docs/mcp-prompts).

## Fix a connection problem

| What you see                      | What to do                                                                                                           |
| --------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| `401 Unauthorized`                | The key is missing, mistyped, or was rotated. Copy the current one from [Settings → AI agents](/settings/ai-agents). |
| `402`, or "Choose a plan"         | The account has no active plan or trial. See [Plans and billing](/docs/billing).                                     |
| `403`, or "Confirm your email"    | Sign in to Zilfu in a browser and follow the link we email you.                                                      |
| `404`, or the connector won't add | Check that the address starts with `app.zilfu.app` and has no slash at the end.                                      |
| Tools don't appear                | Restart the client after editing its settings.                                                                       |
| The assistant doesn't use Zilfu   | Allow tool use in that conversation. Some clients ask every time.                                                    |
| "Space not found"                 | The assistant guessed an ID. Ask it to list your workspaces first. Zilfu's tools call a workspace a "space".         |
