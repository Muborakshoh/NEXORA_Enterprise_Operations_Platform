import { useEffect, useRef } from 'react';

const TYPING_DELAY_MS = 300;

/** Loads the list at once, and again shortly after the filters change. */
export function useListFilters<F extends object>(load: (filters?: F) => Promise<void>, filters: F): void {
  const key = JSON.stringify(filters);
  const loaded = useRef(false);

  useEffect(() => {
    const timer = setTimeout(() => {
      loaded.current = true;
      load(JSON.parse(key));
    }, loaded.current ? TYPING_DELAY_MS : 0);
    return () => clearTimeout(timer);
  }, [load, key]);
}
