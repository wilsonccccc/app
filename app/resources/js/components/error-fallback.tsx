import { Button } from "@zilfu/ui/button";
import { cn } from "@/shared/lib/utils";

/**
 * Shown when an error boundary catches a render-phase crash. The root boundary
 * takes the full viewport; the page-level one inside the app layout passes a
 * shorter height so the sidebar and banners stay visible around it.
 */
export function ErrorFallback({ className }: { className?: string }) {
  return (
    <div
      className={cn(
        "flex min-h-svh flex-col items-center justify-center gap-4 p-6 text-center",
        className,
      )}
    >
      <div className="flex flex-col gap-1">
        <h1 className="text-lg font-semibold">Something went wrong</h1>
        <p className="text-sm text-muted-foreground">
          An unexpected error occurred. Reload the page to keep working.
        </p>
      </div>
      <Button
        onClick={() => {
          return window.location.reload();
        }}
      >
        Reload page
      </Button>
    </div>
  );
}
