/**
 * Anomaly Detection Page
 *
 * Detectors compare every finished day with the days before it.
 */

import { useState } from 'react';
import { Plus, Search, AlertTriangle } from 'lucide-react';
import { useAI } from '../../app/providers/AIProvider';
import { useAuth } from '../../app/providers/AuthProvider';
import { anomalyApi } from '../../core/api/ai';
import type { Anomaly, AnomalyDetector, CreateAnomalyDetectorRequest } from '../../core/types/ai';
import type { DataSource } from '../../core/types/analytics';
import { AnomalyCard, AnomalyDetectorCard } from '../../shared/components/ai';
import { fieldsOf, isMeasure, sourceField, useDataSources } from '../../shared/components/analytics/query';
import { options, RecordForm, type Field } from '../../shared/components/records';
import { Button, ErrorAlert, Input, PagedListView } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';

const detectorFields = (sources: DataSource[], sourcesError: string | null): Field[] => [
  { name: 'name', label: 'Name', required: true },
  { name: 'description', label: 'Description', type: 'textarea' },
  { ...sourceField(sources, ['metric']), help: sourcesError ?? undefined },
  {
    name: 'metric', label: 'Watches', type: 'select', required: true, initial: 'records', createOnly: true, help: 'Per day.',
    options: (values) => [{ value: 'records', label: 'Number of records' }, ...fieldsOf(sources, isMeasure)(values).map(({ value, label }) => ({ value, label: `Sum of ${label.toLowerCase()}` }))],
  },
  { name: 'config.sensitivity', label: 'Sensitivity', type: 'select', options: options('low', 'medium', 'high'), required: true, initial: 'medium', help: 'How unusual a day must be: 4, 3 or 2 standard deviations.' },
  { name: 'config.window_size', label: 'Days to compare with', type: 'number', step: '1', required: true, initial: 30, help: '7 to 90.' },
];

export function AnomalyDetectionPage() {
  const {
    detectors,
    anomalies,
    createDetector,
    updateDetector,
    deleteDetector,
    toggleDetector,
    resolveAnomaly,
    updateAnomalyStatus,
  } = useAI();

  const [activeTab, setActiveTab] = useState<'detectors' | 'anomalies'>('detectors');
  const [searchQuery, setSearchQuery] = useState('');
  const [severityFilter, setSeverityFilter] = useState<Anomaly['severity'] | ''>('');
  const action = useAction();
  const canManage = useAuth().can('ai.manage');
  const { sources, error: sourcesError } = useDataSources();
  const [edited, setEdited] = useState<AnomalyDetector | 'new' | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  useListFilters(detectors.load, { search: searchQuery });
  useListFilters(anomalies.load, { severity: severityFilter ? [severityFilter] : undefined });

  const handleRun = (detector: AnomalyDetector) => action.run(async () => {
    setMessage(null);
    const { days_checked, anomalies_found } = await anomalyApi.runDetector(detector.id);
    await anomalies.reload();
    setMessage(days_checked === 0
      ? `${detector.name}: there are not enough days with data to compare yet.`
      : `${detector.name}: ${days_checked} days checked, ${anomalies_found} new anomalies.`);
  });

  const handleInvestigate = (id: string) => action.run(async () => {
    await updateAnomalyStatus(id, 'investigating');
  });

  const handleDelete = (id: string) => {
    if (!confirm('Are you sure you want to delete this detector?')) return;
    
    return action.run(async () => {
      await deleteDetector(id);
    });
  };

  const handleToggle = (id: string, enabled: boolean) => action.run(async () => {
    await toggleDetector(id, enabled);
  });

  const handleResolve = (id: string) => action.run(async () => {
    await resolveAnomaly(id);
  });

  const handleMarkFalsePositive = (id: string) => action.run(async () => {
    await updateAnomalyStatus(id, 'false_positive');
  });

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      {message && <p role="status" className="p-3 bg-surface-2 border border-border-subtle rounded-lg text-sm text-text-secondary">{message}</p>}
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">Anomaly Detection</h1>
          <p className="text-text-muted mt-1">
            Every finished day is compared with the days before it, once a night or when you ask
          </p>
        </div>
        {canManage && (
          <Button onClick={() => setEdited('new')} icon={<Plus className="w-4 h-4" />}>
            Create Detector
          </Button>
        )}
      </div>

      {/* Summary Cards */}
      <div className="grid grid-cols-2 md:grid-cols-6 gap-4">
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Detectors</p>
          <p className="text-2xl font-bold text-text-primary mt-1">{detectors.total}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Anomalies</p>
          <p className="text-2xl font-bold text-text-primary mt-1">{anomalies.summary.total}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Detected</p>
          <p className="text-2xl font-bold text-red-500 mt-1">{anomalies.summary.detected}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Investigating</p>
          <p className="text-2xl font-bold text-yellow-500 mt-1">{anomalies.summary.investigating}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Confirmed</p>
          <p className="text-2xl font-bold text-orange-500 mt-1">{anomalies.summary.confirmed}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Resolved</p>
          <p className="text-2xl font-bold text-green-500 mt-1">{anomalies.summary.resolved}</p>
        </div>
      </div>

      {/* Tabs */}
      <div className="flex gap-2 border-b border-border-subtle">
        <button
          onClick={() => setActiveTab('detectors')}
          className={`px-4 py-2 text-sm font-medium transition-colors ${
            activeTab === 'detectors'
              ? 'text-accent-500 border-b-2 border-accent-500'
              : 'text-text-secondary hover:text-text-primary'
          }`}
        >
          Detectors ({detectors.total})
        </button>
        <button
          onClick={() => setActiveTab('anomalies')}
          className={`px-4 py-2 text-sm font-medium transition-colors ${
            activeTab === 'anomalies'
              ? 'text-accent-500 border-b-2 border-accent-500'
              : 'text-text-secondary hover:text-text-primary'
          }`}
        >
          Anomalies ({anomalies.total})
        </button>
      </div>

      {activeTab === 'detectors' ? (
        <>
          <div className="max-w-md">
            <Input
              placeholder="Search detectors..."
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              icon={<Search className="w-4 h-4" />}
            />
          </div>
          <PagedListView
            list={detectors}
            loadingText="Loading detectors..."
            empty={
              <p className="text-text-muted">No detectors found</p>
            }
          >
            {(detector) => (
              <AnomalyDetectorCard
                key={detector.id}
                detector={detector}
                {...(canManage && {
                  onRun: () => void handleRun(detector),
                  onEdit: () => setEdited(detector),
                  onDelete: () => void handleDelete(detector.id),
                  onToggle: () => void handleToggle(detector.id, !detector.enabled),
                })}
              />
            )}
          </PagedListView>
        </>
      ) : (
        <>
          <select
            aria-label="Severity"
            value={severityFilter}
            onChange={(e) => setSeverityFilter(e.target.value as Anomaly['severity'] | '')}
            className="px-3 py-2 bg-surface-2 border border-border-subtle rounded-lg text-text-primary focus:outline-none focus:border-accent-500"
          >
            <option value="">All Severities</option>
            <option value="critical">Critical</option>
            <option value="high">High</option>
            <option value="medium">Medium</option>
            <option value="low">Low</option>
          </select>
          <PagedListView
            list={anomalies}
            loadingText="Loading anomalies..."
            className="space-y-3"
            empty={
              <>
                <AlertTriangle className="w-12 h-12 text-green-500 mb-4" />
                <p className="text-text-muted">No anomalies detected</p>
              </>
            }
          >
            {(anomaly) => (
              <AnomalyCard
                key={anomaly.id}
                anomaly={anomaly}
                {...(canManage && {
                  onInvestigate: () => void handleInvestigate(anomaly.id),
                  onResolve: () => void handleResolve(anomaly.id),
                  onMarkFalsePositive: () => void handleMarkFalsePositive(anomaly.id),
                })}
              />
            )}
          </PagedListView>
        </>
      )}

      {edited && (
        <RecordForm
          title={edited === 'new' ? 'Create Detector' : 'Edit Detector'}
          submitLabel={edited === 'new' ? 'Create Detector' : 'Save'}
          fields={detectorFields(sources, sourcesError)}
          record={edited === 'new' ? null : edited}
          onClose={() => setEdited(null)}
          onSubmit={(data) => (edited === 'new'
            ? createDetector({ ...data, algorithm: 'statistical' } as unknown as CreateAnomalyDetectorRequest)
            : updateDetector(edited.id, data))}
        />
      )}
    </div>
  );
}
