/**
 * Session behaviour of the real app against a stubbed HTTP server (`fetch`).
 * The server side is covered by backend/tests/Feature/AuthTest.php.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import App from '../src/App';
import { router } from '../src/app/routes';
import { apiClient, LAST_ACTIVITY_KEY, tokenManager } from '../src/core/api/client';

const json = (body: unknown, status = 200, headers = {}) =>
  new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json', ...headers } });

const user = { id: 'u1', name: 'Jane Roe', email: 'jane@example.test', organization_id: 'o1', role: 'owner', permissions: ['crm.view', 'security.view', 'audit.view'] };
const FUTURE = '2099-01-01T00:00:00Z';

type Handler = (init: RequestInit) => Response | Promise<Response>;
let handlers: Record<string, Handler>;
let calls: { path: string; token: string | null }[];

const callsTo = (path: string) => calls.filter((call) => call.path === path);

beforeEach(async () => {
  tokenManager.clear();
  calls = [];
  handlers = {
    '/auth/user': () => json({ success: true, data: user }),
    '/auth/login': () => json({ success: true, data: { user, token: 'fresh', expires_at: FUTURE } }),
    '/auth/logout': () => json({ success: true, data: {} }),
    '/security/events': () => json({ success: true, data: { events: [], total: 0, summary: {} } }),
  };
  vi.stubGlobal('fetch', vi.fn(async (input: string, init: RequestInit) => {
    const path = new URL(input).pathname.replace('/api/v1', '');
    const token = (init.headers as Record<string, string>).Authorization?.replace('Bearer ', '') ?? null;
    calls.push({ path, token });
    return handlers[path]?.(init) ?? json({ message: 'Not found' }, 404);
  }));
  await router.navigate('/login');
});

async function signInThroughForm() {
  await userEvent.type(await screen.findByLabelText('Email'), 'jane@example.test');
  await userEvent.type(screen.getByLabelText('Password'), 'Correct-Horse-1');
  await userEvent.click(screen.getByRole('button', { name: 'Sign In' }));
}

describe('signing in', () => {
  it('requests nothing before sign-in and returns to the requested page after it', async () => {
    await router.navigate('/crm/deals?tab=leads');
    render(<App />);
    await screen.findByLabelText('Email');
    expect(calls).toEqual([]);

    await signInThroughForm();

    expect(await screen.findByText('JR')).toBeInTheDocument();
    expect(router.state.location.pathname + router.state.location.search).toBe('/crm/deals?tab=leads');
    expect(tokenManager.getAccessToken()).toBe('fresh');
  });

  it('shows the message from the server', async () => {
    handlers['/auth/login'] = () =>
      json({ message: 'x', errors: { email: ['The provided credentials are incorrect.'] } }, 422);
    render(<App />);
    await signInThroughForm();
    expect(await screen.findByRole('alert')).toHaveTextContent('The provided credentials are incorrect.');
  });

  it('says how long to wait when rate limited', async () => {
    handlers['/auth/login'] = () => json({ message: 'Too Many Attempts.' }, 429, { 'Retry-After': '42' });
    render(<App />);
    await signInThroughForm();
    expect(await screen.findByRole('alert')).toHaveTextContent('Try again in 42 s');
  });
});

describe('roles', () => {
  it('hides and blocks sections the role does not include', async () => {
    tokenManager.setSession('stored', FUTURE);
    handlers['/auth/user'] = () =>
      json({ success: true, data: { ...user, role: 'member', permissions: ['crm.view', 'analytics.view'] } });
    await router.navigate('/security/audit');
    render(<App />);

    expect(await screen.findByText('No access')).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Audit Log' })).not.toBeInTheDocument();
    expect(screen.queryByLabelText('Notifications')).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Sessions' })).toBeInTheDocument();
    expect(callsTo('/security/events')).toEqual([]);
  });
});

describe('registration', () => {
  it('shows server validation errors next to their fields', async () => {
    handlers['/auth/register'] = () =>
      json({ message: 'x', errors: { email: ['The email has already been taken.'] } }, 422);
    await router.navigate('/register');
    render(<App />);

    await userEvent.type(await screen.findByLabelText('Full Name'), 'Jane Roe');
    await userEvent.type(screen.getByLabelText('Email'), 'jane@example.test');
    await userEvent.type(screen.getByLabelText('Organization Name'), 'Acme');
    await userEvent.type(screen.getByLabelText('Password'), 'Correct-Horse-1');
    await userEvent.type(screen.getByLabelText('Confirm Password'), 'Correct-Horse-1');
    await userEvent.click(screen.getByRole('button', { name: 'Create Account' }));

    expect(await screen.findByText('The email has already been taken.')).toBeInTheDocument();
    expect(tokenManager.isAuthenticated()).toBe(false);
  });
});

describe('an existing session', () => {
  beforeEach(async () => {
    tokenManager.setSession('stored', FUTURE);
    await router.navigate('/crm');
  });

  it('is restored after a reload', async () => {
    render(<App />);
    expect(await screen.findByText('JR')).toBeInTheDocument();
    expect(callsTo('/auth/user')[0].token).toBe('stored');
  });

  it('ends with an explanation when the server rejects the token', async () => {
    handlers['/auth/user'] = () => json({ message: 'Unauthenticated.' }, 401);
    render(<App />);
    expect(await screen.findByText(/session has expired/i)).toBeInTheDocument();
    expect(tokenManager.isAuthenticated()).toBe(false);
  });

  it('is kept when the server is down, and can be retried', async () => {
    const working = handlers['/auth/user'];
    handlers['/auth/user'] = () => json({ message: 'Server Error' }, 500);
    render(<App />);
    const retry = await screen.findByRole('button', { name: 'Try again' });
    expect(tokenManager.getAccessToken()).toBe('stored');

    handlers['/auth/user'] = working;
    await userEvent.click(retry);
    expect(await screen.findByText('JR')).toBeInTheDocument();
  });

  it('is revoked on the server and removed from the browser on sign-out', async () => {
    render(<App />);
    await userEvent.click(await screen.findByLabelText('Profile menu'));
    await userEvent.click(screen.getByText('Sign out'));

    expect(await screen.findByLabelText('Email')).toBeInTheDocument();
    expect(callsTo('/auth/logout')).toEqual([{ path: '/auth/logout', token: 'stored' }]);
    expect(localStorage.length).toBe(0);
  });

  it('tells the user when sign-out could not reach the server', async () => {
    handlers['/auth/logout'] = () => Promise.reject(new TypeError('offline'));
    render(<App />);
    await userEvent.click(await screen.findByLabelText('Profile menu'));
    await userEvent.click(screen.getByText('Sign out'));

    expect(await screen.findByText(/could not be reached/i)).toBeInTheDocument();
    expect(tokenManager.isAuthenticated()).toBe(false);
  });

  it('ends after inactivity and is revoked', async () => {
    localStorage.setItem(LAST_ACTIVITY_KEY, String(Date.now() - 11 * 60 * 1000));
    render(<App />);
    expect(await screen.findByText(/You were signed out after/i)).toBeInTheDocument();
    expect(callsTo('/auth/logout')).toHaveLength(1);
  });

  it('ends when the token expires', async () => {
    tokenManager.setSession('stored', '2020-01-01T00:00:00Z');
    render(<App />);
    expect(await screen.findByText(/session has expired/i)).toBeInTheDocument();
  });

  it('follows a sign-out in another tab', async () => {
    render(<App />);
    await screen.findByText('JR');
    tokenManager.clear();
    act(() => {
      window.dispatchEvent(new StorageEvent('storage', { key: 'nexora_auth_token' }));
    });
    expect(await screen.findByLabelText('Email')).toBeInTheDocument();
  });

  it('survives a late 401 for an earlier token', async () => {
    render(<App />);
    await screen.findByText('JR');

    let answer!: (response: Response) => void;
    handlers['/suppliers'] = () => new Promise((resolve) => { answer = resolve; });
    const late = apiClient.get('/suppliers').catch(() => undefined);
    await waitFor(() => expect(callsTo('/suppliers')).toHaveLength(1));

    tokenManager.setSession('fresh', FUTURE);
    await act(async () => {
      answer(json({ message: 'Unauthenticated.' }, 401));
      await late;
    });

    expect(tokenManager.getAccessToken()).toBe('fresh');
    expect(screen.getByText('JR')).toBeInTheDocument();
  });
});
