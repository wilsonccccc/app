import { readFile } from "node:fs/promises";
import { basename } from "node:path";
import { defineCommand } from "citty";
import { mediaTypeForMime, mimeForPath } from "../mime";
import { print } from "../output";
import { clientFor, globalArgs, guard, toSpaceId, wantsJson } from "./_shared";

const upload = defineCommand({
  meta: {
    name: "upload",
    description: "Upload a local file and print a URL you can attach to a post",
  },
  args: {
    ...globalArgs,
    file: { type: "string", required: true, description: "Path to the file" },
    space: {
      type: "string",
      description: "Also add the upload to this space's media library",
    },
  },
  run: ({ args }) => {
    return guard(async () => {
      const path = String(args["file"]);
      const mime = mimeForPath(path);
      const body = await readFile(path);

      const api = clientFor(args);
      const signed = await api.media.sign({ body: { mime } });

      if (!signed.data) {
        throw new Error("The API returned no upload URL.");
      }

      const { upload_url: uploadUrl, url } = signed.data;

      // The presigned PUT goes straight to S3, so it bypasses the SDK client
      // and its bearer token entirely — the signature is the whole auth.
      const res = await fetch(uploadUrl, {
        method: "PUT",
        headers: { "Content-Type": mime },
        body: new Uint8Array(body),
      });

      if (!res.ok) {
        throw new Error(
          `Upload failed: ${res.status} ${res.statusText}\n` +
            "The signed URL expires 15 minutes after it is issued.",
        );
      }

      const type = mediaTypeForMime(mime);

      if (args["space"] !== undefined) {
        const space = toSpaceId(args["space"]);

        await api.media.create({
          path: { space },
          body: { url, type, mime, name: basename(path) },
        });
      }

      print({ url, type, mime }, { json: wantsJson(args) });
    });
  },
});

export const media = defineCommand({
  meta: { name: "media", description: "Upload and manage media" },
  subCommands: { upload },
});
