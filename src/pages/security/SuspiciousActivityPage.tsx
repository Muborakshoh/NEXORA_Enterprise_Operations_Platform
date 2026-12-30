/**
 * Suspicious Activity Page
 * 
 * Displays and manages suspicious activities.
 */

import { useState } from 'react';
import { Search, Shield } from 'lucide-react';
import { useSecurity } from '../../app/providers/SecurityProvider';
import { SuspiciousActivityCard } from '../../shared/components/security';
import { ErrorAlert, Input, PagedListView } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';
import type { SuspiciousActivityType, SuspiciousActivityStatus } from '../../core/types/security';

export function SuspiciousActivityPage() {
  const {
    suspiciousActivities,
    startInvestigation,
    confirmThreat,
    markSuspiciousFalsePositive,
    resolveSuspicious,
  } = useSecurity();

  const action = useAction();
  const [searchQuery, setSearchQuery] = useState('');
  const [typeFilter, setTypeFilter] = useState<SuspiciousActivityType | ''>('');
  const [statusFilter, setStatusFilter] = useState<SuspiciousActivityStatus | ''>('');

  useListFilters(suspiciousActivities.load, {
    search: searchQuery,
    type: typeFilter ? [typeFilter] : undefined,
    status: statusFilter ? [statusFilter] : undefined,
  });

  const handleInvestigate = (activityId: string) => action.run(async () => {
    await startInvestigation(activityId);
  });

  const handleConfirm = (activityId: string) => {
    if (!confirm('Are you sure you want to confirm this as a threat?')) return;
    
    return action.run(async () => {
      await confirmThreat(activityId);
    });
  };

  const handleFalsePositive = (activityId: string) => {
    if (!confirm('Are you sure this is a false positive?')) return;
    
    return action.run(async () => {
      await markSuspiciousFalsePositive(activityId);
    });
  };

  const handleResolve = (activityId: string) => action.run(async () => {
    await resolveSuspicious(activityId);
  });

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">Suspicious Activity</h1>
          <p className="text-text-muted mt-1">
            Monitor and investigate suspicious activities ({suspiciousActivities.total} total)
          </p>
        </div>
      </div>

      {/* Summary Cards */}
      <div className="grid grid-cols-2 md:grid-cols-6 gap-4">
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Total</p>
          <p className="text-2xl font-bold text-text-primary mt-1">{suspiciousActivities.summary.total}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Detected</p>
          <p className="text-2xl font-bold text-red-500 mt-1">{suspiciousActivities.summary.detected}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Investigating</p>
          <p className="text-2xl font-bold text-yellow-500 mt-1">{suspiciousActivities.summary.investigating}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Confirmed</p>
          <p className="text-2xl font-bold text-red-500 mt-1">{suspiciousActivities.summary.confirmed}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">False Positive</p>
          <p className="text-2xl font-bold text-gray-500 mt-1">{suspiciousActivities.summary.false_positive}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Resolved</p>
          <p className="text-2xl font-bold text-green-500 mt-1">{suspiciousActivities.summary.resolved}</p>
        </div>
      </div>

      {/* Filters */}
      <div className="flex items-center gap-4 flex-wrap">
        <div className="flex-1 min-w-[200px] max-w-md">
          <Input
            placeholder="Search activities..."
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            icon={<Search className="w-4 h-4" />}
          />
        </div>
        <div>
          <select
            value={typeFilter}
            onChange={(e) => setTypeFilter(e.target.value as SuspiciousActivityType | '')}
            className="px-3 py-2 bg-surface-2 border border-border-subtle rounded-lg text-text-primary focus:outline-none focus:border-accent-500"
          >
            <option value="">All Types</option>
            <option value="brute_force">Brute Force</option>
            <option value="unusual_location">Unusual Location</option>
            <option value="unusual_time">Unusual Time</option>
            <option value="rapid_requests">Rapid Requests</option>
            <option value="failed_logins">Failed Logins</option>
            <option value="privilege_escalation">Privilege Escalation</option>
            <option value="data_exfiltration">Data Exfiltration</option>
            <option value="account_takeover">Account Takeover</option>
          </select>
        </div>
        <div>
          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value as SuspiciousActivityStatus | '')}
            className="px-3 py-2 bg-surface-2 border border-border-subtle rounded-lg text-text-primary focus:outline-none focus:border-accent-500"
          >
            <option value="">All Statuses</option>
            <option value="detected">Detected</option>
            <option value="investigating">Investigating</option>
            <option value="confirmed">Confirmed</option>
            <option value="false_positive">False Positive</option>
            <option value="resolved">Resolved</option>
          </select>
        </div>
      </div>

      {/* Activities List */}
      <PagedListView
        list={suspiciousActivities}
        loadingText="Loading suspicious activities..."
        className="space-y-3"
        empty={
          <>
            <Shield className="w-12 h-12 text-green-500 mb-4" />
            <p className="text-text-muted">No suspicious activities detected</p>
          </>
        }
      >
        {(activity) => (
          <SuspiciousActivityCard 
            key={activity.id} 
            activity={activity}
            onInvestigate={() => handleInvestigate(activity.id)}
            onConfirm={() => handleConfirm(activity.id)}
            onFalsePositive={() => handleFalsePositive(activity.id)}
            onResolve={() => handleResolve(activity.id)}
          />
        )}
      </PagedListView>
    </div>
  );
}
