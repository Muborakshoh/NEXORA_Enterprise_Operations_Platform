/** Displays and manages analytics dashboards. */

import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAnalytics } from '../../app/providers/AnalyticsProvider';
import { useAuth } from '../../app/providers/AuthProvider';
import type { AnalyticsDashboard, CreateDashboardRequest } from '../../core/types/analytics';
import { DashboardCard } from '../../shared/components/analytics';
import { RecordForm, type Field } from '../../shared/components/records';
import { ErrorAlert, SearchableList } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';

const FIELDS: Field[] = [
  { name: 'name', label: 'Name', required: true },
  { name: 'description', label: 'Description', type: 'textarea' },
  { name: 'is_default', label: 'Set as default dashboard', type: 'checkbox', createOnly: true },
];

export function DashboardsPage() {
  const { dashboards, createDashboard, updateDashboard, deleteDashboard, setDefaultDashboard } = useAnalytics();
  const canManage = useAuth().can('analytics.manage');
  const navigate = useNavigate();
  const action = useAction();
  const [search, setSearch] = useState('');
  const [edited, setEdited] = useState<AnalyticsDashboard | 'new' | null>(null);

  useListFilters(dashboards.load, { search });

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <SearchableList
        list={dashboards}
        title="Dashboards"
        description="Figures and charts of your data"
        noun="dashboards"
        search={search}
        onSearch={setSearch}
        create={canManage ? { label: 'Create Dashboard', onClick: () => setEdited('new') } : undefined}
      >
        {(dashboard) => (
          <DashboardCard
            key={dashboard.id}
            dashboard={dashboard}
            onOpen={() => navigate(`/analytics/dashboards/${dashboard.id}`)}
            {...(canManage && {
              onEdit: () => setEdited(dashboard),
              onSetDefault: () => void action.run(async () => { await setDefaultDashboard(dashboard.id); }),
              onDelete: () => {
                if (confirm('Are you sure you want to delete this dashboard?')) void action.run(() => deleteDashboard(dashboard.id));
              },
            })}
          />
        )}
      </SearchableList>

      {edited && (
        <RecordForm
          title={edited === 'new' ? 'Create Dashboard' : 'Edit Dashboard'}
          submitLabel={edited === 'new' ? 'Create Dashboard' : 'Save'}
          fields={FIELDS}
          record={edited === 'new' ? null : edited}
          onClose={() => setEdited(null)}
          onSubmit={async (data) => {
            if (edited !== 'new') await updateDashboard(edited.id, data);
            else navigate(`/analytics/dashboards/${(await createDashboard(data as unknown as CreateDashboardRequest)).id}`);
          }}
        />
      )}
    </div>
  );
}
