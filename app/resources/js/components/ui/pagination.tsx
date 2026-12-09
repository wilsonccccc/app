import { Link, type InertiaLinkProps } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { ChevronLeftIcon, ChevronRightIcon, MoreHorizontalIcon } from "lucide-react";
import * as React from "react";
import { cn } from "@/shared/lib/utils";

function Pagination({ className, ...props }: React.ComponentProps<"nav">) {
  return (
    <nav
      role="navigation"
      aria-label="pagination"
      data-slot="pagination"
      className={cn("mx-auto flex w-full justify-center", className)}
      {...props}
    />
  );
}

function PaginationContent({ className, ...props }: React.ComponentProps<"ul">) {
  return (
    <ul
      data-slot="pagination-content"
      className={cn("flex items-center gap-1", className)}
      {...props}
    />
  );
}

function PaginationItem({ ...props }: React.ComponentProps<"li">) {
  return <li data-slot="pagination-item" {...props} />;
}

type PaginationLinkProps = {
  isActive?: boolean;
} & Pick<React.ComponentProps<typeof Button>, "size"> &
  Omit<InertiaLinkProps, "size">;

type PaginationDirectionProps = Omit<PaginationLinkProps, "text"> & { text?: string };

/**
 * A page step, as an anchor when it has an `href` and as a button when it does
 * not.
 *
 * The button form is for pagers that have to pass visit options `Link` does not
 * take — `reset`, most of all, which is how a table paging through a scroll prop
 * replaces its rows instead of stacking them. Those callers hand over an
 * `onClick` and drive the visit themselves.
 */
function PaginationLink({
  className,
  isActive,
  size = "icon",
  preserveScroll = true,
  preserveState = true,
  href,
  ...props
}: PaginationLinkProps) {
  const variant = isActive ? "outline" : "ghost";

  const shared = {
    "aria-current": isActive ? ("page" as const) : undefined,
    "data-slot": "pagination-link",
    "data-active": isActive,
  };

  if (href === undefined) {
    return (
      <Button
        type="button"
        variant={variant}
        size={size}
        className={cn(className)}
        {...shared}
        {...(props as React.ComponentProps<typeof Button>)}
      />
    );
  }

  return (
    <Button asChild variant={variant} size={size} className={cn(className)}>
      <Link
        href={href}
        preserveScroll={preserveScroll}
        preserveState={preserveState}
        {...shared}
        {...props}
      />
    </Button>
  );
}

function PaginationPrevious({ className, text = "Previous", ...props }: PaginationDirectionProps) {
  return (
    <PaginationLink
      aria-label="Go to previous page"
      size="default"
      className={cn("pl-2!", className)}
      {...props}
    >
      <ChevronLeftIcon data-icon="inline-start" />
      <span className="hidden sm:block">{text}</span>
    </PaginationLink>
  );
}

function PaginationNext({ className, text = "Next", ...props }: PaginationDirectionProps) {
  return (
    <PaginationLink
      aria-label="Go to next page"
      size="default"
      className={cn("pr-2!", className)}
      {...props}
    >
      <span className="hidden sm:block">{text}</span>
      <ChevronRightIcon data-icon="inline-end" />
    </PaginationLink>
  );
}

function PaginationEllipsis({ className, ...props }: React.ComponentProps<"span">) {
  return (
    <span
      aria-hidden
      data-slot="pagination-ellipsis"
      className={cn(
        "flex size-9 items-center justify-center [&_svg:not([class*='size-'])]:size-4",
        className,
      )}
      {...props}
    >
      <MoreHorizontalIcon />
      <span className="sr-only">More pages</span>
    </span>
  );
}

export {
  Pagination,
  PaginationContent,
  PaginationEllipsis,
  PaginationItem,
  PaginationLink,
  PaginationNext,
  PaginationPrevious,
};
