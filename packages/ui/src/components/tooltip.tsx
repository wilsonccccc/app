import { Tooltip as TooltipPrimitive } from "radix-ui";
import * as React from "react";
import { cn } from "../lib/utils";

function TooltipProvider({
  delayDuration = 0,
  ...props
}: React.ComponentProps<typeof TooltipPrimitive.Provider>) {
  return (
    <TooltipPrimitive.Provider
      data-slot="tooltip-provider"
      delayDuration={delayDuration}
      {...props}
    />
  );
}

function Tooltip({ ...props }: React.ComponentProps<typeof TooltipPrimitive.Root>) {
  return <TooltipPrimitive.Root data-slot="tooltip" {...props} />;
}

function TooltipTrigger({ ...props }: React.ComponentProps<typeof TooltipPrimitive.Trigger>) {
  return <TooltipPrimitive.Trigger data-slot="tooltip-trigger" {...props} />;
}

/**
 * A label and an explanation want opposite things from this box. The default
 * shape — one centred line in a tight pill — is right for "Open" or "Delete",
 * and wrong for a paragraph: centred text with no leading and 6px of vertical
 * padding reads as a wall.
 *
 * `rich` switches to the prose shape: left-aligned column, roomier padding,
 * relaxed leading, and body text dropped to 75% so headings inside it have
 * something to be brighter than. Pair it with `TooltipItem` for term/definition
 * blocks — that pairing is where the hierarchy actually comes from.
 */
function TooltipContent({
  className,
  sideOffset = 0,
  arrow = true,
  rich = false,
  children,
  ...props
}: React.ComponentProps<typeof TooltipPrimitive.Content> & {
  arrow?: boolean;
  rich?: boolean;
}) {
  return (
    <TooltipPrimitive.Portal>
      <TooltipPrimitive.Content
        data-slot="tooltip-content"
        sideOffset={sideOffset}
        className={cn(
          "z-50 inline-flex w-fit max-w-xs origin-(--radix-tooltip-content-transform-origin) rounded-md bg-foreground text-xs text-background has-data-[slot=kbd]:pr-1.5 data-[side=bottom]:slide-in-from-top-2 data-[side=left]:slide-in-from-right-2 data-[side=right]:slide-in-from-left-2 data-[side=top]:slide-in-from-bottom-2 **:data-[slot=kbd]:relative **:data-[slot=kbd]:isolate **:data-[slot=kbd]:z-50 **:data-[slot=kbd]:rounded-sm data-[state=delayed-open]:animate-in data-[state=delayed-open]:fade-in-0 data-[state=delayed-open]:zoom-in-95 data-open:animate-in data-open:fade-in-0 data-open:zoom-in-95 data-closed:animate-out data-closed:fade-out-0 data-closed:zoom-out-95",
          rich
            ? "max-w-60 flex-col items-start gap-2.5 rounded-lg p-3 text-left leading-relaxed text-background/75"
            : "items-center gap-1.5 px-3 py-1.5",
          className,
        )}
        {...props}
      >
        {children}
        {arrow && (
          <TooltipPrimitive.Arrow className="z-50 size-2.5 translate-y-[calc(-50%_-_2px)] rotate-45 rounded-[2px] bg-foreground fill-foreground" />
        )}
      </TooltipPrimitive.Content>
    </TooltipPrimitive.Portal>
  );
}

/**
 * A term and what it means, inside a `rich` tooltip. The term is brighter and
 * heavier and sits tight against its own text (gap-0.5) so it groups with it
 * rather than floating between blocks, which the content's gap-2.5 keeps apart.
 */
function TooltipItem({
  term,
  className,
  children,
  ...props
}: React.ComponentProps<"div"> & { term: React.ReactNode }) {
  return (
    <div data-slot="tooltip-item" className={cn("flex flex-col gap-0.5", className)} {...props}>
      <span className="font-medium text-background">{term}</span>
      {children}
    </div>
  );
}

export { Tooltip, TooltipContent, TooltipItem, TooltipProvider, TooltipTrigger };
