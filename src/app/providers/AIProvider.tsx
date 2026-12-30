/**
 * AI Provider
 * 
 * Context provider for AI module state management.
 */

import { createContext, useContext, useState, type ReactNode, useCallback } from 'react';
import { 
  assistantsApi, 
  toolsApi, 
  aiAnalyticsApi, 
  anomalyApi,
  recommendationsApi,
  aiStatsApi
} from '../../core/api/ai';
import type {
  AIAssistant,
  CreateAssistantRequest,
  UpdateAssistantRequest,
  AssistantFilters,
  AIMessage,
  AITool,
  CreateToolRequest,
  UpdateToolRequest,
  ToolFilters,
  ToolExecution,
  AIAnalytics,
  CreateAnalyticsRequest,
  UpdateAnalyticsRequest,
  AnalyticsFilters,
  AnalyticsResult,
  AnomalyDetector,
  CreateAnomalyDetectorRequest,
  UpdateAnomalyDetectorRequest,
  AnomalyDetectorFilters,
  Anomaly,
  AnomalyListResponse,
  AnomalyFilters,
  Recommendation,
  RecommendationListResponse,
  RecommendationFilters,
  AIStats,
} from '../../core/types/ai';
import { usePagedList, type PagedList } from '../../shared/hooks/usePagedList';

interface AIContextType {
  // Assistants
  assistants: PagedList<AIAssistant, AssistantFilters>;
  createAssistant: (data: CreateAssistantRequest) => Promise<AIAssistant>;
  updateAssistant: (id: string, data: UpdateAssistantRequest) => Promise<AIAssistant>;
  deleteAssistant: (id: string) => Promise<void>;
  sendMessage: (assistantId: string, message: string, conversationId?: string) => Promise<{ message: AIMessage; conversation_id: string }>;

  // Tools
  tools: PagedList<AITool, ToolFilters>;
  createTool: (data: CreateToolRequest) => Promise<AITool>;
  updateTool: (id: string, data: UpdateToolRequest) => Promise<AITool>;
  deleteTool: (id: string) => Promise<void>;
  executeTool: (id: string, args: Record<string, unknown>) => Promise<ToolExecution>;

  // Analytics
  analytics: PagedList<AIAnalytics, AnalyticsFilters>;
  createAnalytics: (data: CreateAnalyticsRequest) => Promise<AIAnalytics>;
  updateAnalytics: (id: string, data: UpdateAnalyticsRequest) => Promise<AIAnalytics>;
  deleteAnalytics: (id: string) => Promise<void>;
  runAnalytics: (id: string) => Promise<AnalyticsResult>;

  // Anomaly Detection
  detectors: PagedList<AnomalyDetector, AnomalyDetectorFilters>;
  createDetector: (data: CreateAnomalyDetectorRequest) => Promise<AnomalyDetector>;
  updateDetector: (id: string, data: UpdateAnomalyDetectorRequest) => Promise<AnomalyDetector>;
  deleteDetector: (id: string) => Promise<void>;
  toggleDetector: (id: string, enabled: boolean) => Promise<AnomalyDetector>;

  // Anomalies
  anomalies: PagedList<Anomaly, AnomalyFilters, AnomalyListResponse['summary']>;
  updateAnomalyStatus: (id: string, status: Anomaly['status']) => Promise<Anomaly>;
  resolveAnomaly: (id: string, resolution?: string) => Promise<Anomaly>;

  // Recommendations
  recommendations: PagedList<Recommendation, RecommendationFilters, RecommendationListResponse['summary']>;
  acceptRecommendation: (id: string) => Promise<Recommendation>;
  rejectRecommendation: (id: string, reason?: string) => Promise<Recommendation>;
  markImplemented: (id: string) => Promise<Recommendation>;
  refreshRecommendations: () => Promise<void>;

  // Statistics
  aiStats: AIStats | null;
  isLoadingStats: boolean;
  loadAIStats: () => Promise<void>;
}

const AIContext = createContext<AIContextType | null>(null);

export function useAI() {
  const context = useContext(AIContext);
  if (!context) {
    throw new Error('useAI must be used within AIProvider');
  }
  return context;
}

interface AIProviderProps {
  children: ReactNode;
}

export function AIProvider({ children }: AIProviderProps) {
  // Assistants state
  const assistants = usePagedList(assistantsApi.list, (answer) => answer.assistants);

  // Tools state
  const tools = usePagedList(toolsApi.list, (answer) => answer.tools);

  // Analytics state
  const analytics = usePagedList(aiAnalyticsApi.list, (answer) => answer.analytics);

  // Detectors state
  const detectors = usePagedList(anomalyApi.listDetectors, (answer) => answer.detectors);

  // Anomalies state
  const anomalies = usePagedList(anomalyApi.listAnomalies, (answer) => answer.anomalies, {
    total: 0,
    detected: 0,
    investigating: 0,
    confirmed: 0,
    resolved: 0,
    false_positive: 0,
  });

  // Recommendations state
  const recommendations = usePagedList(recommendationsApi.list, (answer) => answer.recommendations, {
    total: 0,
    new: 0,
    accepted: 0,
    rejected: 0,
    implemented: 0,
  });

  // Statistics state
  const [aiStats, setAIStats] = useState<AIStats | null>(null);
  const [isLoadingStats, setIsLoadingStats] = useState(false);

  // Assistants methods
  const createAssistant = async (data: CreateAssistantRequest) => {
    const assistant = await assistantsApi.create(data);
    await assistants.reload();
    return assistant;
  };

  const updateAssistant = async (id: string, data: UpdateAssistantRequest) => {
    const assistant = await assistantsApi.update(id, data);
    await assistants.reload();
    return assistant;
  };

  const deleteAssistant = async (id: string) => {
    await assistantsApi.delete(id);
    await assistants.reload();
  };

  const sendMessage = async (assistantId: string, message: string, conversationId?: string) => {
    return await assistantsApi.sendMessage(assistantId, message, conversationId);
  };

  // Tools methods
  const createTool = async (data: CreateToolRequest) => {
    const tool = await toolsApi.create(data);
    await tools.reload();
    return tool;
  };

  const updateTool = async (id: string, data: UpdateToolRequest) => {
    const tool = await toolsApi.update(id, data);
    await tools.reload();
    return tool;
  };

  const deleteTool = async (id: string) => {
    await toolsApi.delete(id);
    await tools.reload();
  };

  const executeTool = async (id: string, args: Record<string, unknown>) => {
    return await toolsApi.execute(id, args);
  };

  // Analytics methods
  const createAnalytics = async (data: CreateAnalyticsRequest) => {
    const saved = await aiAnalyticsApi.create(data);
    await analytics.reload();
    return saved;
  };

  const updateAnalytics = async (id: string, data: UpdateAnalyticsRequest) => {
    const saved = await aiAnalyticsApi.update(id, data);
    await analytics.reload();
    return saved;
  };

  const deleteAnalytics = async (id: string) => {
    await aiAnalyticsApi.delete(id);
    await analytics.reload();
  };

  const runAnalytics = async (id: string) => {
    const result = await aiAnalyticsApi.run(id);
    // Its last_run_at has changed.
    await analytics.reload();
    return result;
  };

  // Detectors methods
  const createDetector = async (data: CreateAnomalyDetectorRequest) => {
    const detector = await anomalyApi.createDetector(data);
    await detectors.reload();
    return detector;
  };

  const updateDetector = async (id: string, data: UpdateAnomalyDetectorRequest) => {
    const detector = await anomalyApi.updateDetector(id, data);
    await detectors.reload();
    return detector;
  };

  const deleteDetector = async (id: string) => {
    await anomalyApi.deleteDetector(id);
    await detectors.reload();
  };

  const toggleDetector = async (id: string, enabled: boolean) => {
    const detector = await anomalyApi.toggleDetector(id, enabled);
    await detectors.reload();
    return detector;
  };

  // Anomalies methods
  const updateAnomalyStatus = async (id: string, status: Anomaly['status']) => {
    const anomaly = await anomalyApi.updateAnomalyStatus(id, status);
    await anomalies.reload();
    return anomaly;
  };

  const resolveAnomaly = async (id: string, resolution?: string) => {
    const anomaly = await anomalyApi.resolveAnomaly(id, resolution);
    await anomalies.reload();
    return anomaly;
  };

  // Recommendations methods
  const acceptRecommendation = async (id: string) => {
    const recommendation = await recommendationsApi.accept(id);
    await recommendations.reload();
    return recommendation;
  };

  const rejectRecommendation = async (id: string, reason?: string) => {
    const recommendation = await recommendationsApi.reject(id, reason);
    await recommendations.reload();
    return recommendation;
  };

  const markImplemented = async (id: string) => {
    const recommendation = await recommendationsApi.markImplemented(id);
    await recommendations.reload();
    return recommendation;
  };

  const refreshRecommendations = async () => {
    await recommendationsApi.refresh();
    await recommendations.reload();
  };

  // Statistics methods
  const loadAIStats = useCallback(async () => {
    setIsLoadingStats(true);
    try {
      const stats = await aiStatsApi.get();
      setAIStats(stats);
    } finally {
      setIsLoadingStats(false);
    }
  }, []);

  const value: AIContextType = {
    // Assistants
    assistants,
    createAssistant,
    updateAssistant,
    deleteAssistant,
    sendMessage,

    // Tools
    tools,
    createTool,
    updateTool,
    deleteTool,
    executeTool,

    // Analytics
    analytics,
    createAnalytics,
    updateAnalytics,
    deleteAnalytics,
    runAnalytics,

    // Anomaly Detection
    detectors,
    createDetector,
    updateDetector,
    deleteDetector,
    toggleDetector,

    // Anomalies
    anomalies,
    updateAnomalyStatus,
    resolveAnomaly,

    // Recommendations
    recommendations,
    acceptRecommendation,
    rejectRecommendation,
    markImplemented,
    refreshRecommendations,

    // Statistics
    aiStats,
    isLoadingStats,
    loadAIStats,
  };

  return (
    <AIContext.Provider value={value}>
      {children}
    </AIContext.Provider>
  );
}
