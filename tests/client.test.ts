/** The API client against a stubbed `fetch`: every kind of answer and failure. */

import { afterEach, describe, expect, it, vi } from 'vitest';
import { apiClient, getErrorMessage } from '../src/core/api/client';
import { aggregationsApi } from '../src/core/api/analytics';

const json = (body: unknown, status = 200, headers = {}) =>
  new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json', ...headers } });

function stub(answer: () => Response | Promise<Response>) {
  const fetch = vi.fn<(url: string, init: RequestInit) => Promise<Response>>(async () => answer());
  vi.stubGlobal('fetch', fetch);
  return fetch;
}

/** Never answers, but reacts to the signal, like a real request. */
function stubHanging() {
  vi.stubGlobal('fetch', vi.fn((_url: string, init: RequestInit) => new Promise((_, reject) => {
    const abort = () => reject(new DOMException('Aborted', 'AbortError'));
    if (init.signal!.aborted) abort();
    init.signal!.addEventListener('abort', abort);
  })));
}

const failure = (promise: Promise<unknown>) => promise.then(() => { throw new Error('expected a failure'); }, (err) => err);

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

describe('answers', () => {
  it.each([
    ['data of the envelope', { success: true, data: { a: 1 } }, { a: 1 }],
    ['null data of a delete', { success: true, data: null }, null],
    ['a body without an envelope', { data: [1], total: 1 }, { data: [1], total: 1 }],
  ])('returns %s', async (_, body, expected) => {
    stub(() => json(body));
    expect(await apiClient.get('/x')).toEqual(expected);
  });

  it('returns undefined for an empty body', async () => {
    stub(() => new Response(null, { status: 204 }));
    expect(await apiClient.delete('/x')).toBeUndefined();
  });

  it('returns text and files untouched', async () => {
    stub(() => new Response('a,b'));
    expect(await apiClient.get('/x', { responseType: 'text' })).toBe('a,b');
    expect((await apiClient.get<Blob>('/x', { responseType: 'blob' })).size).toBe(3);
  });
});

describe('requests', () => {
  it('builds the query: lists joined, empty values left out, false and 0 kept', async () => {
    const fetch = stub(() => json({}));
    await apiClient.get('/x', { params: { a: ['p', 'q'], b: false, c: 0, d: '', e: null, f: undefined, g: [] } });
    expect(new URL(fetch.mock.calls[0][0]).search).toBe('?a=p%2Cq&b=false&c=0');
  });

  it('sends falsy bodies, and a content type only with a body', async () => {
    const fetch = stub(() => json({}));
    await apiClient.post('/x', false);
    await apiClient.post('/x');
    const [withBody, without] = fetch.mock.calls.map(([, init]) => init);
    expect(withBody.body).toBe('false');
    expect(withBody.headers).toHaveProperty('Content-Type', 'application/json');
    expect(without.body).toBeUndefined();
    expect(without.headers).not.toHaveProperty('Content-Type');
  });

  it('sends the time range of aggregation results as the server reads it', async () => {
    const fetch = stub(() => json({}));
    await aggregationsApi.getResults('1', { type: 'relative', relative: { amount: 7, unit: 'days' } });
    expect(new URL(fetch.mock.calls[0][0]).search).toBe('?type=relative&amount=7&unit=days');
  });

  it('works where crypto.randomUUID is missing (plain HTTP)', async () => {
    const fetch = stub(() => json({}));
    vi.stubGlobal('crypto', { getRandomValues: (bytes: Uint8Array) => bytes.fill(171) });
    await apiClient.get('/x');
    expect(fetch.mock.calls[0][1].headers).toHaveProperty('X-Request-ID', 'ab'.repeat(16));
  });
});

describe('failures', () => {
  it('shows the validation messages of the server', async () => {
    stub(() => json({ success: false, message: 'Invalid (and 1 more error)', errors: { name: ['Name is required.'], type: ['Type is wrong.'] } }, 422));
    const err = await failure(apiClient.post('/x', {}));
    expect(err).toMatchObject({ code: 'VALIDATION_ERROR', statusCode: 422 });
    expect(getErrorMessage(err)).toBe('Name is required. Type is wrong.');
  });

  it('shows the message of other errors', async () => {
    stub(() => json({ success: false, message: 'The export is not ready yet.' }, 409));
    expect(getErrorMessage(await failure(apiClient.get('/x')))).toBe('The export is not ready yet.');
  });

  it('tells a broken answer and a lost connection apart', async () => {
    stub(() => new Response('<html>'));
    expect(await failure(apiClient.get('/x'))).toMatchObject({ code: 'INVALID_RESPONSE' });
    stub(() => Promise.reject(new TypeError('Failed to fetch')));
    expect(await failure(apiClient.get('/x'))).toMatchObject({ name: 'NetworkError' });
  });

  it('times out even when the caller has a signal of its own', async () => {
    vi.useFakeTimers();
    stubHanging();
    const result = failure(apiClient.get('/x', { signal: new AbortController().signal, timeout: 1000 }));
    await vi.advanceTimersByTimeAsync(1000);
    expect(await result).toMatchObject({ code: 'TIMEOUT' });
  });

  it('times out while the body is still arriving', async () => {
    vi.useFakeTimers();
    vi.stubGlobal('fetch', vi.fn(async (_url: string, init: RequestInit) => ({
      ok: true,
      text: () => new Promise((_, reject) => init.signal!.addEventListener('abort', () => reject(new DOMException('', 'AbortError')))),
    })));
    const result = failure(apiClient.get('/x', { timeout: 1000 }));
    await vi.advanceTimersByTimeAsync(1000);
    expect(await result).toMatchObject({ code: 'TIMEOUT' });
  });

  it('reports a cancellation by the caller as such', async () => {
    stubHanging();
    const controller = new AbortController();
    const result = failure(apiClient.get('/x', { signal: controller.signal }));
    controller.abort();
    expect(await result).toMatchObject({ code: 'ABORTED' });
    expect(await failure(apiClient.get('/x', { signal: AbortSignal.abort() }))).toMatchObject({ code: 'ABORTED' });
  });
});
