/**
 * Security Events Page
 * 
 * Displays and manages security events.
 */

import { useState } from 'react';
import { Search, CheckCircle } from 'lucide-react';
import { useSecurity } from '../../app/providers/SecurityProvider';
import { SecurityEventCard } from '../../shared/components/security';
import { ErrorAlert, Input, PagedListView } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';
import type { SecurityEventSeverity, SecurityEventStatus } from '../../core/types/security';

export function SecurityEventsPage() {
  const {
    securityEvents,
    acknowledgeEvent,
    resolveEvent,
    markEventFalsePositive,
  } = useSecurity();

  const action = useAction();
  const [searchQuery, setSearchQuery] = useState('');
  const [severityFilter, setSeverityFilter] = useState<SecurityEventSeverity | ''>('');
  const [statusFilter, setStatusFilter] = useState<SecurityEventStatus | ''>('');

  useListFilters(securityEvents.load, {
    search: searchQuery,
    severity: severityFilter ? [severityFilter] : undefined,
    status: statusFilter ? [statusFilter] : undefined,
  });

  const handleAcknowledge = (eventId: string) => action.run(async () => {
    await acknowledgeEvent(eventId);
  });

  const handleResolve = (eventId: string) => action.run(async () => {
    await resolveEvent(eventId);
  });

  const handleFalsePositive = (eventId: string) => action.run(async () => {
    await markEventFalsePositive(eventId);
  });

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">Security Events</h1>
          <p className="text-text-muted mt-1">
            Monitor and manage security events ({securityEvents.total} total)
          </p>
        </div>
      </div>

      {/* Summary Cards */}
      <div className="grid grid-cols-2 md:grid-cols-5 lg:grid-cols-9 gap-4">
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Total</p>
          <p className="text-2xl font-bold text-text-primary mt-1">{securityEvents.summary.total}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Critical</p>
          <p className="text-2xl font-bold text-red-500 mt-1">{securityEvents.summary.critical}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">High</p>
          <p className="text-2xl font-bold text-orange-500 mt-1">{securityEvents.summary.high}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Medium</p>
          <p className="text-2xl font-bold text-yellow-500 mt-1">{securityEvents.summary.medium}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Low</p>
          <p className="text-2xl font-bold text-blue-500 mt-1">{securityEvents.summary.low}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Info</p>
          <p className="text-2xl font-bold text-gray-500 mt-1">{securityEvents.summary.info}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Active</p>
          <p className="text-2xl font-bold text-red-500 mt-1">{securityEvents.summary.active}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Acknowledged</p>
          <p className="text-2xl font-bold text-blue-500 mt-1">{securityEvents.summary.acknowledged}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Resolved</p>
          <p className="text-2xl font-bold text-green-500 mt-1">{securityEvents.summary.resolved}</p>
        </div>
      </div>

      {/* Filters */}
      <div className="flex items-center gap-4 flex-wrap">
        <div className="flex-1 min-w-[200px] max-w-md">
          <Input
            placeholder="Search events..."
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            icon={<Search className="w-4 h-4" />}
          />
        </div>
        <div>
          <select
            value={severityFilter}
            onChange={(e) => setSeverityFilter(e.target.value as SecurityEventSeverity | '')}
            className="px-3 py-2 bg-surface-2 border border-border-subtle rounded-lg text-text-primary focus:outline-none focus:border-accent-500"
          >
            <option value="">All Severities</option>
            <option value="critical">Critical</option>
            <option value="high">High</option>
            <option value="medium">Medium</option>
            <option value="low">Low</option>
            <option value="info">Info</option>
          </select>
        </div>
        <div>
          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value as SecurityEventStatus | '')}
            className="px-3 py-2 bg-surface-2 border border-border-subtle rounded-lg text-text-primary focus:outline-none focus:border-accent-500"
          >
            <option value="">All Statuses</option>
            <option value="active">Active</option>
            <option value="acknowledged">Acknowledged</option>
            <option value="resolved">Resolved</option>
            <option value="false_positive">False Positive</option>
          </select>
        </div>
      </div>

      {/* Events List */}
      <PagedListView
        list={securityEvents}
        loadingText="Loading security events..."
        className="space-y-3"
        empty={
          <>
            <CheckCircle className="w-12 h-12 text-green-500 mb-4" />
            <p className="text-text-muted">No security events found</p>
          </>
        }
      >
        {(event) => (
          <SecurityEventCard 
            key={event.id} 
            event={event}
            onAcknowledge={() => handleAcknowledge(event.id)}
            onResolve={() => handleResolve(event.id)}
            onFalsePositive={() => handleFalsePositive(event.id)}
          />
        )}
      </PagedListView>
    </div>
  );
}
