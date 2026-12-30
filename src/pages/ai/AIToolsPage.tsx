/** Displays and manages tools: saved kinds of data queries. */

import { useState } from 'react';
import { useAI } from '../../app/providers/AIProvider';
import { useAuth } from '../../app/providers/AuthProvider';
import type { AITool, CreateToolRequest } from '../../core/types/ai';
import type { AggregationResult } from '../../core/types/analytics';
import { ToolCard } from '../../shared/components/ai';
import {
  AGGREGATIONS, dimensionsField, granularityField, metricField, rangeField, sourceField, toQuery, useDataSources,
} from '../../shared/components/analytics/query';
import { ResultView } from '../../shared/components/analytics/ResultView';
import { RecordForm, type Field } from '../../shared/components/records';
import { ErrorAlert, Modal, SearchableList } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';

const FIELDS: Field[] = [
  { name: 'name', label: 'Name', required: true, placeholder: 'query_database' },
  { name: 'description', label: 'Description', type: 'textarea', required: true },
  { name: 'enabled', label: 'Enabled', type: 'checkbox', initial: true },
];

export function AIToolsPage() {
  const { tools, createTool, updateTool, deleteTool, executeTool } = useAI();
  const { can } = useAuth();
  const canManage = can('ai.manage');
  const { sources, error: sourcesError } = useDataSources();
  const action = useAction();
  const [search, setSearch] = useState('');
  const [edited, setEdited] = useState<AITool | 'new' | null>(null);
  const [executed, setExecuted] = useState<AITool | null>(null);
  const [result, setResult] = useState<{ tool: AITool; data: AggregationResult; milliseconds: number } | null>(null);

  useListFilters(tools.load, { search });

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <SearchableList
        list={tools}
        title="AI Tools"
        description="Queries to your data; every run is recorded"
        noun="tools"
        search={search}
        onSearch={setSearch}
        create={canManage ? { label: 'Create Tool', onClick: () => setEdited('new') } : undefined}
      >
        {(tool) => (
          <ToolCard
            key={tool.id}
            tool={tool}
            onExecute={can('ai.use') && tool.category === 'data_query' ? () => setExecuted(tool) : undefined}
            {...(canManage && {
              onEdit: () => setEdited(tool),
              onDelete: () => {
                if (confirm('Are you sure you want to delete this tool?')) void action.run(() => deleteTool(tool.id));
              },
            })}
          />
        )}
      </SearchableList>

      {edited && (
        <RecordForm
          title={edited === 'new' ? 'Create Tool' : 'Edit Tool'}
          submitLabel={edited === 'new' ? 'Create Tool' : 'Save'}
          fields={FIELDS}
          record={edited === 'new' ? null : edited}
          onClose={() => setEdited(null)}
          onSubmit={(data) => (edited === 'new'
            ? createTool({ ...data, category: 'data_query', return_type: 'object' } as CreateToolRequest)
            : updateTool(edited.id, data))}
        />
      )}
      {executed && (
        <RecordForm
          title={`Run ${executed.name}`}
          submitLabel="Run"
          fields={[
            { ...sourceField(sources, ['metric', 'dimensions']), help: sourcesError ?? undefined },
            { name: 'aggregation', label: 'Calculate', type: 'select', options: AGGREGATIONS, required: true, initial: 'count' },
            metricField(sources),
            dimensionsField(sources),
            granularityField,
            rangeField,
          ]}
          onClose={() => setExecuted(null)}
          onSubmit={async (data) => {
            const execution = await executeTool(executed.id, {
              data_source: data.data_source, aggregation_type: data.aggregation, metric: data.metric, ...toQuery(data),
            });
            setResult({ tool: executed, data: execution.result as AggregationResult, milliseconds: execution.execution_time_ms });
          }}
        />
      )}
      {result && (
        <Modal isOpen onClose={() => setResult(null)} title={result.tool.name} size="xl">
          <ResultView result={result.data} title={result.tool.name} />
          <p className="mt-2 text-xs text-text-muted">Took {result.milliseconds} ms</p>
        </Modal>
      )}
    </div>
  );
}
