import { Button } from "@zilfu/ui/button";
import {
  DropdownMenu,
  DropdownMenuCheckboxItem,
  DropdownMenuContent,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@zilfu/ui/dropdown-menu";
import { ChevronDownIcon, ListFilterIcon } from "lucide-react";
import { AccountAvatar } from "@/components/account-avatar";
import { cn } from "@/shared/lib/utils";

export interface MultiSelectOption {
  value: string;
  label: string;
  /**
   * An account behind the option. `social` badges the network onto the face,
   * which is how accounts are drawn everywhere else — pass it rather than
   * `icon`, which would set the network loose at the other end of the row.
   */
  account?: { avatar?: string | null; name: string; social?: string | null };
  icon?: React.ComponentType<{ className?: string }>;
}

/**
 * Dropdown that toggles a set of options on/off. An empty selection means "all";
 * the leading "All" item clears the selection. Mirrors the analytics account filter.
 */
export function MultiSelectFilter({
  options,
  selected,
  onChange,
  allLabel,
  noun,
  className,
  contentClassName,
}: {
  options: MultiSelectOption[];
  selected: string[];
  onChange: (next: string[]) => void;
  allLabel: string;
  noun: string;
  className?: string;
  contentClassName?: string;
}) {
  const toggle = (value: string) => {
    onChange(
      selected.includes(value)
        ? selected.filter((v) => {
            return v !== value;
          })
        : [...selected, value],
    );
  };

  const label =
    selected.length === 0
      ? allLabel
      : selected.length === 1
        ? (options.find((o) => {
            return o.value === selected[0];
          })?.label ?? `1 ${noun}`)
        : `${selected.length} ${noun}`;

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        {/*
         * Unboxed on purpose. This sits at the end of a row of tabs, above the
         * rule that closes the header, and an outlined trigger drew its own
         * bottom edge a few pixels over that rule — two near-parallel lines
         * reading as one badly-drawn one. Without the border there is only the
         * rule, and the trigger matches the borderless controls beside it.
         *
         * The label stays at full contrast in both states — it is the only
         * thing that says which accounts are in view, so it has to be readable
         * rather than tastefully faint. The icon carries the quieter tone.
         *
         * `-mr-2.5` cancels the button's own padding so the label ends flush
         * with the column edge rather than floating inside an invisible box.
         */}
        <Button
          variant="ghost"
          size="sm"
          className={cn("-mr-2.5 max-w-56 gap-1.5 font-normal", className)}
        >
          {/* Leading icon at the tabs' own size: without a border this is what
              carries the control at a glance, and it says "filter" before the
              label has to be read. */}
          <ListFilterIcon className="size-3.5 shrink-0 text-muted-foreground" />
          <span className="truncate">{label}</span>
          <ChevronDownIcon className="size-3.5 shrink-0 opacity-50" />
        </Button>
      </DropdownMenuTrigger>
      {/* Hangs from the trigger's right edge: the menu is wider than the trigger
          and this filter lives at the right end of a header row, so opening
          leftward keeps it on the page instead of running off it. */}
      <DropdownMenuContent className={cn("w-56", contentClassName)} align="end">
        <DropdownMenuCheckboxItem
          checked={selected.length === 0}
          onCheckedChange={() => {
            return selected.length > 0 && onChange([]);
          }}
          onSelect={(e) => {
            return e.preventDefault();
          }}
        >
          {allLabel}
        </DropdownMenuCheckboxItem>
        <DropdownMenuSeparator />
        {options.map((option) => {
          const OptionIcon = option.icon;

          return (
            <DropdownMenuCheckboxItem
              key={option.value}
              checked={selected.includes(option.value)}
              onCheckedChange={() => {
                return toggle(option.value);
              }}
              onSelect={(e) => {
                return e.preventDefault();
              }}
            >
              {option.account && (
                <AccountAvatar
                  social={option.account.social}
                  src={option.account.avatar}
                  name={option.account.name}
                  size="xs"
                />
              )}
              <span className="truncate">{option.label}</span>
              {OptionIcon && (
                <OptionIcon className="ml-auto size-4 shrink-0 text-muted-foreground" />
              )}
            </DropdownMenuCheckboxItem>
          );
        })}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
