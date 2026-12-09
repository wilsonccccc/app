import { CheckCircle2Icon, TriangleAlertIcon } from "lucide-react";
import type { FlashMessage } from "@/shared/types";

interface Props {
  message: FlashMessage;
  variant: "success" | "error";
}

/**
 * Connect outcomes carry an actionable next step (which permission was
 * declined, which Page to tick), so they render as icon + title + detail
 * rather than a single sentence that reads as noise.
 */
export function OAuthFlash({ message, variant }: Props) {
  const { title, description } =
    typeof message === "string" ? { title: message, description: null } : message;

  const isError = variant === "error";
  const Icon = isError ? TriangleAlertIcon : CheckCircle2Icon;

  return (
    <div
      className={
        isError
          ? "flex items-start gap-3 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-100"
          : "flex items-start gap-3 rounded-xl border border-green-300 bg-green-50 p-4 text-sm text-green-900 dark:border-green-900 dark:bg-green-950 dark:text-green-100"
      }
    >
      <Icon
        className={
          isError
            ? "mt-0.5 size-4 shrink-0 text-red-600 dark:text-red-400"
            : "mt-0.5 size-4 shrink-0 text-green-600 dark:text-green-400"
        }
      />
      <div className="flex-1">
        <p className="font-medium">{title}</p>
        {description && (
          <p
            className={
              isError
                ? "mt-0.5 text-red-800 dark:text-red-200/80"
                : "mt-0.5 text-green-800 dark:text-green-200/80"
            }
          >
            {description}
          </p>
        )}
      </div>
    </div>
  );
}
