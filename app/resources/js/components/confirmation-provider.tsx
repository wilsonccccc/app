import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@zilfu/ui/alert-dialog";
import { type ReactNode, useCallback, useRef, useState } from "react";
import { ConfirmationContext, type ConfirmationRequest } from "@/shared/hooks/use-confirmation";

/**
 * Serves every `useConfirmation()` in the app from one dialog mounted at the root.
 *
 * The promise a caller awaits is settled by whichever answer it gets, so the
 * resolver lives in a ref rather than state: it has to survive the re-render
 * that opens the dialog, and nothing renders from it.
 */
export function ConfirmationProvider({ children }: { children: ReactNode }) {
  // Open-ness is tracked apart from the question so the card keeps its words on
  // the way out: clearing the request at the same moment emptied the dialog
  // mid-animation, which read as a flicker rather than a close.
  const [request, setRequest] = useState<ConfirmationRequest | null>(null);
  const [open, setOpen] = useState(false);
  const answer = useRef<((confirmed: boolean) => void) | null>(null);

  // Settling clears the resolver, which makes it safe to call twice: confirming
  // answers here and then closes the dialog, and the close finds nothing left.
  const settle = (confirmed: boolean) => {
    answer.current?.(confirmed);
    answer.current = null;
    setOpen(false);
  };

  const confirm = useCallback((next: ConfirmationRequest) => {
    return new Promise<boolean>((resolve) => {
      // A second question asked while one is open would strand the first
      // caller waiting forever, so it is declined on its way out.
      answer.current?.(false);
      answer.current = resolve;
      setRequest(next);
      setOpen(true);
    });
  }, []);

  return (
    <ConfirmationContext value={confirm}>
      {children}
      <AlertDialog
        open={open}
        // Escape, the overlay, the cancel button — everything that isn't the
        // confirming button means no.
        onOpenChange={(nowOpen) => {
          return !nowOpen && settle(false);
        }}
      >
        <AlertDialogContent
          // Radix points the dialog at its description by id, so when a question
          // carries none the attribute has to be withheld rather than left
          // dangling at an element that was never rendered.
          {...(request?.description ? {} : { "aria-describedby": undefined })}
        >
          <AlertDialogHeader>
            <AlertDialogTitle>{request?.message}</AlertDialogTitle>
            {request?.description && (
              <AlertDialogDescription>{request.description}</AlertDialogDescription>
            )}
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction
              variant={request?.destructive ? "destructive" : "default"}
              onClick={() => {
                return settle(true);
              }}
            >
              {request?.confirmLabel ?? "Continue"}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </ConfirmationContext>
  );
}
