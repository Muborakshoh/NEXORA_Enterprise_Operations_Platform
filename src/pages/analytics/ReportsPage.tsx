/** Displays and manages analytics reports. */

import { useState } from 'react';
import { Download } from 'lucide-react';
import { useAnalytics } from '../../app/providers/AnalyticsProvider';
import { useAuth } from '../../app/providers/AuthProvider';
import { reportsApi } from '../../core/api/analytics';
import type { CreateReportRequest, DataSource, Report, ReportSchedule } from '../../core/types/analytics';
import { ReportCard } from '../../shared/components/analytics';
import {
  AGGREGATIONS, dimensionsField, granularityField, metricsField, rangeField, sourceField, toQuery, useDataSources,
} from '../../shared/components/analytics/query';
import { options, RecordForm, type Field, type Values } from '../../shared/components/records';
import { Status } from '../../shared/components/records/common';
import { Button, ErrorAlert, Modal, SearchableList } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';
import { useRefreshWhile } from '../../shared/hooks/useRefreshWhile';
import { fileName, formatDateTime, saveFile } from '../../shared/format';

const FORMATS = [{ value: 'pdf', label: 'PDF' }, { value: 'csv', label: 'CSV' }, { value: 'excel', label: 'Excel' }, { value: 'json', label: 'JSON' }];
const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'].map((label, i) => ({ value: String(i), label }));

const reportFields = (sources: DataSource[], sourcesError: string | null): Field[] => [
  { name: 'name', label: 'Name', required: true },
  { name: 'description', label: 'Description', type: 'textarea' },
  { ...sourceField(sources, ['metrics', 'dimensions']), help: sourcesError ?? undefined },
  metricsField(sources),
  {
    name: 'aggregation', label: 'Calculate', type: 'select', required: true, initial: 'sum', createOnly: true,
    options: AGGREGATIONS.filter(({ value }) => value !== 'count'), visible: ({ metrics }) => (metrics as string[]).length > 0,
  },
  dimensionsField(sources),
  granularityField,
  rangeField,
  { name: 'format', label: 'File formats', type: 'multiselect', options: FORMATS, required: true, initial: ['pdf'] },
  { name: 'schedule.enabled', label: 'Run on a schedule', type: 'checkbox', help: 'The file waits here; the platform does not e-mail it.' },
  {
    name: 'schedule.frequency', label: 'How often', type: 'select', required: true, initial: 'monthly',
    options: options('daily', 'weekly', 'monthly', 'quarterly', 'yearly'), visible: isScheduled,
  },
  { name: 'schedule.day_of_week', label: 'Weekday', type: 'select', required: true, initial: '1', options: WEEKDAYS, visible: (v) => isScheduled(v) && v['schedule.frequency'] === 'weekly' },
  {
    name: 'schedule.day_of_month', label: 'Day of the month', type: 'number', step: '1', required: true, initial: 1,
    visible: (v) => isScheduled(v) && ['monthly', 'quarterly', 'yearly'].includes(String(v['schedule.frequency'])),
  },
  { name: 'schedule.time', label: 'Time (HH:MM)', required: true, initial: '06:00', visible: isScheduled },
];

function isScheduled(values: Values): boolean {
  return Boolean(values['schedule.enabled']);
}

/** Null when the report has no schedule. */
function toSchedule(values: Values): ReportSchedule | null {
  if (!isScheduled(values)) return null;
  const frequency = values['schedule.frequency'] as ReportSchedule['frequency'];
  return {
    enabled: true,
    frequency,
    time: String(values['schedule.time']),
    timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
    ...(frequency === 'weekly' && { day_of_week: Number(values['schedule.day_of_week']) }),
    ...(['monthly', 'quarterly', 'yearly'].includes(frequency) && { day_of_month: Number(values['schedule.day_of_month']) }),
  };
}

export function ReportsPage() {
  const { reports, createReport, updateReport, deleteReport, toggleReportSchedule } = useAnalytics();
  const canManage = useAuth().can('analytics.manage');
  const { sources, error: sourcesError } = useDataSources();
  const action = useAction();
  const [search, setSearch] = useState('');
  const [edited, setEdited] = useState<Report | 'new' | null>(null);
  const [openedId, setOpenedId] = useState<string | null>(null);
  const opened = reports.items.find(({ id }) => id === openedId);

  useListFilters(reports.load, { search });
  useRefreshWhile(reports.items.some(isWorking), reports.reload);

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <SearchableList
        list={reports}
        title="Reports"
        description="Saved questions that become files, by hand or on a schedule"
        noun="reports"
        search={search}
        onSearch={setSearch}
        create={canManage ? { label: 'Create Report', onClick: () => setEdited('new') } : undefined}
      >
        {(report) => (
          <ReportCard
            key={report.id}
            report={report}
            onRuns={() => setOpenedId(report.id)}
            {...(canManage && {
              onEdit: () => setEdited(report),
              onToggleSchedule: () => void action.run(async () => { await toggleReportSchedule(report.id, !report.schedule?.enabled); }),
              onDelete: () => {
                if (confirm('Are you sure you want to delete this report?')) void action.run(() => deleteReport(report.id));
              },
            })}
          />
        )}
      </SearchableList>

      {edited && (
        <RecordForm
          title={edited === 'new' ? 'Create Report' : 'Edit Report'}
          submitLabel={edited === 'new' ? 'Create Report' : 'Save'}
          fields={reportFields(sources, sourcesError)}
          record={edited === 'new' ? null : edited}
          onClose={() => setEdited(null)}
          onSubmit={(data, _attempt, values) => {
            if (edited !== 'new') return updateReport(edited.id, 'schedule' in data ? { ...data, schedule: toSchedule(values) } : data);
            const schedule = toSchedule(values);
            return createReport({
              name: data.name,
              description: data.description,
              type: schedule ? 'scheduled' : 'on_demand',
              data_source: data.data_source,
              query: { metrics: data.metrics ?? [], aggregation: data.aggregation, ...toQuery(data) },
              format: data.format,
              ...(schedule && { schedule }),
            } as CreateReportRequest);
          }}
        />
      )}
      {opened && <RunsModal report={opened} canRun={canManage} reload={reports.reload} onClose={() => setOpenedId(null)} />}
    </div>
  );
}

const isWorking = (report: Report) => (report.executions ?? []).some(({ status }) => status === 'pending' || status === 'running');

function RunsModal({ report, canRun, reload, onClose }: { report: Report; canRun: boolean; reload: () => Promise<void>; onClose: () => void }) {
  const action = useAction();
  const formats = report.format?.length ? report.format : (['csv'] as const);

  return (
    <Modal isOpen onClose={onClose} title={report.name} size="lg">
      <div className="space-y-6">
        <ErrorAlert message={action.error} onDismiss={action.clear} />
        {canRun && (
          <div className="flex flex-wrap gap-3">
            {formats.map((format) => (
              <Button key={format} variant="secondary" disabled={action.isRunning} onClick={() => void action.run(async () => {
                await reportsApi.execute(report.id, format);
                await reload();
              })}>
                Run as {FORMATS.find(({ value }) => value === format)?.label}
              </Button>
            ))}
          </div>
        )}
        <div>
          <h3 className="font-medium text-text-primary mb-2">Latest runs</h3>
          {!report.executions?.length ? <p className="text-text-muted">This report has not run yet</p> : (
            <ul className="divide-y divide-border-subtle text-sm">
              {report.executions.map((run) => (
                <li key={run.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                  <span className="text-text-secondary">{formatDateTime(run.started_at)} · {FORMATS.find(({ value }) => value === run.format)?.label}</span>
                  <Status value={run.status} />
                  {run.status === 'completed' && (
                    <Button size="sm" variant="ghost" icon={<Download className="w-4 h-4" />} onClick={() => void action.run(async () =>
                      saveFile(await reportsApi.download(run.id), fileName(report.name, run.format)))}>
                      Download
                    </Button>
                  )}
                  {run.error && <p className="w-full text-red-500">{run.error}</p>}
                </li>
              ))}
            </ul>
          )}
        </div>
      </div>
    </Modal>
  );
}
