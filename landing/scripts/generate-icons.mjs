/**
 * Generate the favicons, touch icons and manifest icons for the landing and the
 * app: the wordmark's own Z, in Outfit semibold, white on the site's near-black.
 * Run by hand when the mark changes.
 */
import { readFile, writeFile } from "node:fs/promises";
import { Resvg } from "@resvg/resvg-js";
import satori from "satori";

const FONT = new URL("../resources/fonts/Outfit-600.woff", import.meta.url);

const LANDING = new URL("../public/", import.meta.url);
const APP = new URL("../../app/public/", import.meta.url);

/** The site's dark tokens from @zilfu/ui: --background, --foreground. */
const SURFACE = "#0a0a0a";
const FOREGROUND = "#fafafa";

/** Lifts the tile off a dark tab bar or home screen without reading as a frame. */
const HAIRLINE = "rgba(255, 255, 255, 0.14)";

const MASTER = 512;

const fonts = [{ name: "Outfit", data: await readFile(FONT), weight: 600, style: "normal" }];

/**
 * One tile at master size. `bleed` fills the whole square for iOS, which masks
 * its own corners and turns transparent ones black; everything else gets the
 * rounded tile the app already draws around it. The hairline only survives at
 * large sizes: under a pixel wide it smears into a grey fringe on tab bars.
 */
const tile = async ({ bleed, hairline }) => {
  return satori(
    {
      type: "div",
      props: {
        style: {
          display: "flex",
          alignItems: "center",
          justifyContent: "center",
          width: MASTER,
          height: MASTER,
          backgroundColor: SURFACE,
          borderRadius: bleed ? 0 : MASTER * 0.22,
          border: hairline ? `${MASTER * 0.012}px solid ${HAIRLINE}` : "none",
          fontFamily: "Outfit",
          fontWeight: 600,
          fontSize: MASTER * 0.8,
          letterSpacing: 0,
          color: FOREGROUND,
          // Outfit's line box sits low for a lone capital; this centres the Z optically.
          paddingBottom: MASTER * 0.012,
        },
        children: "Z",
      },
    },
    { width: MASTER, height: MASTER, fonts },
  );
};

const png = (svg, size) => {
  return new Resvg(svg, { fitTo: { mode: "width", value: size } }).render().asPng();
};

/** An ICO holding PNG entries, which every browser since IE Vista reads. */
const ico = (images) => {
  const header = Buffer.alloc(6 + images.length * 16);

  header.writeUInt16LE(0, 0);
  header.writeUInt16LE(1, 2);
  header.writeUInt16LE(images.length, 4);

  let offset = header.length;

  images.forEach(({ size, data }, index) => {
    const entry = 6 + index * 16;

    header.writeUInt8(size >= 256 ? 0 : size, entry);
    header.writeUInt8(size >= 256 ? 0 : size, entry + 1);
    header.writeUInt16LE(1, entry + 4);
    header.writeUInt16LE(32, entry + 6);
    header.writeUInt32LE(data.length, entry + 8);
    header.writeUInt32LE(offset, entry + 12);
    offset += data.length;
  });

  return Buffer.concat([
    header,
    ...images.map(({ data }) => {
      return data;
    }),
  ]);
};

const rounded = await tile({ bleed: false, hairline: false });
const outlined = await tile({ bleed: false, hairline: true });
const square = await tile({ bleed: true, hairline: false });

const files = {
  "favicon-16x16.png": png(rounded, 16),
  "favicon-32x32.png": png(rounded, 32),
  "favicon.ico": ico(
    [16, 32, 48].map((size) => {
      return { size, data: png(rounded, size) };
    }),
  ),
  "apple-touch-icon.png": png(square, 180),
};

const appOnly = {
  "android-chrome-192x192.png": png(outlined, 192),
  "android-chrome-512x512.png": png(outlined, 512),
};

for (const [name, data] of Object.entries(files)) {
  await writeFile(new URL(name, LANDING), data);
  await writeFile(new URL(name, APP), data);
}

for (const [name, data] of Object.entries(appOnly)) {
  await writeFile(new URL(name, APP), data);
}

console.log("Wrote favicons and touch icons to landing/public and app/public");
