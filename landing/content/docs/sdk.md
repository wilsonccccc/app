---
title: TypeScript SDK
description: Use the Zilfu API from TypeScript or JavaScript with typed requests and responses.
section: Developers
order: 650
updated_at: 2026-12-04
---

`@zilfu/sdk` is the official package for calling the [Zilfu API](/docs/api-quickstart) from TypeScript or JavaScript. It knows every endpoint, so your editor can suggest fields and catch mistakes.

It needs Node.js 18.17 or newer.

## Install

```bash
npm install @zilfu/sdk
```

## Make a request

Create a client with your [API key](/docs/api-quickstart#get-your-api-key):

```ts
import { createZilfuClient } from "@zilfu/sdk";

const zilfu = createZilfuClient({ token: process.env.ZILFU_TOKEN! });

const { data } = await zilfu.spaces.list();

for (const space of data!.data) {
  console.log(space.id, space.name);
}
```

> Use the SDK on a server only. In a browser, anyone could read your key.

## Schedule a post

Ids in the address go in `path`, filters go in `query`, and everything else goes in `body`.

```ts
await zilfu.posts.create({
  path: { space: "42" },
  body: {
    space_id: 42,
    at: Date.parse("2026-12-10T09:00:00Z"),
    items: [
      {
        account_id: 310,
        social: "linkedin",
        main: { content: "Our spring collection is here." },
      },
    ],
  },
});
```

Without `at`, the post publishes immediately. Add `is_draft: true` to save a draft.

## Handle errors

A failed request throws a `ZilfuApiError`:

```ts
import { ZilfuApiError } from "@zilfu/sdk";

try {
  await zilfu.posts.retry({ path: { space: 42, post: 8821 } });
} catch (error) {
  if (error instanceof ZilfuApiError) {
    console.error(error.status, error.message, error.errors);
  }
}
```

`status` is the HTTP status, or `0` if Zilfu could not be reached. `errors` lists each wrong field after a `422`. See [API errors](/docs/api-errors).

The SDK does not retry. After a `429`, wait before you send the request again.

## Find the right method

Methods follow the sections of the [API reference](/docs/api): `zilfu.posts.list`, `zilfu.queue.list`, `zilfu.media.sign`, `zilfu.analytics.get`, and so on.

## Use your own server

If you [host Zilfu yourself](/docs/self-hosting), set `baseUrl`:

```ts
const zilfu = createZilfuClient({
  baseUrl: "https://social.example.com/api",
  token: process.env.ZILFU_TOKEN!,
});
```
