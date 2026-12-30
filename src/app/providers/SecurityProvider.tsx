/**
 * Security Provider
 * 
 * Context provider for Security module state management.
 */

import { createContext, useContext, useState, useCallback, type ReactNode } from 'react';
import { 
  securityEventsApi, 
  auditLogApi, 
  sessionsApi, 
  suspiciousActivityApi,
  securityStatsApi,
  securityRulesApi
} from '../../core/api/security';
import type {
  SecurityEvent,
  SecurityEventListResponse,
  SecurityEventFilters,
  AuditLog,
  AuditLogFilters,
  UserSession,
  UserSessionListResponse,
  UserSessionFilters,
  SuspiciousActivity,
  SuspiciousActivityListResponse,
  SuspiciousActivityFilters,
  SecurityStats,
  SecurityRule,
} from '../../core/types/security';
import { usePagedList, type PagedList } from '../../shared/hooks/usePagedList';

interface SecurityContextType {
  // Security Events
  securityEvents: PagedList<SecurityEvent, SecurityEventFilters, SecurityEventListResponse['summary']>;
  acknowledgeEvent: (eventId: string) => Promise<void>;
  resolveEvent: (eventId: string, resolution?: string) => Promise<void>;
  markEventFalsePositive: (eventId: string, reason?: string) => Promise<void>;

  // Audit Logs
  auditLogs: PagedList<AuditLog, AuditLogFilters>;
  exportAuditLogs: (filters?: AuditLogFilters, format?: 'csv' | 'json') => Promise<Blob>;

  // Sessions
  sessions: PagedList<UserSession, UserSessionFilters, UserSessionListResponse['summary']>;
  revokeSession: (sessionId: string) => Promise<void>;
  revokeAllOtherSessions: () => Promise<void>;

  // Suspicious Activity
  suspiciousActivities: PagedList<SuspiciousActivity, SuspiciousActivityFilters, SuspiciousActivityListResponse['summary']>;
  startInvestigation: (activityId: string) => Promise<void>;
  confirmThreat: (activityId: string, notes?: string) => Promise<void>;
  markSuspiciousFalsePositive: (activityId: string, reason?: string) => Promise<void>;
  resolveSuspicious: (activityId: string, resolution?: string) => Promise<void>;

  // Statistics
  securityStats: SecurityStats | null;
  isLoadingStats: boolean;
  loadSecurityStats: () => Promise<void>;

  // Security Rules
  securityRules: SecurityRule[];
  securityRulesTotal: number;
  isLoadingRules: boolean;
  loadSecurityRules: () => Promise<void>;
  createSecurityRule: (rule: Omit<SecurityRule, 'id' | 'organization_id' | 'created_at' | 'updated_at'>) => Promise<SecurityRule>;
  updateSecurityRule: (ruleId: string, rule: Partial<SecurityRule>) => Promise<SecurityRule>;
  deleteSecurityRule: (ruleId: string) => Promise<void>;
  toggleSecurityRule: (ruleId: string, enabled: boolean) => Promise<SecurityRule>;
}

const SecurityContext = createContext<SecurityContextType | null>(null);

export function useSecurity() {
  const context = useContext(SecurityContext);
  if (!context) {
    throw new Error('useSecurity must be used within SecurityProvider');
  }
  return context;
}

interface SecurityProviderProps {
  children: ReactNode;
}

export function SecurityProvider({ children }: SecurityProviderProps) {
  // Security Events state
  const securityEvents = usePagedList(securityEventsApi.list, (answer) => answer.events, {
    total: 0,
    critical: 0,
    high: 0,
    medium: 0,
    low: 0,
    info: 0,
    active: 0,
    acknowledged: 0,
    resolved: 0,
    false_positive: 0,
  });

  // Audit Logs state
  const auditLogs = usePagedList(auditLogApi.list, (answer) => answer.logs);

  // Sessions state
  const sessions = usePagedList(sessionsApi.list, (answer) => answer.sessions, {
    total: 0,
    active: 0,
    current: 0,
  });

  // Suspicious Activity state
  const suspiciousActivities = usePagedList(suspiciousActivityApi.list, (answer) => answer.activities, {
    total: 0,
    detected: 0,
    investigating: 0,
    confirmed: 0,
    false_positive: 0,
    resolved: 0,
  });

  // Statistics state
  const [securityStats, setSecurityStats] = useState<SecurityStats | null>(null);
  const [isLoadingStats, setIsLoadingStats] = useState(false);

  // Security Rules state
  const [securityRules, setSecurityRules] = useState<SecurityRule[]>([]);
  const [securityRulesTotal, setSecurityRulesTotal] = useState(0);
  const [isLoadingRules, setIsLoadingRules] = useState(false);

  // Security Events methods
  const acknowledgeEvent = async (eventId: string) => {
    await securityEventsApi.acknowledge(eventId);
    await securityEvents.reload();
  };

  const resolveEvent = async (eventId: string, resolution?: string) => {
    await securityEventsApi.resolve(eventId, resolution);
    await securityEvents.reload();
  };

  const markEventFalsePositive = async (eventId: string, reason?: string) => {
    await securityEventsApi.markFalsePositive(eventId, reason);
    await securityEvents.reload();
  };

  // Audit Logs methods
  const exportAuditLogs = async (filters?: AuditLogFilters, format: 'csv' | 'json' = 'csv') => {
    return await auditLogApi.export(filters, format);
  };

  // Sessions methods
  const revokeSession = async (sessionId: string) => {
    await sessionsApi.revoke(sessionId);
    await sessions.reload();
  };

  const revokeAllOtherSessions = async () => {
    await sessionsApi.revokeAllOthers();
    await sessions.reload();
  };

  // Suspicious Activity methods
  const startInvestigation = async (activityId: string) => {
    await suspiciousActivityApi.startInvestigation(activityId);
    await suspiciousActivities.reload();
  };

  const confirmThreat = async (activityId: string, notes?: string) => {
    await suspiciousActivityApi.confirmThreat(activityId, notes);
    await suspiciousActivities.reload();
  };

  const markSuspiciousFalsePositive = async (activityId: string, reason?: string) => {
    await suspiciousActivityApi.markFalsePositive(activityId, reason);
    await suspiciousActivities.reload();
  };

  const resolveSuspicious = async (activityId: string, resolution?: string) => {
    await suspiciousActivityApi.resolve(activityId, resolution);
    await suspiciousActivities.reload();
  };

  // Statistics methods
  const loadSecurityStats = useCallback(async () => {
    setIsLoadingStats(true);
    try {
      const stats = await securityStatsApi.get();
      setSecurityStats(stats);
    } finally {
      setIsLoadingStats(false);
    }
  }, []);

  // Security Rules methods
  const loadSecurityRules = useCallback(async () => {
    setIsLoadingRules(true);
    try {
      const response = await securityRulesApi.list();
      setSecurityRules(response.rules);
      setSecurityRulesTotal(response.total);
    } finally {
      setIsLoadingRules(false);
    }
  }, []);

  const createSecurityRule = async (rule: Omit<SecurityRule, 'id' | 'organization_id' | 'created_at' | 'updated_at'>) => {
    const newRule = await securityRulesApi.create(rule);
    setSecurityRules(prev => [...prev, newRule]);
    setSecurityRulesTotal(prev => prev + 1);
    return newRule;
  };

  const updateSecurityRule = async (ruleId: string, rule: Partial<SecurityRule>) => {
    const updatedRule = await securityRulesApi.update(ruleId, rule);
    setSecurityRules(prev => prev.map(r => r.id === ruleId ? updatedRule : r));
    return updatedRule;
  };

  const deleteSecurityRule = async (ruleId: string) => {
    await securityRulesApi.delete(ruleId);
    setSecurityRules(prev => prev.filter(r => r.id !== ruleId));
    setSecurityRulesTotal(prev => prev - 1);
  };

  const toggleSecurityRule = async (ruleId: string, enabled: boolean) => {
    const updatedRule = await securityRulesApi.toggle(ruleId, enabled);
    setSecurityRules(prev => prev.map(r => r.id === ruleId ? updatedRule : r));
    return updatedRule;
  };

  const value: SecurityContextType = {
    // Security Events
    securityEvents,
    acknowledgeEvent,
    resolveEvent,
    markEventFalsePositive,

    // Audit Logs
    auditLogs,
    exportAuditLogs,

    // Sessions
    sessions,
    revokeSession,
    revokeAllOtherSessions,

    // Suspicious Activity
    suspiciousActivities,
    startInvestigation,
    confirmThreat,
    markSuspiciousFalsePositive,
    resolveSuspicious,

    // Statistics
    securityStats,
    isLoadingStats,
    loadSecurityStats,

    // Security Rules
    securityRules,
    securityRulesTotal,
    isLoadingRules,
    loadSecurityRules,
    createSecurityRule,
    updateSecurityRule,
    deleteSecurityRule,
    toggleSecurityRule,
  };

  return (
    <SecurityContext.Provider value={value}>
      {children}
    </SecurityContext.Provider>
  );
}
