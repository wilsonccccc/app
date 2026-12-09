import { usePage } from "@inertiajs/react";
import { useCallback } from "react";
import { buildImageUrl, type ImageTransformOptions } from "@/shared/lib/image";

/**
 * Returns a function that rewrites media image URLs through Cloudflare's
 * on-the-fly resizing, using the transform config shared from the backend.
 */
export function useMediaImage() {
  const media = usePage().props.media;
  const transform = media?.transform ?? false;
  const host = media?.host ?? null;

  return useCallback(
    (url: string, options: ImageTransformOptions) => {
      return buildImageUrl(url, options, { transform, host });
    },
    [transform, host],
  );
}
