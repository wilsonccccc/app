import { LightbulbIcon } from "lucide-react";
import { SidebarMenuButton, SidebarMenuItem } from "@/components/ui/sidebar";
import { cn } from "@/shared/lib/utils";

/**
 * Standing invitation to the public roadmap.
 *
 * It sits in the footer rather than the nav because it is not a place in the
 * app: pinned under the pages, it stays reachable from every one of them
 * without taking a turn in the list people navigate by.
 *
 * A plain row, matched to the support link above it. The two are the same kind
 * of thing — ways to reach us rather than places to go — so they carry the same
 * weight; the tinted surface this row used to wear made a pair read as two
 * unrelated items, and spent the sidebar's only colour on the quieter of them.
 * A row, not a menu: it shares the support link's SidebarMenu in the footer, so
 * the two sit a nav gap apart rather than a footer one.
 */
export function NavFeedback({ layout = "default" }: { layout?: "default" | "panel" }) {
  return (
    <SidebarMenuItem>
      <SidebarMenuButton
        asChild
        tooltip="Feedback & Roadmap"
        className={cn(
          "transition-[width,height,padding,color,background-color] duration-150",
          layout === "panel"
            ? "h-8 gap-2 rounded-lg px-2 text-sidebar-foreground/60"
            : "h-9 rounded-xl px-3",
        )}
      >
        <a href="https://zilfu.featurebase.app/" target="_blank" rel="noopener noreferrer">
          {/* Matched to the support row above it, and through it to the nav
              rows: same icon box, so all three share one column. */}
          <span
            className={cn(
              "flex shrink-0 items-center justify-center",
              layout === "panel" ? "size-4" : "size-7",
            )}
          >
            <LightbulbIcon />
          </span>
          <span>Feedback &amp; Roadmap</span>
        </a>
      </SidebarMenuButton>
    </SidebarMenuItem>
  );
}
