import { useCallback, useState } from 'react';
import { getErrorMessage } from '../../core/api/client';

/** Runs a user action and keeps its error message for display. */
export function useAction() {
  const [error, setError] = useState<string | null>(null);
  const [isRunning, setIsRunning] = useState(false);

  const run = useCallback(async (action: () => Promise<void>) => {
    setError(null);
    setIsRunning(true);
    try {
      await action();
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setIsRunning(false);
    }
  }, []);

  const clear = useCallback(() => setError(null), []);

  return { error, isRunning, run, clear };
}
