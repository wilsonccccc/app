---
title: API quickstart
description: Find your API key, make your first request, and schedule a post with the Zilfu API.
section: Developers
order: 600
updated_at: 2026-12-04
---

The Zilfu API lets your own software do what you do in the app: schedule posts, upload media, read analytics, and manage posting times. It is a REST API that speaks JSON, and it is included in every plan.

Using an AI assistant instead of writing code? Start with [Connect an assistant](/docs/mcp-connecting).

## Get your API key

1. Open [**Settings → REST APIs**](/settings/api).
2. Select **Copy**.

Your key works for the API, the [CLI](/docs/cli-getting-started), and the [MCP server](/docs/mcp-connecting).

> Treat the key like a password. It can do everything you can do, in every workspace you can open. Keep it on a server, never in a web page or an app you ship.

If a key leaks, select **Rotate**. The old key stops working at once, so update every script that used it.

### Use a separate token for each script

Under **Additional tokens** you can create one token per machine or script. Each has the same access as your key, but you can revoke one without touching the others. A token is shown only once, so save it when you create it.

## Make your first request

The base address is `https://app.zilfu.app/api`. Send your key in the `Authorization` header:

```bash
export ZILFU_TOKEN="your-api-key"

curl https://app.zilfu.app/api/spaces \
  -H "Authorization: Bearer $ZILFU_TOKEN" \
  -H "Accept: application/json"
```

The response lists your workspaces. The API calls a workspace a **space**, and almost every other request needs its `id`.

> Always send `Accept: application/json`. Without it, some requests answer with a redirect to a web page instead of JSON.

## Schedule a post

First, find the account to post to:

```bash
curl https://app.zilfu.app/api/spaces/42/accounts \
  -H "Authorization: Bearer $ZILFU_TOKEN" \
  -H "Accept: application/json"
```

Then create the post. This one goes out on 10 December 2026 at 09:00 UTC:

```bash
curl https://app.zilfu.app/api/spaces/42/posts \
  -H "Authorization: Bearer $ZILFU_TOKEN" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{
    "space_id": 42,
    "at": 1796893200000,
    "items": [
      {
        "account_id": 310,
        "social": "linkedin",
        "main": { "content": "Our spring collection is here." }
      }
    ]
  }'
```

- `space_id` repeats the id in the address. It is required.
- `at` is the publishing time as a Unix timestamp in **milliseconds**.
- `items` holds one entry per account. Each one becomes its own post.

> Without `at`, the post publishes immediately. Send `"is_draft": true` while you are testing.

## What the API cannot do

These actions only happen in the app:

- Connecting or reconnecting a social account, and creating [client links](/docs/accounts#ask-a-client-to-connect-their-account)
- Approving posts
- Reading and answering comments in the inbox
- Sharing analytics reports

## Next steps

- [API recipes](/docs/api-recipes): upload media, use the queue, post to several networks
- [API errors](/docs/api-errors): what each status code means and what to do
- [Webhooks](/docs/webhooks): get told when a post publishes or fails
- [API reference](/docs/api): every endpoint and field
