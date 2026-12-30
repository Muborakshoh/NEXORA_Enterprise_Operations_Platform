/** Analyses that a language model writes about figures of your data. */

import { useCallback, useEffect, useState } from 'react';
import { useAI } from '../../app/providers/AIProvider';
import { useAuth } from '../../app/providers/AuthProvider';
import { aiAnalyticsApi } from '../../core/api/ai';
import type { AIAnalytics, AnalyticsResult, AnalyticsSchedule, CreateAnalyticsRequest } from '../../core/types/ai';
import type { DataSource } from '../../core/types/analytics';
import { AnalyticsCard } from '../../shared/components/ai';
import { dimensionsField, granularityField, metricsField, rangeField, sourceField, toQuery, useDataSources } from '../../shared/components/analytics/query';
import { options, RecordForm, type Field, type Values } from '../../shared/components/records';
import { ErrorAlert, Modal, SearchableList } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';
import { formatDateTime, formatNumber } from '../../shared/format';

const analyticsFields = (sources: DataSource[], sourcesError: string | null): Field[] => [
  { name: 'name', label: 'Name', required: true },
  { name: 'description', label: 'Description', type: 'textarea' },
  {
    name: 'type', label: 'Looks for', type: 'select', required: true, initial: 'trend_analysis', createOnly: true,
    options: options('trend_analysis', 'pattern_detection', 'correlation_analysis', 'forecasting', 'segmentation', 'clustering'),
  },
  { ...sourceField(sources, ['metrics', 'dimensions']), help: sourcesError ?? undefined },
  metricsField(sources),
  dimensionsField(sources),
  { ...granularityField, required: true, initial: 'month' },
  rangeField,
  {
    name: 'schedule.frequency', label: 'Repeat', type: 'select', options: options('hourly', 'daily', 'weekly', 'monthly'),
    help: 'Every run is a request to your AI provider.',
  },
];

function toSchedule(values: Values): AnalyticsSchedule | null {
  const frequency = values['schedule.frequency'] as AnalyticsSchedule['frequency'] | '';
  return frequency ? { frequency, enabled: true } : null;
}

export function AIAnalyticsPage() {
  const { analytics, createAnalytics, updateAnalytics, deleteAnalytics, runAnalytics } = useAI();
  const { can } = useAuth();
  const canManage = can('ai.manage');
  const { sources, error: sourcesError } = useDataSources();
  const action = useAction();
  const [search, setSearch] = useState('');
  const [edited, setEdited] = useState<AIAnalytics | 'new' | null>(null);
  const [runningId, setRunningId] = useState<string | null>(null);
  const [opened, setOpened] = useState<AIAnalytics | null>(null);

  useListFilters(analytics.load, { search });

  const run = (item: AIAnalytics) => action.run(async () => {
    setRunningId(item.id);
    try {
      await runAnalytics(item.id);
      setOpened(item);
    } finally {
      setRunningId(null);
    }
  });

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <SearchableList
        list={analytics}
        title="AI Analytics"
        description="An assistant of your organization explains sums of your data; it needs an active assistant with a key"
        noun="analytics"
        search={search}
        onSearch={setSearch}
        create={canManage ? { label: 'Create Analytics', onClick: () => setEdited('new') } : undefined}
      >
        {(item) => (
          <AnalyticsCard
            key={item.id}
            analytics={item}
            isRunning={runningId === item.id}
            onRun={can('ai.use') ? () => void run(item) : undefined}
            onResults={() => setOpened(item)}
            {...(canManage && {
              onEdit: () => setEdited(item),
              onToggleSchedule: () => void action.run(async () => {
                await updateAnalytics(item.id, { schedule: { ...item.schedule!, enabled: !item.schedule!.enabled } });
              }),
              onDelete: () => {
                if (confirm('Are you sure you want to delete this analytics?')) void action.run(() => deleteAnalytics(item.id));
              },
            })}
          />
        )}
      </SearchableList>

      {edited && (
        <RecordForm
          title={edited === 'new' ? 'Create Analytics' : 'Edit Analytics'}
          submitLabel={edited === 'new' ? 'Create Analytics' : 'Save'}
          fields={analyticsFields(sources, sourcesError)}
          record={edited === 'new' ? null : edited}
          onClose={() => setEdited(null)}
          onSubmit={(data, _attempt, values) => {
            if (edited !== 'new') return updateAnalytics(edited.id, 'schedule' in data ? { ...data, schedule: toSchedule(values) } : data);
            const schedule = toSchedule(values);
            return createAnalytics({
              name: data.name,
              description: data.description,
              type: data.type,
              data_source: data.data_source,
              query: { metrics: data.metrics ?? [], ...toQuery(data) },
              ...(schedule && { schedule }),
            } as CreateAnalyticsRequest);
          }}
        />
      )}
      {opened && <ResultsModal analytics={opened} onClose={() => setOpened(null)} />}
    </div>
  );
}

function ResultsModal({ analytics, onClose }: { analytics: AIAnalytics; onClose: () => void }) {
  const [results, setResults] = useState<AnalyticsResult[] | null>(null);
  const { run, error } = useAction();
  const load = useCallback(
    () => void run(async () => setResults((await aiAnalyticsApi.getResults(analytics.id)).results)),
    [run, analytics.id],
  );
  useEffect(load, [load]);

  return (
    <Modal isOpen onClose={onClose} title={analytics.name} size="lg">
      <ErrorAlert message={error} onRetry={load} />
      {!results && !error && <p className="text-text-muted">Loading...</p>}
      {results?.length === 0 && <p className="text-text-muted">No results yet</p>}
      <div className="space-y-8">
        {results?.map(({ id, result, error: failure, started_at }) => (
          <article key={id} className="space-y-3 text-sm">
            <h3 className="text-text-muted">
              {formatDateTime(started_at)}
              {result && ` · written by ${result.summary.model ?? 'the model'} from ${formatNumber(result.summary.total_records)} records`}
            </h3>
            {failure && <p className="text-red-500">{failure}</p>}
            {result?.summary.text && <p className="text-text-primary whitespace-pre-wrap">{result.summary.text}</p>}
            {!!result?.insights.length && (
              <ul className="space-y-2">
                {result.insights.map((insight, index) => (
                  <li key={index}>
                    <strong className="text-text-primary">{insight.title}</strong>
                    <p className="text-text-secondary">{insight.description}</p>
                  </li>
                ))}
              </ul>
            )}
            {!!result?.recommendations?.length && (
              <ul className="list-disc pl-5 text-text-secondary">
                {result.recommendations.map((text, index) => <li key={index}>{text}</li>)}
              </ul>
            )}
          </article>
        ))}
      </div>
      <p className="mt-6 text-xs text-text-muted">A language model can be wrong. Check its statements against your data.</p>
    </Modal>
  );
}
