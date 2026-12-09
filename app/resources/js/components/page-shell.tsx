import type { ReactNode } from "react";
import { cn } from "@/shared/lib/utils";

/**
 * The card the app's main surfaces sit in: flush against the sidebar, whose
 * edge is the only divider, scrolling inside itself rather than moving the page.
 *
 * Below `md` the negative margins cancel the layout's own padding so the card
 * runs edge to edge.
 *
 * `3rem` is the shell's bar (MobileBar) above the card on small screens, and
 * `--app-banner-h` is however many pinned bars the window is carrying. Both
 * belong to the layout, not to any one page, which is why this is a variant
 * rather than a class string each page keeps its own copy of.
 */
const CARD_VARIANT = {
  root: "-mx-4 -mb-4 h-[calc(100svh-var(--app-banner-h,0px)-3rem)] min-h-0 overflow-hidden bg-sidebar md:absolute md:inset-y-0 md:right-0 md:left-0 md:mx-0 md:mb-0 md:h-auto",
  header: "mx-0 gap-4 bg-transparent px-5 pt-4 md:pt-4",
  /** Stacked, because the card's header band is tighter than a page's. */
  titleContent: "flex-col items-start gap-0.5",
} as const;

/**
 * The frame a full-width page hangs off: a header carrying the title, its
 * actions and an optional row of tabs. Most pages use a divider where the
 * content starts; toolbar-style pages can opt out and provide their own frame.
 *
 * The header runs full-bleed (`-mx-4 px-4` against the layout's own padding) so
 * its optional border reaches both edges of the page while everything inside
 * it lines up with the content below. Nothing here is sticky: the page itself
 * does not scroll — a page that hands its body its own scroll box does.
 *
 * No bottom padding, deliberately: a tab row runs to the header's edge so the
 * active tab's underline lands on the border rather than floating above it.
 * Anything else in that slot lifts itself off the line. The compact top padding
 * keeps the title band connected to the controls below; below `md` the layout's
 * own bar already names the page.
 */
export function PageShell({
  className,
  variant = "default",
  title,
  description,
  actions,
  tabs,
  divider,
  headerClassName,
  titleContentClassName,
  children,
}: {
  className?: string;
  /** `card` is the floating surface; `default` is a plain full-width page. */
  variant?: "default" | "card";
  title?: string;
  description?: string;
  actions?: ReactNode;
  tabs?: ReactNode;
  divider?: boolean;
  headerClassName?: string;
  titleContentClassName?: string;
  children: ReactNode;
}) {
  const card = variant === "card";

  return (
    <div data-shell={variant} className={cn("flex flex-col", card && CARD_VARIANT.root, className)}>
      {/* A page with none of these draws its own header inside `children`. */}
      {(title || actions || tabs) && (
        <div
          className={cn(
            "-mx-4 flex flex-col gap-4 bg-background px-4 pt-4 md:pt-6",
            card && CARD_VARIANT.header,
            (divider ?? !card) && "border-b",
            headerClassName,
          )}
        >
          {/* `sm:justify-end` holds the actions against the right edge in the band
            where the row is horizontal but the title is still hidden. */}
          {(title || actions) && (
            <div className="mx-auto flex w-full max-w-6xl flex-col gap-3 sm:flex-row sm:items-center sm:justify-end md:justify-between">
              {/* Below md the layout's bar already names the page; a second title
                would only repeat it. */}
              {title && (
                <div
                  className={cn(
                    "hidden items-baseline gap-3 md:flex",
                    card && CARD_VARIANT.titleContent,
                    titleContentClassName,
                  )}
                >
                  <h1 className="shrink-0 text-lg font-medium">{title}</h1>
                  {description && <p className="text-sm text-muted-foreground">{description}</p>}
                </div>
              )}
              {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
            </div>
          )}

          {tabs && (
            <div className="mx-auto flex w-full max-w-6xl items-end justify-between gap-3">
              {tabs}
            </div>
          )}
        </div>
      )}

      {children}
    </div>
  );
}

/**
 * The scroll region a page uses when its body owns its own scrolling rather
 * than letting the page move — everything but the padding, which is the
 * caller's since it varies by surface.
 *
 * `scrollbar-gutter: stable both-edges` is the whole reason this is shared. A
 * classic scrollbar takes its width out of the scroll box's content area, so a
 * `mx-auto` column inside centres within a box narrower than the header's and
 * lands half a scrollbar to the left of it — 5.5px on an 11px scrollbar, which
 * is small enough to read as sloppy alignment rather than as a scrollbar and
 * large enough to see. Reserving the gutter on *both* edges keeps the content
 * box centred on the same axis as the header's, so the two columns line up with
 * a scrollbar and without one.
 *
 * Not `stable` alone: that reserves one edge only, which fixes the jump when a
 * scrollbar appears but leaves the column permanently off-centre.
 */
export const PAGE_SHELL_SCROLLER =
  "min-h-0 min-w-0 flex-1 overflow-x-hidden overflow-y-auto overscroll-contain [scrollbar-gutter:stable_both-edges]";

/**
 * {@link PAGE_SHELL_SCROLLER} for a body that runs flush-left against the
 * header's padding instead of centring a column. Here a gutter on the leading
 * edge is the misalignment: with classic scrollbars it pushes every row a
 * scrollbar's width right of the header above it. Reserving the trailing edge
 * alone keeps the left edges together and still stops the jump when a
 * scrollbar appears.
 */
export const PAGE_SHELL_FLUSH_SCROLLER =
  "min-h-0 min-w-0 flex-1 overflow-x-hidden overflow-y-auto overscroll-contain [scrollbar-gutter:stable]";

/**
 * The content column under a {@see PageShell}, at the same width as the
 * header's. A page whose body owns its own scroll region lays that out itself
 * and skips this.
 */
export function PageShellBody({
  className,
  children,
}: {
  className?: string;
  children: ReactNode;
}) {
  return (
    <div className={cn("mx-auto flex w-full max-w-6xl flex-col gap-6 pt-6 pb-12", className)}>
      {children}
    </div>
  );
}
