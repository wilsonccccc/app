import { Avatar, AvatarFallback, AvatarImage } from "@zilfu/ui/avatar";
import type { ReactNode } from "react";
import { cn } from "@/shared/lib/utils";
import { platformNetworkName } from "@/shared/platforms/registry";
import { useSocials } from "@/shared/platforms/use-socials";

export type AccountAvatarSize = "xs" | "sm" | "md" | "lg" | "xl";

/**
 * Every size the mark comes in, with the badge and its glyph scaled to match.
 *
 * They travel together on purpose: a badge sized independently of its avatar is
 * how the app ended up with nine slightly different versions of this mark. Add
 * a row here rather than reaching for `className` to resize one in place.
 */
const SIZES: Record<
  AccountAvatarSize,
  { root: string; badge: string; icon: string; fallback: string }
> = {
  xs: {
    root: "size-6",
    badge: "-right-0.5 -bottom-0.5 size-3.5 rounded-[0.3rem]",
    icon: "size-2",
    fallback: "text-[10px]",
  },
  sm: {
    root: "size-7",
    badge: "-right-0.5 -bottom-0.5 size-4 rounded-[0.35rem]",
    icon: "size-2.5",
    fallback: "text-[11px]",
  },
  md: {
    root: "size-8",
    badge: "-right-0.5 -bottom-0.5 size-4.5 rounded-[0.4rem]",
    icon: "size-3",
    fallback: "text-xs",
  },
  lg: {
    root: "size-10",
    badge: "-right-1 -bottom-1 size-5.5 rounded-[0.5rem]",
    icon: "size-3.5",
    fallback: "text-sm",
  },
  xl: {
    root: "size-12",
    badge: "-right-1 -bottom-1 size-6.5 rounded-[0.6rem]",
    icon: "size-4",
    fallback: "text-base",
  },
};

/**
 * An account's face with its network badged onto it — the one mark the app uses
 * wherever an account has to be identified.
 *
 * It replaces nine hand-rolled versions that disagreed on badge shape, size,
 * surface and whether the glyph kept its brand colour, so the same account
 * looked like a different thing in the sidebar, the roster and the composer.
 *
 * The badge is a rounded square, not a disc: the avatar is already a circle and
 * several of the platform marks are circles themselves, so disc-on-disc read as
 * a pair of blobs. It sits on `bg-card` — white in light, the raised grey in
 * dark — which is also the sidebar's surface, so one treatment works on every
 * background the app puts this on. The glyph keeps its brand colour, because
 * colour is what makes the network readable at 14px.
 */
export function AccountAvatar({
  social,
  src,
  name,
  size = "md",
  announceNetwork = false,
  className,
  children,
}: {
  /** Platform id (`Account.social`). No badge when absent or unrecognised. */
  social?: string | null;
  src?: string | null;
  /** Supplies the fallback initial and, with `announceNetwork`, the sr-only name. */
  name?: string | null;
  size?: AccountAvatarSize;
  /**
   * Say "<name> on <network>" to assistive tech. Off by default: most rows
   * already name the account and its network beside the mark, and repeating it
   * there just makes the row longer to listen to. Turn it on where the mark
   * stands alone — a table cell, a bare roster.
   */
  announceNetwork?: boolean;
  className?: string;
  /** Extra overlays (a status dot, say), positioned against the avatar box. */
  children?: ReactNode;
}) {
  const { socials } = useSocials();

  const platform = social
    ? socials.find((s) => {
        return s.id === social;
      })
    : undefined;

  const Icon = platform?.icon;
  const sizes = SIZES[size];

  return (
    <span
      data-slot="account-avatar"
      data-size={size}
      className={cn("relative inline-flex shrink-0", sizes.root, className)}
    >
      <Avatar className="size-full">
        {src && <AvatarImage src={src} alt="" />}
        <AvatarFallback className={sizes.fallback}>
          {(name ?? "").trim().charAt(0).toUpperCase() || "?"}
        </AvatarFallback>
      </Avatar>
      {Icon && (
        <span
          aria-hidden
          data-slot="account-avatar-badge"
          className={cn(
            "absolute z-10 flex items-center justify-center bg-card shadow-xs ring-1 ring-black/10 dark:ring-white/15",
            sizes.badge,
          )}
        >
          <Icon className={cn(sizes.icon, platform?.color)} />
        </span>
      )}
      {announceNetwork && (
        <span className="sr-only">
          {name ?? "Account"}
          {social ? ` on ${platformNetworkName(social)}` : ""}
        </span>
      )}
      {children}
    </span>
  );
}
