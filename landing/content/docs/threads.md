---
title: Threads
description: Connect a Threads account to Zilfu and publish text, images, videos, and multi-part threads.
section: Networks
order: 330
updated_at: 2026-12-04
---

Zilfu publishes text, images, videos, and carousels to Threads. It also collects replies and analytics.

## Connect

Any Threads account works.

1. Open [**Settings → Accounts**](/accounts) and choose **Threads**.
2. Sign in and allow every permission.

You connect one account at a time.

## What you can post

- **Text only**, up to 500 characters.
- **One image or video**, with text.
- **Several images or videos** as a carousel, with text.
- **Videos** can be up to 140 seconds, 1920 px wide, and 512 MB.

Text is always required.

## Add a topic

Threads shows one topic next to a post. Write it in **Topic tag**, for example "Technology". It is optional.

## Publish a multi-part thread

The composer writes one post at a time. To publish several connected posts, use one of these:

- An [AI assistant](/docs/mcp-prompts): "Turn these notes into a Threads thread with five replies."
- The [API](/docs/api-recipes#publish-a-thread)
- The [CLI](/docs/cli-commands#zilfu-posts-create), with `--reply`

Each part can have up to 500 characters.

## Also available

- [Follow-up comments](/docs/first-comments), up to 500 characters. They appear as a reply to your post
- [Inbox](/docs/inbox) for replies
- [Analytics](/docs/analytics): views, likes, replies, reposts, quotes, shares, and followers
- Import of the last 15 days of posts, without replies and reposts

## Common errors

| Message                                             | What to do                                                     |
| --------------------------------------------------- | -------------------------------------------------------------- |
| "Content for threads cannot exceed 500 characters." | Shorten the text, or write a shorter version for Threads       |
| "Threads container … failed" or "timed out"         | Check Threads, then retry. If it fails again, try another file |
| "Threads refused to publish this post"              | A permission may be missing. Reconnect and allow everything    |

For other problems, see [Troubleshooting](/docs/troubleshooting).
