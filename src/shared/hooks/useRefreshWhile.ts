import { useEffect } from 'react';

const INTERVAL_MS = 3000;

/** Reloads every few seconds while something on the page is still being made. */
export function useRefreshWhile(isActive: boolean, reload: () => Promise<void>): void {
  useEffect(() => {
    if (!isActive) return;
    const timer = setInterval(() => void reload(), INTERVAL_MS);
    return () => clearInterval(timer);
  }, [isActive, reload]);
}
