/**
 * Application Routes
 * 
 * Defines all routes for the NEXORA platform.
 * Uses ProtectedRoute for authentication and authorization.
 */

import { createBrowserRouter, Navigate } from 'react-router-dom';
import { AppLayout } from '../../layouts/AppLayout';
import { DashboardPage } from '../../pages/DashboardPage';
import { LoginPage } from '../../pages/LoginPage';
import { RegisterPage } from '../../pages/RegisterPage';
import { SecurityEventsPage } from '../../pages/security/SecurityEventsPage';
import { AuditPage } from '../../pages/security/AuditPage';
import { SessionsPage } from '../../pages/security/SessionsPage';
import { SuspiciousActivityPage } from '../../pages/security/SuspiciousActivityPage';
import { DashboardsPage } from '../../pages/analytics/DashboardsPage';
import { ReportsPage } from '../../pages/analytics/ReportsPage';
import { ExportsPage } from '../../pages/analytics/ExportsPage';
import { AggregationsPage } from '../../pages/analytics/AggregationsPage';
import { AIAssistantChatPage } from '../../pages/ai/AIAssistantChatPage';
import { AIAssistantsPage } from '../../pages/ai/AIAssistantsPage';
import { AIToolsPage } from '../../pages/ai/AIToolsPage';
import { AIAnalyticsPage } from '../../pages/ai/AIAnalyticsPage';
import { AnomalyDetectionPage } from '../../pages/ai/AnomalyDetectionPage';
import { RecommendationsPage } from '../../pages/ai/RecommendationsPage';
import { PlaceholderPage } from '../../pages/PlaceholderPage';
import { AIProvider } from '../providers/AIProvider';
import { AnalyticsProvider } from '../providers/AnalyticsProvider';
import { SecurityProvider } from '../providers/SecurityProvider';
import { GuestRoute, ProtectedRoute } from '../../shared/components/ProtectedRoute';

export const router = createBrowserRouter([
  { path: '/login', element: <GuestRoute><LoginPage /></GuestRoute> },
  { path: '/register', element: <GuestRoute><RegisterPage /></GuestRoute> },
  {
    // Everything below requires a signed-in user
    element: (
      <ProtectedRoute>
        <SecurityProvider>
          <AnalyticsProvider>
            <AIProvider>
              <AppLayout />
            </AIProvider>
          </AnalyticsProvider>
        </SecurityProvider>
      </ProtectedRoute>
    ),
    children: [
      // Overview
      {
        path: '/',
        element: <DashboardPage />,
      },

      // Security
      {
        path: '/security/events',
        element: <SecurityEventsPage />,
      },
      {
        path: '/security/audit',
        element: <AuditPage />,
      },
      {
        path: '/security/sessions',
        element: <SessionsPage />,
      },
      {
        path: '/security/suspicious',
        element: <SuspiciousActivityPage />,
      },

      // Placeholder pages for other modules
      {
        path: '/crm/*',
        element: <PlaceholderPage title="CRM" module="Business" />,
      },
      {
        path: '/finance/*',
        element: <PlaceholderPage title="Finance" module="Business" />,
      },
      {
        path: '/inventory/*',
        element: <PlaceholderPage title="Inventory" module="Business" />,
      },
      {
        path: '/infrastructure/*',
        element: <PlaceholderPage title="Infrastructure" module="Infrastructure" />,
      },
      // Analytics
      {
        path: '/analytics/dashboards',
        element: <DashboardsPage />,
      },
      {
        path: '/analytics/reports',
        element: <ReportsPage />,
      },
      {
        path: '/analytics/exports',
        element: <ExportsPage />,
      },
      {
        path: '/analytics/aggregations',
        element: <AggregationsPage />,
      },
      {
        path: '/analytics',
        element: <DashboardsPage />,
      },
      // AI
      {
        path: '/ai/assistants',
        element: <AIAssistantsPage />,
      },
      {
        path: '/ai/assistant',
        element: <AIAssistantChatPage />,
      },
      {
        path: '/ai/tools',
        element: <AIToolsPage />,
      },
      {
        path: '/ai/analytics',
        element: <AIAnalyticsPage />,
      },
      {
        path: '/ai/anomaly-detection',
        element: <AnomalyDetectionPage />,
      },
      {
        path: '/ai/recommendations',
        element: <RecommendationsPage />,
      },
      {
        path: '/ai',
        element: <AIAssistantChatPage />,
      },
      {
        path: '/admin/*',
        element: <PlaceholderPage title="Administration" module="Administration" />,
      },

      // Catch-all
      { path: '*', element: <Navigate to="/" replace /> },
    ],
  },
]);
