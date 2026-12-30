/**
 * Recommendations Page
 * 
 * View and manage AI-generated recommendations.
 */

import { useState } from 'react';
import { Search, Lightbulb, RefreshCw } from 'lucide-react';
import { useAI } from '../../app/providers/AIProvider';
import { useAuth } from '../../app/providers/AuthProvider';
import { RecommendationCard } from '../../shared/components/ai';
import { Button, ErrorAlert, Input, PagedListView } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';

export function RecommendationsPage() {
  const {
    recommendations,
    acceptRecommendation,
    rejectRecommendation,
    markImplemented,
    refreshRecommendations,
  } = useAI();

  const canManage = useAuth().can('ai.manage');
  const action = useAction();
  const [searchQuery, setSearchQuery] = useState('');
  const [isRefreshing, setIsRefreshing] = useState(false);

  useListFilters(recommendations.load, { search: searchQuery });

  const handleAccept = (id: string) => action.run(async () => {
    await acceptRecommendation(id);
  });

  const handleReject = (id: string) => {
    const reason = prompt('Reason for rejection (optional):');
    if (reason === null) return; // User cancelled
    
    return action.run(async () => {
      await rejectRecommendation(id, reason || undefined);
    });
  };

  const handleMarkImplemented = (id: string) => action.run(async () => {
    await markImplemented(id);
  });

  const handleRefresh = async () => {
    setIsRefreshing(true);
    await action.run(refreshRecommendations);
    setIsRefreshing(false);
  };

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">Recommendations</h1>
          <p className="text-text-muted mt-1">
            Written by an AI assistant of your organization from its current figures ({recommendations.total} total)
          </p>
        </div>
        {canManage && <Button
          onClick={handleRefresh} 
          icon={<RefreshCw className={`w-4 h-4 ${isRefreshing ? 'animate-spin' : ''}`} />}
          disabled={isRefreshing}
        >
          Refresh
        </Button>}
      </div>

      {/* Summary Cards */}
      <div className="grid grid-cols-2 md:grid-cols-5 gap-4">
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Total</p>
          <p className="text-2xl font-bold text-text-primary mt-1">{recommendations.summary.total}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">New</p>
          <p className="text-2xl font-bold text-blue-500 mt-1">{recommendations.summary.new}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Accepted</p>
          <p className="text-2xl font-bold text-green-500 mt-1">{recommendations.summary.accepted}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Rejected</p>
          <p className="text-2xl font-bold text-red-500 mt-1">{recommendations.summary.rejected}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Implemented</p>
          <p className="text-2xl font-bold text-purple-500 mt-1">{recommendations.summary.implemented}</p>
        </div>
      </div>

      {/* Search */}
      <div className="flex items-center gap-4">
        <div className="flex-1 max-w-md">
          <Input
            placeholder="Search recommendations..."
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            icon={<Search className="w-4 h-4" />}
          />
        </div>
      </div>

      {/* Recommendations Grid */}
      <PagedListView
        list={recommendations}
        loadingText="Loading recommendations..."
        empty={
          <>
            <Lightbulb className="w-12 h-12 text-text-muted mb-4" />
            <p className="text-text-muted">No recommendations available</p>
            {canManage && <p className="text-xs text-text-muted mt-2">Refresh asks the assistant for new ones</p>}
          </>
        }
      >
        {(recommendation) => (
          <RecommendationCard 
            key={recommendation.id} 
            recommendation={recommendation}
            {...(canManage && {
              onAccept: () => void handleAccept(recommendation.id),
              onReject: () => void handleReject(recommendation.id),
              onMarkImplemented: () => void handleMarkImplemented(recommendation.id),
            })}
          />
        )}
      </PagedListView>
    </div>
  );
}
