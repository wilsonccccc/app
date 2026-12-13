---
title: API errors
description: What each Zilfu API status code means, what the response looks like, and how to fix the cause.
section: Developers
order: 620
updated_at: 2026-12-13
---

The API uses standard HTTP status codes. `2xx` means it worked. `4xx` means something about the request needs to change. `5xx` means the problem is on our side.

## Status codes

| Code  | Meaning                                | What to do                                                                                                                                                                                             |
| ----- | -------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `401` | The key is missing or no longer valid  | Copy the current key from [Settings → REST APIs](/settings/api)                                                                                                                                        |
| `402` | The workspace owner has no active plan | The owner picks a plan under [Plan & billing](/docs/billing)                                                                                                                                           |
| `403` | You are not allowed to do this         | Check your [role](/docs/team#roles). You can only edit and retry your own posts. If the message asks you to confirm your email address, sign in to Zilfu in a browser and follow the link we email you |
| `404` | Not found                              | Check the ids, and that the post or account belongs to the workspace in the address                                                                                                                    |
| `422` | Something in the request is wrong      | Read `errors`, fix each field, send it again                                                                                                                                                           |
| `429` | Too many requests                      | Wait the number of seconds in `Retry-After`. See [Rate limits](/docs/rate-limits)                                                                                                                      |
| `5xx` | Zilfu had a problem                    | Wait a little and try again. Before you send a post a second time, check that it was not created                                                                                                       |

Every error has a `message`:

```json
{ "message": "Unauthenticated." }
```

## Validation errors

A `422` response also names each field that needs fixing:

```json
{
  "message": "Write something to post.",
  "errors": {
    "items.0.main.content": ["Write something to post."]
  }
}
```

`items.0` is the first entry in `items`, `items.1` the second, and so on. If one entry is wrong, none of the posts are created.

Common ones when creating a post:

| Message                                                  | Fix                                                                                   |
| -------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| "Write something to post."                               | Add `main.content`. Only YouTube accepts a post without text                          |
| "Content for linkedin cannot exceed 3000 characters."    | Shorten the text. See the [limits per network](/docs/networks)                        |
| "This Instagram post needs at least one image or video." | Add `main.media`                                                                      |
| "A Pinterest post needs a board ID."                     | Add `metadata.board_id`. See [the recipe](/docs/api-recipes#pin-to-a-pinterest-board) |

## The request worked but the post failed

Creating a post and publishing it are separate steps. A `201` response means Zilfu accepted the post. The network can still refuse it later.

To find out, subscribe to the `post.failed` [webhook](/docs/webhooks), or read the post again and look for `status` `2`. The reason is in `metadata.error`. [Troubleshooting](/docs/troubleshooting) explains the common ones.

## You got a web page or a redirect

If the answer is a `302` redirect or HTML instead of JSON, the `Accept: application/json` header is missing. Add it to every request.
