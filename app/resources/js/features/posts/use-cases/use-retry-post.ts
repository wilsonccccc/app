import { router } from "@inertiajs/react";
import { useState } from "react";
import type { Post } from "@/shared/types";

/** Re-queue a failed post, tracking in-flight retries for row spinners. */
export function useRetryPost(spaceId: number) {
  const [pendingRetries, setPendingRetries] = useState<Set<number>>(new Set());

  const retryPost = (post: Post) => {
    setPendingRetries((prev) => {
      return new Set(prev).add(post.id);
    });
    router.post(
      `/spaces/${spaceId}/posts/${post.id}/retry`,
      {},
      {
        preserveState: true,
        preserveScroll: true,
        onFinish: () => {
          setPendingRetries((prev) => {
            const next = new Set(prev);

            next.delete(post.id);

            return next;
          });
        },
      },
    );
  };

  return { retryPost, pendingRetries };
}
