/**
 * Route guards
 *
 * These only decide what to show. Access to data is enforced by the API.
 */

import type { ReactNode } from 'react';
import { Navigate, Outlet, useLocation, type Location } from 'react-router-dom';
import type { Permission } from '../../core/types/auth';
import { useAuth } from '../../app/providers/AuthProvider';
import { useSessionTimeout } from '../hooks/useSessionTimeout';

function FullScreen({ children }: { children: ReactNode }) {
  return (
    <div className="min-h-screen flex flex-col items-center justify-center gap-4 bg-surface-0 text-text-secondary">
      {children}
    </div>
  );
}

/** Signed-in users only. */
export function ProtectedRoute({ children }: { children: ReactNode }) {
  const { status, user, retry, logout } = useAuth();
  const location = useLocation();

  if (status === 'loading') {
    return <FullScreen><p role="status">Loading...</p></FullScreen>;
  }

  if (status === 'unavailable') {
    return (
      <FullScreen>
        <p role="alert">The server is not responding. You are still signed in.</p>
        <div className="flex gap-3">
          <button className="px-4 py-2 bg-accent-500 text-white rounded-lg" onClick={retry}>
            Try again
          </button>
          <button className="px-4 py-2 bg-surface-2 rounded-lg" onClick={() => void logout()}>
            Sign out
          </button>
        </div>
      </FullScreen>
    );
  }

  if (status === 'anonymous') {
    return <Navigate to="/login" state={{ from: location }} replace />;
  }

  // Keyed by user: nothing loaded for one account survives into another.
  return <SignedIn key={user?.id}>{children}</SignedIn>;
}

function SignedIn({ children }: { children: ReactNode }) {
  useSessionTimeout();
  return <>{children}</>;
}

/** Part of the app that needs a permission. */
export function RequirePermission({ permission }: { permission: Permission }) {
  const { can } = useAuth();

  if (!can(permission)) {
    return (
      <div className="p-8 text-center" role="alert">
        <h1 className="text-xl font-semibold text-text-primary">No access</h1>
        <p className="mt-2 text-text-secondary">
          Your role does not include this section. Ask an administrator of your organization.
        </p>
      </div>
    );
  }

  return <Outlet />;
}

/** Login and registration: a signed-in user goes on to the page they came for. */
export function GuestRoute({ children }: { children: ReactNode }) {
  const { status } = useAuth();
  const from = (useLocation().state as { from?: Location } | null)?.from;

  if (status === 'authenticated') {
    return <Navigate to={from ? `${from.pathname}${from.search}${from.hash}` : '/'} replace />;
  }

  return <>{children}</>;
}
