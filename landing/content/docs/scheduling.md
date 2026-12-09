---
title: Scheduling
description: Schedule posts for a date and time, set up weekly posting times, and move posts in the calendar.
section: Using Zilfu
order: 220
updated_at: 2026-12-04
---

You can give a post an exact date and time, or let it take the next free time in a weekly schedule.

## Pick a date and time

In the composer, open the arrow next to the main button and select **Pick date & time**. You can also type it, for example "tomorrow 9am".

> A new post starts with the current time. If you select **Schedule** without changing it, the post goes out within about a minute.

## Set up posting times

Posting times are the weekly times when you like to publish, such as Tuesday at 09:00. With them you can line up a week of posts without thinking about the clock.

1. Open [**Settings → Posting times**](/posts?panel=settings&settings=posting-times). You need to be an owner or manager.
2. Choose the days and a time.
3. Select **Add**.

A new workspace has none, so add a few first.

Now choose **Next slot** in the composer. The post takes the next free time. A time is free when no other post in the workspace is scheduled for exactly that moment, on any account.

If no post takes a time, nothing happens. Zilfu never makes up or repeats a post.

Deleting a posting time does not move posts that already use it.

## Set the timezone

Posting times use the timezone of your **organization**. The owner can change it in [Organization settings](/settings/organization). It applies to every workspace, and posts already scheduled keep their time.

The calendar and the date picker use the timezone of **your computer**. If your computer and your organization are in different timezones, check the time on the post before you save.

## Move a post in the calendar

Drag a post to another day. It keeps its time. To change the time, open the post.

You cannot drag a post to a day that has passed, and you can only move posts you wrote.

> Dragging a failed post changes its date but does not send it again. [Retry it](/docs/troubleshooting#retry-a-failed-post) instead.

## How exact is the time?

Zilfu checks for posts every minute, so a post normally starts within a minute of its time. Videos can take several minutes, because the network has to process them first.

If something goes wrong, Zilfu tries again on its own, up to three times in a few minutes. After that the post moves to **Errors**.
