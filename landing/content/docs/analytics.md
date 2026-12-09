---
title: Analytics
description: See how your posts and accounts perform, export the numbers, and share a report with a client.
section: Using Zilfu
order: 270
updated_at: 2026-12-04
---

[Analytics](/analytics) shows one account at a time. Choose an account and a date range, and you see how its posts did, how its audience changed, and which posts worked best. Everyone on the team can open it.

Zilfu collects new numbers every 4 hours for posts from the last 90 days.

## What the numbers mean

The numbers for a date range belong to the posts **published in that range**. A post from Monday with 1,000 views counts as 1,000 views on Monday, even if half of them came on Friday. This is why recent days keep growing.

The change next to each number compares with the period before, of the same length. Recent posts have had less time to collect views, so recent periods often look worse than they are.

Networks count things differently. A "view" on TikTok is not a "view" on Instagram, so Zilfu never adds accounts together.

## What each network reports

| Network          | Posts                                                                     | Audience                 |
| ---------------- | ------------------------------------------------------------------------- | ------------------------ |
| Instagram        | Views, reach, likes, comments, saves, shares                              | Followers                |
| Facebook         | Reactions, comments, shares                                               | Followers, page likes    |
| Threads          | Views, likes, replies, reposts, quotes, shares                            | Followers                |
| TikTok           | Views, likes, comments, shares                                            | Not available            |
| LinkedIn page    | Impressions, reactions, comments, reposts, clicks                         | Followers                |
| LinkedIn profile | Impressions, reach, reactions, comments, reposts                          | Not available            |
| Pinterest        | Impressions, saves, pin clicks, outbound clicks, all for the last 90 days | Followers, monthly views |
| YouTube          | Views, likes, comments                                                    | Subscribers              |
| X                | Collection is paused                                                      | Collection is paused     |

Most networks also show an engagement rate: the share of people who reacted after seeing a post.

## When a number is missing

A missing number shows as "—". It means Zilfu could not get it, not that it is zero. Point at it to see why. The usual reasons:

- **The account needs reconnecting.** Select **Reconnect account** in the banner.
- **Nothing has been collected yet.** Come back in a few hours.
- **The network does not report it** for this account.

## Where your history starts

Posts you publish with Zilfu are always included. For Instagram, Facebook, and Threads, Zilfu also [imports recent posts](/docs/accounts#see-your-earlier-posts). Follower numbers start on the day Zilfu first collects them. Earlier ones cannot be recovered.

## Export to a spreadsheet

Select **Export CSV**. You get one row for each post in the range, with every number the network reports. Follower numbers are not included.

## Share one number

Select the share icon on a number to copy or download it as an image, ready for a post or a presentation.

## Share a report with a client

The owner can create a web page with live numbers that opens without a login.

1. Select **Share report**.
2. Choose the accounts. If you tick none, the report covers all of them.
3. Choose **Rolling** to always show the most recent days, or **Fixed** for exact dates.
4. Select **Create link** and send it.

The report shows your logo, your colour, and your name. The owner sets them in [Organization settings](/settings/organization), and can also hide the Zilfu name.

Links do not expire. **Rotate link** replaces the link, and **Delete** turns it off. A report cannot be edited, so delete it and create a new one.

> Anyone with the link can open the report. The numbers keep updating, even for fixed dates.

## Use analytics elsewhere

Read them with an [AI assistant](/docs/mcp-analytics), the [API](/docs/api-recipes#read-analytics), or the [CLI](/docs/cli-commands#zilfu-analytics-overview).
