export type MediaTransformConfig = {
  transform: boolean;
  host: string | null;
};

export type ImageTransformOptions = {
  width?: number;
  height?: number;
  quality?: number;
  fit?: "cover" | "contain" | "scale-down" | "crop" | "pad";
  format?: "auto" | "webp" | "avif" | "jpeg";
};

/**
 * Rewrite a media URL to use Cloudflare's on-the-fly image resizing.
 *
 * Returns the URL unchanged when transforms are disabled or the URL is not
 * served from our media host (e.g. imported assets on a third-party CDN), so
 * callers can use it unconditionally with a safe fallback.
 */
export function buildImageUrl(
  url: string,
  options: ImageTransformOptions,
  config: MediaTransformConfig,
): string {
  if (!config.transform || !config.host || !url.startsWith(config.host)) {
    return url;
  }

  const params = [
    options.width != null && `width=${options.width}`,
    options.height != null && `height=${options.height}`,
    `quality=${options.quality ?? 75}`,
    `format=${options.format ?? "auto"}`,
    options.fit && `fit=${options.fit}`,
  ]
    .filter(Boolean)
    .join(",");

  const base = config.host.replace(/\/+$/, "");
  const path = url.slice(base.length).replace(/^\/+/, "");

  return `${base}/cdn-cgi/image/${params}/${path}`;
}
