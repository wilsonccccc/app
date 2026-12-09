import type { InboxComment, ThreadTurn } from "../types";

/**
 * The root comment plus every later turn, as one uniform oldest-first log.
 *
 * The resource excludes the root from `thread`, so without this the root has to
 * be special-cased into an author-less entry beside fully attributed ones.
 */
export function conversationTurns(comment: InboxComment): ThreadTurn[] {
  const root: ThreadTurn = {
    key: `root-${comment.id}`,
    direction: "incoming",
    source: "platform",
    content: comment.content,
    at: comment.remote_created_at,
    permalink: comment.permalink,
    author_username: comment.author_username,
    author_name: comment.author_name,
    author_avatar: comment.author_avatar,
    is_verified: comment.is_verified,
    status: null,
    error: null,
    reply_id: null,
  };

  return [root, ...(comment.thread ?? [])];
}
