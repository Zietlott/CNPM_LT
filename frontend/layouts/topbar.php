<?php
/**
 * SHARED TOPBAR LAYOUT COMPONENT - MODERN SAAS DESIGN
 * FitZone - Fitness Center Membership & PT Booking App
 */

$topbarLabel = $topbarLabel ?? 'FITZONE';
$topbarTitle = $topbarTitle ?? 'Dashboard';
$sidebarRole = $sidebarRole ?? ($_SESSION['role'] ?? 'member');

$roleLabels = [
    'member'  => 'Hội viên',
    'trainer' => 'Huấn luyện viên',
    'admin'   => 'Quản trị viên',
    'staff'   => 'Nhân viên',
];

$avatarInitials = [
    'member'  => 'HV',
    'trainer' => 'PT',
    'admin'   => 'AD',
    'staff'   => 'ST',
];

$userRoleLabel = $roleLabels[$sidebarRole]   ?? 'Người dùng';
$avatarText    = $userInitials ?? $avatarInitials[$sidebarRole] ?? 'FZ';
$displayName   = $_SESSION['full_name'] ?? $userRoleLabel;
?>

<header class="topbar">

    <button
        type="button"
        class="menu-toggle"
        id="menuToggle"
        aria-label="Mở menu điều hướng"
        aria-controls="sidebar"
        aria-expanded="false"
    ><span class="fitzone-menu-icon" aria-hidden="true"></span></button>

    <a class="topbar-mobile-brand" href="<?= e($brandHref) ?>">
        <?php include __DIR__ . '/brand.php'; ?>
    </a>

    <div class="topbar-title topbar-left">
        <div class="topbar-breadcrumbs">
            <span>FitZone</span>
            <span class="sep">/</span>
            <span><?= htmlspecialchars($userRoleLabel, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="sep">/</span>
            <span class="current"><?= htmlspecialchars($topbarTitle, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <?php if ($showTopbarTitle ?? true): ?>
            <h1 class="topbar-title-text"><?= htmlspecialchars($topbarTitle, ENT_QUOTES, 'UTF-8') ?></h1>
        <?php endif; ?>
    </div>

    <div class="topbar-right">

        <!-- Notification Dropdown -->
        <div class="topbar-actions">
            <button type="button" class="btn-notification" id="btnNotification" title="Thông báo" aria-label="Thông báo" aria-expanded="false" aria-controls="notifDropdown">
                <svg class="fitzone-bell-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 8a6 6 0 0 0-12 0c0 5-2 6.5-3 8h18c-1-1.5-3-3-3-8M10 20a2 2 0 0 0 4 0"/>
                </svg>
                <span id="notifBadge" class="notification-count" style="display:none">0</span>
            </button>
            <div id="notifDropdown" class="notification-panel" style="display:none">
                <div class="notification-heading">
                    <strong>Thông báo</strong>
                    <button type="button" id="btnMarkAllRead">Đã đọc tất cả</button>
                </div>
                <div id="notifList" class="notification-list">
                    <p class="notification-empty">Đang tải…</p>
                </div>
            </div>
        </div>
        <script src="<?= fitzoneAssetUrl('../../assets/js/notifications.js') ?>" defer></script>

        <!-- User Profile Pill (Both new & legacy classes) -->
        <a class="user-profile-badge user-info text-decoration-none" href="../trainer/profile.php" aria-label="Thông tin cá nhân của <?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?>"<?= ($activeNav ?? '') === 'profile' ? ' aria-current="page"' : '' ?>>
            <div class="user-profile-avatar user-avatar" aria-hidden="true"><?= htmlspecialchars($avatarText, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="user-profile-info user-text">
                <strong class="user-profile-name"><?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></strong>
                <span class="user-profile-role"><?= htmlspecialchars($userRoleLabel, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </a>
    </div>

</header>
