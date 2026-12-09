import type { LucideIcon } from "lucide-react";
import {
  Activity,
  Bookmark,
  ExternalLink,
  Eye,
  HandHeart,
  Heart,
  MessageCircle,
  MousePointerClick,
  Quote,
  Repeat2,
  Share2,
  Users,
  Video,
} from "lucide-react";

/**
 * Presentation helpers for a metric that has already been named by the server.
 *
 * What a platform reports, what each metric means and how the numbers combine
 * is declared once in `App\Services\Analytics\Metrics\MetricSet` and travels in
 * the payload. Nothing here may re-derive any of that: the per-platform maps
 * and cross-platform pooling helpers that used to live in this file were a
 * second, hand-synced copy of the catalogue and drifted from it.
 */
export function formatMetricLabel(metric: string): string {
  return metric.replace(/_/g, " ").replace(/\b\w/g, (c) => {
    return c.toUpperCase();
  });
}

const METRIC_ICONS: Record<string, LucideIcon> = {
  views: Eye,
  impressions: Eye, // never co-occurs with `views` on one platform
  reach: Users,
  likes: Heart,
  loves: HandHeart, // facebook only; distinct from `likes`
  comments: MessageCircle,
  replies: MessageCircle,
  shares: Share2,
  reposts: Repeat2,
  quotes: Quote,
  saves: Bookmark,
  saved: Bookmark,
  bookmarks: Bookmark,
  clicks: MousePointerClick,
  pin_clicks: MousePointerClick,
  outbound_clicks: ExternalLink,
  total_interactions: Activity,
  subscribers: Users,
  channel_views: Eye,
  videos: Video,
};

export function metricIcon(key: string): LucideIcon {
  return METRIC_ICONS[key] ?? Activity;
}

const compactFormatter = new Intl.NumberFormat("en-US", {
  notation: "compact",
  maximumFractionDigits: 1,
});

export function formatMetricValue(value: number | null): string {
  if (value === null) {
    return "—";
  }

  if (value < 1000) {
    return value.toLocaleString();
  }

  return compactFormatter.format(value);
}
