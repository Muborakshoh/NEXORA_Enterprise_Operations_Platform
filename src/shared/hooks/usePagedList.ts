/**
 * State of one list endpoint: the rows loaded so far, the total, the summary
 * and the last error. Loading never rejects; the error is part of the state.
 */

import { useCallback, useMemo, useRef, useState } from 'react';
import { getErrorMessage } from '../../core/api/client';
import type { PageParams } from '../../core/types/common';

const PAGE_SIZE = 50;
const MAX_PAGE_SIZE = 200;

interface ListAnswer {
  total: number;
  summary?: unknown;
}

export interface PagedList<T, F, S = unknown> {
  items: T[];
  total: number;
  summary: S;
  /** The first page is on its way; not set while more or fresher rows load. */
  isLoading: boolean;
  isLoadingMore: boolean;
  error: string | null;
  hasMore: boolean;
  load: (filters?: F) => Promise<void>;
  loadMore: () => Promise<void>;
  /** Fetches the loaded rows again with the same filters, after a change. */
  reload: () => Promise<void>;
}

export function usePagedList<T extends { id: string }, F extends object, A extends ListAnswer>(
  fetchPage: (params: F & PageParams) => Promise<A>,
  getItems: (answer: A) => T[],
  initialSummary?: A['summary'],
): PagedList<T, F, A['summary']> {
  const [state, setState] = useState({
    items: [] as T[],
    total: 0,
    summary: initialSummary,
    pending: 'first' as 'first' | 'more' | 'reload' | null,
    error: null as string | null,
  });
  const calls = useRef({ fetchPage, getItems });
  const filters = useRef({} as F);
  const latest = useRef(0);
  const count = state.items.length;

  const run = useCallback(async (pending: 'first' | 'more' | 'reload', limit: number, offset: number) => {
    const id = ++latest.current;
    setState((prev) => ({ ...prev, pending: prev.pending === 'first' ? 'first' : pending, error: null }));
    try {
      const answer = await calls.current.fetchPage({ ...filters.current, limit, offset });
      // Only the latest request counts: answers can arrive out of order.
      if (id !== latest.current) return;
      const rows = calls.current.getItems(answer);
      setState((prev) => ({
        // Rows added meanwhile shift the pages, so a row can come twice.
        items: offset === 0 ? rows : [...prev.items, ...rows.filter((row) => !prev.items.some((p) => p.id === row.id))],
        total: answer.total,
        summary: answer.summary,
        pending: null,
        error: null,
      }));
    } catch (err) {
      if (id !== latest.current) return;
      setState((prev) => ({
        ...prev,
        // Rows of the previous filter must not pass for the result of this one.
        ...(pending === 'first' && { items: [], total: 0 }),
        pending: null,
        error: getErrorMessage(err),
      }));
    }
  }, []);

  const load = useCallback((next?: F) => {
    filters.current = next ?? ({} as F);
    return run('first', PAGE_SIZE, 0);
  }, [run]);
  const loadMore = useCallback(() => run('more', PAGE_SIZE, count), [run, count]);
  const reload = useCallback(
    () => run('reload', Math.min(Math.max(count, PAGE_SIZE), MAX_PAGE_SIZE), 0),
    [run, count],
  );

  return useMemo(() => ({
    items: state.items,
    total: state.total,
    summary: state.summary,
    isLoading: state.pending === 'first',
    isLoadingMore: state.pending === 'more',
    error: state.error,
    hasMore: state.items.length < state.total,
    load,
    loadMore,
    reload,
  }), [state, load, loadMore, reload]);
}
