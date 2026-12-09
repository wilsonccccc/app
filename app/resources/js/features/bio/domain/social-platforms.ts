import {
  FaBehance,
  FaDiscord,
  FaEnvelope,
  FaGithub,
  FaGlobe,
  FaTelegram,
  FaTwitch,
} from "react-icons/fa6";
import type { IconType } from "react-icons/lib";
import { PLATFORMS, type PlatformId } from "@/shared/platforms/registry";

/** Link-in-bio wording where it differs from the product name in the registry. */
const BIO_LABELS: Partial<Record<PlatformId, string>> = {
  facebook: "Facebook",
  x: "X / Twitter",
};

/** Bio-only link platforms that are not connectable product platforms. */
const EXTRA_PLATFORMS: { id: string; label: string; icon: IconType }[] = [
  { id: "twitch", label: "Twitch", icon: FaTwitch },
  { id: "discord", label: "Discord", icon: FaDiscord },
  { id: "github", label: "GitHub", icon: FaGithub },
  { id: "telegram", label: "Telegram", icon: FaTelegram },
  { id: "behance", label: "Behance", icon: FaBehance },
  { id: "email", label: "Email", icon: FaEnvelope },
  { id: "website", label: "Website", icon: FaGlobe },
];

export const SOCIAL_PLATFORMS: { id: string; label: string; icon: IconType }[] = [
  ...PLATFORMS.map((p) => {
    return {
      id: p.id as string,
      label: BIO_LABELS[p.id] ?? p.name,
      icon: p.icon,
    };
  }),
  ...EXTRA_PLATFORMS,
];

/**
 * Ids stored in bio blocks before the canonical scheme; keep resolving them.
 * Mirrored by the legacy keys in resources/views/bio/blocks/social_icons.blade.php.
 */
const LEGACY_ALIASES: Record<string, string> = {
  twitter: "x",
};

function findPlatform(platform: string) {
  const id = LEGACY_ALIASES[platform] ?? platform;

  return SOCIAL_PLATFORMS.find((p) => {
    return p.id === id;
  });
}

export function platformIcon(platform: string): IconType {
  return findPlatform(platform)?.icon ?? FaGlobe;
}

export function platformLabel(platform: string): string {
  return findPlatform(platform)?.label ?? platform;
}
