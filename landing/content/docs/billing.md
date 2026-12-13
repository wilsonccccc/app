---
title: Plans and billing
description: What each Zilfu plan includes, how the free trial works, and what happens when a plan ends.
section: Get started
order: 120
updated_at: 2026-12-13
---

Plans differ in one thing: how many social accounts you can connect. Everything else is included in all of them.

| Plan         | Price per month | Social accounts |
| ------------ | --------------- | --------------- |
| **Pro**      | $19             | 10              |
| **Business** | $79             | 100             |
| **Scale**    | $179            | 300             |

Every plan has unlimited posts, workspaces, and team members, plus analytics, link in bio, the API, webhooks, and AI assistants. There is no price per person.

Only the owner of an organization pays. Team members you invite do not need a plan.

## Free trial

You get 7 days of Pro, once, with no card. To start it, confirm your email address and select **Let's go**.

When the trial ends:

- **No card added:** nothing is charged. Your accounts are paused until you choose a plan.
- **Card added:** the trial turns into a paid Pro plan.

You can choose a plan before the trial ends. You then pay on that day, and the remaining trial days are not added.

## How accounts are counted

The limit covers all your workspaces together. Every account in [**Settings → Accounts**](/accounts) counts, including paused ones and ones that need reconnecting.

To free up room, [delete an account](/docs/accounts#delete-an-account). Pausing is not enough. Reconnecting an account never uses extra room.

## Change your plan

Open the menu at the bottom of the sidebar, then **Organization → Plan & billing**. Only the owner can see it.

- **To a larger plan:** it applies right away, and the price is adjusted for the rest of the month.
- **To a smaller plan:** you must have no more accounts than it allows. Delete the extra ones first.

## Update your card or download invoices

In [Plan & billing](/settings/subscription), select **Open billing portal**.

## Cancel

Cancel in the billing portal. During a trial, select **Cancel trial** instead. Your plan works until the end of the period you paid for. Until then you can select **Resume plan** to keep it.

## When a payment fails

Your plan keeps working while the card is tried again. You see a banner with **Update card**. If every try fails, the plan ends and you get an email.

## When a plan ends

Nothing is deleted, but Zilfu stops working for you:

- Every account is **paused**. Posts that reach their time while an account is paused fail, and you get no email about them.
- Your team loses access.
- The API, the CLI, and AI assistants answer with error `402`.

When you choose a plan again, your accounts switch back on and your team gets access again. Posts whose time has not come yet go out as planned. Posts that failed in the meantime do not, so open **Errors** on the [Posts](/posts) page and retry the ones you still want.

> If you have more accounts than the plan you want allows and you cannot delete any, email [hello@zilfu.app](mailto:hello@zilfu.app).

## If you run your own copy

A copy of Zilfu with no Stripe key has no billing. There are no plans, no trial and no limits, and **Plan & billing** is not in the menu. Everyone who signs up can use everything, once they confirm their email address.

If your copy had billing before, cancel every subscription in Stripe before you remove the key. Without the key, people cannot cancel from Zilfu, and Stripe keeps charging them. Accounts that were paused when a plan ended stay paused. To switch them back on, run `php artisan accounts:unpark` in the `app` folder.
