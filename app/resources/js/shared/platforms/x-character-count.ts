const SINGLE_WEIGHT_RANGES = [
  [0, 4351],
  [8192, 8205],
  [8208, 8223],
  [8242, 8247],
] as const;

const graphemes = new Intl.Segmenter("en", { granularity: "grapheme" });
const emoji = /[\p{Extended_Pictographic}\p{Regional_Indicator}\u20e3]/u;

/** Mirrors X's weighted Unicode count: emoji and most non-Latin code points weigh two. */
export function xCharacterCount(value: string): number {
  let length = 0;

  for (const { segment } of graphemes.segment(value)) {
    if (emoji.test(segment)) {
      length += 2;
      continue;
    }

    for (const character of segment) {
      const codePoint = character.codePointAt(0) ?? 0;

      const hasSingleWeight = SINGLE_WEIGHT_RANGES.some(([start, end]) => {
        return codePoint >= start && codePoint <= end;
      });

      length += hasSingleWeight ? 1 : 2;
    }
  }

  return length;
}
