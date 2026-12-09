/**
 * The single source for social image dimensions, rendered as tables on
 * /tools/social-media-image-sizes and as presets (`preset: true`) on
 * /tools/image-resizer so the two pages can't drift.
 */
export type ImageFormat = {
  format: string;
  ratio: string;
  notes: string;
  preset?: boolean;
} & (
  | { width: number; height: number; size?: never }
  | { size: string; width?: never; height?: never }
);

export type ImagePlatform = {
  id: string;
  name: string;
  short?: string;
  formats: ImageFormat[];
};

export const imageSizes: ImagePlatform[] = [
  {
    id: "instagram",
    name: "Instagram",
    formats: [
      {
        format: "Feed — portrait",
        width: 1080,
        height: 1350,
        ratio: "4:5",
        notes: "The default to design for — takes the most screen space in feed.",
        preset: true,
      },
      {
        format: "Feed — square",
        width: 1080,
        height: 1080,
        ratio: "1:1",
        notes: "Classic, still fully supported.",
        preset: true,
      },
      {
        format: "Story / Reel",
        width: 1080,
        height: 1920,
        ratio: "9:16",
        notes: "Keep text inside the central safe zone — UI overlays eat the edges.",
        preset: true,
      },
      {
        format: "Profile photo",
        size: "320 × 320 upload",
        ratio: "1:1",
        notes: "Displays small (~110 px) and circular — keep it simple.",
      },
    ],
  },
  {
    id: "facebook",
    name: "Facebook",
    formats: [
      {
        format: "Feed post",
        width: 1080,
        height: 1350,
        ratio: "4:5",
        notes: "Portrait performs best in mobile feed; 1080 × 1080 also safe.",
        preset: true,
      },
      {
        format: "Story",
        width: 1080,
        height: 1920,
        ratio: "9:16",
        notes: "Same spec as Instagram Stories.",
        preset: true,
      },
      {
        format: "Page cover",
        width: 851,
        height: 315,
        ratio: "~2.7:1",
        notes: "Displays ~640 × 360 on mobile — test both crops.",
        preset: true,
      },
      {
        format: "Profile photo",
        size: "320 × 320 upload",
        ratio: "1:1",
        notes: "Displays ~170 px on desktop, circular.",
      },
    ],
  },
  {
    id: "x",
    name: "X (Twitter)",
    short: "X",
    formats: [
      {
        format: "Post image",
        width: 1600,
        height: 900,
        ratio: "16:9",
        notes: "Single images display uncropped at 16:9 in timeline.",
        preset: true,
      },
      {
        format: "Header",
        width: 1500,
        height: 500,
        ratio: "3:1",
        notes: "Profile photo overlaps the bottom-left — keep it clear.",
        preset: true,
      },
      {
        format: "Profile photo",
        width: 400,
        height: 400,
        ratio: "1:1",
        notes: "Displays circular.",
      },
    ],
  },
  {
    id: "linkedin",
    name: "LinkedIn",
    formats: [
      {
        format: "Post image",
        width: 1200,
        height: 627,
        ratio: "1.91:1",
        notes: "Also the size used for link preview cards.",
        preset: true,
      },
      {
        format: "Profile photo",
        width: 400,
        height: 400,
        ratio: "1:1",
        notes: "Minimum 268 × 268; displays circular.",
      },
      {
        format: "Personal banner",
        width: 1584,
        height: 396,
        ratio: "4:1",
        notes: "Profile photo overlaps the lower-left on desktop.",
        preset: true,
      },
      {
        format: "Company logo",
        width: 300,
        height: 300,
        ratio: "1:1",
        notes: "Shows tiny in feeds — avoid fine detail.",
      },
    ],
  },
  {
    id: "tiktok",
    name: "TikTok",
    formats: [
      {
        format: "Video / photo post",
        width: 1080,
        height: 1920,
        ratio: "9:16",
        notes: "Full-screen vertical; photo carousels use the same canvas.",
        preset: true,
      },
      {
        format: "Profile photo",
        size: "200 × 200 minimum",
        ratio: "1:1",
        notes: "Upload larger for sharpness; displays circular.",
      },
    ],
  },
  {
    id: "pinterest",
    name: "Pinterest",
    formats: [
      {
        format: "Standard pin",
        width: 1000,
        height: 1500,
        ratio: "2:3",
        notes: "The canonical pin size — taller pins risk truncation in feeds.",
        preset: true,
      },
      {
        format: "Idea pin / video",
        width: 1080,
        height: 1920,
        ratio: "9:16",
        notes: "Full-bleed vertical.",
        preset: true,
      },
      {
        format: "Profile photo",
        width: 165,
        height: 165,
        ratio: "1:1",
        notes: "Upload larger; displays circular.",
      },
    ],
  },
  {
    id: "youtube",
    name: "YouTube",
    formats: [
      {
        format: "Thumbnail",
        width: 1280,
        height: 720,
        ratio: "16:9",
        notes: "Under 2 MB; design for legibility at ~120 px wide.",
        preset: true,
      },
      {
        format: "Channel banner",
        width: 2560,
        height: 1440,
        ratio: "16:9",
        notes: 'Only the central 1546 × 423 "safe area" shows on every device.',
        preset: true,
      },
      {
        format: "Profile photo",
        width: 800,
        height: 800,
        ratio: "1:1",
        notes: "Displays at 98 px, circular.",
      },
    ],
  },
  {
    id: "threads",
    name: "Threads",
    formats: [
      {
        format: "Feed image",
        width: 1080,
        height: 1080,
        ratio: "1:1",
        notes: "Portrait up to 4:5 also displays well; Threads shares Instagram's pipeline.",
        preset: true,
      },
      {
        format: "Profile photo",
        width: 320,
        height: 320,
        ratio: "1:1",
        notes: "Synced from or styled like your Instagram profile.",
      },
    ],
  },
];
