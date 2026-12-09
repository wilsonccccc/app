import { PanelLeftIcon } from "lucide-react";
import { useSidebar } from "@/components/ui/sidebar";

/**
 * The shell's bar below `md`, where the sidebar becomes a sheet and this is the
 * only way to open it.
 *
 * Opening the sidebar is its whole job, so the bar is a single pill — the icon
 * and the page's name in one tap target — rather than a full-width band with a
 * divider between the two. It carries no background of its own: it takes the
 * colour of whatever surface sits under it (the inset switches to the card's
 * colour when a card page is showing), so it reads as the top of the page
 * rather than as a strip of chrome above it.
 *
 * Its `h-12` (3rem) is mirrored in PageShell's card variant, which subtracts
 * it from the viewport to size itself.
 */
export function MobileBar({ title }: { title?: string }) {
  const { toggleSidebar } = useSidebar();

  return (
    <header className="flex h-12 shrink-0 items-center px-3 md:hidden">
      <button
        type="button"
        data-sidebar="trigger"
        onClick={toggleSidebar}
        className="inline-flex h-8 max-w-full min-w-0 cursor-pointer items-center gap-2 rounded-full border border-border/60 bg-muted/40 pr-3.5 pl-2.5 text-sm font-medium transition-[background-color,scale] outline-none hover:bg-muted/70 focus-visible:ring-[3px] focus-visible:ring-ring/50 active:scale-[0.97]"
      >
        <PanelLeftIcon className="size-4 shrink-0 text-muted-foreground" />
        <span className="sr-only">Toggle Sidebar</span>
        {title && <span className="truncate">{title}</span>}
      </button>
    </header>
  );
}
