---
title: Tool reference
description: Every tool the Zilfu MCP server offers, with its inputs, limits, and an example call.
section: AI agents
order: 530
updated_at: 2026-12-12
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
| `list-boards-tool`            | Lists the boards of a Pinterest account                |
| `list-slots-tool`             | Lists the weekly posting times                         |
| `list-free-slots-tool`        | Lists the next posting times that are still free       |
| `create-slots-tool`           | Adds posting times (owner or manager)                  |
| `delete-slot-tool`            | Removes a posting time (owner or manager)              |
| `list-posts-tool`             | Lists posts, filtered by status, account, or date      |
| `get-post-tool`               | Returns one post with its replies and media            |
| `create-posts-tool`           | Creates drafts, schedules posts, or publishes now      |
| `update-post-tool`            | Changes a post that has not gone out yet               |
| `delete-post-tool`            | Deletes a post                                         |
| `retry-post-tool`             | Publishes a failed post again                          |
| `set-post-comment-tool`       | Adds or changes the follow-up comment of a post        |
| `delete-post-comment-tool`    | Cancels the follow-up comment of a post                |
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

To use the next free posting time, call `list-free-slots-tool` with the `space_id`. It returns up to nine free times, soonest first. Pass the `timestamp_ms` of one as `at`.

If your role cannot publish, the posts come back with the status `PendingApproval` and wait for a reviewer.

### Add replies, media, and network settings

Each item can also include:

- `children`: follow-up posts in a thread, in order.
- `main.media`: images or videos. Instagram, TikTok, and Pinterest require at least one.
- `metadata`: settings for that network, such as `board_id` (required for Pinterest, from `list-boards-tool`), `privacy_level` for TikTok, or `topic_tag` for Threads. The [network guides](/docs/networks) list them all.

> TikTok posts without a `privacy_level` are visible only to you.

### Add a follow-up comment

Add `comment` to the call to post a [first comment](/docs/first-comments) after the post goes live:

```json
{ "comment": { "content": "Book here: https://example.com", "delay_minutes": 5 } }
```

`delay_minutes` is between 1 and 10080 (seven days). One comment covers every item in the call. Accounts on networks without follow-up comments are created without one.

## Change a post

`update-post-tool` changes one post. Send `space_id`, `post_id`, and only the fields you want to change. This call moves a post to a new time:

```json
{ "space_id": 42, "post_id": 9001, "at": 1796979600000 }
```

| Field      | What it changes                                                  |
| ---------- | ---------------------------------------------------------------- |
| `content`  | The text                                                         |
| `at`       | The time it goes out                                             |
| `is_draft` | `true` makes it a draft again. `false` schedules it for `at`     |
| `media`    | Replaces all images and videos                                   |
| `children` | Replaces all replies in the thread                               |
| `metadata` | Replaces all network settings, so include the ones you want kept |

> `is_draft: false` without `at` **publishes the post immediately**.

You can change a post only if you wrote it, and only while it is a draft, scheduled, or failed. A post that is published or waiting for a reviewer can't be changed. If your role cannot publish, you can edit your drafts but not schedule them.

## Delete a post

`delete-post-tool` takes `space_id` and `post_id`. It removes the post and its replies from Zilfu, and it can't be undone. A scheduled post will not go out. A post that is already published stays on the social network.

Your role needs permission to delete posts.

## Retry a failed post

`retry-post-tool` takes `space_id` and `post_id`, and publishes the post again right away. It works on your own posts with the status `Error`. Replies that already went out are not sent twice.

If the post failed because of its content or media, fix it with `update-post-tool` first. If the account is disconnected, reconnect it in Zilfu first.

## Add a comment to an existing post

`set-post-comment-tool` adds a [first comment](/docs/first-comments) to a post you wrote, or changes the one it has:

```json
{ "space_id": 42, "post_id": 9001, "content": "Book here: https://example.com", "delay_minutes": 5 }
```

A new comment needs both `content` and `delay_minutes`. To change a comment, send only the field you want to change. A post has one follow-up comment, and it works on Threads, Instagram, Facebook, and LinkedIn.

`delete-post-comment-tool` cancels the comment before it is posted. It takes `space_id` and `post_id`. The post stays as it is.

## Attach media

Files can't travel through the chat, so the person uploads them in a browser:

1. Call `request-upload-tool`. It returns a `token` and a `url`.
2. Show the URL to the person. It works for one hour.
3. When they are done, call `get-upload-tool` with the token.
4. Pass the returned `items` to `create-posts-tool` or `update-post-tool` as `media`.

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
