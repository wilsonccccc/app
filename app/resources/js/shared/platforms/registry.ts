import {
  FaFacebook,
  FaInstagram,
  FaLinkedin,
  FaPinterest,
  FaThreads,
  FaTiktok,
  FaXTwitter,
  FaYoutube,
} from "react-icons/fa6";
import type { IconType } from "react-icons/lib";

/** Canonical platform ids — must match the backend `Account.social` values. */
export type PlatformId =
  | "threads"
  | "instagram"
  | "facebook"
  | "linkedin"
  | "tiktok"
  | "youtube"
  | "pinterest"
  | "x";

export interface Platform {
  id: PlatformId;
  /** Product name shown in connect flows ("Facebook Page", not "Facebook"). */
  name: string;
  /**
   * The network as you'd say it in a sentence ("anyone on Facebook can see
   * it"). Only set where it differs from `name`; read it via `platformNetwork`.
   */
  network?: string;
  icon: IconType;
  /** Tailwind text color class for the icon. */
  color: string;
  /**
   * The same brand colour as a plain hex, because charting libraries paint into
   * SVG `fill`/`stroke` attributes and cannot resolve a Tailwind class. Brands
   * whose colour is black use a neutral instead, so the series stays visible in
   * both themes.
   */
  chartColor: string;
}

export const PLATFORMS: Platform[] = [
  {
    id: "threads",
    name: "Threads",
    icon: FaThreads,
    color: "text-foreground",
    chartColor: "#71717A",
  },
  {
    id: "instagram",
    name: "Instagram",
    icon: FaInstagram,
    color: "text-[#E4405F]",
    chartColor: "#E4405F",
  },
  {
    id: "facebook",
    name: "Facebook Page",
    network: "Facebook",
    icon: FaFacebook,
    color: "text-[#1877F2]",
    chartColor: "#1877F2",
  },
  {
    id: "linkedin",
    name: "LinkedIn",
    icon: FaLinkedin,
    color: "text-[#0A66C2]",
    chartColor: "#0A66C2",
  },
  {
    id: "tiktok",
    name: "TikTok",
    icon: FaTiktok,
    color: "text-foreground",
    chartColor: "#EE1D52",
  },
  {
    id: "youtube",
    name: "YouTube",
    icon: FaYoutube,
    color: "text-[#FF0000]",
    chartColor: "#FF0000",
  },
  {
    id: "pinterest",
    name: "Pinterest",
    icon: FaPinterest,
    color: "text-[#E60023]",
    chartColor: "#E60023",
  },
  {
    id: "x",
    name: "X",
    icon: FaXTwitter,
    color: "text-foreground",
    chartColor: "#71717A",
  },
];

/** The chart-safe colour for a social id, falling back to a neutral. */
export function platformChartColor(social: string | undefined): string {
  return (
    PLATFORMS.find((platform) => {
      return platform.id === social;
    })?.chartColor ?? "#71717A"
  );
}

/** The network name to use in prose. Falls back to the connect-flow name. */
export function platformNetwork(platform: Platform): string {
  return platform.network ?? platform.name;
}

/**
 * The network name for a social id, for prose that names an account's platform
 * ("Atlas Coffee (Facebook)"). Falls back to the raw id so an unknown social
 * still reads as something rather than vanishing.
 */
export function platformNetworkName(social: string): string {
  const platform = PLATFORMS.find((p) => {
    return p.id === social;
  });

  return platform ? platformNetwork(platform) : social;
}
