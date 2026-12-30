/**
 * Smoke tests of the real route tree: catches broken imports and layout wiring
 * that a bundler-only build does not report.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import App from '../src/App';
import { router } from '../src/app/routes';
import { tokenManager } from '../src/core/api/client';

const json = (body: unknown, status = 200) =>
  new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });

const highEvent = {
  id: 'e1',
  title: 'Brute force attempt',
  severity: 'high',
  created_at: '2026-01-01T00:00:00Z',
};

let requested: URL[] = [];

beforeEach(() => {
  requested = [];
  tokenManager.clear();
  vi.stubGlobal('fetch', vi.fn(async (input: string) => {
    const url = new URL(input);
    requested.push(url);

    if (!tokenManager.isAuthenticated()) return json({ message: 'Unauthenticated.' }, 401);
    if (url.pathname.endsWith('/auth/user')) {
      return json({ success: true, data: { id: 'u1', name: 'Jane Roe', email: 'jane@example.test', role: 'owner', permissions: ['crm.view', 'security.view'] } });
    }
    if (url.pathname.endsWith('/security/events')) {
      return json({ success: true, data: { data: [highEvent], total: 1 }, meta: { summary: {} } });
    }
    return json({ message: 'Not found' }, 404);
  }));
});

describe('App', () => {
  it('redirects an unauthenticated visitor to the login page', async () => {
    await router.navigate('/ai/tools');
    render(<App />);

    expect(await screen.findByLabelText(/password/i)).toBeInTheDocument();
    expect(router.state.location.pathname).toBe('/login');
  });

  it('shows the signed-in user and high-severity notifications in the layout', async () => {
    tokenManager.setSession('test-token', '2099-01-01T00:00:00Z');
    await router.navigate('/crm');
    render(<App />);

    expect(await screen.findByText('JR')).toBeInTheDocument();

    await userEvent.click(screen.getByLabelText('Notifications'));
    expect(await screen.findByText('Brute force attempt')).toBeInTheDocument();

    const events = requested.find((url) => url.pathname.endsWith('/security/events'));
    expect(events?.searchParams.get('severity')).toBe('critical,high');
  });
});
