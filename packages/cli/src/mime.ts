/** The MIME types `POST /media/sign` accepts. */
export type UploadMime =
  | "image/jpeg"
  | "image/png"
  | "image/webp"
  | "video/mp4"
  | "video/quicktime";

/**
 * Anything outside this map is rejected server-side, so the CLI refuses it
 * before spending a round trip.
 */
const MIME_BY_EXTENSION: Record<string, UploadMime> = {
  jpg: "image/jpeg",
  jpeg: "image/jpeg",
  png: "image/png",
  webp: "image/webp",
  mp4: "video/mp4",
  mov: "video/quicktime",
};

export type MediaType = "image" | "video";

function extensionOf(value: string): string {
  const withoutQuery = value.split(/[?#]/)[0] ?? "";
  const lastDot = withoutQuery.lastIndexOf(".");

  return lastDot === -1 ? "" : withoutQuery.slice(lastDot + 1).toLowerCase();
}

/** Maps a local file path to the MIME type the sign endpoint expects. */
export function mimeForPath(path: string): UploadMime {
  const mime = MIME_BY_EXTENSION[extensionOf(path)];

  if (!mime) {
    throw new Error(
      `Unsupported file type: ${path}\n` +
        `Zilfu accepts ${Object.keys(MIME_BY_EXTENSION).join(", ")}.`,
    );
  }

  return mime;
}

export function mediaTypeForMime(mime: string): MediaType {
  return mime.startsWith("video/") ? "video" : "image";
}

/**
 * Infers whether a media URL is an image or a video from its extension. Upload
 * URLs minted by `zilfu media upload` always carry one of the known
 * extensions, so this only fails on hand-written URLs.
 */
export function mediaTypeForUrl(url: string): MediaType {
  const mime = MIME_BY_EXTENSION[extensionOf(url)];

  if (!mime) {
    throw new Error(
      `Cannot tell whether this is an image or a video: ${url}\n` +
        `Use a URL ending in ${Object.keys(MIME_BY_EXTENSION).join(", ")}, ` +
        "or upload the file with `zilfu media upload` first.",
    );
  }

  return mediaTypeForMime(mime);
}
