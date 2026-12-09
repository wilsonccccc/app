/** Generate the landing site's Open Graph cards after the React Router build. */
import { mkdir, readFile, writeFile, rm } from "node:fs/promises";
import { dirname } from "node:path";
import { fileURLToPath } from "node:url";
import { Resvg } from "@resvg/resvg-js";
import satori from "satori";
import { collectOgEntries } from "./og-manifest.mjs";

const MANIFEST = new URL("../build/og-manifest.json", import.meta.url);
const FONTS = new URL("../resources/fonts/", import.meta.url);
const OUTPUT = new URL("../build/client/images/og/", import.meta.url);

const WIDTH = 1200;
const HEIGHT = 630;

/** The site's dark tokens from @zilfu/ui: --background, --foreground, --muted-foreground. */
const SURFACE = "#0a0a0a";
const TITLE = "#fafafa";
const MUTED = "#a1a1a1";

const PADDING = 72;

/** The title column, kept short of the full width so lines break like a headline. */
const COLUMN = 900;

/** Set like the site's headings: Outfit semibold, `tracking-tight`. */
const TRACKING = -0.025;
const LINE_HEIGHT = 1.1;

const TITLE_MAX = 68;
const TITLE_MIN = 40;

/**
 * Average glyph advance as a fraction of the type size, measured off rendered
 * cards. Only used to count how many lines a title will take, and only to pick
 * between 2px size steps, so a few percent of error costs at most one step.
 */
const ADVANCE = 0.5;

/** The gap between words, split evenly either side so centred lines stay centred. */
const WORD_SPACE = 0.22;

/** Breathing room, so an underestimated line never reaches the bottom padding. */
const SAFETY = 10;

/**
 * The wordmark sits near the bottom edge, out of flow, so the title centres on
 * the whole card. The title keeps the same clearance top and bottom.
 */
const WORDMARK_SIZE = 34;
const WORDMARK_BOTTOM = 44;
const CLEARANCE = WORDMARK_BOTTOM + WORDMARK_SIZE + 40;

const h = (type, style, children) => {
  return { type, props: { style, children } };
};

/**
 * How many lines a title takes at a given size, by running the same greedy wrap
 * the layout will, against estimated glyph widths.
 */
const linesAt = (title, size) => {
  let lines = 1;
  let current = "";

  for (const word of title.split(" ")) {
    const candidate = current ? `${current} ${word}` : word;

    if (candidate.length * size * ADVANCE > COLUMN && current !== "") {
      lines++;
      current = word;
    } else {
      current = candidate;
    }
  }

  return lines;
};

/**
 * The largest size at which the title still clears whatever sits around it. A
 * fixed size-per-length ladder cannot do this: a long title of short words and a
 * short title of long ones wrap differently.
 */
const fit = (title, available) => {
  for (let size = TITLE_MAX; size > TITLE_MIN; size -= 2) {
    if (linesAt(title, size) * size * LINE_HEIGHT <= available) {
      return size;
    }
  }

  return TITLE_MIN;
};

/**
 * Strips the site name off both ends — pages suffix it, the home page leads with
 * it — so the card is not three-quarters brand.
 */
const clean = (title) => {
  return title
    .replace(/\s*[|—–-]\s*Zilfu\s*$/u, "")
    .replace(/^Zilfu\s*[|—–-]\s*/u, "")
    .trim();
};

/**
 * Splits a title the way the hero sets its copy: the claim in white, the detail
 * after it in muted grey. Most titles already carry the seam — "Buffer
 * Alternative — Flat Plans…", "Instagram Scheduler: Schedule Reels…". A dash
 * becomes a full stop, so the claim reads as the hero's short sentence does.
 */
const split = (title) => {
  const dash = title.match(/^(.+?)\s+—\s+(.+)$/u);

  if (dash) {
    return [`${dash[1]}.`, dash[2]];
  }

  const colon = title.match(/^(.+?:)\s+(.+)$/u);

  return colon ? [colon[1], colon[2]] : [title, ""];
};

const words = (text, color, size) => {
  return text
    .split(" ")
    .filter(Boolean)
    .map((word) => {
      return h(
        "div",
        { padding: `0 ${(size * WORD_SPACE) / 2}px`, letterSpacing: size * TRACKING, color },
        word,
      );
    });
};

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

/**
 * A faint dot grid that fades out towards the edges, under a soft light from
 * above — the page's own background texture, without inventing any UI. Drawn
 * as SVG because Satori does not tile gradient patterns.
 */
const backdrop = () => {
  return {
    type: "img",
    props: {
      src: `data:image/svg+xml;base64,${Buffer.from(BACKDROP).toString("base64")}`,
      width: WIDTH,
      height: HEIGHT,
      style: { position: "absolute", top: 0, left: 0 },
    },
  };
};

const card = (entry) => {
  const title = clean(entry.title);
  const [head, tail] = split(title);

  const available = HEIGHT - CLEARANCE * 2 - SAFETY;
  const size = fit(title.replace(" — ", " "), available);

  return h(
    "div",
    {
      position: "relative",
      display: "flex",
      flexDirection: "column",
      alignItems: "center",
      justifyContent: "center",
      width: WIDTH,
      height: HEIGHT,
      padding: `${CLEARANCE}px ${PADDING}px`,
      backgroundColor: SURFACE,
      fontFamily: "Outfit",
    },
    [
      backdrop(),
      h(
        "div",
        {
          display: "flex",
          flexWrap: "wrap",
          justifyContent: "center",
          width: COLUMN,
          fontSize: size,
          fontWeight: 600,
          lineHeight: LINE_HEIGHT,
          letterSpacing: size * TRACKING,
        },
        [...words(head, TITLE, size), ...words(tail, MUTED, size)],
      ),
      h(
        "div",
        {
          position: "absolute",
          bottom: WORDMARK_BOTTOM,
          left: 0,
          right: 0,
          display: "flex",
          justifyContent: "center",
          fontSize: WORDMARK_SIZE,
          fontWeight: 600,
          letterSpacing: WORDMARK_SIZE * TRACKING,
          color: TITLE,
        },
        "Zilfu",
      ),
    ],
  );
};

/** A static cut of the site's Outfit: Satori reads neither woff2 nor variable fonts. */
const font = async (file, weight) => {
  return {
    name: "Outfit",
    data: await readFile(new URL(file, FONTS)),
    weight,
    style: "normal",
  };
};

const fonts = [await font("Outfit-600.woff", 600)];

const build = await import("../build/server/index.js");
const entries = await collectOgEntries(build);

// This directory contains only generated cards; clear cards for removed pages too.
await rm(OUTPUT, { recursive: true, force: true });

for (const entry of entries) {
  const svg = await satori(card(entry), { width: WIDTH, height: HEIGHT, fonts });
  const png = new Resvg(svg, { fitTo: { mode: "width", value: WIDTH } }).render().asPng();

  const name = entry.path === "/" ? "home" : entry.path.replace(/^\//, "");
  const file = fileURLToPath(new URL(`${name}.png`, OUTPUT));

  await mkdir(dirname(file), { recursive: true });
  await writeFile(file, png);
}

await writeFile(MANIFEST, `${JSON.stringify(entries, null, 2)}\n`);
console.log(`Wrote ${entries.length} Open Graph cards to build/client/images/og/`);
