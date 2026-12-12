---
title: API recipes
description: Copy-and-paste API requests for common jobs, such as posting with media, using the queue, and reading analytics.
section: Developers
order: 610
updated_at: 2026-12-12
---

Each recipe is a complete request. They assume your key is in `ZILFU_TOKEN`, your workspace id is `42`, and your account id is `310`. See the [API quickstart](/docs/api-quickstart) to find your own values.

To keep the examples short, they share these headers:

```bash
AUTH="Authorization: Bearer $ZILFU_TOKEN"
JSON="Accept: application/json"
API="https://app.zilfu.app/api"
```

## Post to several networks at once

Add one entry to `items` per account. Each can have its own text.

```bash
curl "$API/spaces/42/posts" -H "$AUTH" -H "$JSON" \
  -H "Content-Type: application/json" \
  -d '{
    "space_id": 42,
    "at": 1796893200000,
    "items": [
      { "account_id": 310, "social": "linkedin", "main": { "content": "The long version." } },
      { "account_id": 311, "social": "threads", "main": { "content": "The short version." } }
    ]
  }'
```

This creates two separate posts. They share a `cluster_id`, but each can be edited, fail, or be retried without the other.

## Post an image or video

Uploading takes three steps.

**1. Ask for an upload address.**

```bash
curl "$API/media/sign" -H "$AUTH" -H "$JSON" \
  -H "Content-Type: application/json" \
  -d '{ "mime": "image/jpeg" }'
```

The response has an `upload_url`, where you send the file, and a `url`, which you use in the post. Accepted types are `image/jpeg`, `image/png`, `image/webp`, `video/mp4`, and `video/quicktime`.

**2. Upload the file** within 15 minutes. The `Content-Type` must match the `mime` you asked for.

```bash
curl -X PUT "$UPLOAD_URL" -H "Content-Type: image/jpeg" --data-binary @photo.jpg
```

**3. Create the post** with the `url` from step 1.

```bash
curl "$API/spaces/42/posts" -H "$AUTH" -H "$JSON" \
  -H "Content-Type: application/json" \
  -d '{
    "space_id": 42,
    "at": 1796893200000,
    "items": [
      {
        "account_id": 312,
        "social": "instagram",
        "main": {
          "content": "Behind the scenes.",
          "media": [{ "url": "https://…/photo.jpg", "type": "image" }]
        }
      }
    ]
  }'
```

See [Media](/docs/media) for size limits.

## Use the next free posting time

The queue lists the next free [posting times](/docs/scheduling#set-up-posting-times), up to nine.

```bash
curl "$API/spaces/42/queue" -H "$AUTH" -H "$JSON"
```

Take the first entry and send its `timestamp_ms` as `at` when you create the post. A time is only taken once the post exists, so create posts one by one and ask for the queue again each time.

## Save a draft

```bash
curl "$API/spaces/42/posts" -H "$AUTH" -H "$JSON" \
  -H "Content-Type: application/json" \
  -d '{
    "space_id": 42,
    "is_draft": true,
    "items": [
      { "account_id": 310, "social": "linkedin", "main": { "content": "Needs a second look." } }
    ]
  }'
```

## Add a follow-up comment

Add `comment` to the request that creates the post. This one appears 45 minutes after the post goes live:

```json
"comment": { "content": "Read more: https://example.com", "delay_minutes": 45 }
```

It works on Threads, Instagram, Facebook, and LinkedIn. Other accounts in the request skip it. See [Follow-up comments](/docs/first-comments).

## Publish a thread

Only the API and the [MCP server](/docs/mcp-tools) can publish a multi-part thread. Put the replies in `children`, in order:

```json
{
  "account_id": 311,
  "social": "threads",
  "main": { "content": "Five things we learned this year." },
  "children": [{ "content": "1. Start smaller." }, { "content": "2. Ask sooner." }]
}
```

Use it only for Threads and X. Other networks publish each part as a separate post.

## Pin to a Pinterest board

Pinterest needs a board. List the boards of an account:

```bash
curl "$API/spaces/42/accounts/313/boards" -H "$AUTH" -H "$JSON"
```

Then send the board id with the post:

```json
{
  "account_id": 313,
  "social": "pinterest",
  "main": {
    "content": "Small kitchen ideas.",
    "media": [{ "url": "https://…/kitchen.jpg", "type": "image" }]
  },
  "metadata": { "board_id": "1234567890", "title": "Small kitchens", "link": "https://example.com" }
}
```

Other networks have their own options. Each [network page](/docs/networks) lists them.

## Find and retry failed posts

Status `2` means the post failed:

```bash
curl "$API/spaces/42/posts?status=2" -H "$AUTH" -H "$JSON"
```

The reason is in `metadata.error`. Fix it, then retry. The post publishes immediately:

```bash
curl -X POST "$API/spaces/42/posts/8821/retry" -H "$AUTH" -H "$JSON"
```

| `status` | Meaning           |
| -------- | ----------------- |
| `0`      | Scheduled         |
| `1`      | Published         |
| `2`      | Failed            |
| `3`      | Draft             |
| `4`      | Publishing now    |
| `5`      | Awaiting approval |

## Change a scheduled post

```bash
curl -X PUT "$API/spaces/42/posts/8821" -H "$AUTH" -H "$JSON" \
  -H "Content-Type: application/json" \
  -d '{ "at": 1796896800000, "is_draft": false, "content": "New text." }'
```

You can only change your own posts, and only while they are drafts, scheduled, or failed.

## Read analytics

```bash
curl "$API/spaces/42/accounts/310/analytics?from=2026-11-01&to=2026-11-30" -H "$AUTH" -H "$JSON"
```

Add `/posts` before the `?` for the numbers of each post. See [Analytics](/docs/analytics) for what they mean.
