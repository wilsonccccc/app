---
title: Install the CLI
description: Install the Zilfu command-line tool, sign in, and run your first command.
section: CLI
order: 700
updated_at: 2026-12-04
---

The Zilfu CLI lets you schedule posts and read analytics from a terminal. It suits scripts, automated builds, and coding agents such as Claude Code and Codex that can run commands.

If you would rather chat with an assistant, see [Connect an assistant](/docs/mcp-connecting).

## Install

You need Node.js 24 or newer.

```bash
npm install -g @zilfu/cli
```

Check that it works:

```bash
zilfu health
```

## Sign in

```bash
zilfu login --web
```

Your browser opens. Sign in to Zilfu if asked, then approve the request. The terminal confirms:

```
Logged in as Ada Lovelace <ada@example.com>.
```

> The CLI can do everything you can do, in every workspace you can open. There is no read-only sign-in.

### Sign in without a browser

Set your API key as an environment variable. This is the best way for servers and automated builds.

```bash
export ZILFU_TOKEN="your-api-key"
```

Copy the key from [**Settings → REST APIs**](/settings/api). Keep the quotes, because the key contains a `|` character.

You can also run `zilfu login` and paste the key. Nothing appears while you paste. That is normal.

## Schedule your first post

Find your workspace id. The CLI calls a workspace a **space**:

```bash
zilfu spaces list
```

Find the account to post to:

```bash
zilfu accounts list --space 1
```

Save a draft:

```bash
zilfu posts create --space 1 --account 12 --text "Hello from the terminal." --draft
```

Open [Posts](/posts) and you will see it under **Drafts**. Replace `--draft` with `--at 2026-12-10T09:00:00Z` to schedule it instead.

> Without `--draft` or `--at`, the post publishes immediately.

## Give it to a coding agent

Install the CLI on the machine where the agent runs, sign in, and point the agent at these docs:

> Use the `zilfu` command to schedule posts. Read https://zilfu.app/docs/cli-commands.md first. Always create drafts unless I give you a time.

## Sign out

```bash
zilfu logout
```

This removes the key from your computer, but the key itself still works. To turn it off, delete it under **Additional tokens** in [Settings → REST APIs](/settings/api).

## Use your own server

If you [host Zilfu yourself](/docs/self-hosting), pass its address each time you sign in:

```bash
zilfu login --web --base-url https://social.example.com/api
```

## Where settings are stored

| System       | File                          |
| ------------ | ----------------------------- |
| macOS, Linux | `~/.config/zilfu/config.json` |
| Windows      | `%APPDATA%\zilfu\config.json` |

When a key is set in several places, the CLI uses the first it finds: the `--token` flag, then `ZILFU_TOKEN`, then this file. The server address works the same way, with `--base-url` and `ZILFU_BASE_URL`.

If `ZILFU_TOKEN` is set but empty, the CLI reports "No API token found". Unset the variable instead.

## Next steps

- [CLI commands](/docs/cli-commands): every command and option
- [CLI in scripts](/docs/cli-scripting): JSON output, errors, and paging
