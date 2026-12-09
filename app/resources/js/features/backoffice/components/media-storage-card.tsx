import { Card, CardContent, CardHeader, CardTitle } from "@zilfu/ui/card";
import type { BackofficeMediaStorage } from "../types";

function storageSize(bytes: number): string {
  const units = ["B", "KB", "MB", "GB", "TB", "PB"];
  const unit = bytes > 0 ? Math.min(Math.floor(Math.log10(bytes) / 3), units.length - 1) : 0;

  return `${(bytes / 1000 ** unit).toLocaleString("en-US", { maximumFractionDigits: 2 })} ${units[unit]}`;
}

export function MediaStorageCard({ storage }: { storage: BackofficeMediaStorage }) {
  return (
    <Card>
      <CardHeader>
        <CardTitle>Media storage</CardTitle>
      </CardHeader>
      <CardContent className="space-y-4">
        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <dt className="text-sm text-muted-foreground">Files stored</dt>
            <dd className="text-2xl font-semibold tabular-nums">
              {storage.files_count.toLocaleString("en-US")}
            </dd>
          </div>
          <div>
            <dt className="text-sm text-muted-foreground">Estimated storage used</dt>
            <dd className="text-2xl font-semibold tabular-nums">{storageSize(storage.bytes)}</dd>
          </div>
        </dl>
        <p className="text-sm text-muted-foreground">
          Approximate S3 usage based on tracked original media, including uploaded files and
          downloaded imports. Reused files count once. Excludes resized copies, avatars, logos,
          other site assets, and abandoned uploads. Files are not checked against S3 live.
        </p>
        {storage.unknown_size_count > 0 && (
          <p className="text-sm text-muted-foreground">
            {storage.unknown_size_count.toLocaleString("en-US")} files have no recorded size and are
            excluded from the storage total.
          </p>
        )}
      </CardContent>
    </Card>
  );
}
