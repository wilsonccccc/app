import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import { Card, CardContent } from "@zilfu/ui/card";
import { Input } from "@zilfu/ui/input";
import { Label } from "@zilfu/ui/label";
import { Check, Copy } from "lucide-react";
import { useState } from "react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Instagram Font Generator — Copy & Paste Fancy Text Fonts (Free) | Zilfu";

const description =
  "Turn plain text into 𝐛𝐨𝐥𝐝, 𝘪𝘵𝘢𝘭𝘪𝘤, 𝓈𝒸𝓇𝒾𝓅𝓉, and 19 more font styles for your Instagram bio, captions, and comments. Copy and paste in one click. Works on X, TikTok, LinkedIn too. Free, no signup.";

const url = `${siteOrigin}/tools/instagram-font-generator`;

const image = openGraphImage("/tools/instagram-font-generator");

const related = [
  {
    slug: "instagram-line-break-generator",
    name: "Instagram Line Break Generator",
    summary:
      "Make caption spacing survive the paste. No more walls of text when Instagram eats your line breaks.",
  },
  {
    slug: "character-counter",
    name: "Character Counter",
    summary:
      "Check your post against every platform's limit at once — X, Instagram, LinkedIn, TikTok, and more, with X's link rules applied.",
  },
  {
    slug: "instagram-grid-maker",
    name: "Instagram Grid Maker",
    summary:
      "Split a photo into a 3×3, 3×2, or 3×1 puzzle grid or carousel slides, with a live profile preview and posting order built in.",
  },
];

export function meta() {
  return [
    { title: pageTitle },
    { name: "description", content: description },
    { name: "robots", content: "index,follow" },
    { tagName: "link", rel: "canonical", href: url },
    { property: "og:title", content: pageTitle },
    { property: "og:description", content: description },
    { property: "og:type", content: "website" },
    { property: "og:url", content: url },
    { property: "og:site_name", content: "Zilfu" },
    { property: "og:image", content: image },
    { name: "twitter:card", content: "summary_large_image" },
    { name: "twitter:title", content: pageTitle },
    { name: "twitter:description", content: description },
    { name: "twitter:image", content: image },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "BreadcrumbList",
        itemListElement: [
          { "@type": "ListItem", position: 1, name: "Zilfu", item: `${siteOrigin}/` },
          { "@type": "ListItem", position: 2, name: "Free tools", item: `${siteOrigin}/tools` },
          { "@type": "ListItem", position: 3, name: "Instagram Font Generator", item: url },
        ],
      },
    },
  ];
}

const upperA = "A".charCodeAt(0);
const lowerA = "a".charCodeAt(0);
const zero = "0".charCodeAt(0);

// Shifts A–Z, a–z and 0–9 into a Unicode mathematical alphabet. Letters the
// alphabet leaves out (they predate it, in Letterlike Symbols) come from exceptions.
function mapper(
  upperBase: number | null,
  lowerBase: number | null,
  digitBase: number | null = null,
  exceptions: Record<string, string> = {},
) {
  return (text: string) => {
    return Array.from(text)
      .map((char) => {
        if (exceptions[char]) {
          return exceptions[char];
        }

        const code = char.charCodeAt(0);

        if (char >= "A" && char <= "Z" && upperBase) {
          return String.fromCodePoint(upperBase + code - upperA);
        }

        if (char >= "a" && char <= "z" && lowerBase) {
          return String.fromCodePoint(lowerBase + code - lowerA);
        }

        if (char >= "0" && char <= "9" && digitBase) {
          return String.fromCodePoint(digitBase + code - zero);
        }

        return char;
      })
      .join("");
  };
}

function charMap(alphabet: string, extras: Record<string, string> = {}) {
  const letters = Array.from(alphabet);
  const table: Record<string, string> = { ...extras };

  for (let index = 0; index < 26; index++) {
    table[String.fromCharCode(lowerA + index)] = letters[index];
    table[String.fromCharCode(upperA + index)] = letters[index];
  }

  return (text: string) => {
    return Array.from(text)
      .map((char) => {
        return table[char] || char;
      })
      .join("");
  };
}

function combining(mark: string) {
  return (text: string) => {
    return Array.from(text)
      .map((char) => {
        return /\s/.test(char) ? char : char + mark;
      })
      .join("");
  };
}

const upsideDown = charMap("ɐqɔpǝɟƃɥᴉɾʞlɯuodbɹsʇnʌʍxʎz", {
  ".": "˙",
  ",": "'",
  "?": "¿",
  "!": "¡",
  "'": ",",
  "(": ")",
  ")": "(",
  _: "‾",
});

const fullwidth = mapper(0xff21, 0xff41, 0xff10);

const squared = mapper(0x1f130, null);

const styles: { name: string; transform: (text: string) => string }[] = [
  { name: "Bold", transform: mapper(0x1d400, 0x1d41a, 0x1d7ce) },
  { name: "Italic", transform: mapper(0x1d434, 0x1d44e, null, { h: "ℎ" }) },
  { name: "Bold Italic", transform: mapper(0x1d468, 0x1d482) },
  {
    name: "Script (cursive)",
    transform: mapper(0x1d49c, 0x1d4b6, null, {
      B: "ℬ",
      E: "ℰ",
      F: "ℱ",
      H: "ℋ",
      I: "ℐ",
      L: "ℒ",
      M: "ℳ",
      R: "ℛ",
      e: "ℯ",
      g: "ℊ",
      o: "ℴ",
    }),
  },
  { name: "Bold Script", transform: mapper(0x1d4d0, 0x1d4ea) },
  {
    name: "Fraktur (gothic)",
    transform: mapper(0x1d504, 0x1d51e, null, { C: "ℭ", H: "ℌ", I: "ℑ", R: "ℜ", Z: "ℨ" }),
  },
  { name: "Bold Fraktur", transform: mapper(0x1d56c, 0x1d586) },
  {
    name: "Double-struck (outline)",
    transform: mapper(0x1d538, 0x1d552, 0x1d7d8, {
      C: "ℂ",
      H: "ℍ",
      N: "ℕ",
      P: "ℙ",
      Q: "ℚ",
      R: "ℝ",
      Z: "ℤ",
    }),
  },
  { name: "Sans-serif", transform: mapper(0x1d5a0, 0x1d5ba, 0x1d7e2) },
  { name: "Sans-serif Bold", transform: mapper(0x1d5d4, 0x1d5ee, 0x1d7ec) },
  { name: "Sans-serif Italic", transform: mapper(0x1d608, 0x1d622) },
  { name: "Sans-serif Bold Italic", transform: mapper(0x1d63c, 0x1d656) },
  { name: "Monospace (typewriter)", transform: mapper(0x1d670, 0x1d68a, 0x1d7f6) },
  {
    name: "Fullwidth (vaporwave)",
    transform: (text) => {
      return fullwidth(text).replace(/ /g, "　");
    },
  },
  {
    name: "Circled",
    transform: mapper(0x24b6, 0x24d0, null, {
      0: "⓪",
      1: "①",
      2: "②",
      3: "③",
      4: "④",
      5: "⑤",
      6: "⑥",
      7: "⑦",
      8: "⑧",
      9: "⑨",
    }),
  },
  {
    name: "Squared",
    transform: (text) => {
      return squared(text.toUpperCase());
    },
  },
  { name: "Small caps", transform: charMap("ᴀʙᴄᴅᴇꜰɢʜɪᴊᴋʟᴍɴᴏᴘǫʀꜱᴛᴜᴠᴡxʏᴢ") },
  {
    name: "Upside down",
    transform: (text) => {
      return Array.from(upsideDown(text)).toReversed().join("");
    },
  },
  { name: "Strikethrough", transform: combining("̶") },
  { name: "Underline", transform: combining("̲") },
  {
    name: "Sparkles",
    transform: (text) => {
      return text.trim() ? `✨ ${text} ✨` : text;
    },
  },
  {
    name: "Ornamental",
    transform: (text) => {
      return text.trim() ? `꧁˙✧ ${text} ✧˙꧂` : text;
    },
  },
];

function Generator() {
  const [text, setText] = useState("Your text here");
  const [copied, setCopied] = useState<string | null>(null);

  return (
    <Card>
      <CardContent className="text-left">
        <Label htmlFor="fg-input" className="mb-2">
          Your text
        </Label>
        <Input
          id="fg-input"
          className="h-11 text-base md:text-base"
          autoComplete="off"
          value={text}
          onChange={(event) => {
            setText(event.target.value);
          }}
        />
        <div className="mt-6 grid gap-2.5">
          {styles.map((style) => {
            const output = style.transform(text || "Your text here");

            return (
              <div
                key={style.name}
                className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-4 rounded-lg border bg-background/40 px-4 py-3"
              >
                <div className="min-w-0">
                  <span className="mb-1 block text-[0.6875rem] font-medium tracking-wider text-muted-foreground uppercase">
                    {style.name}
                  </span>
                  <span className="text-lg wrap-anywhere">{output}</span>
                </div>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => {
                    void navigator.clipboard.writeText(output).then(() => {
                      setCopied(style.name);
                      setTimeout(() => {
                        setCopied((current) => {
                          return current === style.name ? null : current;
                        });
                      }, 1500);
                    });
                  }}
                >
                  {copied === style.name ? <Check aria-hidden /> : <Copy aria-hidden />}
                  {copied === style.name ? "Copied!" : "Copy"}
                </Button>
              </div>
            );
          })}
        </div>
      </CardContent>
    </Card>
  );
}

export default function Page() {
  return (
    <>
      <main id="main-content" className="mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
        <section className="pt-16 text-center sm:pt-24">
          <p className="text-sm text-muted-foreground">Free tool · No signup</p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Instagram <span className="text-muted-foreground">font generator</span>
          </h1>
          <p className="mx-auto mt-6 max-w-2xl text-lg leading-8 text-pretty text-muted-foreground">
            Type once, get your text in 20+ fancy font styles — 𝐛𝐨𝐥𝐝, 𝘪𝘵𝘢𝘭𝘪𝘤, 𝓈𝒸𝓇𝒾𝓅𝓉, 𝔣𝔯𝔞𝔨𝔱𝔲𝔯,
            ⓒⓘⓡⓒⓛⓔⓓ and more. Copy and paste them into your bio, captions, and comments.
          </p>
          <div className="mx-auto mt-12 max-w-4xl sm:mt-16">
            <Generator />
          </div>
        </section>

        <section className="py-24 sm:py-32" aria-labelledby="more-tools">
          <h2 id="more-tools" className="mb-6 text-xl font-semibold tracking-tight">
            More free tools
          </h2>
          <div className="grid gap-5 md:grid-cols-3">
            {related.map((tool) => {
              return (
                <Link
                  key={tool.slug}
                  to={`/tools/${tool.slug}`}
                  className="group flex h-full flex-col gap-4 rounded-xl border p-6 transition-colors hover:bg-muted/50"
                >
                  <Badge variant="secondary">Free tool</Badge>
                  <h3 className="text-xl leading-7 font-semibold tracking-tight text-pretty group-hover:text-primary">
                    {tool.name}
                  </h3>
                  <p className="text-sm leading-6 text-muted-foreground">{tool.summary}</p>
                </Link>
              );
            })}
          </div>
        </section>
      </main>
      <FinalCta />
    </>
  );
}
