/**
 * Reports Page
 * 
 * Displays and manages analytics reports.
 */

import { useState } from 'react';
import { Plus, Search } from 'lucide-react';
import { useAnalytics } from '../../app/providers/AnalyticsProvider';
import { ReportCard } from '../../shared/components/analytics';
import { Button, ErrorAlert, Input, Modal, PagedListView } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';
import type { CreateReportRequest, ReportType, ReportFormat } from '../../core/types/analytics';

export function ReportsPage() {
  const {
    reports,
    createReport,
    deleteReport,
    executeReport,
    toggleReportSchedule,
  } = useAnalytics();

  const action = useAction();
  const form = useAction();
  const [searchQuery, setSearchQuery] = useState('');
  const [isCreateModalOpen, setIsCreateModalOpen] = useState(false);
  const [formData, setFormData] = useState<CreateReportRequest>({
    name: '',
    description: '',
    type: 'on_demand',
    data_source: '',
    query: {
      metrics: [],
      dimensions: [],
    },
    format: ['pdf'],
  });

  useListFilters(reports.load, { search: searchQuery });

  const handleCreate = () => form.run(async () => {
    await createReport(formData);
    setIsCreateModalOpen(false);
    setFormData({
      name: '',
      description: '',
      type: 'on_demand',
      data_source: '',
      query: {
        metrics: [],
        dimensions: [],
      },
      format: ['pdf'],
    });
  });

  const handleDelete = (id: string) => {
    if (!confirm('Are you sure you want to delete this report?')) return;
    
    return action.run(async () => {
      await deleteReport(id);
    });
  };

  const handleExecute = (id: string) => action.run(async () => {
    await executeReport(id);
    alert('Report execution started');
  });

  const handleToggleSchedule = (id: string, enabled: boolean) => action.run(async () => {
    await toggleReportSchedule(id, enabled);
  });

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">Reports</h1>
          <p className="text-text-muted mt-1">
            Create and manage analytics reports ({reports.total} total)
          </p>
        </div>
        <Button onClick={() => { form.clear(); setIsCreateModalOpen(true); }} icon={<Plus className="w-4 h-4" />}>
          Create Report
        </Button>
      </div>

      {/* Search */}
      <div className="flex items-center gap-4">
        <div className="flex-1 max-w-md">
          <Input
            placeholder="Search reports..."
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            icon={<Search className="w-4 h-4" />}
          />
        </div>
      </div>

      {/* Reports Grid */}
      <PagedListView
        list={reports}
        loadingText="Loading reports..."
        empty={
          <>
            <p className="text-text-muted mb-4">No reports found</p>
            <Button onClick={() => { form.clear(); setIsCreateModalOpen(true); }} icon={<Plus className="w-4 h-4" />}>
              Create First Report
            </Button>
          </>
        }
      >
        {(report) => (
          <ReportCard 
            key={report.id} 
            report={report}
            onDelete={() => handleDelete(report.id)}
            onExecute={() => handleExecute(report.id)}
            onToggleSchedule={() => handleToggleSchedule(report.id, !report.schedule?.enabled)}
          />
        )}
      </PagedListView>

      {/* Create Report Modal */}
      <Modal
        isOpen={isCreateModalOpen}
        onClose={() => setIsCreateModalOpen(false)}
        title="Create Report"
        size="lg"
      >
        <div className="space-y-4">
          <Input
            label="Name"
            value={formData.name}
            onChange={(e) => setFormData({ ...formData, name: e.target.value })}
            placeholder="Monthly Sales Report"
          />
          <div>
            <label className="block text-sm font-medium text-text-primary mb-1">
              Description (Optional)
            </label>
            <textarea
              value={formData.description}
              onChange={(e) => setFormData({ ...formData, description: e.target.value })}
              placeholder="Report description"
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
              onChange={(e) => setFormData({ ...formData, type: e.target.value as ReportType })}
              className="w-full px-3 py-2 bg-surface-2 border border-border-subtle rounded-lg text-text-primary focus:outline-none focus:border-accent-500"
            >
              <option value="on_demand">On Demand</option>
              <option value="scheduled">Scheduled</option>
              <option value="template">Template</option>
              <option value="custom">Custom</option>
            </select>
          </div>
          <Input
            label="Data Source"
            value={formData.data_source}
            onChange={(e) => setFormData({ ...formData, data_source: e.target.value })}
            placeholder="sales_data"
          />
          <div>
            <label className="block text-sm font-medium text-text-primary mb-1">
              Export Formats
            </label>
            <div className="flex gap-2">
              {(['pdf', 'csv', 'excel', 'json'] as ReportFormat[]).map(format => (
                <label key={format} className="flex items-center gap-2">
                  <input
                    type="checkbox"
                    checked={formData.format?.includes(format)}
                    onChange={(e) => {
                      if (e.target.checked) {
                        setFormData({ 
                          ...formData, 
                          format: [...(formData.format || []), format] 
                        });
                      } else {
                        setFormData({ 
                          ...formData, 
                          format: formData.format?.filter(f => f !== format) || []
                        });
                      }
                    }}
                    className="rounded border-border-subtle"
                  />
                  <span className="text-sm text-text-primary uppercase">{format}</span>
                </label>
              ))}
            </div>
          </div>
          <ErrorAlert message={form.error} />
          <div className="flex gap-3 pt-4">
            <Button onClick={handleCreate} variant="primary" className="flex-1" disabled={form.isRunning}>
              Create Report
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
