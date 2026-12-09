import type { Media } from "@/shared/types";

export type BioPageSettings = {
  colors: {
    bg: string;
    text: string;
    btn_bg: string;
    btn_text: string;
    btn_border: string | null;
  };
  btn_radius: "sharp" | "rounded" | "pill";
  font: string;
};

export type BioThemeOption = {
  value: string;
  label: string;
  description: string;
  settings: BioPageSettings;
};

export type BioFontOption = {
  value: string;
  label: string;
  family: string;
  bunny: string;
};

export type BioPage = {
  id: number;
  slug: string;
  title: string | null;
  description: string | null;
  avatar: string | null;
  theme: string;
  settings: BioPageSettings;
  is_enabled: boolean;
  public_url: string;
  created_at: string;
  updated_at: string;
};

export type BioEmbed = {
  provider: string;
  src: string;
  aspect: string | null;
  height: number | null;
};

export type BioBlock = {
  id: number;
  type: "link" | "header" | "social_icons" | "text" | "image" | "embed";
  content: Record<string, unknown>;
  sort_order: number;
  is_visible: boolean;
  image_url?: string;
  embed?: BioEmbed | null;
  media: Media[];
};
