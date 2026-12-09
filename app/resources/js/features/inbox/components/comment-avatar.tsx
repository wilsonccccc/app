import { AccountAvatar, type AccountAvatarSize } from "@/components/account-avatar";
import type { InboxComment } from "../types";

/**
 * The commenter's face, badged with the network the comment came in on — the
 * account's `social`, since the commenter has no platform of their own here.
 */
export function CommentAvatar({
  comment,
  size = "md",
}: {
  comment: InboxComment;
  size?: AccountAvatarSize;
}) {
  return (
    <AccountAvatar
      social={comment.account?.social}
      src={comment.author_avatar}
      name={comment.author_username}
      size={size}
    />
  );
}
