---
title: X
description: How X (Twitter) works in Zilfu for accounts that are already connected.
section: Networks
order: 380
updated_at: 2026-12-04
---

> **You cannot connect a new X account.** Accounts that were connected earlier keep working, and you can reconnect them.

## What you can post

- **Text only**, up to 280 characters.
- **One or several images**, with text.
- **One video**, with text. Up to 140 seconds, 1920 px wide, and 512 MB.

Text is always required. X counts an emoji, and most characters outside the Latin alphabet, as two.

To publish a multi-part thread, use an [AI assistant](/docs/mcp-prompts), the [API](/docs/api-recipes#publish-a-thread), or the [CLI](/docs/cli-commands#zilfu-posts-create).

## Not available

Follow-up comments, the inbox, and the import of earlier posts do not work with X. Collecting analytics is paused.

## Common errors

| Message                                                             | What to do                                                                                                |
| ------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| "X counts this post as … characters, over its 280-character limit." | Shorten the text                                                                                          |
| "X accepted the connection for …, but …"                            | X limits what Zilfu can post. Reconnecting does not help. Email [hello@zilfu.app](mailto:hello@zilfu.app) |
| "X no longer accepts the connection …"                              | Reconnect, then retry the post                                                                            |

For other problems, see [Troubleshooting](/docs/troubleshooting).
