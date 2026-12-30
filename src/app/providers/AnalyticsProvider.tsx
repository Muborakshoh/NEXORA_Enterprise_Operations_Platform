/**
 * Analytics Provider
 * 
 * Context provider for Analytics module state management.
 */

import { createContext, useContext, useState, type ReactNode, useCallback } from 'react';
import { 
  dashboardsApi, 
  reportsApi, 
  exportsApi, 
  aggregationsApi,
  dataSourcesApi,
  analyticsStatsApi
} from '../../core/api/analytics';
import type {
  AnalyticsDashboard,
  CreateDashboardRequest,
  UpdateDashboardRequest,
  DashboardFilters,
  Report,
  CreateReportRequest,
  UpdateReportRequest,
  ReportFilters,
  ReportFormat,
  ReportExecution,
  Export,
  CreateExportRequest,
  ExportFilters,
  Aggregation,
  CreateAggregationRequest,
  UpdateAggregationRequest,
  AggregationFilters,
  AggregationResult,
  DataSource,
  AnalyticsStats,
  TimeRange,
} from '../../core/types/analytics';
import { usePagedList, type PagedList } from '../../shared/hooks/usePagedList';

interface AnalyticsContextType {
  // Dashboards
  dashboards: PagedList<AnalyticsDashboard, DashboardFilters>;
  createDashboard: (data: CreateDashboardRequest) => Promise<AnalyticsDashboard>;
  updateDashboard: (id: string, data: UpdateDashboardRequest) => Promise<AnalyticsDashboard>;
  deleteDashboard: (id: string) => Promise<void>;
  setDefaultDashboard: (id: string) => Promise<AnalyticsDashboard>;

  // Reports
  reports: PagedList<Report, ReportFilters>;
  createReport: (data: CreateReportRequest) => Promise<Report>;
  updateReport: (id: string, data: UpdateReportRequest) => Promise<Report>;
  deleteReport: (id: string) => Promise<void>;
  executeReport: (id: string, format?: ReportFormat) => Promise<ReportExecution>;
  toggleReportSchedule: (id: string, enabled: boolean) => Promise<Report>;

  // Exports
  exports: PagedList<Export, ExportFilters>;
  createExport: (data: CreateExportRequest) => Promise<Export>;
  deleteExport: (id: string) => Promise<void>;
  downloadExport: (id: string) => Promise<Blob>;

  // Aggregations
  aggregations: PagedList<Aggregation, AggregationFilters>;
  createAggregation: (data: CreateAggregationRequest) => Promise<Aggregation>;
  updateAggregation: (id: string, data: UpdateAggregationRequest) => Promise<Aggregation>;
  deleteAggregation: (id: string) => Promise<void>;
  executeAggregation: (id: string, timeRange?: TimeRange) => Promise<AggregationResult>;

  // Data Sources
  dataSources: DataSource[];
  isLoadingDataSources: boolean;
  loadDataSources: () => Promise<void>;

  // Statistics
  analyticsStats: AnalyticsStats | null;
  isLoadingStats: boolean;
  loadAnalyticsStats: () => Promise<void>;
}

const AnalyticsContext = createContext<AnalyticsContextType | null>(null);

export function useAnalytics() {
  const context = useContext(AnalyticsContext);
  if (!context) {
    throw new Error('useAnalytics must be used within AnalyticsProvider');
  }
  return context;
}

interface AnalyticsProviderProps {
  children: ReactNode;
}

export function AnalyticsProvider({ children }: AnalyticsProviderProps) {
  // Dashboards state
  const dashboards = usePagedList(dashboardsApi.list, (answer) => answer.dashboards);

  // Reports state
  const reports = usePagedList(reportsApi.list, (answer) => answer.reports);

  // Exports state
  const exports = usePagedList(exportsApi.list, (answer) => answer.exports);

  // Aggregations state
  const aggregations = usePagedList(aggregationsApi.list, (answer) => answer.aggregations);

  // Data Sources state
  const [dataSources, setDataSources] = useState<DataSource[]>([]);
  const [isLoadingDataSources, setIsLoadingDataSources] = useState(false);

  // Statistics state
  const [analyticsStats, setAnalyticsStats] = useState<AnalyticsStats | null>(null);
  const [isLoadingStats, setIsLoadingStats] = useState(false);

  // Dashboards methods
  const createDashboard = async (data: CreateDashboardRequest) => {
    const dashboard = await dashboardsApi.create(data);
    await dashboards.reload();
    return dashboard;
  };

  const updateDashboard = async (id: string, data: UpdateDashboardRequest) => {
    const dashboard = await dashboardsApi.update(id, data);
    await dashboards.reload();
    return dashboard;
  };

  const deleteDashboard = async (id: string) => {
    await dashboardsApi.delete(id);
    await dashboards.reload();
  };

  const setDefaultDashboard = async (id: string) => {
    const dashboard = await dashboardsApi.setDefault(id);
    await dashboards.reload();
    return dashboard;
  };

  // Reports methods
  const createReport = async (data: CreateReportRequest) => {
    const report = await reportsApi.create(data);
    await reports.reload();
    return report;
  };

  const updateReport = async (id: string, data: UpdateReportRequest) => {
    const report = await reportsApi.update(id, data);
    await reports.reload();
    return report;
  };

  const deleteReport = async (id: string) => {
    await reportsApi.delete(id);
    await reports.reload();
  };

  const executeReport = async (id: string, format?: ReportFormat) => {
    return await reportsApi.execute(id, format);
  };

  const toggleReportSchedule = async (id: string, enabled: boolean) => {
    const report = await reportsApi.toggleSchedule(id, enabled);
    await reports.reload();
    return report;
  };

  // Exports methods
  const createExport = async (data: CreateExportRequest) => {
    const exportData = await exportsApi.create(data);
    await exports.reload();
    return exportData;
  };

  const deleteExport = async (id: string) => {
    await exportsApi.delete(id);
    await exports.reload();
  };

  const downloadExport = async (id: string) => {
    return await exportsApi.download(id);
  };

  // Aggregations methods
  const createAggregation = async (data: CreateAggregationRequest) => {
    const aggregation = await aggregationsApi.create(data);
    await aggregations.reload();
    return aggregation;
  };

  const updateAggregation = async (id: string, data: UpdateAggregationRequest) => {
    const aggregation = await aggregationsApi.update(id, data);
    await aggregations.reload();
    return aggregation;
  };

  const deleteAggregation = async (id: string) => {
    await aggregationsApi.delete(id);
    await aggregations.reload();
  };

  const executeAggregation = async (id: string, timeRange?: TimeRange) => {
    return await aggregationsApi.execute(id, timeRange);
  };

  // Data Sources methods
  const loadDataSources = useCallback(async () => {
    setIsLoadingDataSources(true);
    try {
      const response = await dataSourcesApi.list();
      setDataSources(response.data_sources);
    } finally {
      setIsLoadingDataSources(false);
    }
  }, []);

  // Statistics methods
  const loadAnalyticsStats = useCallback(async () => {
    setIsLoadingStats(true);
    try {
      const stats = await analyticsStatsApi.get();
      setAnalyticsStats(stats);
    } finally {
      setIsLoadingStats(false);
    }
  }, []);

  const value: AnalyticsContextType = {
    // Dashboards
    dashboards,
    createDashboard,
    updateDashboard,
    deleteDashboard,
    setDefaultDashboard,

    // Reports
    reports,
    createReport,
    updateReport,
    deleteReport,
    executeReport,
    toggleReportSchedule,

    // Exports
    exports,
    createExport,
    deleteExport,
    downloadExport,

    // Aggregations
    aggregations,
    createAggregation,
    updateAggregation,
    deleteAggregation,
    executeAggregation,

    // Data Sources
    dataSources,
    isLoadingDataSources,
    loadDataSources,

    // Statistics
    analyticsStats,
    isLoadingStats,
    loadAnalyticsStats,
  };

  return (
    <AnalyticsContext.Provider value={value}>
      {children}
    </AnalyticsContext.Provider>
  );
}
