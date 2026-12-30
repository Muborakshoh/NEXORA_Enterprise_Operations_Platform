/**
 * Application Routes
 * 
 * Defines all routes for the NEXORA platform.
 * Uses ProtectedRoute for authentication and authorization.
 */

import type { ReactElement } from 'react';
import { createBrowserRouter, Navigate, type RouteObject } from 'react-router-dom';
import { ErrorPage } from '../../pages/ErrorPage';
import { AppLayout } from '../../layouts/AppLayout';
import { DashboardPage } from '../../pages/DashboardPage';
import { LoginPage } from '../../pages/LoginPage';
import { RegisterPage } from '../../pages/RegisterPage';
import { SecurityEventsPage } from '../../pages/security/SecurityEventsPage';
import { AuditPage } from '../../pages/security/AuditPage';
import { SessionsPage } from '../../pages/security/SessionsPage';
import { SuspiciousActivityPage } from '../../pages/security/SuspiciousActivityPage';
import { DashboardsPage } from '../../pages/analytics/DashboardsPage';
import { DashboardViewPage } from '../../pages/analytics/DashboardViewPage';
import { ReportsPage } from '../../pages/analytics/ReportsPage';
import { ExportsPage } from '../../pages/analytics/ExportsPage';
import { AggregationsPage } from '../../pages/analytics/AggregationsPage';
import { AIAssistantChatPage } from '../../pages/ai/AIAssistantChatPage';
import { AIAssistantsPage } from '../../pages/ai/AIAssistantsPage';
import { AIToolsPage } from '../../pages/ai/AIToolsPage';
import { AIAnalyticsPage } from '../../pages/ai/AIAnalyticsPage';
import { AnomalyDetectionPage } from '../../pages/ai/AnomalyDetectionPage';
import { RecommendationsPage } from '../../pages/ai/RecommendationsPage';
import { AcceptInvitationPage } from '../../pages/AcceptInvitationPage';
import { ProfilePage } from '../../pages/account/ProfilePage';
import { InvitationsPage } from '../../pages/admin/InvitationsPage';
import { MembersPage } from '../../pages/admin/MembersPage';
import { CustomersPage, DealsPage, LeadsPage } from '../../pages/crm';
import { AccountsPage, CategoriesPage, InvoicesPage, PaymentsPage, TransactionsPage } from '../../pages/finance';
import { AlertsPage, ServersPage, ServicesPage } from '../../pages/infrastructure';
import { MovementsPage, ProductCategoriesPage, ProductsPage, StockPage, SuppliersPage, WarehousesPage } from '../../pages/inventory';
import { AIProvider } from '../providers/AIProvider';
import { AnalyticsProvider } from '../providers/AnalyticsProvider';
import { SecurityProvider } from '../providers/SecurityProvider';
import { GuestRoute, ProtectedRoute, RequirePermission } from '../../shared/components/ProtectedRoute';

/** Pages of one module; its bare address leads to the first one. */
function section(base: string, pages: Record<string, ReactElement>): RouteObject[] {
  return [
    ...Object.entries(pages).map(([name, element]) => ({ path: `${base}/${name}`, element })),
    { path: `${base}/*`, element: <Navigate to={`${base}/${Object.keys(pages)[0]}`} replace /> },
  ];
}

const routes: RouteObject[] = [
  { path: '/login', element: <GuestRoute><LoginPage /></GuestRoute> },
  { path: '/register', element: <GuestRoute><RegisterPage /></GuestRoute> },
  { path: '/accept-invitation', element: <AcceptInvitationPage /> },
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
    // An error in one page keeps the menu.
    children: [{ errorElement: <ErrorPage />, children: [
      // Own account: every role
      { path: '/', element: <DashboardPage /> },
      { path: '/profile', element: <ProfilePage /> },
      { path: '/security/sessions', element: <SessionsPage /> },
      {
        element: <RequirePermission permission="security.view" />,
        children: [
          { path: '/security/events', element: <SecurityEventsPage /> },
          { path: '/security/suspicious', element: <SuspiciousActivityPage /> },
        ],
      },
      {
        element: <RequirePermission permission="audit.view" />,
        children: [
          { path: '/security/audit', element: <AuditPage /> },
        ],
      },
      {
        element: <RequirePermission permission="crm.view" />,
        children: section('/crm', {
          customers: <CustomersPage />,
          leads: <LeadsPage />,
          deals: <DealsPage />,
        }),
      },
      {
        element: <RequirePermission permission="finance.view" />,
        children: section('/finance', {
          invoices: <InvoicesPage />,
          payments: <PaymentsPage />,
          transactions: <TransactionsPage />,
          accounts: <AccountsPage />,
          categories: <CategoriesPage />,
        }),
      },
      {
        element: <RequirePermission permission="inventory.view" />,
        children: section('/inventory', {
          products: <ProductsPage />,
          stock: <StockPage />,
          movements: <MovementsPage />,
          warehouses: <WarehousesPage />,
          suppliers: <SuppliersPage />,
          categories: <ProductCategoriesPage />,
        }),
      },
      {
        element: <RequirePermission permission="infrastructure.view" />,
        children: section('/infrastructure', {
          servers: <ServersPage />,
          services: <ServicesPage />,
          alerts: <AlertsPage />,
        }),
      },
      {
        element: <RequirePermission permission="analytics.view" />,
        children: [
          { path: '/analytics/dashboards', element: <DashboardsPage /> },
          { path: '/analytics/dashboards/:id', element: <DashboardViewPage /> },
          { path: '/analytics/reports', element: <ReportsPage /> },
          { path: '/analytics/exports', element: <ExportsPage /> },
          { path: '/analytics/aggregations', element: <AggregationsPage /> },
          { path: '/analytics', element: <Navigate to="/analytics/dashboards" replace /> },
        ],
      },
      {
        element: <RequirePermission permission="ai.view" />,
        children: [
          { path: '/ai/assistants', element: <AIAssistantsPage /> },
          { path: '/ai/tools', element: <AIToolsPage /> },
          { path: '/ai/analytics', element: <AIAnalyticsPage /> },
          { path: '/ai/anomaly-detection', element: <AnomalyDetectionPage /> },
          { path: '/ai/recommendations', element: <RecommendationsPage /> },
        ],
      },
      {
        element: <RequirePermission permission="ai.use" />,
        children: [
          { path: '/ai/assistant', element: <AIAssistantChatPage /> },
          { path: '/ai', element: <AIAssistantChatPage /> },
        ],
      },
      {
        element: <RequirePermission permission="members.manage" />,
        children: [
          { path: '/admin/invitations', element: <InvitationsPage /> },
        ],
      },
      {
        element: <RequirePermission permission="members.view" />,
        children: section('/admin', { members: <MembersPage /> }),
      },

      // Catch-all
      { path: '*', element: <Navigate to="/" replace /> },
    ] }],
  },
];

export const router = createBrowserRouter([{ errorElement: <ErrorPage />, children: routes }]);
