/**
 * Sessions Page
 * 
 * Displays and manages user sessions.
 */

import { useState } from 'react';
import { Search, LogOut } from 'lucide-react';
import { useSecurity } from '../../app/providers/SecurityProvider';
import { SessionCard } from '../../shared/components/security';
import { Button, ErrorAlert, Input, PagedListView } from '../../shared/components/ui';
import { useAction } from '../../shared/hooks/useAction';
import { useListFilters } from '../../shared/hooks/useListFilters';

export function SessionsPage() {
  const {
    sessions,
    revokeSession,
    revokeAllOtherSessions,
  } = useSecurity();

  const action = useAction();
  const [searchQuery, setSearchQuery] = useState('');

  useListFilters(sessions.load, { search: searchQuery });

  const handleRevoke = (sessionId: string) => {
    if (!confirm('Are you sure you want to revoke this session?')) return;
    
    return action.run(async () => {
      await revokeSession(sessionId);
    });
  };

  const handleRevokeAllOthers = () => {
    if (!confirm('Are you sure you want to revoke all other sessions? This will log you out from all other devices.')) return;
    
    return action.run(async () => {
      await revokeAllOtherSessions();
    });
  };

  return (
    <div className="space-y-6">
      <ErrorAlert message={action.error} onDismiss={action.clear} />
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">Active Sessions</h1>
          <p className="text-text-muted mt-1">
            Manage your active sessions ({sessions.total} total)
          </p>
        </div>
        {sessions.summary.active > 1 && (
          <Button 
            variant="secondary" 
            onClick={handleRevokeAllOthers}
            icon={<LogOut className="w-4 h-4" />}
          >
            Revoke All Others
          </Button>
        )}
      </div>

      {/* Summary Cards */}
      <div className="grid grid-cols-3 gap-4">
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Total Sessions</p>
          <p className="text-2xl font-bold text-text-primary mt-1">{sessions.summary.total}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Active</p>
          <p className="text-2xl font-bold text-green-500 mt-1">{sessions.summary.active}</p>
        </div>
        <div className="bg-surface-1 border border-border-subtle rounded-lg p-4">
          <p className="text-sm text-text-muted">Current</p>
          <p className="text-2xl font-bold text-blue-500 mt-1">{sessions.summary.current}</p>
        </div>
      </div>

      {/* Search */}
      <div className="flex items-center gap-4">
        <div className="flex-1 max-w-md">
          <Input
            placeholder="Search sessions..."
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            icon={<Search className="w-4 h-4" />}
          />
        </div>
      </div>

      {/* Sessions Grid */}
      <PagedListView
        list={sessions}
        loadingText="Loading sessions..."
        empty={
          <>
            <p className="text-text-muted">No sessions found</p>
          </>
        }
      >
        {(session) => (
          <SessionCard 
            key={session.id} 
            session={session}
            onRevoke={() => handleRevoke(session.id)}
          />
        )}
      </PagedListView>
    </div>
  );
}
