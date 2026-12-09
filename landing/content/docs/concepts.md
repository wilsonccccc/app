---
title: Core concepts
description: What organizations, workspaces, accounts, posts, and posting times are in Zilfu, and how they fit together.
section: Get started
order: 110
updated_at: 2026-12-04
---

Everything in Zilfu fits into this picture:

```
Organization        your company: team, timezone, plan
└── Workspace       one brand or client
    ├── Accounts    the social accounts you connected
    ├── Posts       drafts, scheduled, and published
    ├── Posting times
    ├── Media library
    └── Link in bio page
```

## Organization

Your company or team. It holds the team members, the timezone, the logo, and the name your clients see. Each person owns one organization and can be a member of others.

Team members belong to the organization, so they can open **every** workspace in it. See [Team and roles](/docs/team).

## Workspace

One brand, project, or client. Accounts, posts, posting times, media, and webhooks belong to a workspace and never mix with another one. Agencies usually create one workspace per client. You can create as many as you like.

The API, the CLI, and some screens call a workspace a **space**. It is the same thing.

## Account

A social account you connected, such as an Instagram profile or a Facebook Page. An account can be in one workspace at a time.

Your plan limits how many accounts you can connect across all your workspaces. See [Plans and billing](/docs/billing).

## Post

One piece of content on **one** account. When you select three accounts in the composer, Zilfu creates three posts. Each has its own status, and you can edit, retry, or delete one without touching the others.

| Status                | Meaning                                                 |
| --------------------- | ------------------------------------------------------- |
| **Draft**             | Saved. Nothing will be published                        |
| **Awaiting Approval** | Waiting for someone to [approve it](/docs/approvals)    |
| **Scheduled**         | Will go out at its time                                 |
| **Processing**        | Going out now                                           |
| **Published**         | Live on the network                                     |
| **Error**             | The network refused it. The reason is shown on the post |

## Posting time

A weekly time when you like to publish, such as Tuesday at 09:00. Choose **Next slot** in the composer and the post takes the next free one. The API and CLI call a posting time a **slot**. See [Scheduling](/docs/scheduling).

## Role

What a team member is allowed to do. A **Creator** writes posts that someone else approves. A **Publisher** publishes without approval. See [all roles](/docs/team#roles).

## API key

One key that lets software act as you. The [API](/docs/api-quickstart), the [CLI](/docs/cli-getting-started), and [AI assistants](/docs/mcp-overview) all use it.
