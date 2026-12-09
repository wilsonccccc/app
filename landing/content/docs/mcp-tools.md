---
title: Tool reference
description: Every tool the Zilfu MCP server offers, with its inputs, limits, and an example call.
section: AI agents
order: 530
updated_at: 2026-12-04
---

Assistants read this list on their own when they connect. Use this page to check what a tool accepts, or to write instructions for an agent.

A workspace is called a **space** in every tool, and a posting time is called a **slot**.

## All tools

| Tool                          | What it does                                           |
| ----------------------------- | ------------------------------------------------------ |
| `ping-tool`                   | Checks the connection                                  |
| `get-session-tool`            | Returns your user ID, name, and email                  |
| `list-spaces-tool`            | Lists your workspaces                                  |
| `list-accounts-tool`          | Lists the social accounts in a workspace               |
| `list-slots-tool`             | Lists the weekly posting times                         |
| `create-slots-tool`           | Adds posting times (owner or manager)                  |
| `delete-slot-tool`            | Removes a posting time (owner or manager)              |
| `list-posts-tool`             | Lists posts, filtered by status, account, or date      |
| `get-post-tool`               | Returns one post with its replies and media            |
| `create-posts-tool`           | Creates drafts, schedules posts, or publishes now      |
| `request-upload-tool`         | Returns a link where you can upload media              |
| `get-upload-tool`             | Returns the files uploaded through that link           |
| `list-account-analytics-tool` | Returns a short analytics summary for each account     |
| `get-account-analytics-tool`  | Returns the full report for one account                |
| `list-account-posts-tool`     | Lists one account's published posts with their results |

Start with `list-spaces-tool`. Most other tools need its `space_id`, and then an `account_id` from `list-accounts-tool`.

## Create posts

`create-posts-tool` takes one item for each account. This call schedules the same news for two accounts:

```json
{
  "space_id": 42,
  "at": 1796893200000,
  "items": [
    {
      "account_id": 310,
      "social": "threads",
      "main": { "content": "Our spring menu is here." }
    },
    {
      "account_id": 311,
      "social": "instagram",
      "main": {
        "content": "Our spring menu is here. Book a table from the link in our bio.",
        "media": [{ "url": "https://...", "type": "image" }]
      }
    }
  ]
}
```

`social` must match the network of that account.

### Choose when it goes out

| Fields           | Result                    |
| ---------------- | ------------------------- |
| `is_draft: true` | Saved as a draft          |
| `at`             | Scheduled for that time   |
| Neither          | **Published immediately** |

`at` is a Unix timestamp in **milliseconds**, such as `1796893200000`. It is not a date string.

If your role cannot publish, the posts come back with the status `PendingApproval` and wait for a reviewer.

### Add replies, media, and network settings

Each item can also include:

- `children`: follow-up posts in a thread, in order.
- `main.media`: images or videos. Instagram, TikTok, and Pinterest require at least one.
- `metadata`: settings for that network, such as `board_id` (required for Pinterest), `privacy_level` for TikTok, or `topic_tag` for Threads. The [network guides](/docs/networks) list them all.

> TikTok posts without a `privacy_level` are visible only to you.

### Add a follow-up comment

Add `comment` to the call to post a [first comment](/docs/first-comments) after the post goes live:

```json
{ "comment": { "content": "Book here: https://example.com", "delay_minutes": 5 } }
```

`delay_minutes` is between 1 and 10080 (seven days). One comment covers every item in the call. Accounts on networks without follow-up comments are created without one.

## Attach media

Files can't travel through the chat, so the person uploads them in a browser:

1. Call `request-upload-tool`. It returns a `token` and a `url`.
2. Show the URL to the person. It works for one hour.
3. When they are done, call `get-upload-tool` with the token.
4. Pass the returned `items` to `create-posts-tool` as `media`.

## Find posts

`list-posts-tool` accepts:

| Input        | Meaning                                                                        |
| ------------ | ------------------------------------------------------------------------------ |
| `status`     | `Scheduled`, `Published`, `Error`, `Draft`, `Processing`, or `PendingApproval` |
| `account_id` | Only this account                                                              |
| `from`, `to` | Scheduled or published in this range, in Unix milliseconds                     |
| `per_page`   | Up to 200. The default is 15                                                   |
| `page`       | Page number, starting at 1                                                     |

Each post has a `created_with` value that shows where it was written: `web`, `api`, `cli`, `mcp`, `import`, or `null` if unknown.

## Change posting times

`create-slots-tool` takes `days_of_week`, where 1 is Monday and 7 is Sunday, and one `time` such as `"09:00"`. Call it again for a second time of day. Times use the organization's timezone.

## Read results

The three analytics tools take `from` and `to` as dates, such as `2026-11-01`. The post tools take milliseconds. See [Read analytics](/docs/mcp-analytics).
