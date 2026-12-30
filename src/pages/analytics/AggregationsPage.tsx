/** Displays and manages data aggregations. */

import { useCallback, useEffect, useState } from 'react';
import { useAnalytics } from '../../app/providers/AnalyticsProvider';
import { useAuth } from '../../app/providers/AuthProvider';
import { aggregationsApi } from '../../core/api/analytics';
import type { Aggregation, AggregationResult, AggregationType, CreateAggregationRequest } from '../../core/types/analytics';
import { AggregationCard } from '../../shared/components/analytics';
import {
  AGGREGATIONS, dimensionsField, granularityField, metricField, RANGES, sourceField, toQuery, toTimeRange, useDataSources,
} from '../../shared/components/analytics/query';
import { ResultView } from '../../shared/components/analytics/ResultView';
import { CONTROL, RecordForm } from '../../shared/components/records';
import { ErrorAlert, Modal, SearchableList } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';

export function AggregationsPage() {
  const { aggregations, createAggregation, updateAggregation, deleteAggregation } = useAnalytics();
  const canManage = useAuth().can('analytics.manage');
  const { sources, error: sourcesError } = useDataSources();
  const action = useAction();
  const [search, setSearch] = useState('');
  const [edited, setEdited] = useState<Aggregation | 'new' | null>(null);
  const [executed, setExecuted] = useState<Aggregation | null>(null);

  useListFilters(aggregations.load, { search });

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <SearchableList
        list={aggregations}
        title="Aggregations"
        description="Saved questions to your data"
        noun="aggregations"
        search={search}
        onSearch={setSearch}
        create={canManage ? { label: 'Create Aggregation', onClick: () => setEdited('new') } : undefined}
      >
        {(aggregation) => (
          <AggregationCard
            key={aggregation.id}
            aggregation={aggregation}
            onExecute={() => setExecuted(aggregation)}
            {...(canManage && {
              onEdit: () => setEdited(aggregation),
              onDelete: () => {
                if (confirm('Are you sure you want to delete this aggregation?')) void action.run(() => deleteAggregation(aggregation.id));
              },
            })}
          />
        )}
      </SearchableList>

      {edited && (
        <RecordForm
          title={edited === 'new' ? 'Create Aggregation' : 'Edit Aggregation'}
          submitLabel={edited === 'new' ? 'Create Aggregation' : 'Save'}
          fields={[
            { name: 'name', label: 'Name', required: true },
            { name: 'description', label: 'Description', type: 'textarea' },
            { ...sourceField(sources, ['metric', 'dimensions']), help: sourcesError ?? undefined },
            { name: 'aggregation', label: 'Calculate', type: 'select', options: AGGREGATIONS, required: true, initial: 'count', createOnly: true },
            metricField(sources),
            dimensionsField(sources),
            granularityField,
          ]}
          record={edited === 'new' ? null : edited}
          onClose={() => setEdited(null)}
          onSubmit={(data) => {
            if (edited !== 'new') return updateAggregation(edited.id, data);
            const { dimensions, time_granularity } = toQuery(data);
            return createAggregation({
              name: data.name,
              description: data.description,
              data_source: data.data_source,
              aggregation_type: data.aggregation as AggregationType,
              metric: data.metric ?? (data.aggregation === 'count' ? 'records' : ''),
              dimensions,
              time_granularity,
            } as CreateAggregationRequest);
          }}
        />
      )}
      {executed && <ResultModal aggregation={executed} onClose={() => setExecuted(null)} />}
    </div>
  );
}

function ResultModal({ aggregation, onClose }: { aggregation: Aggregation; onClose: () => void }) {
  const [range, setRange] = useState('');
  const [result, setResult] = useState<AggregationResult | null>(null);
  const { run, error } = useAction();

  const load = useCallback(() => {
    let isCurrent = true;
    void run(async () => {
      const answer = await aggregationsApi.execute(aggregation.id, toTimeRange(range));
      if (isCurrent) setResult(answer);
    });
    return () => { isCurrent = false; };
  }, [run, aggregation.id, range]);
  useEffect(load, [load]);

  return (
    <Modal isOpen onClose={onClose} title={aggregation.name} size="xl">
      <div className="space-y-4">
        <select aria-label="Time range" value={range} onChange={(e) => setRange(e.target.value)} className={CONTROL.replace('w-full', 'w-auto')}>
          <option value="">All time</option>
          {RANGES.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
        </select>
        <ErrorAlert message={error} onRetry={load} />
        {result ? <ResultView result={result} title={aggregation.name} /> : !error && <p className="text-text-muted">Loading...</p>}
      </div>
    </Modal>
  );
}
