<?php
require_once __DIR__ . '/../../layouts/admin-sections.php';
require_once __DIR__ . '/../../../backend/services/NotificationService.php';
if (!isLoggedIn()) { header('Location: ../auth/login.php'); exit; }
if (!isset($section)) {
    $requested = $_GET['section'] ?? null;
    if ($requested === null) {
        $available = array_filter(array_keys(FITZONE_OPERATION_PAGES), 'canViewOperationPage');
        $requested = reset($available);
    }
    $route = is_string($requested) ? (FITZONE_OPERATION_PAGES[$requested][1] ?? null) : null;
    if ($requested === 'trainer-accounts' && hasStaffPermission('PT_MANAGE')) {
        $route = 'trainers.php';
    } elseif ($requested === 'reports' && isAdmin()) {
        $route = 'earnings.php';
    }
    if ($route !== null) {
        $query = $_GET;
        unset($query['section']);
        header('Location: ' . $route . ($query ? '?' . http_build_query($query) : ''));
        exit;
    }
}
if (!isset($section) || !canViewOperationPage($section)) {
    http_response_code(403);
    exit('Bạn không có quyền truy cập mục này.');
}
$sectionTitle = FITZONE_OPERATION_PAGES[$section][0];
$canManagePlans = $section === 'plans' && hasStaffPermission('PLAN_MANAGE');
$pageTitle = $topbarTitle = $sectionTitle;
if ($section === 'overview') $pageDescription = 'Thống kê gói hội viên, lịch tập và giao dịch theo ngày tạo.';
$activeNav = $section;
$sidebarRole = isAdmin() ? 'admin' : 'staff';
$csrfToken = getCsrfToken();
$extraCss = ['../../assets/css/booking.css', '../../assets/css/admin-saas.css?v=' . substr(hash_file('sha256', __DIR__ . '/../../assets/css/admin-saas.css'), 0, 12)];
include __DIR__ . '/../../layouts/head.php';
?>
<body class="dashboard-page">
<div class="dashboard-layout">
    <?php include __DIR__ . '/../../layouts/sidebar.php'; ?>
    <div class="main-area">
        <?php include __DIR__ . '/../../layouts/topbar.php'; ?>
        <main class="dashboard-content">
            <?php include __DIR__ . '/../../layouts/admin-page-intro.php'; ?>
            <section class="fz-card" id="operations" data-section="<?= e($section) ?>" data-manage-memberships="<?= hasStaffPermission('MEMBERSHIP_MANAGE') ? '1' : '0' ?>" data-csrf="<?= e($csrfToken) ?>">
                <div class="operations-section-header">
                    <h2 class="card-box-title"><?= e(match ($section) {
                        'notifications' => 'Thông báo đã gửi',
                        'accounts' => 'Danh sách tài khoản',
                        default => $sectionTitle,
                    }) ?></h2>
                    <?php if ($canManagePlans): ?>
                        <button type="button" class="fz-btn fz-btn--primary" data-bs-toggle="modal" data-bs-target="#planFormModal">
                            <span aria-hidden="true">+</span> Thêm gói tập
                        </button>
                    <?php elseif ($section === 'accounts'): ?>
                        <button type="button" class="fz-btn fz-btn--primary" data-bs-toggle="modal" data-bs-target="#staffCreateModal">
                            <span aria-hidden="true">+</span> Thêm nhân viên
                        </button>
                    <?php elseif ($section === 'notifications'): ?>
                        <button type="button" class="fz-btn fz-btn--primary" data-bs-toggle="modal" data-bs-target="#notificationModal">
                            <span aria-hidden="true">+</span> Soạn thông báo
                        </button>
                    <?php endif; ?>
                </div>
                <p id="operationsFeedback" class="operations-feedback" role="status" aria-live="polite"></p>
                <?php if ($section === 'notifications'): ?>
                    <div>
                        <form novalidate data-filters class="operations-notification-filters">
                            <label>Loại thông báo
                                <select name="type" class="fz-form-control">
                                    <option value="">Tất cả loại</option>
                                    <?php foreach (NotificationService::TYPE_LABELS as $type => $label): ?>
                                        <option value="<?= e($type) ?>"><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>Từ ngày<input name="from" type="date" class="fz-form-control"></label>
                            <label>Đến ngày<input name="to" type="date" class="fz-form-control"></label>
                            <div class="operations-filter-actions">
                                <button type="submit" class="fz-btn fz-btn--primary"><span class="fz-search-icon" aria-hidden="true"></span> Lọc</button>
                                <button type="button" class="fz-btn fz-btn--secondary" data-clear-filters>Xóa lọc</button>
                            </div>
                            <div data-form-errors></div>
                        </form>
                    </div>
                <?php elseif (in_array($section, ['payments', 'overview'], true)): ?>
                    <form novalidate data-filters class="operations-filter-form">
                        <label>Từ ngày tạo<input name="from" type="date" class="fz-form-control"></label>
                        <label>Đến ngày tạo<input name="to" type="date" class="fz-form-control"></label>
                        <?php if ($section === 'payments'): ?>
                        <label>Loại giao dịch<select name="type" class="fz-form-control">
                            <option value="">Tất cả</option><option value="membership">Gói hội viên</option><option value="booking">Đặt lịch PT</option>
                        </select></label>
                        <label>Email hội viên<input name="email" type="email" class="fz-form-control" placeholder="hoivien@example.com"></label>
                        <?php endif; ?>
                        <div class="operations-filter-actions">
                            <button type="submit" class="fz-btn fz-btn--primary"><span class="fz-search-icon" aria-hidden="true"></span> Lọc</button>
                            <button type="button" class="fz-btn fz-btn--secondary" data-clear-filters>Xóa lọc</button>
                        </div>
                        <div data-form-errors></div>
                    </form>
                <?php endif; ?>
                <div class="saas-table-wrap saas-table-scroll" role="region" aria-label="<?= e($sectionTitle) ?>" tabindex="0">
                    <table class="saas-table operations-table"></table>
                </div>
                <nav id="operationsPager" class="fz-table-pager" aria-label="Phân trang <?= e($sectionTitle) ?>"></nav>
            </section>
        </main>
        <?php include __DIR__ . '/../../layouts/footer.php'; ?>
    </div>
</div>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<?php if ($canManagePlans): ?>
    <div class="modal admin-form-modal" id="planFormModal" tabindex="-1" aria-labelledby="planFormModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <form novalidate id="planForm" class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title" id="planFormModalLabel">Thêm gói tập</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body" data-form-errors>
                    <input name="plan_id" type="hidden" value="">
                    <div>
                        <label class="saas-form-label" for="planName">Tên gói <span class="admin-form-required" aria-hidden="true">*</span></label>
                        <input class="saas-form-control" id="planName" name="name" placeholder="Gói 1 tháng" maxlength="100" required>
                    </div>
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="saas-form-label" for="planPrice">Giá (₫) <span class="admin-form-required" aria-hidden="true">*</span></label>
                            <input class="saas-form-control" id="planPrice" name="price" type="number" placeholder="500000" min="0" step=".01" required>
                        </div>
                        <div class="col-6">
                            <label class="saas-form-label" for="planDuration">Thời hạn (ngày) <span class="admin-form-required" aria-hidden="true">*</span></label>
                            <input class="saas-form-control" id="planDuration" name="duration_days" type="number" placeholder="30" min="1" required>
                        </div>
                    </div>
                    <div>
                        <label class="saas-form-label" for="planDescription">Mô tả</label>
                        <textarea class="saas-form-control" id="planDescription" name="description" rows="3" maxlength="1000"
                            placeholder="Ví dụ: Tập tự do trong 30 ngày."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="fz-btn fz-btn--secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="fz-btn fz-btn--primary">Tạo gói tập</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
<?php if ($section === 'notifications'): ?>
    <div class="modal admin-form-modal operations-account-modal" id="notificationModal" tabindex="-1" aria-labelledby="notificationModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <form novalidate id="notificationComposer" class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title" id="notificationModalTitle">Soạn thông báo</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body operations-account-fields">
                    <input name="notification_id" type="hidden" value="0">
                    <div>
                        <label for="notificationRecipient" class="saas-form-label">Email người nhận <span class="admin-form-required" aria-hidden="true">*</span></label>
                        <input id="notificationRecipient" name="email" class="saas-form-control" type="email" placeholder="hoivien@example.com" required>
                    </div>
                    <div>
                        <label for="notificationType" class="saas-form-label">Loại thông báo <span class="admin-form-required" aria-hidden="true">*</span></label>
                        <select id="notificationType" name="type" class="form-select" required>
                            <?php foreach (NotificationService::TYPE_LABELS as $type => $label): ?>
                                <option value="<?= e($type) ?>"<?= $type === 'System' ? ' selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="operations-composer-wide">
                        <label for="notificationTitle" class="saas-form-label">Tiêu đề <span class="admin-form-required" aria-hidden="true">*</span></label>
                        <input id="notificationTitle" name="title" class="saas-form-control" placeholder="Ví dụ: Cập nhật giờ mở cửa" maxlength="150" required>
                    </div>
                    <div class="operations-composer-wide">
                        <label for="notificationContent" class="saas-form-label">Nội dung <span class="admin-form-required" aria-hidden="true">*</span></label>
                        <textarea id="notificationContent" name="content" class="saas-form-control" rows="3" placeholder="Ví dụ: Phòng tập mở cửa từ 7 giờ vào Chủ nhật." maxlength="500" required></textarea>
                    </div>
                    <div class="operations-composer-wide" data-form-errors></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="fz-btn fz-btn--secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="fz-btn fz-btn--primary">Gửi thông báo</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
<?php if ($section === 'accounts') include __DIR__ . '/../../layouts/internal-account-modals.php'; ?>
<?php if ($canManagePlans || in_array($section, ['accounts', 'notifications'], true)): ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<?php endif; ?>
<?php include __DIR__ . '/../../layouts/booking-confirmation.php'; ?>
<script src="../../assets/js/dashboard.js"></script>
<script src="../../assets/js/api-client.js?v=<?= substr(hash_file('sha256', __DIR__ . '/../../assets/js/api-client.js'), 0, 12) ?>"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/components.js') ?>"></script>
<script src="../../assets/js/booking-confirmation.js"></script>
<script src="../../assets/js/admin-operations.js?v=<?= substr(hash_file('sha256', __DIR__ . '/../../assets/js/admin-operations.js'), 0, 12) ?>"></script>
</body>
</html>
