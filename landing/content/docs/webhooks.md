---
title: Webhooks
description: Get a message at your own web address when a post publishes or fails, or when someone comments.
section: Developers
order: 640
updated_at: 2026-12-04
---

A webhook tells your software when something happens in Zilfu. You give us a web address, and we send a message to it when a post publishes, a post fails, or a comment arrives. You never have to keep asking the API.

Each webhook belongs to one workspace. If you manage five workspaces, create five webhooks. Only an owner or manager can see and manage them.

## Create a webhook

1. Open [**Settings → Webhooks**](/posts?panel=settings&settings=webhooks).
2. Select **Add Webhook**.
3. Enter your **Endpoint URL** and tick the events you want.
4. Select **Create Webhook**, then copy the signing secret.

> The signing secret is shown only once. Save it with your other secrets. You need it to [check that a message is from Zilfu](#check-that-a-message-is-from-zilfu).

You can also create one with the API:

```bash
curl https://app.zilfu.app/api/spaces/42/webhooks \
  -H "Authorization: Bearer $ZILFU_TOKEN" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{ "url": "https://example.com/hooks/zilfu", "events": ["post.published", "post.failed"] }'
```

The secret is in the `secret` field of the response, next to `data`.

## Events

| Event                  | Sent when                                                       |
| ---------------------- | --------------------------------------------------------------- |
| `post.scheduled`       | A post gets a publishing time, or an approved post is scheduled |
| `post.published`       | A post is live on the network                                   |
| `post.failed`          | A post failed after the last automatic try                      |
| `comment.published`    | A [follow-up comment](/docs/first-comments) is live             |
| `comment.failed`       | A follow-up comment failed                                      |
| `comment.received`     | Someone comments on one of your posts                           |
| `account.connected`    | A social account is connected                                   |
| `account.disconnected` | A social account is deleted from Zilfu                          |

Two things to know:

- A post to five accounts sends five messages, because each account publishes on its own.
- `account.disconnected` is not sent when a login expires. The workspace owner gets an email for that.

## What a message looks like

Every message is a `POST` request with this shape:

```json
{
  "event": "post.published",
  "timestamp": "2026-12-10T09:00:03+00:00",
  "data": {
    "post_id": 8821,
    "cluster_id": "9f1c...",
    "account_id": 310,
    "platform_id": "17851234567890",
    "permalink": "https://www.threads.net/@you/post/C8xY",
    "published_at": "2026-12-10T09:00:02+00:00"
  }
}
```

The fields in `data` depend on the event:

| Event                  | Fields in `data`                                                                                            |
| ---------------------- | ----------------------------------------------------------------------------------------------------------- |
| `post.scheduled`       | `post_id`, `cluster_id`, `account_id`, `scheduled_at`                                                       |
| `post.published`       | `post_id`, `cluster_id`, `account_id`, `platform_id`, `permalink`, `published_at`                           |
| `post.failed`          | `post_id`, `cluster_id`, `account_id`, `error`                                                              |
| `comment.published`    | `comment_id`, `post_id`, `account_id`, `platform_id`, `permalink`, `published_at`                           |
| `comment.failed`       | `comment_id`, `post_id`, `account_id`, `error`                                                              |
| `comment.received`     | `inbox_comment_id`, `account_id`, `post_id`, `remote_comment_id`, `author_username`, `content`, `permalink` |
| `account.connected`    | `account_id`, `social`, `display_name`                                                                      |
| `account.disconnected` | `account_id`, `social`, `display_name`                                                                      |

Posts created together share a `cluster_id`.

## Answer quickly

Your address has **3 seconds** to answer with any `2xx` status. Save the message, answer, and do slow work afterwards.

If there is no answer, or another status, Zilfu tries twice more, after about 10 and 100 seconds. Then it gives up.

The same message can arrive twice. Use `post_id` or `comment_id` to ignore one you already handled.

## Check that a message is from Zilfu

Anyone who finds your address can send requests to it. The `Signature` header proves a message came from Zilfu. It is an HMAC-SHA256 of the request body, made with your signing secret.

JavaScript:

```js
import { createHmac, timingSafeEqual } from "node:crypto";

function isFromZilfu(rawBody, signature, secret) {
  const expected = createHmac("sha256", secret).update(rawBody).digest("hex");

  return (
    expected.length === signature.length &&
    timingSafeEqual(Buffer.from(expected), Buffer.from(signature))
  );
}
```

PHP:

```php
$expected = hash_hmac('sha256', $request->getContent(), $secret);

abort_unless(hash_equals($expected, $request->header('Signature', '')), 403);
```

Use the body exactly as it arrived. If your framework has already turned it into an object, turning it back into text changes it and the check fails.

## Replace a lost secret

Select the refresh icon next to the webhook, or send `POST /spaces/{space}/webhooks/{webhook}/rotate`. You get a new secret, and the old one stops working at once.

## Pause a webhook

Select **Disable** next to the webhook. It sends nothing until you select **Enable**. Events from that time are not sent later.

Zilfu keeps no list of past messages. If your address was down, read the current state from the [API](/docs/api-recipes#find-and-retry-failed-posts).
