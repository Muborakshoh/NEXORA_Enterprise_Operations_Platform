/**
 * NEXORA Configuration
 * 
 * Centralized configuration for the frontend application.
 * Environment-specific values are resolved from Vite env variables.
 */

export const config = {
  /** API base URL */
  apiBaseUrl: import.meta.env.VITE_API_BASE_URL || '/api/v1',

  /** Auth token storage key */
  tokenStorageKey: 'nexora_auth_token',

  /** Request timeout in milliseconds */
  requestTimeout: 30_000,
} as const;

export type Config = typeof config;
