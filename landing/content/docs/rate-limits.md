---
title: Rate limits
description: How many requests you can send to the Zilfu API, and what to do when you reach the limit.
section: Developers
order: 630
updated_at: 2026-12-12
---

Rate limits stop a runaway script from slowing things down for everyone. Normal use stays far below them.

## The limits

| Applies to                                                            | Limit                   | Counted per |
| --------------------------------------------------------------------- | ----------------------- | ----------- |
| Every API request                                                     | 120 requests per minute | Token       |
| Every MCP request                                                     | 120 requests per minute | Token       |
| Creating, updating, and retrying posts, and adding follow-up comments | 30 requests per minute  | Person      |
| Inviting team members                                                 | 20 requests per minute  | Person      |

A request that creates a post counts towards both its own limit and the limit of 30.

API and MCP requests are counted apart, so an assistant does not use up the requests of your scripts. The limit of 30 is shared: posts an assistant creates count together with posts created through the API and the app.

One request can create posts for many accounts, so put all the accounts for one piece of content in the same request.

## When you reach a limit

The API answers with status `429`:

```json
{ "message": "Too Many Attempts." }
```

Wait for the number of seconds in the `Retry-After` header, then try again.

The MCP server answers the same way. The one exception is an assistant that creates posts too fast: the tool returns an error that says how many seconds to wait.

| Header                  | Meaning                                                               |
| ----------------------- | --------------------------------------------------------------------- |
| `X-RateLimit-Limit`     | Requests allowed per minute                                           |
| `X-RateLimit-Remaining` | Requests left in this minute                                          |
| `Retry-After`           | Seconds to wait. Only on `429` responses                              |
| `X-RateLimit-Reset`     | When you can send again, as a Unix timestamp. Only on `429` responses |

## Stay below the limits

- **Spread out large jobs.** To schedule 100 posts, send about one request every two seconds.
- **Use webhooks instead of checking again and again.** [Webhooks](/docs/webhooks) tell you when a post publishes.
- **Give each script its own token.** Each token gets its own 120 requests per minute. This does not raise the limit of 30, which is per person.

## Limits set by the networks

Social networks have their own limits on how often an account can post. Zilfu cannot raise them. When a network refuses a post, the reason appears on the post. See [Troubleshooting](/docs/troubleshooting).
