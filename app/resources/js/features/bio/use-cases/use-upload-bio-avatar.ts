import { router } from "@inertiajs/react";
import { useState } from "react";
import { useSpace } from "@/shared/hooks/use-space";
import { $fetch } from "@/shared/lib/api";

/** Upload a new bio page avatar, then refresh the bioPage prop. */
export function useUploadBioAvatar() {
  const { space } = useSpace();
  const [uploading, setUploading] = useState(false);

  const upload = async (file: File) => {
    setUploading(true);
    try {
      const formData = new FormData();

      formData.append("file", file);
      await $fetch(`/spaces/${space?.id}/bio/avatar`, { method: "POST", body: formData });
      router.reload({ only: ["bioPage"] });
    } catch (e) {
      console.error("Failed to upload avatar", e);
    } finally {
      setUploading(false);
    }
  };

  return { uploading, upload };
}
