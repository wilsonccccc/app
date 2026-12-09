import { useCallback, useState } from "react";
import { $fetch } from "@/shared/lib/api";
import type { Media } from "@/shared/types";

export type SignResponse = {
  upload_url: string;
  url: string;
  path: string;
  expires_at: string;
};

/** Presign a single file against `signEndpoint` and PUT it to the signed URL. */
export async function presignAndUpload(file: File, signEndpoint: string): Promise<SignResponse> {
  const mime = file.type;

  const sign = await $fetch<SignResponse>(signEndpoint, {
    method: "POST",
    // Declaring the size gets a file that is too large refused here, before it
    // is transferred, rather than after. The server measures the object anyway
    // once it lands, so nothing rests on this number being honest.
    body: { mime, size: file.size },
  });

  const putResponse = await fetch(sign.upload_url, {
    method: "PUT",
    headers: { "Content-Type": mime },
    body: file,
    credentials: "omit",
  });

  if (!putResponse.ok) {
    throw new Error(`Upload failed: ${putResponse.status}`);
  }

  return sign;
}

export function useMediaUpload(options?: { signEndpoint?: string }) {
  const signEndpoint = options?.signEndpoint ?? "/media/sign";
  const [media, setMedia] = useState<Media[]>([]);
  const [uploading, setUploading] = useState(false);

  const upload = useCallback(
    async (files: FileList) => {
      setUploading(true);

      try {
        const uploads = Array.from(files).map(async (file) => {
          const mime = file.type;

          const sign = await presignAndUpload(file, signEndpoint);

          return {
            id: 0,
            type: mime.startsWith("video/") ? "video" : "image",
            url: sign.url,
            name: file.name || null,
            mime,
            width: 0,
            height: 0,
            size: file.size,
            alt: null,
            order: 0,
          } satisfies Media;
        });

        const uploaded = await Promise.all(uploads);

        setMedia((prev) => {
          return [...prev, ...uploaded];
        });

        return uploaded;
      } finally {
        setUploading(false);
      }
    },
    [signEndpoint],
  );

  const remove = useCallback(async (url: string) => {
    setMedia((prev) => {
      return prev.filter((m) => {
        return m.url !== url;
      });
    });
  }, []);

  /**
   * Move one attachment within the list. The array's order is the order the
   * media publishes in — the server numbers it by index — so this is the only
   * thing that decides which image leads the post.
   */
  const reorder = useCallback((from: number, to: number) => {
    setMedia((prev) => {
      if (from === to || from < 0 || to < 0 || from >= prev.length || to >= prev.length) {
        return prev;
      }

      const next = [...prev];
      const [moved] = next.splice(from, 1);

      next.splice(to, 0, moved);

      return next;
    });
  }, []);

  const initialize = useCallback((existingMedia: Media[]) => {
    setMedia(existingMedia);
  }, []);

  const reset = useCallback(() => {
    setMedia([]);
  }, []);

  return { media, uploading, upload, remove, reorder, reset, initialize };
}
