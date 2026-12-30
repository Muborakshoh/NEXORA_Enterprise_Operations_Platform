/**
 * Auth Provider
 *
 * Single source of truth for "who is signed in". Restores the user after a
 * reload, and ends the session on sign-out, expiry or inactivity.
 */

import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { apiClient, onSessionRejected, tokenManager, UnauthorizedError } from '../../core/api/client';
import type { AuthSession, AuthUser, InvitationAcceptance, Permission, RegisterPayload } from '../../core/types/auth';

type AuthStatus = 'loading' | 'authenticated' | 'anonymous' | 'unavailable';

/** Why the user is looking at the login page, when it was not their choice. */
export type SignOutReason = 'expired' | 'idle' | 'not_revoked';

interface AuthContextType {
  status: AuthStatus;
  user: AuthUser | null;
  signOutReason: SignOutReason | null;
  /** For hiding what the server would refuse anyway. */
  can: (permission: Permission) => boolean;
  login: (email: string, password: string) => Promise<void>;
  register: (payload: RegisterPayload) => Promise<void>;
  /** Creates the account that an invitation is for, and signs in. */
  acceptInvitation: (payload: InvitationAcceptance) => Promise<void>;
  rename: (name: string) => Promise<void>;
  logout: (reason?: SignOutReason) => Promise<void>;
  /** Repeat the session check after it failed for a reason other than 401. */
  retry: () => void;
}

const AuthContext = createContext<AuthContextType | null>(null);

export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error('useAuth must be used within AuthProvider');
  }
  return context;
}

interface AuthState {
  status: AuthStatus;
  user: AuthUser | null;
  signOutReason: SignOutReason | null;
}

const signedOut = (signOutReason: SignOutReason | null = null): AuthState => ({
  status: 'anonymous',
  user: null,
  signOutReason,
});

export function AuthProvider({ children }: { children: ReactNode }) {
  const [state, setState] = useState<AuthState>(() =>
    tokenManager.isAuthenticated() ? { status: 'loading', user: null, signOutReason: null } : signedOut(),
  );

  const restore = useCallback(async () => {
    const token = tokenManager.getAccessToken();
    if (!token) {
      setState(signedOut());
      return;
    }

    setState({ status: 'loading', user: null, signOutReason: null });
    try {
      const user = await apiClient.get<AuthUser>('/auth/user');
      if (tokenManager.getAccessToken() === token) {
        setState({ status: 'authenticated', user, signOutReason: null });
      }
    } catch (err) {
      // A rejected token is handled by onSessionRejected. Anything else (server
      // down, no network) says nothing about the session, so it is kept.
      if (!(err instanceof UnauthorizedError) && tokenManager.getAccessToken() === token) {
        setState({ status: 'unavailable', user: null, signOutReason: null });
      }
    }
  }, []);

  useEffect(() => {
    const unsubscribe = onSessionRejected(() => setState(signedOut('expired')));
    void restore();
    return unsubscribe;
  }, [restore]);

  // Another tab signed in or out: follow it, possibly as a different user.
  useEffect(() => tokenManager.onExternalChange(() => void restore()), [restore]);

  const start = useCallback((session: AuthSession) => {
    tokenManager.setSession(session.token, session.expires_at);
    setState({ status: 'authenticated', user: session.user, signOutReason: null });
  }, []);

  const login = useCallback(
    async (email: string, password: string) =>
      start(await apiClient.post<AuthSession>('/auth/login', { email, password })),
    [start],
  );

  const register = useCallback(
    async (payload: RegisterPayload) => start(await apiClient.post<AuthSession>('/auth/register', payload)),
    [start],
  );

  const acceptInvitation = useCallback(
    async (payload: InvitationAcceptance) => start(await apiClient.post<AuthSession>('/auth/accept-invitation', payload)),
    [start],
  );

  const rename = useCallback(async (name: string) => {
    const user = await apiClient.patch<AuthUser>('/auth/user', { name });
    setState((prev) => (prev.user?.id === user.id ? { ...prev, user } : prev));
  }, []);

  const logout = useCallback(async (reason?: SignOutReason) => {
    // The request takes the token with it, so this device is signed out at once
    // even if the server is slow or unreachable.
    const revoked = apiClient.post('/auth/logout', undefined, { keepalive: true });
    tokenManager.clear();
    setState(signedOut(reason));

    try {
      await revoked;
    } catch (err) {
      if (!(err instanceof UnauthorizedError)) {
        setState((prev) => (prev.status === 'anonymous' ? signedOut('not_revoked') : prev));
      }
    }
  }, []);

  const value = useMemo(
    () => ({
      ...state,
      can: (permission: Permission) => state.user?.permissions.includes(permission) ?? false,
      login,
      register,
      acceptInvitation,
      rename,
      logout,
      retry: () => void restore(),
    }),
    [state, login, register, acceptInvitation, rename, logout, restore],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
