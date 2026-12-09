import { router, usePage } from "@inertiajs/react";
import {
  Command,
  CommandDialog,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from "@zilfu/ui/command";
import { ClipboardCopyIcon, CompassIcon, EraserIcon } from "lucide-react";
import { useEffect, useState } from "react";
import { toast } from "sonner";
import { clearTourProgress } from "@/shared/lib/product-tour-progress";

/**
 * ⌘K in local development: shortcuts back into states that are otherwise
 * hard to reach twice, like a first login. The layout mounts it only when the
 * server says `dev_tools`, and the server actions 404 anywhere but local.
 */
export function DevCommandMenu() {
  const [open, setOpen] = useState(false);
  const { props } = usePage();

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      // Left alone when something focused already used it (an editor's link shortcut).
      if (
        event.key.toLowerCase() !== "k" ||
        !(event.metaKey || event.ctrlKey) ||
        event.defaultPrevented
      ) {
        return;
      }

      event.preventDefault();
      setOpen((current) => {
        return !current;
      });
    };

    window.addEventListener("keydown", onKeyDown);

    return () => {
      window.removeEventListener("keydown", onKeyDown);
    };
  }, []);

  const run = (action: () => void) => {
    return () => {
      setOpen(false);
      action();
    };
  };

  return (
    <CommandDialog
      open={open}
      onOpenChange={setOpen}
      title="Dev tools"
      description="Local development shortcuts"
    >
      <Command>
        <CommandInput placeholder="Run a dev action…" />
        <CommandList>
          <CommandEmpty>No matching action.</CommandEmpty>
          <CommandGroup heading="Dev">
            <CommandItem
              onSelect={run(() => {
                clearTourProgress();
                // A fresh page, not a prop refresh: the tour remembers being
                // closed for as long as the page lives.
                router.post(
                  "/dev/product-tour/reset",
                  {},
                  {
                    onSuccess: () => {
                      window.location.reload();
                    },
                  },
                );
              })}
            >
              <CompassIcon />
              Reset product tour
            </CommandItem>
            <CommandItem
              onSelect={run(() => {
                localStorage.clear();
                sessionStorage.clear();
                window.location.reload();
              })}
            >
              <EraserIcon />
              Clear browser storage
            </CommandItem>
            <CommandItem
              onSelect={run(() => {
                void navigator.clipboard.writeText(JSON.stringify(props, null, 2)).then(() => {
                  toast.success("Page props copied");
                });
              })}
            >
              <ClipboardCopyIcon />
              Copy page props
            </CommandItem>
          </CommandGroup>
        </CommandList>
      </Command>
    </CommandDialog>
  );
}
