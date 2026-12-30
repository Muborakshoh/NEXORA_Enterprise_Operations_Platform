/**
 * Audit Log Page
 * 
 * Displays and manages audit logs.
 */

import { useState } from 'react';
import { Search, Download } from 'lucide-react';
import { useSecurity } from '../../app/providers/SecurityProvider';
import { AuditLogRow } from '../../shared/components/security';
import { Button, ErrorAlert, Input, PagedListView } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';
import type { AuditAction } from '../../core/types/security';

export function AuditPage() {
  const {
    auditLogs,
    exportAuditLogs,
  } = useSecurity();

  const action = useAction();
  const [searchQuery, setSearchQuery] = useState('');
  const [actionFilter, setActionFilter] = useState<AuditAction | ''>('');

  const filters = { search: searchQuery, action: actionFilter ? [actionFilter] : undefined };
  useListFilters(auditLogs.load, filters);

  const handleExport = (format: 'csv' | 'json') => action.run(async () => {
    const blob = await exportAuditLogs(filters, format);
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `audit-logs.${format}`;
    document.body.appendChild(a);
    a.click();
    window.URL.revokeObjectURL(url);
    document.body.removeChild(a);
  });

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">Audit Log</h1>
          <p className="text-text-muted mt-1">
            Track all system activities and changes ({auditLogs.total} total)
          </p>
        </div>
        <div className="flex gap-2">
          <Button 
            variant="secondary" 
            onClick={() => handleExport('csv')}
            icon={<Download className="w-4 h-4" />}
          >
            Export CSV
          </Button>
          <Button 
            variant="secondary" 
            onClick={() => handleExport('json')}
            icon={<Download className="w-4 h-4" />}
          >
            Export JSON
          </Button>
        </div>
      </div>

      {/* Filters */}
      <div className="flex items-center gap-4 flex-wrap">
        <div className="flex-1 min-w-[200px] max-w-md">
          <Input
            placeholder="Search logs..."
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            icon={<Search className="w-4 h-4" />}
          />
        </div>
        <div>
          <select
            value={actionFilter}
            onChange={(e) => setActionFilter(e.target.value as AuditAction | '')}
            className="px-3 py-2 bg-surface-2 border border-border-subtle rounded-lg text-text-primary focus:outline-none focus:border-accent-500"
          >
            <option value="">All Actions</option>
            <option value="create">Create</option>
            <option value="update">Update</option>
            <option value="delete">Delete</option>
            <option value="read">Read</option>
            <option value="login">Login</option>
            <option value="logout">Logout</option>
            <option value="export">Export</option>
            <option value="import">Import</option>
            <option value="approve">Approve</option>
            <option value="reject">Reject</option>
          </select>
        </div>
      </div>

      {/* Logs List */}
      <PagedListView
        list={auditLogs}
        loadingText="Loading audit logs..."
        className="space-y-2"
        empty={
          <>
            <p className="text-text-muted">No audit logs found</p>
          </>
        }
      >
        {(log) => (
          <AuditLogRow key={log.id} log={log} />
        )}
      </PagedListView>
    </div>
  );
}
