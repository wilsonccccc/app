import { router } from "@inertiajs/react";
import { useConfirmation } from "@/shared/hooks/use-confirmation";
import type { Post } from "@/shared/types";

interface DeletePostOptions {
  onSuccess?: () => void;
}

/** Delete a post after user confirmation. */
export function useDeletePost(spaceId: number) {
  const { confirm } = useConfirmation();

  const deletePost = async (post: Post, options?: DeletePostOptions) => {
    if (
      await confirm({
        message: "Delete this post?",
        description:
          "This permanently deletes the post. Content already published remains on the platform.",
        confirmLabel: "Delete",
        destructive: true,
      })
    ) {
      router.delete(`/spaces/${spaceId}/posts/${post.id}`, {
        preserveState: true,
        onSuccess: options?.onSuccess,
      });
    }
  };

  return { deletePost };
}
