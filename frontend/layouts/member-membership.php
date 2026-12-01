<?php

require_once __DIR__ . '/../../backend/helpers/auth.php';

if (!isMember()) {
    header('Location: ../auth/login.php');
    exit;
}

$membershipPages = [
    'plans' => ['Chọn gói tập', 'So sánh thời hạn và chi phí trước khi đăng ký.'],
    'mine' => ['Gói của tôi', 'Xem thời hạn gói đang dùng và các lượt đăng ký trước đây.'],
    'checkout' => ['Thanh toán', 'Hoàn tất thanh toán mô phỏng để kích hoạt gói tập.'],
    'transactions' => ['Lịch sử giao dịch', 'Tra cứu số tiền và trạng thái các giao dịch gói tập.'],
];
$sidebarRole = 'member';
$activeNav = 'membership-' . $membershipPage;
[$pageTitle, $pageDescription] = $membershipPages[$membershipPage];
$topbarTitle = $pageTitle;
$showTopbarTitle = false;
$assetRoot = __DIR__ . '/../assets';
$membershipCss = '../../assets/css/membership.css?v=' . substr(hash_file('sha256', $assetRoot . '/css/membership.css'), 0, 12);
$membershipScript = '../../assets/js/member-membership.js?v=' . substr(hash_file('sha256', $assetRoot . '/js/member-membership.js'), 0, 12);
$extraCss = [$membershipCss, '../../assets/css/booking.css'];
include __DIR__ . '/head.php';
?>
<body class="dashboard-page">
<div class="dashboard-layout">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div class="main-area">
        <?php include __DIR__ . '/topbar.php'; ?>
        <main class="dashboard-content membership-layout" id="membershipPage"
              data-page="<?= e($membershipPage) ?>" data-csrf="<?= e(getCsrfToken()) ?>">
            <header class="fz-card fz-page-header fz-page-header--panel">
                <div>
                    <h1 class="fz-page-header__title"><?= e($pageTitle) ?></h1>
                    <p class="fz-page-header__subtitle"><?= e($pageDescription) ?></p>
                </div>
                <?php if ($membershipPage === 'mine'): ?>
                    <a class="fz-btn fz-btn--primary" href="membership.php">Xem gói tập</a>
                <?php elseif ($membershipPage === 'checkout'): ?>
                    <a class="fz-btn fz-btn--primary" href="membership-transactions.php">Xem giao dịch</a>
                <?php elseif ($membershipPage === 'transactions'): ?>
                    <a class="fz-btn fz-btn--primary" href="my-membership.php">Gói của tôi</a>
                <?php endif; ?>
            </header>

            <p id="membershipFeedback" class="membership-feedback" role="status"></p>

            <?php if ($membershipPage === 'plans'): ?>
                <section class="membership-catalog" aria-label="Gói đang mở bán">
                    <p id="planContext" class="membership-context"></p>
                    <div id="membershipGrid" class="membership-grid"><p class="membership-empty">Đang tải gói tập…</p></div>
                </section>
            <?php elseif ($membershipPage === 'mine'): ?>
                <section class="fz-card membership-surface membership-mine-panel">
                    <h2 class="membership-section-title">Gói đang sử dụng</h2>
                    <div id="currentMembership"><p class="membership-empty">Đang tải gói hiện tại…</p></div>
                </section>
                <section class="fz-card membership-surface membership-mine-panel">
                    <h2 class="membership-section-title">Lịch sử gói tập</h2>
                    <div id="membershipHistory" class="membership-list"><p>Đang tải lịch sử…</p></div>
                </section>
            <?php elseif ($membershipPage === 'checkout'): ?>
                <section aria-label="Gói chờ thanh toán">
                    <div id="membershipCheckout" class="membership-checkout-list"><p class="membership-empty">Đang tải yêu cầu thanh toán…</p></div>
                </section>
            <?php else: ?>
                <section class="fz-card membership-surface membership-transactions">
                    <h2 class="membership-section-title">Giao dịch gói tập</h2>
                    <div class="membership-transaction-head" aria-hidden="true">
                        <span>Giao dịch</span><span>Gói tập</span><span>Số tiền</span><span>Trạng thái</span>
                    </div>
                    <ul id="paymentHistory" class="membership-transaction-list" aria-live="polite">
                        <li class="membership-empty">Đang tải giao dịch…</li>
                    </ul>
                </section>
            <?php endif; ?>
        </main>
    </div>
</div>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<?php if ($membershipPage === 'mine') include __DIR__ . '/booking-confirmation.php'; ?>
<script src="../../assets/js/api-client.js"></script>
<script src="../../assets/js/dashboard.js"></script>
<?php if ($membershipPage === 'mine'): ?>
<script src="../../assets/js/booking-confirmation.js"></script>
<?php endif; ?>
<script src="<?= e($membershipScript) ?>"></script>
</body>
</html>
