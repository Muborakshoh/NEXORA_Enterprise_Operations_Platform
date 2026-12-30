/**
 * AI Analytics Page
 *
 * Manage AI-powered analytics and insights.
 */

import { useState } from 'react';
import { Plus, Search } from 'lucide-react';
import { useAI } from '../../app/providers/AIProvider';
import { AnalyticsCard } from '../../shared/components/ai';
import { Button, ErrorAlert, Input, Modal, PagedListView } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';
import type { CreateAnalyticsRequest, AnalyticsType } from '../../core/types/ai';

export function AIAnalyticsPage() {
  const {
    analytics,
    createAnalytics,
    deleteAnalytics,
    runAnalytics,
  } = useAI();

  const action = useAction();
  const form = useAction();
  const [searchQuery, setSearchQuery] = useState('');
  const [isCreateModalOpen, setIsCreateModalOpen] = useState(false);
  const [formData, setFormData] = useState<CreateAnalyticsRequest>({
    name: '',
    description: '',
    type: 'trend_analysis',
    data_source: '',
    query: {
      metrics: [],
    },
  });

  useListFilters(analytics.load, { search: searchQuery });

  const handleCreate = () => form.run(async () => {
    await createAnalytics(formData);
    setIsCreateModalOpen(false);
    setFormData({
      name: '',
      description: '',
      type: 'trend_analysis',
      data_source: '',
      query: {
        metrics: [],
      },
    });
  });

  const handleDelete = (id: string) => {
    if (!confirm('Are you sure you want to delete this analytics?')) return;

    return action.run(async () => {
      await deleteAnalytics(id);
    });
  };

  const handleRun = (id: string) => action.run(async () => {
    const result = await runAnalytics(id);
    alert(`Analytics executed successfully!\nStatus: ${result.status}`);
  });

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">AI Analytics</h1>
          <p className="text-text-muted mt-1">
            AI-powered analytics and insights ({analytics.total} total)
          </p>
        </div>
        <Button onClick={() => { form.clear(); setIsCreateModalOpen(true); }} icon={<Plus className="w-4 h-4" />}>
          Create Analytics
        </Button>
      </div>

      {/* Search */}
      <div className="flex items-center gap-4">
        <div className="flex-1 max-w-md">
          <Input
            placeholder="Search analytics..."
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            icon={<Search className="w-4 h-4" />}
          />
        </div>
      </div>

      {/* Analytics Grid */}
      <PagedListView
        list={analytics}
        loadingText="Loading analytics..."
        empty={
          <>
            <p className="text-text-muted mb-4">No analytics found</p>
            <Button onClick={() => { form.clear(); setIsCreateModalOpen(true); }} icon={<Plus className="w-4 h-4" />}>
              Create First Analytics
            </Button>
          </>
        }
      >
        {(item) => (
          <AnalyticsCard
            key={item.id}
            analytics={item}
            onDelete={() => handleDelete(item.id)}
            onRun={() => handleRun(item.id)}
          />
        )}
      </PagedListView>

      {/* Create Analytics Modal */}
      <Modal
        isOpen={isCreateModalOpen}
        onClose={() => setIsCreateModalOpen(false)}
        title="Create Analytics"
        size="lg"
      >
        <div className="space-y-4">
          <Input
            label="Name"
            value={formData.name}
            onChange={(e) => setFormData({ ...formData, name: e.target.value })}
            placeholder="Sales Trend Analysis"
          />
          <div>
            <label className="block text-sm font-medium text-text-primary mb-1">
              Description (Optional)
            </label>
            <textarea
              value={formData.description}
              onChange={(e) => setFormData({ ...formData, description: e.target.value })}
              placeholder="Analytics description"
              rows={3}
              className="w-full px-3 py-2 bg-surface-2 border border-border-subtle rounded-lg text-text-primary focus:outline-none focus:border-accent-500"
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-text-primary mb-1">
              Type
            </label>
            <select
              value={formData.type}
              onChange={(e) => setFormData({ ...formData, type: e.target.value as AnalyticsType })}
              className="w-full px-3 py-2 bg-surface-2 border border-border-subtle rounded-lg text-text-primary focus:outline-none focus:border-accent-500"
            >
              <option value="trend_analysis">Trend Analysis</option>
              <option value="pattern_detection">Pattern Detection</option>
              <option value="correlation_analysis">Correlation Analysis</option>
              <option value="forecasting">Forecasting</option>
              <option value="segmentation">Segmentation</option>
              <option value="clustering">Clustering</option>
            </select>
          </div>
          <Input
            label="Data Source"
            value={formData.data_source}
            onChange={(e) => setFormData({ ...formData, data_source: e.target.value })}
            placeholder="sales_metrics"
          />
          <Input
            label="Metrics (comma separated)"
            value={formData.query.metrics.join(', ')}
            onChange={(e) => setFormData({
              ...formData,
              query: { ...formData.query, metrics: e.target.value.split(',').map(m => m.trim()).filter(Boolean) }
            })}
            placeholder="revenue, customers, orders"
          />
          <ErrorAlert message={form.error} />
          <div className="flex gap-3 pt-4">
            <Button onClick={handleCreate} variant="primary" className="flex-1" disabled={form.isRunning}>
              Create Analytics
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
