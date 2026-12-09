/**
 * The page numbers worth drawing, oldest first, with `null` for a gap.
 *
 * Ninety days of daily posting runs to dozens of pages, and a strip that draws
 * every one of them wraps the card and buries the current page in it. The
 * current page keeps its neighbours so a reader can step, and both ends stay
 * on screen so they can jump back to the top of the order or out to the tail.
 */
export function pageWindow(current: number, last: number, span = 1): (number | null)[] {
  if (last < 1) {
    return [];
  }

  const pages = new Set<number>([1, last]);

  for (let page = current - span; page <= current + span; page++) {
    if (page >= 1 && page <= last) {
      pages.add(page);
    }
  }

  const window: (number | null)[] = [];
  let previous = 0;

  for (const page of [...pages].toSorted((a, b) => {
    return a - b;
  })) {
    if (previous > 0 && page - previous > 1) {
      window.push(null);
    }

    window.push(page);
    previous = page;
  }

  return window;
}
