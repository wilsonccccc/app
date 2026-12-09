/**
 * Generate the default share card, public/images/opengraph.jpg, which the app
 * serves for every page (the landing's pages get their own cards from
 * generate-og-images.mjs). Run by hand when the hero changes; JPEG encoding goes
 * through macOS `sips`, since nothing in the repo encodes JPEG.
 */
import { execFileSync } from "node:child_process";
import { copyFile, mkdtemp, readFile, rm, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { fileURLToPath } from "node:url";
import { Resvg } from "@resvg/resvg-js";
import { CalendarDays, ChartNoAxesColumn, Check, Trophy } from "lucide-react";
import { createElement } from "react";
import { renderToStaticMarkup } from "react-dom/server";
import {
  FaFacebookF,
  FaInstagram,
  FaLinkedinIn,
  FaPinterestP,
  FaThreads,
  FaTiktok,
  FaXTwitter,
} from "react-icons/fa6";
import { SiClaude } from "react-icons/si";
import satori from "satori";

const FONTS = new URL("../resources/fonts/", import.meta.url);

/** The landing's copy, and the app's, which serves the same file. */
const TARGETS = [
  new URL("../public/images/opengraph.jpg", import.meta.url),
  new URL("../../app/public/images/opengraph.jpg", import.meta.url),
];

const WIDTH = 1200;
const HEIGHT = 630;
const PADDING = 72;

/** The site's dark tokens from @zilfu/ui, plus the hero's amber trophy. */
const SURFACE = "#0a0a0a";
const FOREGROUND = "#fafafa";
const MUTED = "#a1a1a1";
const CHIP = "#262626";
const BORDER = "rgba(255, 255, 255, 0.1)";
const AMBER = "#fbbf24";

/** The hero paragraph: font-medium, leading 1.3, tracking-tight. */
const SIZE = 50;
const LEADING = 1.3;
const TRACKING = -0.025;
const SPACE = 0.26;

/**
 * The hero's sentence, word for word, with its inline chips. The rotating tool
 * is frozen on its first entry, Claude.
 */
const COPY = [
  { text: "Sunset on the beach. Your post just went live.", color: FOREGROUND },
  { text: "The week sits", color: MUTED },
  { chip: Check, text: "approved" },
  { text: "on the", color: MUTED },
  { chip: CalendarDays, text: "calendar," },
  { text: "and", color: MUTED },
  { chip: ChartNoAxesColumn, text: "analytics" },
  { text: "keep score. Meet", color: MUTED },
  { text: "Zilfu,", color: FOREGROUND },
  { text: "your social companion, on call in", color: MUTED },
  { chip: SiClaude, text: "Claude" },
];

const NETWORKS = [
  FaInstagram,
  FaTiktok,
  FaFacebookF,
  FaLinkedinIn,
  FaPinterestP,
  FaThreads,
  FaXTwitter,
];

const h = (type, style, children) => {
  return { type, props: { style, children } };
};

/**
 * An icon component rendered to an inlined SVG. react-icons paints with
 * currentColor, which means black once the SVG is an image of its own.
 */
const icon = (Icon, size, color) => {
  const svg = renderToStaticMarkup(createElement(Icon, { size, color, strokeWidth: 2 })).replaceAll(
    "currentColor",
    color,
  );

  return {
    type: "img",
    props: {
      src: `data:image/svg+xml;base64,${Buffer.from(svg).toString("base64")}`,
      width: size,
      height: size,
    },
  };
};

const word = (children, color) => {
  return h(
    "div",
    {
      display: "flex",
      alignItems: "center",
      padding: `0 ${(SIZE * SPACE) / 2}px`,
      color,
    },
    children,
  );
};

/** InlineChip: a muted rounded tile holding the icon, then the word in white. */
const chip = (Icon, text) => {
  const tile = Math.round(SIZE * 1.15);

  return word(
    [
      h(
        "div",
        {
          display: "flex",
          alignItems: "center",
          justifyContent: "center",
          width: tile,
          height: tile,
          marginRight: SIZE * 0.3,
          borderRadius: SIZE * 0.3,
          backgroundColor: CHIP,
          border: `1px solid ${BORDER}`,
        },
        [icon(Icon, Math.round(SIZE * 0.6), MUTED)],
      ),
      text,
    ],
    FOREGROUND,
  );
};

const paragraph = () => {
  return h(
    "div",
    {
      display: "flex",
      flexWrap: "wrap",
      alignItems: "center",
      margin: `0 -${(SIZE * SPACE) / 2}px`,
      fontSize: SIZE,
      fontWeight: 500,
      lineHeight: LEADING,
      letterSpacing: SIZE * TRACKING,
    },
    COPY.flatMap((part) => {
      return part.chip
        ? [chip(part.chip, part.text)]
        : part.text.split(" ").map((text) => {
            return word(text, part.color);
          });
    }),
  );
};

const header = () => {
  return h("div", { display: "flex", alignItems: "center", justifyContent: "space-between" }, [
    h(
      "div",
      { fontSize: 38, fontWeight: 600, letterSpacing: 38 * TRACKING, color: FOREGROUND },
      "Zilfu",
    ),
    h("div", { display: "flex", alignItems: "center", fontSize: 24, color: MUTED }, [
      icon(Trophy, 24, AMBER),
      h("div", { marginLeft: 10 }, "Daily winner on"),
      h("div", { marginLeft: 7, color: FOREGROUND }, "Uneed"),
    ]),
  ]);
};

const footer = () => {
  return h(
    "div",
    {
      display: "flex",
      alignItems: "center",
      justifyContent: "space-between",
      paddingTop: 30,
      borderTop: `1px solid ${BORDER}`,
    },
    [
      h("div", { display: "flex", alignItems: "center", fontSize: 22, color: MUTED }, [
        h("div", { marginRight: 22 }, "Publishes to"),
        ...NETWORKS.map((Icon) => {
          return h("div", { display: "flex", marginRight: 20 }, [icon(Icon, 24, MUTED)]);
        }),
      ]),
      h("div", { fontSize: 24, fontWeight: 500, color: FOREGROUND }, "zilfu.app"),
    ],
  );
};

/** The same dot grid and top light as the per-page cards. */
const BACKDROP = `<svg xmlns="http://www.w3.org/2000/svg" width="${WIDTH}" height="${HEIGHT}">
  <defs>
    <pattern id="dots" width="30" height="30" patternUnits="userSpaceOnUse" x="15" y="15">
      <circle cx="15" cy="15" r="1.4" fill="#ffffff" fill-opacity="0.16"/>
    </pattern>
    <radialGradient id="fade" cx="50%" cy="45%" r="62%">
      <stop offset="0" stop-color="#fff" stop-opacity="1"/>
      <stop offset="1" stop-color="#fff" stop-opacity="0"/>
    </radialGradient>
    <mask id="vignette"><rect width="100%" height="100%" fill="url(#fade)"/></mask>
    <radialGradient id="glow" cx="50%" cy="0%" r="55%">
      <stop offset="0" stop-color="#fff" stop-opacity="0.08"/>
      <stop offset="1" stop-color="#fff" stop-opacity="0"/>
    </radialGradient>
  </defs>
  <rect width="100%" height="100%" fill="url(#dots)" mask="url(#vignette)"/>
  <rect width="100%" height="100%" fill="url(#glow)"/>
</svg>`;

const card = h(
  "div",
  {
    position: "relative",
    display: "flex",
    flexDirection: "column",
    justifyContent: "space-between",
    width: WIDTH,
    height: HEIGHT,
    padding: `56px ${PADDING}px 52px`,
    backgroundColor: SURFACE,
    fontFamily: "Outfit",
  },
  [
    {
      type: "img",
      props: {
        src: `data:image/svg+xml;base64,${Buffer.from(BACKDROP).toString("base64")}`,
        width: WIDTH,
        height: HEIGHT,
        style: { position: "absolute", top: 0, left: 0 },
      },
    },
    header(),
    paragraph(),
    footer(),
  ],
);

const font = async (file, weight) => {
  return { name: "Outfit", data: await readFile(new URL(file, FONTS)), weight, style: "normal" };
};

const fonts = await Promise.all([font("Outfit-500.woff", 500), font("Outfit-600.woff", 600)]);

const svg = await satori(card, { width: WIDTH, height: HEIGHT, fonts });
const png = new Resvg(svg, { fitTo: { mode: "width", value: WIDTH } }).render().asPng();

const scratch = await mkdtemp(join(tmpdir(), "opengraph-"));
const source = join(scratch, "opengraph.png");
const output = join(scratch, "opengraph.jpg");

await writeFile(source, png);
execFileSync(
  "sips",
  ["-s", "format", "jpeg", "-s", "formatOptions", "90", source, "--out", output],
  {
    stdio: "ignore",
  },
);

for (const target of TARGETS) {
  await copyFile(output, fileURLToPath(target));
}

await rm(scratch, { recursive: true, force: true });
console.log("Wrote public/images/opengraph.jpg (landing and app)");
