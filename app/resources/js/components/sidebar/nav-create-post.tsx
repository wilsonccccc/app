import { Button } from "@zilfu/ui/button";
import { SquarePenIcon } from "lucide-react";
import { useEffect } from "react";
import { useSidebar } from "@/components/ui/sidebar";
import { useCreatePostDialog } from "@/shared/hooks/use-create-post-dialog";
import { usePermissions } from "@/shared/hooks/use-permissions";

/** Typing into a field must never be read as the shortcut. */
function isTyping(target: EventTarget | null): boolean {
  if (!(target instanceof HTMLElement)) {
    return false;
  }

  return target.isContentEditable || ["INPUT", "TEXTAREA", "SELECT"].includes(target.tagName);
}

/**
 * The app's main action, as the sidebar's one filled button.
 *
 * It used to be an icon squeezed beside the workspace switcher, where it read
 * as a setting of the space rather than the thing most visits come to do. Its
 * own full-width row under the switcher gives it the weight it has, and the
 * `C` hint is backed by a real shortcut so the label is not decoration.
 */
export function NavCreatePost() {
  const { setOpenMobile } = useSidebar();
  const { canCreate } = usePermissions();
  const [, setOpen] = useCreatePostDialog();

  const open = () => {
    setOpenMobile(false);
    setOpen(true);
  };

  useEffect(() => {
    if (!canCreate) {
      return;
    }

    const onKeyDown = (event: KeyboardEvent) => {
      if (
        event.key.toLowerCase() !== "c" ||
        event.metaKey ||
        event.ctrlKey ||
        event.altKey ||
        event.repeat ||
        isTyping(event.target) ||
        // An open dialog or menu owns the keyboard. The tour's card doesn't:
        // it is the one telling them to press C.
        document.querySelector('[role="dialog"]:not([data-tour-card]), [role="menu"]')
      ) {
        return;
      }

      event.preventDefault();
      open();
    };

    window.addEventListener("keydown", onKeyDown);

    return () => {
      return window.removeEventListener("keydown", onKeyDown);
    };
  });

  if (!canCreate) {
    return null;
  }

  return (
    <div className="px-2 pb-2">
      <Button
        className="h-9 w-full cursor-pointer justify-start gap-2 rounded-lg px-3"
        aria-keyshortcuts="C"
        data-tour="new-post"
        onClick={open}
      >
        <SquarePenIcon className="size-3.5" strokeWidth={2} />
        New post
        <kbd
          aria-hidden="true"
          className="ml-auto rounded border border-primary-foreground/25 px-1.5 font-sans text-[10px] leading-4 font-medium text-primary-foreground/80"
        >
          C
        </kbd>
      </Button>
    </div>
  );
}
