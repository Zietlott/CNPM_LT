<?php

require_once __DIR__ . '/../../backend/helpers/auth.php';
require_once __DIR__ . '/../../backend/services/PaymentService.php';

if (!isMember()) {
    header('Location: ../auth/login.php');
    exit;
}

$membershipPages = [
    'plans' => ['Chọn gói tập', 'So sánh thời hạn và chi phí trước khi đăng ký.'],
    'mine' => ['Gói của tôi', 'Xem thời hạn gói đang dùng và các lượt đăng ký trước đây.'],
    'checkout' => ['Thanh toán gói hội viên', 'Kiểm tra thông tin gói và chọn phương thức thanh toán.'],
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
                    <a class="fz-btn fz-btn--secondary" href="membership-transactions.php">Lịch sử giao dịch</a>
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
                <dialog id="membershipPlanDialog" class="membership-plan-dialog" aria-labelledby="membershipPlanTitle">
                    <header class="membership-plan-dialog__header">
                        <h2 id="membershipPlanTitle"></h2>
                        <button type="button" class="membership-plan-dialog__close" aria-label="Đóng chi tiết" autofocus>×</button>
                    </header>
                    <div class="membership-plan-dialog__body">
                        <dl class="membership-plan-facts">
                            <div><dt>Giá gói</dt><dd id="membershipPlanPrice"></dd></div>
                            <div><dt>Thời hạn</dt><dd id="membershipPlanDuration"></dd></div>
                        </dl>
                        <section>
                            <h3>Quyền lợi</h3>
                            <p id="membershipPlanBenefits"></p>
                        </section>
                        <dl class="membership-plan-terms">
                            <div><dt>Hiệu lực</dt><dd>Từ ngày thanh toán thành công đến hết ngày hết hạn.</dd></div>
                            <div><dt>Gia hạn</dt><dd>Khi gói hiện tại hết hạn, gói mới bắt đầu vào ngày thanh toán thành công.</dd></div>
                        </dl>
                        <p id="membershipPlanFeedback" class="membership-feedback" role="status"></p>
                    </div>
                    <footer class="membership-plan-dialog__footer">
                        <button type="button" class="fz-btn fz-btn--secondary" data-close-plan>Đóng</button>
                        <button type="button" class="fz-btn fz-btn--primary" id="membershipPlanRegister" hidden>Đăng ký gói</button>
                    </footer>
                </dialog>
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
                    <div id="membershipCheckout" class="membership-checkout-list"
                        data-test-success="<?= e(PaymentService::DEMO_CARD_SUCCESS) ?>"
                        data-test-failure="<?= e(PaymentService::DEMO_CARD_FAILURE) ?>"
                        data-demo-qr="<?= fitzoneAssetUrl('../../assets/images/membership-demo-qr.png') ?>">
                        <p class="fz-card membership-surface membership-empty" role="status">Đang tải yêu cầu thanh toán…</p>
                    </div>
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
                    <nav id="membershipPaymentPager" class="fz-table-pager" aria-label="Phân trang giao dịch gói tập"></nav>
                </section>
            <?php endif; ?>
        </main>
        <?php include __DIR__ . '/footer.php'; ?>
    </div>
</div>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<?php if ($membershipPage === 'mine') include __DIR__ . '/booking-confirmation.php'; ?>
<script src="<?= fitzoneAssetUrl('../../assets/js/api-client.js') ?>"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/components.js') ?>"></script>
<script src="../../assets/js/dashboard.js"></script>
<?php if ($membershipPage === 'mine'): ?>
<script src="../../assets/js/booking-confirmation.js"></script>
<?php endif; ?>
<script src="<?= e($membershipScript) ?>"></script>
</body>
</html>
