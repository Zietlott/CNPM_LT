<?php
/**
 * SHARED SIDEBAR LAYOUT COMPONENT - MODERN SAAS DESIGN
 * FitZone - Fitness Center Membership & PT Booking App
 */

$sidebarRole  = $sidebarRole  ?? ($_SESSION['role'] ?? 'member');
$activeNav    = $activeNav    ?? '';
$csrfToken    = $csrfToken    ?? getCsrfToken();
$userName     = $_SESSION['full_name'] ?? 'Người dùng';
$userNameParts = preg_split('/\s+/u', trim($userName), -1, PREG_SPLIT_NO_EMPTY);
$userInitials = mb_strtoupper(implode('', array_map(
    static fn(string $part): string => mb_substr($part, 0, 1, 'UTF-8'),
    array_slice($userNameParts ?: ['Fit', 'Zone'], -2)
)), 'UTF-8');

// ---- Cấu hình menu theo role ----

$menus = [
    'member' => [
        'label' => 'MENU CHÍNH',
        'brand' => ['href' => '../member/dashboard.php'],
        'items' => [
            ['key' => 'dashboard',   'label' => 'Trang chủ',          'href' => '../member/dashboard.php'],
            ['key' => 'membership', 'label' => 'Gói hội viên', 'children' => [
                ['key' => 'membership-plans', 'label' => 'Chọn gói tập', 'href' => '../member/membership.php'],
                ['key' => 'membership-mine', 'label' => 'Gói của tôi', 'href' => '../member/my-membership.php'],
                ['key' => 'membership-transactions', 'label' => 'Lịch sử giao dịch', 'href' => '../member/membership-transactions.php'],
            ]],
            ['key' => 'trainers', 'label' => 'Huấn luyện viên', 'href' => '../trainer/trainer.php'],
            ['key' => 'my-bookings', 'label' => 'Lịch tập của tôi',    'href' => '../member/my-bookings.php'],
            ['key' => 'profile',     'label' => 'Thông tin cá nhân',   'href' => '../trainer/profile.php'],
        ],
        'logout_href' => '../auth/logout.php',
    ],
    'trainer' => [
        'label' => 'HUẤN LUYỆN VIÊN',
        'brand' => ['href' => '../trainer/pt-bookings.php'],
        'items' => [
            ['key' => 'pt-bookings', 'label' => 'Booking & Lịch tập',   'href' => '../trainer/pt-bookings.php'],
            ['key' => 'earnings',    'label' => 'Thu nhập của tôi',     'href' => '../trainer/earnings.php'],
            ['key' => 'profile',     'label' => 'Thông tin cá nhân',   'href' => '../trainer/profile.php'],
        ],
        'logout_href' => '../auth/logout.php',
    ],
    'admin' => [
        'label' => 'MENU CHÍNH',
        'brand' => ['href' => '../admin/bookings.php'],
        'items' => [
            ['key' => 'bookings',    'label' => 'Quản lý booking',     'href' => '../admin/bookings.php'],
            ['key' => 'operations',  'label' => 'Quản trị nghiệp vụ', 'href' => '../admin/operations.php'],
            ['key' => 'members',     'label' => 'Quản lý hội viên',    'href' => '../admin/members.php'],
            ['key' => 'trainers-ad', 'label' => 'Quản lý Huấn luyện viên', 'href' => '../admin/trainers.php'],
            ['key' => 'earnings',    'label' => 'Doanh thu & Thu nhập', 'href' => '../admin/earnings.php'],
            ['key' => 'profile',     'label' => 'Thông tin tài khoản', 'href' => '../trainer/profile.php'],
        ],
        'logout_href' => '../auth/logout.php',
    ],
    'staff' => [
        'label' => 'NHÂN VIÊN VẬN HÀNH',
        'brand' => ['href' => '../admin/bookings.php'],
        'items' => [
            ['key' => 'bookings',    'label' => 'Quản lý booking',     'href' => '../admin/bookings.php'],
            ['key' => 'operations',  'label' => 'Quản trị nghiệp vụ', 'href' => '../admin/operations.php'],
            ['key' => 'profile',     'label' => 'Thông tin tài khoản', 'href' => '../trainer/profile.php'],
        ],
        'logout_href' => '../auth/logout.php',
    ],
];

$menu      = $menus[$sidebarRole] ?? $menus['member'];
$brandHref = $brandHref ?? $menu['brand']['href'];

if (!function_exists('e')) {
    function e(string $str): string {
        return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('renderSidebarSvg')) {
    function renderSidebarSvg(string $key): string {
        $key = match ($key) {
            'operations' => 'dashboard',
            default => $key,
        };
        return match ($key) {
            'dashboard' => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>',
            'membership' => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>',
            'trainers', 'trainers-ad' => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m6.5 6.5 11 11"/><path d="m21 21-1-1"/><path d="m3 3 1 1"/><path d="m18 22 4-4"/><path d="m2 6 4-4"/><path d="m3 10 7-7"/><path d="m14 21 7-7"/></svg>',
            'my-bookings', 'bookings', 'pt-bookings' => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/><path d="m9 16 2 2 4-4"/></svg>',
            'members' => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
            'earnings' => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="12" x2="12" y1="2" y2="22"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>',
            'profile' => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
            default => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/></svg>'
        };
    }
}
?>

<aside class="sidebar" id="sidebar" aria-label="Menu điều hướng">

    <a href="<?= e($brandHref) ?>" class="brand" aria-label="FitZone - Trang chủ">
        <?php include __DIR__ . '/brand.php'; ?>
    </a>

    <p class="menu-label"><?= e($menu['label']) ?></p>

    <nav class="sidebar-nav" aria-label="Điều hướng chính">
        <?php foreach ($menu['items'] as $item): ?>
            <?php if (isset($item['children'])): ?>
                <?php $groupActive = in_array($activeNav, array_column($item['children'], 'key'), true)
                    || ($item['key'] === 'membership' && $activeNav === 'membership-checkout'); ?>
                <details class="sidebar-group"<?= $groupActive ? ' open' : '' ?>>
                    <summary class="nav-item<?= $groupActive ? ' group-active' : '' ?>">
                        <span class="nav-icon" aria-hidden="true"><?= renderSidebarSvg($item['key']) ?></span>
                        <span><?= e($item['label']) ?></span>
                        <span class="sidebar-chevron" aria-hidden="true"></span>
                    </summary>
                    <div class="sidebar-group-links">
                        <?php foreach ($item['children'] as $child): ?>
                            <?php $current = $activeNav === $child['key']; ?>
                            <a href="<?= e($child['href']) ?>" class="nav-item<?= $current ? ' active' : '' ?>"
                               <?= $current ? 'aria-current="page"' : '' ?>><?= e($child['label']) ?></a>
                        <?php endforeach; ?>
                    </div>
                </details>
                <?php continue; ?>
            <?php endif; ?>
            <a href="<?= e($item['href']) ?>"
               class="nav-item<?= ($activeNav === $item['key']) ? ' active' : '' ?>"
               <?= ($activeNav === $item['key']) ? 'aria-current="page"' : '' ?>>
                <span class="nav-icon" aria-hidden="true"><?= renderSidebarSvg($item['key']) ?></span>
                <span><?= e($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-bottom">
        <a class="user-mini-card" href="../trainer/profile.php">
            <div class="user-mini-avatar" aria-hidden="true"><?= e($userInitials) ?></div>
            <div class="user-mini-info">
                <div class="user-mini-name" title="<?= e($userName) ?>"><?= e($userName) ?></div>
                <div class="user-mini-role"><?= match ($sidebarRole) { 'admin' => 'Quản trị viên', 'staff' => 'Nhân viên', 'trainer' => 'Huấn luyện viên', default => 'Hội viên' } ?></div>
            </div>
        </a>

        <form novalidate action="<?= e($menu['logout_href']) ?>" method="POST" style="margin:0">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <button type="submit" class="nav-item logout-link">
                <span class="nav-icon" aria-hidden="true" style="color:inherit;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg>
                </span>
                <span>Đăng xuất</span>
            </button>
        </form>
    </div>

</aside>
