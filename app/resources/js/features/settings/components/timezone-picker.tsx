import { Button } from "@zilfu/ui/button";
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from "@zilfu/ui/command";
import { Popover, PopoverContent, PopoverTrigger } from "@zilfu/ui/popover";
import { Check, ChevronsUpDown } from "lucide-react";
import { useState } from "react";
import { useTimezones } from "@/shared/hooks/use-timezones";
import { cn } from "@/shared/lib/utils";

export function TimezonePicker({
  value,
  onChange,
}: {
  value: string;
  onChange: (timezone: string) => void;
}) {
  const { timezones } = useTimezones();
  const [open, setOpen] = useState(false);

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button
          type="button"
          aria-label="Timezone"
          variant="outline"
          role="combobox"
          aria-expanded={open}
          className="w-full justify-between"
        >
          {/* Buttons never wrap, so on a narrow panel this label decides
                  how wide the row wants to be. Truncating keeps that decision
                  with the panel. */}
          <span className="truncate">
            {timezones.find((timezone) => {
              return timezone.value === value;
            })?.label ?? value}
          </span>
          <ChevronsUpDown className="opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-(--radix-popover-trigger-width) p-0" align="start">
        <Command>
          <CommandInput placeholder="Search timezone..." />
          <CommandList>
            <CommandEmpty>No timezone found.</CommandEmpty>
            <CommandGroup>
              {timezones.map((timezone) => {
                return (
                  <CommandItem
                    key={timezone.value}
                    value={timezone.label}
                    onSelect={() => {
                      onChange(timezone.value);
                      setOpen(false);
                    }}
                  >
                    {timezone.label}
                    <Check
                      className={cn(
                        "ml-auto",
                        value === timezone.value ? "opacity-100" : "opacity-0",
                      )}
                    />
                  </CommandItem>
                );
              })}
            </CommandGroup>
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}
