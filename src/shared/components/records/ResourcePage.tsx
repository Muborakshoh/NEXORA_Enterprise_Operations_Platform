import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Plus, Search } from 'lucide-react';
import { useAuth } from '../../../app/providers/AuthProvider';
import { apiClient } from '../../../core/api/client';
import { resourceApi, type RecordList } from '../../../core/api/resources';
import type { Permission } from '../../../core/types/auth';
import { useAction } from '../../hooks/useAction';
import { useListFilters } from '../../hooks/useListFilters';
import { usePagedList } from '../../hooks/usePagedList';
import { Button, ErrorAlert, Input, Modal, PagedListView } from '../ui';
import type { Field, Option } from './fields';
import { CONTROL } from './control';
import { RecordForm } from './RecordForm';

export interface Column<T> {
  header: string;
  render: (row: T) => ReactNode;
  isNumber?: boolean;
}

export interface Filter {
  /** Query parameter. */
  name: string;
  label: string;
  options: Option[];
}

export interface RowAction<T> {
  label: string;
  /** Asked first. */
  confirm?: (row: T) => string;
  visible?: (row: T) => boolean;
  /** Asks for these fields first; the answers go to run. */
  form?: { fields: (row: T) => Field[]; submitLabel: string };
  run: (row: T, data: Record<string, unknown>, attempt: string) => Promise<unknown>;
}

/** An action of the whole page that has a form, such as a stock transfer. */
export interface PageAction {
  label: string;
  fields: Field[];
  path: string;
}

export interface ResourceConfig<T extends { id: string }, S = unknown> {
  path: string;
  /** Name of the rows in the list answer. */
  listKey: string;
  title: string;
  singular: string;
  description: string;
  /** Needed for every change. */
  manage: Permission;
  columns: Column<T>[];
  filters?: Filter[];
  /** False where the endpoint has no search. */
  search?: boolean;
  /** Fields of the form. */
  fields?: Field[];
  canCreate?: boolean;
  /** Gets the answer of the server, for what it shows only once. */
  onCreated?: (row: T) => void;
  canEdit?: boolean | ((row: T) => boolean);
  /** What deleting is called; false when it is not possible. */
  remove?: false | { label: string; confirm: (row: T) => string; visible?: (row: T) => boolean };
  actions?: RowAction<T>[];
  pageActions?: PageAction[];
  /** Shown in a dialog, with the record as the detail endpoint returns it. */
  details?: (row: T) => ReactNode;
  summary?: (summary: S) => ReactNode;
}

type Dialog<T> =
  | { kind: 'form'; row: T | null }
  | { kind: 'details'; row: T }
  | { kind: 'action'; action: RowAction<T>; row: T }
  | { kind: 'page'; action: PageAction };

/** List, search, filters, forms and actions of one kind of record. */
export function ResourcePage<T extends { id: string }, S = unknown>({ config }: { config: ResourceConfig<T, S> }) {
  const { can } = useAuth();
  const canManage = can(config.manage);
  const api = useMemo(() => resourceApi<T, S>(config.path, config.listKey), [config.path, config.listKey]);
  const list = usePagedList<T, object, RecordList<T, S>>(api.list, (answer) => answer.items);
  const action = useAction();
  const [search, setSearch] = useState('');
  const [filters, setFilters] = useState<Record<string, string>>({});
  const [dialog, setDialog] = useState<Dialog<T> | null>(null);

  useListFilters(list.load, { ...filters, search });

  const close = () => setDialog(null);
  const isFiltered = search !== '' || Object.values(filters).some(Boolean);
  const canCreate = canManage && config.canCreate !== false && !!config.fields;
  const remove = config.remove ?? { label: 'Delete', confirm: () => `Delete this ${config.singular.toLowerCase()}?` };
  const canEdit = (row: T) =>
    !!config.fields && (typeof config.canEdit === 'function' ? config.canEdit(row) : config.canEdit !== false);

  const execute = (work: () => Promise<unknown>) => action.run(async () => {
    await work();
    await list.reload();
  });

  const start = (rowAction: RowAction<T>, row: T) => {
    if (rowAction.form) setDialog({ kind: 'action', action: rowAction, row });
    else if (!rowAction.confirm || confirm(rowAction.confirm(row))) void execute(() => rowAction.run(row, {}, ''));
  };

  const createButton = canCreate && (
    <Button onClick={() => setDialog({ kind: 'form', row: null })} icon={<Plus className="w-4 h-4" />}>
      New {config.singular.toLowerCase()}
    </Button>
  );

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">{config.title}</h1>
          <p className="text-text-muted mt-1">{config.description} ({list.total} total)</p>
        </div>
        <div className="flex gap-3">
          {canManage && config.pageActions?.map((pageAction) => (
            <Button key={pageAction.label} variant="secondary" onClick={() => setDialog({ kind: 'page', action: pageAction })}>
              {pageAction.label}
            </Button>
          ))}
          {createButton}
        </div>
      </div>

      {config.summary && !!list.summary && config.summary(list.summary as S)}

      <div className="flex flex-wrap items-center gap-4">
        {config.search !== false && (
          <div className="flex-1 min-w-48 max-w-md">
            <Input
              placeholder={`Search ${config.title.toLowerCase()}...`}
              aria-label={`Search ${config.title.toLowerCase()}`}
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              icon={<Search className="w-4 h-4" />}
            />
          </div>
        )}
        {config.filters?.map((filter) => (
          <select
            key={filter.name}
            aria-label={filter.label}
            value={filters[filter.name] ?? ''}
            onChange={(e) => setFilters((prev) => ({ ...prev, [filter.name]: e.target.value }))}
            className={CONTROL.replace('w-full', 'w-auto')}
          >
            <option value="">{filter.label}: all</option>
            {filter.options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </select>
        ))}
      </div>

      <PagedListView
        list={list}
        loadingText={`Loading ${config.title.toLowerCase()}...`}
        empty={
          <>
            <p className="text-text-muted mb-4">
              {isFiltered ? 'Nothing matches the filters' : `No ${config.title.toLowerCase()} yet`}
            </p>
            {!isFiltered && createButton}
          </>
        }
        head={
          <>
            {config.columns.map((column) => (
              <th key={column.header} scope="col" className={`px-4 py-3 font-medium ${column.isNumber ? 'text-right' : ''}`}>{column.header}</th>
            ))}
            {(canManage || config.details) && <th scope="col" className="px-4 py-3"><span className="sr-only">Actions</span></th>}
          </>
        }
      >
        {(row) => (
          <tr key={row.id} className="border-b border-border-subtle last:border-0 hover:bg-surface-2/50">
            {config.columns.map((column) => (
              <td key={column.header} className={`px-4 py-3 text-text-secondary ${column.isNumber ? 'text-right tabular-nums whitespace-nowrap' : ''}`}>
                {column.render(row)}
              </td>
            ))}
            {(canManage || config.details) && (
              <td className="px-4 py-2 text-right whitespace-nowrap">
                {config.details && <RowButton onClick={() => setDialog({ kind: 'details', row })}>View</RowButton>}
                {canManage && config.actions?.filter((a) => a.visible?.(row) ?? true).map((a) => (
                  <RowButton key={a.label} disabled={action.isRunning} onClick={() => start(a, row)}>{a.label}</RowButton>
                ))}
                {canManage && canEdit(row) && <RowButton onClick={() => setDialog({ kind: 'form', row })}>Edit</RowButton>}
                {canManage && remove && (remove.visible?.(row) ?? true) && (
                  <RowButton
                    danger
                    disabled={action.isRunning}
                    onClick={() => { if (confirm(remove.confirm(row))) void execute(() => api.remove(row.id)); }}
                  >
                    {remove.label}
                  </RowButton>
                )}
              </td>
            )}
          </tr>
        )}
      </PagedListView>

      {dialog?.kind === 'form' && (
        <RecordForm
          title={dialog.row ? `Edit ${config.singular.toLowerCase()}` : `New ${config.singular.toLowerCase()}`}
          submitLabel={dialog.row ? 'Save' : 'Create'}
          fields={config.fields!}
          record={dialog.row}
          onClose={close}
          onSubmit={async (data, attempt) => {
            if (dialog.row) await api.update(dialog.row.id, data);
            else {
              const created = await api.create(data, attempt);
              config.onCreated?.(created);
            };
            void list.reload();
          }}
        />
      )}
      {dialog?.kind === 'action' && (
        <RecordForm
          title={dialog.action.label}
          submitLabel={dialog.action.form!.submitLabel}
          fields={dialog.action.form!.fields(dialog.row)}
          onClose={close}
          onSubmit={async (data, attempt) => {
            await dialog.action.run(dialog.row, data, attempt);
            void list.reload();
          }}
        />
      )}
      {dialog?.kind === 'page' && (
        <RecordForm
          title={dialog.action.label}
          submitLabel={dialog.action.label}
          fields={dialog.action.fields}
          onClose={close}
          onSubmit={async (data) => {
            await apiClient.post(dialog.action.path, data);
            void list.reload();
          }}
        />
      )}
      {dialog?.kind === 'details' && (
        <Details title={config.singular} load={() => api.get(dialog.row.id)} render={config.details!} onClose={close} />
      )}
    </div>
  );
}

function RowButton({ danger, ...props }: { danger?: boolean } & React.ButtonHTMLAttributes<HTMLButtonElement>) {
  return (
    <button
      type="button"
      className={`px-2 py-1 text-sm font-medium rounded hover:bg-surface-3 disabled:opacity-50 ${danger ? 'text-red-500' : 'text-accent-500'}`}
      {...props}
    />
  );
}

function Details<T>({ title, load, render, onClose }: { title: string; load: () => Promise<T>; render: (row: T) => ReactNode; onClose: () => void }) {
  const [row, setRow] = useState<T | null>(null);
  const action = useAction();
  const fetch = () => action.run(async () => setRow(await load()));
  const first = useRef(fetch);
  useEffect(() => { void first.current(); }, []);

  return (
    <Modal isOpen onClose={onClose} title={title} size="lg">
      <ErrorAlert message={action.error} onRetry={fetch} />
      {row ? render(row) : !action.error && <p className="text-text-muted">Loading...</p>}
    </Modal>
  );
}
