/**
 * Aggregations Page
 * 
 * Displays and manages data aggregations.
 */

import { useState } from 'react';
import { Plus, Search } from 'lucide-react';
import { useAnalytics } from '../../app/providers/AnalyticsProvider';
import { AggregationCard } from '../../shared/components/analytics';
import { Button, ErrorAlert, Input, Modal, PagedListView } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';
import type { CreateAggregationRequest, AggregationType } from '../../core/types/analytics';

export function AggregationsPage() {
  const {
    aggregations,
    createAggregation,
    deleteAggregation,
    executeAggregation,
  } = useAnalytics();

  const action = useAction();
  const form = useAction();
  const [searchQuery, setSearchQuery] = useState('');
  const [isCreateModalOpen, setIsCreateModalOpen] = useState(false);
  const [formData, setFormData] = useState<CreateAggregationRequest>({
    name: '',
    description: '',
    data_source: '',
    metric: '',
    aggregation_type: 'sum',
  });

  useListFilters(aggregations.load, { search: searchQuery });

  const handleCreate = () => form.run(async () => {
    await createAggregation(formData);
    setIsCreateModalOpen(false);
    setFormData({
      name: '',
      description: '',
      data_source: '',
      metric: '',
      aggregation_type: 'sum',
    });
  });

  const handleDelete = (id: string) => {
    if (!confirm('Are you sure you want to delete this aggregation?')) return;
    
    return action.run(async () => {
      await deleteAggregation(id);
    });
  };

  const handleExecute = (id: string) => action.run(async () => {
    const result = await executeAggregation(id);
    alert(`Aggregation executed successfully. Found ${result.data.length} data points.`);
  });

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">Aggregations</h1>
          <p className="text-text-muted mt-1">
            Create and manage data aggregations ({aggregations.total} total)
          </p>
        </div>
        <Button onClick={() => { form.clear(); setIsCreateModalOpen(true); }} icon={<Plus className="w-4 h-4" />}>
          Create Aggregation
        </Button>
      </div>

      {/* Search */}
      <div className="flex items-center gap-4">
        <div className="flex-1 max-w-md">
          <Input
            placeholder="Search aggregations..."
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            icon={<Search className="w-4 h-4" />}
          />
        </div>
      </div>

      {/* Aggregations Grid */}
      <PagedListView
        list={aggregations}
        loadingText="Loading aggregations..."
        empty={
          <>
            <p className="text-text-muted mb-4">No aggregations found</p>
            <Button onClick={() => { form.clear(); setIsCreateModalOpen(true); }} icon={<Plus className="w-4 h-4" />}>
              Create First Aggregation
            </Button>
          </>
        }
      >
        {(aggregation) => (
          <AggregationCard 
            key={aggregation.id} 
            aggregation={aggregation}
            onDelete={() => handleDelete(aggregation.id)}
            onExecute={() => handleExecute(aggregation.id)}
          />
        )}
      </PagedListView>

      {/* Create Aggregation Modal */}
      <Modal
        isOpen={isCreateModalOpen}
        onClose={() => setIsCreateModalOpen(false)}
        title="Create Aggregation"
      >
        <div className="space-y-4">
          <Input
            label="Name"
            value={formData.name}
            onChange={(e) => setFormData({ ...formData, name: e.target.value })}
            placeholder="Total Revenue"
          />
          <div>
            <label className="block text-sm font-medium text-text-primary mb-1">
              Description (Optional)
            </label>
            <textarea
              value={formData.description}
              onChange={(e) => setFormData({ ...formData, description: e.target.value })}
              placeholder="Aggregation description"
              rows={3}
              className="w-full px-3 py-2 bg-surface-2 border border-border-subtle rounded-lg text-text-primary focus:outline-none focus:border-accent-500"
            />
          </div>
          <Input
            label="Data Source"
            value={formData.data_source}
            onChange={(e) => setFormData({ ...formData, data_source: e.target.value })}
            placeholder="sales_data"
          />
          <Input
            label="Metric"
            value={formData.metric}
            onChange={(e) => setFormData({ ...formData, metric: e.target.value })}
            placeholder="revenue"
          />
          <div>
            <label className="block text-sm font-medium text-text-primary mb-1">
              Aggregation Type
            </label>
            <select
              value={formData.aggregation_type}
              onChange={(e) => setFormData({ ...formData, aggregation_type: e.target.value as AggregationType })}
              className="w-full px-3 py-2 bg-surface-2 border border-border-subtle rounded-lg text-text-primary focus:outline-none focus:border-accent-500"
            >
              <option value="sum">Sum</option>
              <option value="avg">Average</option>
              <option value="count">Count</option>
              <option value="min">Minimum</option>
              <option value="max">Maximum</option>
              <option value="group_by">Group By</option>
            </select>
          </div>
          <ErrorAlert message={form.error} />
          <div className="flex gap-3 pt-4">
            <Button onClick={handleCreate} variant="primary" className="flex-1" disabled={form.isRunning}>
              Create Aggregation
            </Button>
            <Button onClick={() => setIsCreateModalOpen(false)} variant="secondary" className="flex-1">
              Cancel
            </Button>
          </div>
        </div>
      </Modal>
    </div>
  );
}
