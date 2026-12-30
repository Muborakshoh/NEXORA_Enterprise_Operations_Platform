<?php

namespace App\Enums;

/** Registered as gates in AppServiceProvider and checked in routes/api.php. */
enum Permission: string
{
    case CrmView = 'crm.view';
    case CrmManage = 'crm.manage';
    case FinanceView = 'finance.view';
    case FinanceManage = 'finance.manage';
    case InventoryView = 'inventory.view';
    case InventoryManage = 'inventory.manage';
    case InfrastructureView = 'infrastructure.view';
    case InfrastructureManage = 'infrastructure.manage';
    case AnalyticsView = 'analytics.view';
    case AnalyticsManage = 'analytics.manage';
    case AiView = 'ai.view';
    case AiUse = 'ai.use';
    case AiManage = 'ai.manage';
    case SecurityView = 'security.view';
    case SecurityManage = 'security.manage';
    case AuditView = 'audit.view';
    case MembersView = 'members.view';
    case MembersManage = 'members.manage';
}
