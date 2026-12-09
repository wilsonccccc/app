import { CheckCircle2 } from "lucide-react";

export function UploadCompletedBanner() {
  return (
    <div className="flex items-start gap-3 rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
      <CheckCircle2 className="mt-0.5 size-5 shrink-0" />
      <div>
        <p className="font-medium">All set.</p>
        <p>You can return to your assistant and say "done".</p>
      </div>
    </div>
  );
}
