import type { ReactNode } from 'react';
import type { PagedList } from '../../hooks/usePagedList';
import { ErrorAlert } from './ErrorAlert';
import { Button } from './index';

const GRID = 'grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4';

interface PagedListViewProps<T> {
  list: Pick<PagedList<T, never>, 'items' | 'total' | 'isLoading' | 'isLoadingMore' | 'error' | 'hasMore' | 'loadMore' | 'reload'>;
  /** Shown when there are no rows. */
  empty: ReactNode;
  loadingText: string;
  className?: string;
  /** Header cells: the rows are then shown as a table and children returns a <tr>. */
  head?: ReactNode;
  children: (item: T) => ReactNode;
}

/** Loading, error, empty and "load more" states of a list. */
export function PagedListView<T>({ list, empty, loadingText, className = GRID, head, children }: PagedListViewProps<T>) {
  if (list.isLoading) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="text-text-muted">{loadingText}</div>
      </div>
    );
  }

  return (
    <div className="space-y-4">
      <ErrorAlert message={list.error} onRetry={list.reload} />
      {list.items.length > 0 ? (
        head ? (
          <div className="relative overflow-x-auto bg-surface-1 border border-border-subtle rounded-lg">
            <table className="w-full text-sm">
              <thead><tr className="border-b border-border-subtle text-left text-text-muted">{head}</tr></thead>
              <tbody>{list.items.map(children)}</tbody>
            </table>
          </div>
        ) : (
          <div className={className}>{list.items.map(children)}</div>
        )
      ) : (
        // An empty list after an error would claim that there is nothing.
        !list.error && (
          <div className="flex flex-col items-center justify-center h-64 bg-surface-1 border border-border-subtle rounded-lg">
            {empty}
          </div>
        )
      )}
      {list.hasMore && list.items.length > 0 && (
        <div className="flex items-center justify-center gap-4">
          <span className="text-sm text-text-muted">Showing {list.items.length} of {list.total}</span>
          <Button variant="secondary" onClick={list.loadMore} disabled={list.isLoadingMore}>
            {list.isLoadingMore ? 'Loading...' : 'Load More'}
          </Button>
        </div>
      )}
    </div>
  );
}
