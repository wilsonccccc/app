import { Button } from "@zilfu/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuTrigger,
} from "@zilfu/ui/dropdown-menu";
import { ChevronDownIcon } from "lucide-react";
import { cn } from "@/shared/lib/utils";

export interface SingleSelectOption<T extends string> {
  value: T;
  label: string;
}

/**
 * Dropdown that picks exactly one option. The unboxed trigger is deliberately the
 * same as {@link MultiSelectFilter}'s so the two can sit side by side in a header
 * row and read as one set of controls rather than two unrelated ones.
 */
export function SingleSelectFilter<T extends string>({
  options,
  value,
  onChange,
  icon: Icon,
  label,
  className,
  contentClassName,
}: {
  options: SingleSelectOption<T>[];
  value: T;
  onChange: (next: T) => void;
  icon: React.ComponentType<{ className?: string }>;
  /** Accessible name — the trigger only shows the selected option. */
  label: string;
  className?: string;
  contentClassName?: string;
}) {
  const selected = options.find((option) => {
    return option.value === value;
  });

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button
          variant="ghost"
          size="sm"
          aria-label={label}
          className={cn("max-w-56 gap-1.5 font-normal", className)}
        >
          <Icon className="size-3.5 shrink-0 text-muted-foreground" />
          <span className="truncate">{selected?.label ?? label}</span>
          <ChevronDownIcon className="size-3.5 shrink-0 opacity-50" />
        </Button>
      </DropdownMenuTrigger>
      {/* Opens leftward for the same reason the account filter does: these live at
          the right end of a header row and the menu is wider than its trigger. */}
      <DropdownMenuContent className={cn("w-48", contentClassName)} align="end">
        <DropdownMenuRadioGroup
          value={value}
          onValueChange={(next) => {
            return onChange(next as T);
          }}
        >
          {options.map((option) => {
            return (
              <DropdownMenuRadioItem key={option.value} value={option.value}>
                {option.label}
              </DropdownMenuRadioItem>
            );
          })}
        </DropdownMenuRadioGroup>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
