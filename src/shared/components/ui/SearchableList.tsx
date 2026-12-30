import type { ReactNode } from 'react';
import { Plus, Search } from 'lucide-react';
import type { PagedList } from '../../hooks/usePagedList';
import { Button, Input, PagedListView } from './index';

interface SearchableListProps<T extends { id: string }> {
  list: PagedList<T, never>;
  title: string;
  description: string;
  /** Plural, in lower case. */
  noun: string;
  search: string;
  onSearch: (search: string) => void;
  /** Left out for people who may not create. */
  create?: { label: string; onClick: () => void };
  children: (item: T) => ReactNode;
}

/** A page with a searchable grid of cards. */
export function SearchableList<T extends { id: string }>({ list, title, description, noun, search, onSearch, create, children }: SearchableListProps<T>) {
  return (
    <>
      <div className="flex items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">{title}</h1>
          <p className="text-text-muted mt-1">{description} ({list.total} total)</p>
        </div>
        {create && <Button onClick={create.onClick} icon={<Plus className="w-4 h-4" />}>{create.label}</Button>}
      </div>
      <div className="max-w-md">
        <Input
          placeholder={`Search ${noun}...`}
          aria-label={`Search ${noun}`}
          value={search}
          onChange={(e) => onSearch(e.target.value)}
          icon={<Search className="w-4 h-4" />}
        />
      </div>
      <PagedListView list={list} loadingText={`Loading ${noun}...`} empty={<p className="text-text-muted">No {noun} found</p>}>
        {children}
      </PagedListView>
    </>
  );
}
