<?php

require_once __DIR__ . '/../../backend/helpers/permissions.php';

const FITZONE_OPERATION_PAGES = [
    'plans' => ['Danh mục gói tập', 'plans.php', 'PLAN_VIEW'],
    'memberships' => ['Gói của hội viên', 'memberships.php', 'MEMBERSHIP_MANAGE'],
    'payments' => ['Lịch sử thanh toán', 'payments.php', 'PAYMENT_VIEW'],
    'overview' => ['Tổng quan nghiệp vụ', 'overview.php', null],
    'notifications' => ['Quản lý thông báo', 'notifications.php', 'NOTIFICATION_MANAGE'],
    'accounts' => ['Tài khoản nội bộ', 'accounts.php', null],
];

function canViewOperationPage(string $section): bool
{
    if (!isset(FITZONE_OPERATION_PAGES[$section])) {
        return false;
    }

    if ($section === 'memberships') return canViewManagedMemberships();
    $permission = FITZONE_OPERATION_PAGES[$section][2];
    return $permission === null ? isAdmin() : hasStaffPermission($permission)
        || ($section === 'plans' && hasStaffPermission('PLAN_MANAGE'));
}
