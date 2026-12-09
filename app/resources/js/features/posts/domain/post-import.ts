import type { Post } from "@/shared/types";

/**
 * Posts pulled in from a platform for analytics are stamped with
 * `metadata.imported_at` (see `App\Actions\ImportPost`). They were never
 * scheduled through Zilfu, so their `scheduled_at` is legitimately empty —
 * the UI labels them rather than leaving a bare em dash to read as a bug.
 */
export function isImported(post: Pick<Post, "metadata">): boolean {
  return Boolean(post.metadata?.imported_at);
}
