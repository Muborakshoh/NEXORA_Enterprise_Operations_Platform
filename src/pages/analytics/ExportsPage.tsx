/** Displays and manages data exports. */

import { useState } from 'react';
import { useAnalytics } from '../../app/providers/AnalyticsProvider';
import { useAuth } from '../../app/providers/AuthProvider';
import type { CreateExportRequest } from '../../core/types/analytics';
import { ExportCard } from '../../shared/components/analytics';
import { fieldsOf, sourceField, useDataSources } from '../../shared/components/analytics/query';
import { RecordForm } from '../../shared/components/records';
import { ErrorAlert, SearchableList } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';
import { useRefreshWhile } from '../../shared/hooks/useRefreshWhile';
import { fileName, saveFile } from '../../shared/format';

const FORMATS = [
  { value: 'csv', label: 'CSV' }, { value: 'excel', label: 'Excel' }, { value: 'pdf', label: 'PDF' },
  { value: 'json', label: 'JSON' }, { value: 'xml', label: 'XML' },
];

export function ExportsPage() {
  const { exports, createExport, deleteExport, downloadExport } = useAnalytics();
  const canManage = useAuth().can('analytics.manage');
  const { sources, error: sourcesError } = useDataSources();
  const action = useAction();
  const [search, setSearch] = useState('');
  const [isCreating, setIsCreating] = useState(false);

  useListFilters(exports.load, { search });
  useRefreshWhile(exports.items.some(({ status }) => status === 'pending' || status === 'processing'), exports.reload);

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <SearchableList
        list={exports}
        title="Exports"
        description="Your data as files"
        noun="exports"
        search={search}
        onSearch={setSearch}
        create={canManage ? { label: 'Create Export', onClick: () => setIsCreating(true) } : undefined}
      >
        {(item) => (
          <ExportCard
            key={item.id}
            exportData={item}
            onDownload={() => void action.run(async () => saveFile(await downloadExport(item.id), fileName(item.name, item.format)))}
            onDelete={canManage ? () => {
              if (confirm('Are you sure you want to delete this export?')) void action.run(() => deleteExport(item.id));
            } : undefined}
          />
        )}
      </SearchableList>

      {isCreating && (
        <RecordForm
          title="Create Export"
          submitLabel="Create Export"
          fields={[
            { name: 'name', label: 'Name', required: true, help: 'Also the name of the file.' },
            { ...sourceField(sources, ['columns']), help: sourcesError ?? undefined },
            { name: 'columns', label: 'Columns', type: 'multiselect', options: fieldsOf(sources, () => true), help: 'All columns, when none is chosen.' },
            { name: 'format', label: 'Format', type: 'select', options: FORMATS, required: true, initial: 'csv' },
          ]}
          onClose={() => setIsCreating(false)}
          onSubmit={(data) => createExport({ ...data, type: 'data' } as CreateExportRequest)}
        />
      )}
    </div>
  );
}
