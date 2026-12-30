import { useEffect } from 'react';
import { useAuth } from '../../app/providers/AuthProvider';
import { LAST_ACTIVITY_KEY, tokenManager } from '../../core/api/client';

/** Inactivity after which the session ends. Activity in any tab counts. */
export const IDLE_LIMIT_MS = 10 * 60 * 1000;

const ACTIVITY_EVENTS = ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart'] as const;

/** Ends the session after inactivity, or when the token reaches its expiry time. */
export function useSessionTimeout(limitMs: number = IDLE_LIMIT_MS): void {
  const { logout } = useAuth();

  useEffect(() => {
    let ended = false;
    const end = (reason: 'idle' | 'expired') => {
      if (!ended) {
        ended = true;
        void logout(reason);
      }
    };

    const check = () => {
      const now = Date.now();
      const last = Number(localStorage.getItem(LAST_ACTIVITY_KEY) ?? now);
      const expiresAt = tokenManager.getExpiresAt();

      if (expiresAt !== null && now >= expiresAt) {
        end('expired');
      } else if (now - last > limitMs) {
        end('idle');
      }
    };

    let lastWrite = 0;
    const onActivity = () => {
      const now = Date.now();
      if (!ended && now - lastWrite > 5000) {
        // The machine may have slept through the limit: check before renewing.
        check();
        if (ended) return;
        lastWrite = now;
        localStorage.setItem(LAST_ACTIVITY_KEY, String(now));
      }
    };

    onActivity();

    ACTIVITY_EVENTS.forEach((e) => window.addEventListener(e, onActivity, { passive: true }));
    document.addEventListener('visibilitychange', check);
    const timer = window.setInterval(check, 15000);

    return () => {
      ACTIVITY_EVENTS.forEach((e) => window.removeEventListener(e, onActivity));
      document.removeEventListener('visibilitychange', check);
      window.clearInterval(timer);
    };
  }, [limitMs, logout]);
}
