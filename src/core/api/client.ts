/**
 * API Client
 * 
 * Centralized HTTP client for backend communication.
 * Handles authentication, error mapping, and request/response interceptors.
 */

import { config } from '../config';

// ─── Error Classes ──────────────────────────────────────────────────────────

export class ApiClientError extends Error {
  constructor(
    public readonly code: string,
    public readonly message: string,
    public readonly statusCode: number,
    public readonly details?: Record<string, string[]>,
  ) {
    super(message);
    this.name = 'ApiClientError';
  }
}

export class NetworkError extends Error {
  constructor(message = 'Network error. Please check your connection.') {
    super(message);
    this.name = 'NetworkError';
  }
}

export class UnauthorizedError extends ApiClientError {
  constructor() {
    super('UNAUTHORIZED', 'Authentication required.', 401);
  }
}

// ─── Token Management ───────────────────────────────────────────────────────

export const LAST_ACTIVITY_KEY = 'nexora_last_activity';
const EXPIRES_AT_KEY = 'nexora_auth_expires_at';

/**
 * Keeps the bearer token in localStorage. It is always read from there, never
 * cached: another tab may have signed out or in since.
 */
class TokenManager {
  getAccessToken(): string | null {
    return localStorage.getItem(config.tokenStorageKey);
  }

  /** Milliseconds since the epoch, or null when unknown. */
  getExpiresAt(): number | null {
    const time = Date.parse(localStorage.getItem(EXPIRES_AT_KEY) ?? '');
    return Number.isNaN(time) ? null : time;
  }

  setSession(token: string, expiresAt: string): void {
    localStorage.setItem(EXPIRES_AT_KEY, expiresAt);
    localStorage.setItem(LAST_ACTIVITY_KEY, String(Date.now()));
    // Last: other tabs react to this key.
    localStorage.setItem(config.tokenStorageKey, token);
  }

  clear(): void {
    localStorage.removeItem(EXPIRES_AT_KEY);
    localStorage.removeItem(LAST_ACTIVITY_KEY);
    // Written by earlier versions.
    localStorage.removeItem('nexora_user');
    localStorage.removeItem('nexora_refresh_token');
    localStorage.removeItem(config.tokenStorageKey);
  }

  isAuthenticated(): boolean {
    return !!this.getAccessToken();
  }

  /** Calls back when another tab changes the token. Returns the unsubscribe function. */
  onExternalChange(callback: () => void): () => void {
    const listener = (event: StorageEvent) => {
      // key is null when the whole storage is cleared
      if (event.key === config.tokenStorageKey || event.key === null) callback();
    };
    window.addEventListener('storage', listener);
    return () => window.removeEventListener('storage', listener);
  }
}

export const tokenManager = new TokenManager();

const sessionRejectedListeners = new Set<() => void>();

/** Calls back when the server rejects the current token. Returns the unsubscribe function. */
export function onSessionRejected(callback: () => void): () => void {
  sessionRejectedListeners.add(callback);
  return () => sessionRejectedListeners.delete(callback);
}

// ─── API Client ─────────────────────────────────────────────────────────────

type HttpMethod = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

interface RequestOptions {
  /** Arrays are sent as a,b; undefined, null and '' are left out. */
  params?: object;
  headers?: Record<string, string>;
  signal?: AbortSignal;
  /** Let the request finish even if the page is closed. */
  keepalive?: boolean;
  responseType?: 'json' | 'blob' | 'text';
  /** Milliseconds, instead of the default from the configuration. */
  timeout?: number;
}

/** crypto.randomUUID exists only on HTTPS and localhost. */
export function requestId(): string {
  if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
  return Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
}

class ApiClient {
  private baseUrl: string;
  private timeout: number;

  constructor() {
    this.baseUrl = config.apiBaseUrl;
    this.timeout = config.requestTimeout;
  }

  /**
   * Build full URL with query parameters
   */
  private buildUrl(path: string, params?: object): string {
    const url = new URL(`${this.baseUrl}${path}`, window.location.origin);
    
    if (params) {
      Object.entries(params).forEach(([key, value]) => {
        const text = Array.isArray(value) ? value.join(',') : String(value ?? '');
        if (text !== '') url.searchParams.append(key, text);
      });
    }

    return url.toString();
  }

  /**
   * Build request headers with authentication
   */
  private buildHeaders(token: string | null, hasBody: boolean, customHeaders?: Record<string, string>): Record<string, string> {
    const headers: Record<string, string> = {
      ...(hasBody && { 'Content-Type': 'application/json' }),
      'Accept': 'application/json',
      'X-Request-ID': requestId(),
      ...customHeaders,
    };

    if (token) {
      headers['Authorization'] = `Bearer ${token}`;
    }

    return headers;
  }

  /**
   * Handle HTTP errors and map to typed exceptions
   */
  private async handleError(response: Response, sentToken: string | null): Promise<never> {
    let errorData: any = null;

    try {
      errorData = await response.json();
    } catch {
      // Response body is not JSON
    }

    if (response.status === 401) {
      // A late answer to a request sent with an earlier token says nothing about
      // the current session.
      if (sentToken && sentToken === tokenManager.getAccessToken()) {
        tokenManager.clear();
        sessionRejectedListeners.forEach((listener) => listener());
      }
      throw new UnauthorizedError();
    }

    if (response.status === 429) {
      const seconds = Number(response.headers.get('Retry-After'));
      const wait = seconds > 60 ? `${Math.ceil(seconds / 60)} min` : `${seconds} s`;
      throw new ApiClientError(
        'RATE_LIMITED',
        seconds > 0 ? `Too many attempts. Try again in ${wait}.` : 'Too many attempts. Try again later.',
        429,
      );
    }

    throw new ApiClientError(
      errorData?.error?.code || (response.status === 422 ? 'VALIDATION_ERROR' : 'UNKNOWN_ERROR'),
      errorData?.error?.message || errorData?.message || response.statusText || 'An unexpected error occurred',
      response.status,
      errorData?.error?.details || errorData?.errors,
    );
  }

  /**
   * Execute HTTP request
   */
  async request<T>(
    method: HttpMethod,
    path: string,
    body?: unknown,
    options?: RequestOptions,
  ): Promise<T> {
    const url = this.buildUrl(path, options?.params);
    const token = tokenManager.getAccessToken();
    const headers = this.buildHeaders(token, body !== undefined, options?.headers);

    // One signal for the timeout and the caller, so that neither disables the other.
    const controller = new AbortController();
    const abort = () => controller.abort();
    let timedOut = false;
    const timeoutId = setTimeout(() => {
      timedOut = true;
      abort();
    }, options?.timeout ?? this.timeout);
    if (options?.signal?.aborted) abort();
    options?.signal?.addEventListener('abort', abort);

    try {
      const response = await fetch(url, {
        method,
        headers,
        body: body !== undefined ? JSON.stringify(body) : undefined,
        signal: controller.signal,
        keepalive: options?.keepalive,
      });

      if (!response.ok) {
        await this.handleError(response, token);
      }

      if (options?.responseType === 'blob') return (await response.blob()) as T;
      const text = await response.text();
      if (options?.responseType === 'text') return text as T;
      return this.parse<T>(text, response.status);
    } catch (error) {
      if (error instanceof ApiClientError) throw error;
      if (timedOut) throw new ApiClientError('TIMEOUT', 'The server took too long to answer. Please try again.', 408);
      if (options?.signal?.aborted) throw new ApiClientError('ABORTED', 'The request was cancelled.', 0);
      throw new NetworkError();
    } finally {
      clearTimeout(timeoutId);
      options?.signal?.removeEventListener('abort', abort);
    }
  }

  /** Unwraps {success, data}. An empty body (204) is undefined. */
  private parse<T>(text: string, status: number): T {
    if (text === '') return undefined as T;

    let result: unknown;
    try {
      result = JSON.parse(text);
    } catch {
      throw new ApiClientError('INVALID_RESPONSE', 'The server sent an unexpected answer.', status);
    }

    const enveloped = typeof result === 'object' && result !== null && 'success' in result && 'data' in result;
    return (enveloped ? (result as { data: unknown }).data : result) as T;
  }

  // Convenience methods
  get<T>(path: string, options?: RequestOptions): Promise<T> {
    return this.request<T>('GET', path, undefined, options);
  }

  post<T>(path: string, body?: unknown, options?: RequestOptions): Promise<T> {
    return this.request<T>('POST', path, body, options);
  }

  put<T>(path: string, body?: unknown, options?: RequestOptions): Promise<T> {
    return this.request<T>('PUT', path, body, options);
  }

  patch<T>(path: string, body?: unknown, options?: RequestOptions): Promise<T> {
    return this.request<T>('PATCH', path, body, options);
  }

  delete<T>(path: string, options?: RequestOptions): Promise<T> {
    return this.request<T>('DELETE', path, undefined, options);
  }
}

export const apiClient = new ApiClient();

export function getErrorMessage(err: unknown): string {
  if (err instanceof ApiClientError) {
    const details = Object.values(err.details ?? {}).flat();
    return details.length > 0 ? details.slice(0, 3).join(' ') : err.message;
  }
  if (err instanceof NetworkError) {
    return err.message;
  }
  return 'Something went wrong. Please try again.';
}
