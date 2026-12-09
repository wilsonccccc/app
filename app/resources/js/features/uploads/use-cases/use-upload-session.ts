import { useState } from "react";
import { useMediaUpload } from "@/shared/hooks/use-media-upload";
import { $fetch } from "@/shared/lib/api";
import type { SessionItem, UploadSession } from "../types";

/**
 * Guest upload session flow: presign+upload files, append/remove items on the
 * session, and mark it complete. All endpoints are token-scoped (no auth).
 */
export function useUploadSession(session: UploadSession) {
  const [items, setItems] = useState<SessionItem[]>(session.items);
  const [completed, setCompleted] = useState(session.status === "completed");
  const [completing, setCompleting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const { uploading, upload } = useMediaUpload({
    signEndpoint: `/uploads/${session.token}/sign`,
  });

  const locked = completed || session.is_expired;

  async function addFiles(files: FileList | null) {
    if (!files || files.length === 0 || locked) {
      return;
    }

    setError(null);
    try {
      const uploaded = await upload(files);
      const next: SessionItem[] = [];

      for (const m of uploaded) {
        const item: SessionItem = {
          url: m.url,
          type: m.type === "video" ? "video" : "image",
          ...(m.name ? { name: m.name } : {}),
        };

        await $fetch(`/uploads/${session.token}/append`, {
          method: "POST",
          body: item,
        });
        next.push(item);
      }

      setItems((prev) => {
        return [...prev, ...next];
      });
    } catch (e) {
      setError(e instanceof Error ? e.message : "Upload failed.");
    }
  }

  async function removeItem(url: string) {
    if (locked) {
      return;
    }

    setError(null);
    try {
      await $fetch(`/uploads/${session.token}/remove`, {
        method: "POST",
        body: { url },
      });
      setItems((prev) => {
        return prev.filter((m) => {
          return m.url !== url;
        });
      });
    } catch (e) {
      setError(e instanceof Error ? e.message : "Failed to remove item.");
    }
  }

  async function complete() {
    if (locked || items.length === 0) {
      return;
    }

    setCompleting(true);
    setError(null);
    try {
      await $fetch(`/uploads/${session.token}/complete`, { method: "POST" });
      setCompleted(true);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Failed to mark as done.");
    } finally {
      setCompleting(false);
    }
  }

  return { items, completed, completing, error, uploading, locked, addFiles, removeItem, complete };
}
