---
title: Inbox
description: Read and answer comments from Instagram, Facebook, and Threads in one place.
section: Using Zilfu
order: 260
updated_at: 2026-12-04
---

The [Inbox](/inbox) collects the public comments on your Instagram, Facebook, and Threads posts. Other networks are not supported, and neither are private messages.

Every role except Approver can use it.

## How comments arrive

New comments usually appear within moments. Once an hour, Zilfu also checks posts from the last 30 days for anything it missed.

## Answer a comment

1. Open a conversation in the **Needs reply** tab.
2. Write your answer and select **Reply publicly**. Everyone on the network can see it.

Replies are text only. The limit is 500 characters on Threads, 2,200 on Instagram, and 8,000 on Facebook.

If a reply cannot be published, it shows **Not published** with the reason and a **Retry** button.

## Keep the inbox tidy

| Tab             | What is in it                   |
| --------------- | ------------------------------- |
| **Needs reply** | The other person spoke last     |
| **All open**    | Everything you have not ignored |
| **Ignored**     | Conversations you put away      |

Zilfu sorts conversations for you, and it also notices replies you write in the network's own app.

Select **Ignore** for a conversation that needs no answer. It comes back when someone writes again. To ignore several at once, tick them first.

## A comment is missing

- **The account needs reconnecting.** Look for **Reconnect required** or an orange **Inbox** label in [Settings → Accounts](/accounts), then [reconnect it](/docs/accounts#reconnect-an-account).
- **The post is older than 30 days.** The hourly check does not cover it.
- **The comment was deleted** on the network. Zilfu removes it too.

## Get comments in your own tools

Subscribe to the `comment.received` [webhook](/docs/webhooks). The API and AI assistants cannot read or answer comments yet.
