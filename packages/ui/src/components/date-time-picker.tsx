import { format, startOfToday } from "date-fns";
import { CalendarIcon } from "lucide-react";
import { Popover as PopoverPrimitive } from "radix-ui";
import { useRef, useState } from "react";
import { cn } from "../lib/utils";
import { Button } from "./button";
import { Calendar } from "./calendar";
import { ScrollArea } from "./scroll-area";

interface DateTimePickerProps {
  value: Date | undefined;
  onChange: (date: Date | undefined) => void;
  placeholder?: string;
  /** Marks the trigger itself: ARIA validity is ignored on a wrapping div. */
  invalid?: boolean;
  /** Id of the line explaining the refusal, read out with the trigger. */
  describedBy?: string;
}

const hours = Array.from({ length: 24 }, (_, i) => {
  return i;
});

const minutes = Array.from({ length: 60 }, (_, i) => {
  return i;
});

export function DateTimePicker({
  value,
  onChange,
  placeholder = "Pick date & time",
  invalid,
  describedBy,
}: DateTimePickerProps) {
  const [open, setOpen] = useState(false);
  const containerRef = useRef<HTMLDivElement>(null);

  const handleDateSelect = (date: Date | undefined) => {
    if (!date) {
      return;
    }

    const next = new Date(date);

    if (value) {
      next.setHours(value.getHours(), value.getMinutes());
    }

    onChange(next);
  };

  const handleTimeChange = (type: "hour" | "minute", val: number) => {
    const next = new Date(value ?? new Date());

    if (type === "hour") {
      next.setHours(val);
    } else {
      next.setMinutes(val);
    }

    onChange(next);
  };

  return (
    <div ref={containerRef}>
      <PopoverPrimitive.Root open={open} onOpenChange={setOpen}>
        <PopoverPrimitive.Trigger asChild>
          <Button
            type="button"
            variant="outline"
            aria-invalid={invalid}
            aria-describedby={describedBy}
            className={cn(
              "w-full justify-start text-left font-normal",
              !value && "text-muted-foreground",
            )}
          >
            <CalendarIcon className="mr-2 h-4 w-4" />
            {value ? format(value, "MMM d, yyyy HH:mm") : placeholder}
          </Button>
        </PopoverPrimitive.Trigger>
        <PopoverPrimitive.Portal container={containerRef.current}>
          <PopoverPrimitive.Content
            align="start"
            sideOffset={4}
            className="data-open:animate-in data-open:fade-in-0 data-open:zoom-in-95 data-closed:animate-out data-closed:fade-out-0 data-closed:zoom-out-95 z-50 w-auto overflow-hidden rounded-md bg-popover p-0 text-sm text-popover-foreground shadow-md ring-1 ring-foreground/10 outline-hidden"
          >
            <div className="flex">
              <Calendar
                mode="single"
                selected={value}
                onSelect={handleDateSelect}
                disabled={(date) => {
                  return date < startOfToday();
                }}
              />
              <div className="flex border-l">
                <ScrollArea className="h-[300px] w-16">
                  <div className="flex flex-col p-2">
                    {hours.map((h) => {
                      return (
                        <Button
                          key={h}
                          type="button"
                          variant={value?.getHours() === h ? "default" : "ghost"}
                          size="sm"
                          className="w-full shrink-0"
                          onClick={() => {
                            return handleTimeChange("hour", h);
                          }}
                        >
                          {String(h).padStart(2, "0")}
                        </Button>
                      );
                    })}
                  </div>
                </ScrollArea>
                <ScrollArea className="h-[300px] w-16 border-l">
                  <div className="flex flex-col p-2">
                    {minutes.map((m) => {
                      return (
                        <Button
                          key={m}
                          type="button"
                          variant={value?.getMinutes() === m ? "default" : "ghost"}
                          size="sm"
                          className="w-full shrink-0"
                          onClick={() => {
                            return handleTimeChange("minute", m);
                          }}
                        >
                          {String(m).padStart(2, "0")}
                        </Button>
                      );
                    })}
                  </div>
                </ScrollArea>
              </div>
            </div>
          </PopoverPrimitive.Content>
        </PopoverPrimitive.Portal>
      </PopoverPrimitive.Root>
    </div>
  );
}
