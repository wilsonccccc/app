import { Alert, AlertDescription, AlertTitle } from "@zilfu/ui/alert";
import { Button } from "@zilfu/ui/button";
import { Sheet, SheetClose, SheetContent, SheetHeader, SheetTitle } from "@zilfu/ui/sheet";
import { AlertTriangleIcon, XIcon } from "lucide-react";
import type { FormEvent, ReactNode } from "react";
import { cn } from "@/shared/lib/utils";
import type { ComposerIssue } from "../domain/composer-errors";

/**
 * The composer's frame: the sheet, its form, and the header that closes it.
 *
 * Everything a post composer does — writing one, editing one, reading one back
 * — happens inside this shell, so the width and the header are the only parts
 * that vary and they arrive as props.
 */
export function ComposerSheet({
  open,
  onOpenChange,
  title,
  badge,
  widthClassName,
  onSubmit,
  overlays,
  children,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  /** Status pill beside the title — an approval state, when the post carries one. */
  badge?: ReactNode;
  widthClassName: string;
  onSubmit: (event: FormEvent) => void;
  /**
   * Dialogs that belong to the sheet but not to its content — the media
   * picker. Rendered inside the Sheet root so opening one does not fight the
   * sheet for focus.
   */
  overlays?: ReactNode;
  children: ReactNode;
}) {
  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      {overlays}
      <SheetContent
        showCloseButton={false}
        className={cn("flex flex-col gap-0 p-0 data-[side=right]:w-full", widthClassName)}
      >
        <form onSubmit={onSubmit} className="flex min-h-0 flex-1 flex-col">
          <SheetHeader className="flex-row items-center justify-between border-b px-6 py-2.5">
            {badge ? (
              <div className="flex items-center gap-2">
                <SheetTitle>{title}</SheetTitle>
                {badge}
              </div>
            ) : (
              <SheetTitle>{title}</SheetTitle>
            )}
            <SheetClose asChild>
              <Button type="button" variant="ghost" size="icon-sm" className="-mr-2">
                <XIcon />
                <span className="sr-only">Close</span>
              </Button>
            </SheetClose>
          </SheetHeader>
          {children}
        </form>
      </SheetContent>
    </Sheet>
  );
}

/**
 * Every refusal the submit came back with, gathered at the top of the sheet.
 *
 * This is the composer's only error text. It sits outside the scrolling body,
 * so it is the one surface that cannot be off-screen, behind a disclosure or
 * inside a column that is not rendered — and it needs no field to exist, so a
 * key nobody anticipated still reaches the writer instead of vanishing.
 *
 * Each line carries an id: the control a refusal is about points back here
 * with `aria-describedby` rather than repeating the sentence underneath
 * itself.
 */
export function ComposerIssues({ title, issues }: { title: string; issues: ComposerIssue[] }) {
  if (issues.length === 0) {
    return null;
  }

  return (
    <Alert variant="destructive" className="mx-6 mt-4 w-auto">
      <AlertTriangleIcon />
      <AlertTitle>{title}</AlertTitle>
      <AlertDescription>
        {issues.length === 1 ? (
          <span id={issues[0].id}>{issues[0].message}</span>
        ) : (
          <ul className="list-disc pl-4">
            {issues.map((issue) => {
              return (
                <li key={issue.id} id={issue.id}>
                  {issue.message}
                </li>
              );
            })}
          </ul>
        )}
      </AlertDescription>
    </Alert>
  );
}

/**
 * The sheet with nothing in it — what an editor shows while the post it is
 * pointed at has not arrived. Rendering the frame keeps the open/close
 * animation continuous instead of popping a whole dialog into place.
 */
export function ComposerSheetPlaceholder({
  open,
  onOpenChange,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
}) {
  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="sm:max-w-2xl" />
    </Sheet>
  );
}
