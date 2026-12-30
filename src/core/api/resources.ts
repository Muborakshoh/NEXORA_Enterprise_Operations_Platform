/** Client of the plain record endpoints: list, get, create, update, delete. */

import { apiClient, requestId } from './client';
import type { PageParams } from '../types/common';

export interface RecordList<T, S = unknown> {
  items: T[];
  total: number;
  summary: S;
}

/** @param key name of the rows in the list answer */
export function resourceApi<T, S = unknown>(path: string, key: string) {
  return {
    list: async (params?: PageParams & object): Promise<RecordList<T, S>> => {
      const answer = await apiClient.get<Record<string, unknown>>(path, { params });
      return { items: answer[key] as T[], total: answer.total as number, summary: answer.summary as S };
    },
    get: (id: string) => apiClient.get<T>(`${path}/${id}`),
    /** The same attempt keeps its key, so that a repeated request does not book money twice. */
    create: (data: object, attempt = requestId()) =>
      apiClient.post<T>(path, data, { headers: { 'Idempotency-Key': attempt } }),
    update: (id: string, data: object) => apiClient.put<T>(`${path}/${id}`, data),
    remove: (id: string) => apiClient.delete<unknown>(`${path}/${id}`),
    /** POST /path/{id}/name */
    run: (id: string, name: string, data?: object) => apiClient.post<unknown>(`${path}/${id}/${name}`, data),
  };
}
