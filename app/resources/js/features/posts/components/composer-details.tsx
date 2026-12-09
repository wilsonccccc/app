import { Badge } from "@zilfu/ui/badge";
import { ExternalLinkIcon } from "lucide-react";
import type { ReactNode } from "react";
import { formatDateTime } from "@/shared/lib/dates";
import { PLATFORMS } from "@/shared/platforms/registry";
import type { Post } from "@/shared/types";
import { statusLabel, statusVariant } from "../domain/post-status";

const SOURCE: Record<string, string> = {
  web: "Web",
  api: "API",
  cli: "CLI",
  mcp: "MCP",
  import: "Imported",
};

function Row({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="flex items-center justify-between gap-3 py-2 text-sm">
      <dt className="text-muted-foreground">{label}</dt>
      <dd className="min-w-0 truncate text-right">{children}</dd>
    </div>
  );
}

/**
 * The facts about a post that exists: where it stands, where it came from,
 * when it went or goes out, and where to see it live. Under the preview, so
 * the column reads "what it looks like, then what it is".
 */
export function ComposerDetails({ post }: { post: Post }) {
  const status = String(post.status);
  const label = statusLabel[status] ?? status;
  const permalink = typeof post.metadata?.permalink === "string" ? post.metadata.permalink : null;

  const network =
    PLATFORMS.find((platform) => {
      return platform.id === post.account?.social;
    })?.name ?? "the platform";

  return (
    <section className="flex flex-col gap-1">
      <h3 className="text-sm font-semibold">Details</h3>
      <dl className="flex flex-col divide-y">
        <Row label="Status">
          <Badge variant={statusVariant[label.toLowerCase()] ?? "secondary"}>{label}</Badge>
        </Row>
        {post.scheduled_at && <Row label="Scheduled">{formatDateTime(post.scheduled_at)}</Row>}
        {post.published_at && <Row label="Published">{formatDateTime(post.published_at)}</Row>}
        <Row label="Source">{post.created_with ? SOURCE[post.created_with] : "Unknown"}</Row>
        {permalink && (
          <Row label="Live post">
            <a
              href={permalink}
              target="_blank"
              rel="noopener noreferrer"
              className="inline-flex items-center gap-1 font-medium text-primary hover:underline"
            >
              Open on {network}
              <ExternalLinkIcon className="size-3.5" />
            </a>
          </Row>
        )}
      </dl>
    </section>
  );
}
