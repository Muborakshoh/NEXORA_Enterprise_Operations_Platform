import '@testing-library/jest-dom/vitest';
import { afterEach, expect, vi } from 'vitest';
import { cleanup } from '@testing-library/react';
import { isRoute } from './routes';

afterEach(() => {
  cleanup();
  localStorage.clear();
  sessionStorage.clear();

  // Tests of pages stub the server. What the pages request must exist in the real one.
  if (expect.getState().testPath?.endsWith('.tsx') && vi.isMockFunction(globalThis.fetch)) {
    const unknown = vi.mocked(globalThis.fetch).mock.calls
      .map(([url, init]) => [init?.method ?? 'GET', String(url)] as const)
      .filter(([method, url]) => !isRoute(method, url));
    expect(unknown, 'requests without a route in backend/routes/api.php').toEqual([]);
  }
});
