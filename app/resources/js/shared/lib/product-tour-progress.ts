/**
 * Where the tour got to, kept for the tab: connecting an account leaves for
 * the platform's OAuth screen, and the tour should pick up where it was on the
 * way back rather than start over. `acted` is whether the user opened what
 * that step pointed at, which makes the next step the one to show.
 *
 * The tab outlives a sign-out, so progress is tagged with whose it is: the
 * next person to sign in starts their own tour, not the rest of someone else's.
 */
const PROGRESS_KEY = "zilfu.product-tour";

type Progress = { user: number; step: string; acted: boolean };

// Storage can throw (site data blocked) and the value can be anything: either
// way the tour just starts over, rather than taking the shell down with it.

export function saveTourProgress(progress: Progress) {
  try {
    sessionStorage.setItem(PROGRESS_KEY, JSON.stringify(progress));
  } catch {
    // Not kept: a round trip starts the tour over.
  }
}

/** This user's progress, or null when there is none or it belongs to someone else. */
export function loadTourProgress(user: number): Progress | null {
  try {
    const raw = sessionStorage.getItem(PROGRESS_KEY);
    const progress = raw ? (JSON.parse(raw) as Partial<Progress> | null) : null;

    return progress?.user === user && typeof progress.step === "string"
      ? { user, step: progress.step, acted: progress.acted === true }
      : null;
  } catch {
    return null;
  }
}

/** Forget it, so the next run starts at the first step. */
export function clearTourProgress() {
  try {
    sessionStorage.removeItem(PROGRESS_KEY);
  } catch {
    // Nothing kept to forget.
  }
}
