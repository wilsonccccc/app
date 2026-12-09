import { useCallback, useRef, useSyncExternalStore } from "react";

export function useStorage<T>(key: string, defaultValue: T): [T, (value: T) => void] {
  // useSyncExternalStore requires getSnapshot to return a stable reference
  // until the store changes; re-parsing JSON on every call would loop forever
  // for object values.
  const cacheRef = useRef<{ raw: string | null; value: T } | null>(null);

  const subscribe = useCallback(
    (callback: () => void) => {
      const onStorage = (e: StorageEvent) => {
        if (e.key === key) {
          callback();
        }
      };

      const onLocal = (e: Event) => {
        if ((e as CustomEvent).detail?.key === key) {
          callback();
        }
      };

      window.addEventListener("storage", onStorage);
      window.addEventListener("local-storage", onLocal);

      return () => {
        window.removeEventListener("storage", onStorage);
        window.removeEventListener("local-storage", onLocal);
      };
    },
    [key],
  );

  const getSnapshot = useCallback(() => {
    const raw = localStorage.getItem(key);

    if (!cacheRef.current || cacheRef.current.raw !== raw) {
      cacheRef.current = { raw, value: raw ? (JSON.parse(raw) as T) : defaultValue };
    }

    return cacheRef.current.value;
  }, [key, defaultValue]);

  const value = useSyncExternalStore(subscribe, getSnapshot);

  const setValue = useCallback(
    (newValue: T) => {
      localStorage.setItem(key, JSON.stringify(newValue));
      window.dispatchEvent(new CustomEvent("local-storage", { detail: { key } }));
    },
    [key],
  );

  return [value, setValue];
}
