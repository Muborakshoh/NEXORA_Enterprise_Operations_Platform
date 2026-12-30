/** One dashboard with the current figures of its widgets. */

import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, Plus, RefreshCw, Trash2 } from 'lucide-react';
import { useAuth } from '../../app/providers/AuthProvider';
import { dashboardsApi } from '../../core/api/analytics';
import { requestId } from '../../core/api/client';
import type { AggregationType, AnalyticsDashboard, DashboardWidget, DataSource, WidgetResult, WidgetType } from '../../core/types/analytics';
import {
  AGGREGATIONS, dimensionsField, granularityField, metricField, rangeField, sourceField, toQuery, useDataSources,
} from '../../shared/components/analytics/query';
import { ResultView } from '../../shared/components/analytics/ResultView';
import { RecordForm, type Field, type Values } from '../../shared/components/records';
import { Button, Card, ErrorAlert } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';

const TYPES = [
  { value: 'kpi_card', label: 'Figure' }, { value: 'line_chart', label: 'Line over time' },
  { value: 'bar_chart', label: 'Bars by group' }, { value: 'table', label: 'Table' },
];

const widgetFields = (sources: DataSource[]): Field[] => [
  { name: 'title', label: 'Title', required: true },
  { name: 'type', label: 'Shown as', type: 'select', options: TYPES, required: true, initial: 'kpi_card' },
  sourceField(sources, ['metric', 'dimensions']),
  { name: 'aggregation', label: 'Calculate', type: 'select', options: AGGREGATIONS, required: true, initial: 'count' },
  metricField(sources),
  { ...dimensionsField(sources), required: false, visible: ({ type }) => type !== 'kpi_card' },
  { ...granularityField, required: true, initial: 'month', visible: ({ type }) => type === 'line_chart' },
  { ...granularityField, name: 'table_granularity', visible: ({ type }) => type === 'table' },
  rangeField,
];

function toWidget(data: Values, row: number): DashboardWidget {
  const type = data.type as WidgetType;
  return {
    id: requestId(),
    type,
    title: String(data.title ?? ''),
    config: {
      data_source: String(data.data_source ?? ''),
      aggregation: data.aggregation as AggregationType,
      metric: data.metric as string | undefined,
      ...toQuery({ ...data, time_granularity: data.time_granularity ?? data.table_granularity }),
    },
    position: { x: 0, y: row, w: type === 'kpi_card' ? 4 : 6, h: 2 },
  };
}

export function DashboardViewPage() {
  const { id = '' } = useParams();
  const canManage = useAuth().can('analytics.manage');
  const { sources, error: sourcesError } = useDataSources();
  const [dashboard, setDashboard] = useState<AnalyticsDashboard | null>(null);
  const [results, setResults] = useState<WidgetResult[]>([]);
  const [isAdding, setIsAdding] = useState(false);
  const { run, error, isRunning, clear } = useAction();

  const load = useCallback(async () => {
    const [found, data] = await Promise.all([dashboardsApi.get(id), dashboardsApi.data(id)]);
    setDashboard(found);
    setResults(data.widgets);
  }, [id]);
  useEffect(() => { void run(load); }, [run, load]);

  const save = async (widgets: DashboardWidget[]) => {
    await dashboardsApi.update(id, { widgets });
    await load();
  };

  return (
    <div className="space-y-6">
      <Link to="/analytics/dashboards" className="inline-flex items-center gap-1 text-sm text-accent-500"><ArrowLeft className="w-4 h-4" /> Dashboards</Link>
      <ErrorAlert message={error ?? (isAdding ? sourcesError : null)} onDismiss={clear} />
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">{dashboard?.name ?? (error ? 'Dashboard' : 'Loading...')}</h1>
          {dashboard?.description && <p className="text-text-muted mt-1">{dashboard.description}</p>}
        </div>
        <div className="flex gap-3">
          <Button variant="secondary" disabled={isRunning} onClick={() => void run(load)} icon={<RefreshCw className="w-4 h-4" />}>Refresh</Button>
          {canManage && dashboard && <Button onClick={() => setIsAdding(true)} icon={<Plus className="w-4 h-4" />}>Add widget</Button>}
        </div>
      </div>

      {dashboard?.widgets.length === 0 && (
        <p className="py-12 text-center text-text-muted">This dashboard has no widgets yet</p>
      )}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-4">
        {dashboard?.widgets.map((widget) => {
          const result = results.find(({ widget_id }) => widget_id === widget.id);
          return (
            <Card key={widget.id} className={`p-4 ${widget.position.w <= 4 ? 'lg:col-span-4' : widget.position.w <= 6 ? 'lg:col-span-6' : 'lg:col-span-12'}`}>
              <div className="flex items-start justify-between gap-2 mb-4">
                <h2 className="font-medium text-text-primary">{widget.title}</h2>
                {canManage && (
                  <button
                    aria-label={`Remove ${widget.title}`}
                    disabled={isRunning}
                    className="p-1 text-text-muted hover:text-red-500"
                    onClick={() => {
                      if (confirm(`Remove “${widget.title}”?`)) void run(() => save(dashboard.widgets.filter((w) => w.id !== widget.id)));
                    }}
                  >
                    <Trash2 className="w-4 h-4" />
                  </button>
                )}
              </div>
              {!result ? <p className="text-text-muted">Loading...</p>
                : result.error !== undefined ? <p className="text-sm text-text-muted">{result.error}</p>
                : <ResultView result={result} title={widget.title} form={widget.type === 'table' ? 'table' : 'auto'} />}
            </Card>
          );
        })}
      </div>

      {isAdding && dashboard && (
        <RecordForm
          title="Add widget"
          submitLabel="Add widget"
          fields={widgetFields(sources)}
          onClose={() => setIsAdding(false)}
          onSubmit={(data) => save([...dashboard.widgets, toWidget(data, dashboard.widgets.length)])}
        />
      )}
    </div>
  );
}
