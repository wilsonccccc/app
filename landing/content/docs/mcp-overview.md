---
title: AI agents overview
description: What an AI assistant such as Claude or Cursor can do in your Zilfu account, and how to choose between MCP, the CLI, and the API.
section: AI agents
order: 500
updated_at: 2026-12-12
---

You can connect an AI assistant to Zilfu and ask it to draft posts, schedule them, and report on how they did. The connection uses the Model Context Protocol (MCP), an open standard that lets assistants use outside tools. It is included in every plan.

To set it up, go to [Connect an assistant](/docs/mcp-connecting). It takes about two minutes.

## What an assistant can do

| Task                             | Example request                                          |
| -------------------------------- | -------------------------------------------------------- |
| Find workspaces and accounts     | "Which accounts are connected in Acme?"                  |
| Create drafts, schedule, publish | "Draft this for LinkedIn and Threads, Thursday at 9:00." |
| Read posts and their status      | "Did this morning's Instagram post go out?"              |
| Edit, move, or delete a post     | "Move Thursday's LinkedIn post to Friday at 10:00."      |
| Retry a failed post              | "The Threads post failed. Try it again."                 |
| Manage posting times             | "Add a posting time at 17:30 every weekday."             |
| Use the next free posting time   | "Schedule this in the next free slot."                   |
| Add a first comment              | "Add the booking link as a comment five minutes later."  |
| Attach images and videos         | "I have a photo to add." It replies with an upload link. |
| Read analytics                   | "What were our five best Threads posts last month?"      |

See [Example prompts](/docs/mcp-prompts) for more.

## What an assistant cannot do

These actions are not available through MCP yet:

- **Edit a post after it is published.** Change it on the network itself.
- **Connect a social account.** You sign in to the network yourself, in the browser.
- **Approve posts or answer comments.** Both happen in the app.

## What an assistant is allowed to do

An assistant acts as you. It has your role in every workspace you can open, and there is no read-only or single-workspace access.

If your role cannot publish, the assistant's posts go to [approval](/docs/approvals), the same as posts you write yourself. To keep a person in control, invite a separate team member with the **Creator** role and connect the assistant with that person's account. Nothing it writes goes live until someone approves it.

> Without a draft or a time, a new post publishes immediately. Until you trust a setup, ask for drafts.

## Choose MCP, the CLI, or the API

| Use                                             | When                                                  |
| ----------------------------------------------- | ----------------------------------------------------- |
| [MCP](/docs/mcp-connecting)                     | You chat with an assistant such as Claude or Cursor   |
| [CLI](/docs/cli-getting-started)                | An agent or a script runs commands in a terminal      |
| [API](/docs/api-quickstart) or [SDK](/docs/sdk) | You are building an integration or need every feature |

## Give an assistant these docs

Every page in these docs is also available as Markdown. Add `.md` to its address, for example `https://zilfu.app/docs/mcp-tools.md`, or use **Copy as Markdown** at the top of the page.

- `https://zilfu.app/llms.txt` lists every page with a one-line summary.
- `https://zilfu.app/llms-full.txt` holds the full text of every guide in one file.
- `https://zilfu.app/docs/api.json` is the OpenAPI description of the API.
