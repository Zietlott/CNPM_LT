<?php
require_once __DIR__ . '/../../../backend/helpers/auth.php';

if (!isMember()) {
    header('Location: ../auth/login.php');
    exit;
}

$pageTitle = $topbarTitle = 'Thanh toán PT';
$sidebarRole = 'member';
$activeNav = 'pt-payments';
$extraCss = ['../../assets/css/member-booking.css'];
include __DIR__ . '/../../layouts/head.php';
?>
<body class="dashboard-page">
<div class="dashboard-layout">
    <?php include __DIR__ . '/../../layouts/sidebar.php'; ?>
    <div class="main-area">
        <?php include __DIR__ . '/../../layouts/topbar.php'; ?>
        <main class="dashboard-content">
            <header class="fz-card fz-page-header fz-page-header--panel">
                <div>
                    <h2 class="fz-page-header__title">Lịch sử thanh toán và hoàn tiền PT</h2>
                    <p class="fz-page-header__subtitle">Tra cứu giao dịch đặt lịch với huấn luyện viên.</p>
                </div>
            </header>
            <form id="paymentFilters" class="fz-card booking-payments__filters" novalidate>
                <div>
                    <label class="form-label" for="paymentStatus">Thanh toán</label>
                    <select class="form-select" id="paymentStatus" name="payment">
                        <option value="">Tất cả trạng thái</option>
                        <option value="Success">Thành công</option>
                        <option value="Pending">Đang xử lý</option>
                        <option value="Failed">Thất bại</option>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="refundStatus">Hoàn tiền</label>
                    <select class="form-select" id="refundStatus" name="refund">
                        <option value="">Tất cả trạng thái</option>
                        <option value="none">Chưa có hoàn tiền</option>
                        <option value="Success">Thành công</option>
                        <option value="Pending">Đang xử lý</option>
                        <option value="Failed">Thất bại</option>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="paymentFrom">Từ ngày</label>
                    <input class="form-control" id="paymentFrom" type="date" name="from">
                </div>
                <div>
                    <label class="form-label" for="paymentTo">Đến ngày</label>
                    <input class="form-control" id="paymentTo" type="date" name="to">
                </div>
                <div class="booking-payments__actions">
                    <button class="fz-btn fz-btn--primary" type="submit">Lọc giao dịch</button>
                    <button class="fz-btn fz-btn--secondary" type="reset">Xóa bộ lọc</button>
                </div>
            </form>
            <section class="fz-card booking-payments" aria-label="Danh sách giao dịch PT">
                <div id="bookingPaymentHistory" class="booking-payments__body" aria-live="polite">
                    <p class="booking-payments__notice">Đang tải giao dịch…</p>
                </div>
                <nav id="bookingPaymentPager" class="fz-table-pager" aria-label="Phân trang thanh toán PT"></nav>
            </section>
        </main>
        <?php include __DIR__ . '/../../layouts/footer.php'; ?>
    </div>
</div>
<div id="sidebarOverlay" class="sidebar-overlay"></div>
<script src="<?= fitzoneAssetUrl('../../assets/js/api-client.js') ?>"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/components.js') ?>"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/dashboard.js') ?>"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/member-pt-payments.js') ?>"></script>
</body>
</html>
