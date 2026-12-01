<?php
require_once __DIR__ . '/../../../backend/helpers/permissions.php';
if (!isLoggedIn()) { header('Location: ../auth/login.php'); exit; }
$sections = [
    'plans' => ['Quản lý gói tập', 'PLAN_VIEW'],
    'memberships' => ['Membership hội viên', 'MEMBERSHIP_MANAGE'],
    'payments' => ['Thanh toán và hoàn tiền', 'PAYMENT_VIEW'],
    'reports' => ['Báo cáo tổng quan', 'REPORT_VIEW'],
    'notifications' => ['Quản lý thông báo', 'NOTIFICATION_MANAGE'],
    'accounts' => ['Tài khoản Admin và Staff', null],
    'trainer-accounts' => ['Tài khoản PT', null],
];
$sections = array_filter($sections, static fn(array $item): bool =>
    $item[1] === null ? isAdmin() : hasStaffPermission($item[1])
        || ($item[1] === 'PLAN_VIEW' && hasStaffPermission('PLAN_MANAGE'))
);
$section = $_GET['section'] ?? array_key_first($sections);
if (!is_string($section) || !isset($sections[$section])) {
    http_response_code(403);
    exit('Bạn không có quyền truy cập mục này.');
}
$sectionTitle = $sections[$section][0];
$canManagePlans = $section === 'plans' && hasStaffPermission('PLAN_MANAGE');
$pageTitle = $topbarTitle = 'Quản trị nghiệp vụ';
$pageDescription = 'Điều hướng các mục quản lý gói tập, thanh toán, thông báo và báo cáo theo quyền được cấp.';
$activeNav = 'operations';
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
            <nav class="fz-filter-bar" aria-label="Chức năng quản trị">
                <?php foreach ($sections as $key => [$label]): ?>
                    <a class="fz-btn <?= $key === $section ? 'fz-btn--primary' : 'fz-btn--secondary' ?>"
                       href="?section=<?= e($key) ?>" <?= $key === $section ? 'aria-current="page"' : '' ?>>
                       <?= e($label) ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <section class="fz-card" id="operations" data-section="<?= e($section) ?>" data-csrf="<?= e($csrfToken) ?>">
                <div class="operations-section-header">
                    <h2 class="card-box-title"><?= e($sectionTitle) ?></h2>
                    <?php if ($canManagePlans): ?>
                        <button type="button" class="fz-btn fz-btn--primary" data-bs-toggle="modal" data-bs-target="#planFormModal">
                            Thêm gói tập
                        </button>
                    <?php endif; ?>
                </div>
                <p id="operationsFeedback" class="operations-feedback" role="status" aria-live="polite"></p>
                <?php if ($section === 'reports'): ?>
                    <p class="operations-report-note">Bộ lọc ngày áp dụng cho gói tập, booking và giao dịch theo ngày tạo. Số tài khoản hội viên và PT là tổng toàn hệ thống.</p>
                <?php endif; ?>
                <?php if ($section === 'notifications'): ?>
                    <form novalidate class="row g-2 mb-3">
                        <input name="notification_id" type="hidden" value="0">
                        <label class="col-md-5">Email người nhận<input name="email" class="form-control" type="email" placeholder="hoivien@example.com" required></label>
                        <label class="col-md-7">Tiêu đề<input name="title" class="form-control" placeholder="Ví dụ: Cập nhật giờ mở cửa" maxlength="150" required></label>
                        <label class="col-12">Nội dung<textarea name="content" class="form-control" placeholder="Ví dụ: Phòng tập mở cửa từ 7 giờ vào Chủ nhật này." maxlength="500" required></textarea></label>
                        <div class="col-12"><button class="fz-btn fz-btn--primary">Gửi thông báo</button>
                        <button type="reset" class="fz-btn fz-btn--secondary">Soạn mới</button></div>
                    </form>
                <?php elseif (in_array($section, ['payments', 'reports'], true)): ?>
                    <form novalidate data-filters class="row g-2 mb-3">
                        <label class="col-md-3">Tạo từ ngày<input name="from" type="date" class="form-control"></label>
                        <label class="col-md-3">Tạo đến ngày<input name="to" type="date" class="form-control"></label>
                        <?php if ($section === 'payments'): ?>
                            <label class="col-md-3">Loại giao dịch<select name="type" class="form-select">
                                <option value="">Tất cả</option><option value="membership">Membership</option><option value="booking">Booking</option>
                            </select></label>
                            <label class="col-md-3">Email hội viên<input name="email" type="email" class="form-control" placeholder="hoivien@example.com"></label>
                        <?php endif; ?>
                        <div class="col-12"><button class="fz-btn fz-btn--primary">Lọc</button></div>
                    </form>
                <?php elseif ($section === 'accounts'): ?>
                    <details class="operations-staff-create">
                        <summary>Thêm tài khoản Staff</summary>
                        <form novalidate id="staffAccountForm" class="operations-account-form">
                            <div class="operations-account-fields">
                                <label>Họ và tên<input name="full_name" class="form-control" required maxlength="100"></label>
                                <label>Email đăng nhập<input name="email" type="email" class="form-control" required maxlength="150"></label>
                                <label>Số điện thoại<input name="phone" type="tel" class="form-control" required maxlength="20"></label>
                                <label>Mật khẩu khởi tạo<input name="password" type="password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                            </div>
                            <fieldset class="operations-permissions">
                                <legend>Quyền Booking</legend>
                                <div class="operations-permission-grid">
                                    <label><input type="checkbox" name="can_confirm"> Xác nhận Booking</label>
                                    <label><input type="checkbox" name="can_cancel"> Hủy Booking</label>
                                </div>
                            </fieldset>
                            <div class="operations-account-actions"><button class="fz-btn fz-btn--primary">Tạo tài khoản Staff</button></div>
                        </form>
                    </details>
                    <form novalidate id="accountSettingsForm" class="operations-account-form">
                        <h3>Chỉnh sửa tài khoản</h3>
                        <div class="operations-account-fields">
                            <label>Tài khoản<select name="user_id" class="form-select" required><option value="">Đang tải tài khoản…</option></select></label>
                            <label>Vai trò<select name="role" class="form-select"><option>Staff</option><option>Admin</option></select></label>
                            <label>Trạng thái<select name="status" class="form-select">
                                <option value="Active">Đang hoạt động</option><option value="Locked">Đã khóa</option><option value="Disabled">Đã vô hiệu hóa</option>
                            </select></label>
                            <label>Mật khẩu tạm<input name="temporary_password" class="form-control" type="password" minlength="8" maxlength="72" placeholder="Để trống để giữ mật khẩu hiện tại" autocomplete="new-password"></label>
                        </div>
                        <div class="operations-permission-groups" data-staff-permissions hidden>
                            <?php foreach ([
                                'Quyền Booking' => ['BOOKING_VIEW' => 'Xem Booking', 'BOOKING_CONFIRM' => 'Xác nhận Booking', 'BOOKING_CANCEL' => 'Hủy Booking'],
                                'Quyền nghiệp vụ' => ['MEMBERSHIP_MANAGE' => 'Quản lý gói hội viên', 'PT_MANAGE' => 'Quản lý PT',
                                    'PLAN_VIEW' => 'Xem gói tập', 'PLAN_MANAGE' => 'Quản lý gói tập', 'PAYMENT_VIEW' => 'Xem thanh toán',
                                    'REPORT_VIEW' => 'Xem báo cáo', 'NOTIFICATION_MANAGE' => 'Quản lý thông báo'],
                            ] as $group => $permissions): ?>
                                <fieldset class="operations-permissions">
                                    <legend><?= e($group) ?></legend>
                                    <div class="operations-permission-grid">
                                        <?php foreach ($permissions as $permission => $label): ?>
                                            <label><input type="checkbox" name="permissions" value="<?= e($permission) ?>"> <?= e($label) ?></label>
                                        <?php endforeach; ?>
                                    </div>
                                </fieldset>
                            <?php endforeach; ?>
                        </div>
                        <div class="operations-account-actions"><button class="fz-btn fz-btn--primary">Lưu tài khoản</button></div>
                    </form>
                <?php elseif ($section === 'trainer-accounts'): ?>
                    <p class="operations-account-note">Cấp quyền đăng nhập cho huấn luyện viên đang hoạt động và chưa có tài khoản liên kết.</p>
                    <form novalidate id="trainerAccountForm" class="operations-account-form">
                        <div class="operations-account-fields">
                            <label class="operations-field-wide">Hồ sơ huấn luyện viên
                                <select name="trainer_id" class="form-select" required><option value="">Đang tải hồ sơ…</option></select>
                            </label>
                            <label>Email đăng nhập<input name="email" class="form-control" type="email" autocomplete="email" required maxlength="150"></label>
                            <label>Số điện thoại<input name="phone" class="form-control" type="tel" autocomplete="tel" required maxlength="20"></label>
                            <label>Mật khẩu khởi tạo<input name="password" class="form-control" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                        </div>
                        <div class="operations-account-actions"><button class="fz-btn fz-btn--primary" disabled>Tạo tài khoản PT</button></div>
                    </form>
                <?php endif; ?>
                <?php if ($section !== 'trainer-accounts'): ?>
                    <div class="saas-table-wrap saas-table-scroll <?= $section === 'accounts' ? 'operations-account-list' : '' ?>" role="region" aria-label="<?= e($sectionTitle) ?>" tabindex="0">
                        <table class="saas-table operations-table <?= $section === 'reports' ? 'operations-report-table' : '' ?>"></table>
                    </div>
                <?php endif; ?>
            </section>
        </main>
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
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<?php endif; ?>
<?php include __DIR__ . '/../../layouts/booking-confirmation.php'; ?>
<script src="../../assets/js/dashboard.js"></script>
<script src="../../assets/js/api-client.js?v=<?= substr(hash_file('sha256', __DIR__ . '/../../assets/js/api-client.js'), 0, 12) ?>"></script>
<script src="../../assets/js/booking-confirmation.js"></script>
<script src="../../assets/js/admin-operations.js?v=<?= substr(hash_file('sha256', __DIR__ . '/../../assets/js/admin-operations.js'), 0, 12) ?>"></script>
</body>
</html>
