<?php
/**
 * FITZONE - ADMIN BOOKING MANAGEMENT DASHBOARD (SAAS DESIGN)
 * Role: admin, staff
 * ActiveNav: bookings
 */

require_once __DIR__ . '/../../../backend/helpers/auth.php';

/* Bảo vệ trang - chỉ admin và staff */
if (!isAdmin() && !isStaff()) {
    header('Location: ../auth/login.php');
    exit;
}

$isAdminUser = isAdmin();
$sidebarRole = $isAdminUser ? 'admin' : 'staff';
$csrfToken   = getCsrfToken();
$fullName    = $_SESSION['full_name'] ?? ($isAdminUser ? 'Quản trị viên' : 'Nhân viên');

/* Biến layout dùng chung */
$pageTitle   = "Quản lý booking";
$activeNav   = 'bookings';
$topbarLabel = $isAdminUser ? 'ADMIN AREA' : 'STAFF AREA';
$topbarTitle = 'Quản lý booking';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | FitZone SaaS Admin</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="../../assets/css/dashboard.css" rel="stylesheet">
    <link href="../../assets/css/booking.css" rel="stylesheet">
    <link href="../../assets/css/admin-saas.css" rel="stylesheet">
</head>

<body class="dashboard-page" style="background:#f8fafc; color:#0f172a;">
<div class="dashboard-layout">

    <?php include __DIR__ . '/../../layouts/sidebar.php'; ?>

    <div class="main-area">

        <?php include __DIR__ . '/../../layouts/topbar.php'; ?>

        <main class="dashboard-content" style="padding: 1.75rem 2rem;">

            <!-- PAGE HERO HEADER -->
            <div class="saas-page-header">
                <div>
                    <span class="saas-page-header__tag">ADMIN OPERATIONS</span>
                    <h1 class="saas-page-header__title">Quản lý Lịch đặt chỗ & Vận hành</h1>
                    <p class="saas-page-header__subtitle">
                        <?php if ($isAdminUser): ?>
                            Giám sát toàn diện các buổi tập PT, duyệt/hủy lịch, quản lý tài khoản huấn luyện viên và phân quyền nhân viên.
                        <?php else: ?>
                            Thực hiện tiếp nhận, xác nhận và hỗ trợ xử lý lịch tập theo phân quyền được quản trị viên cấp.
                        <?php endif; ?>
                    </p>
                </div>
                <div class="saas-page-header__actions">
                    <button type="button" class="saas-btn saas-btn--secondary" id="btnRefreshAll" title="Làm mới dữ liệu">
                        🔄 Làm mới
                    </button>
                    <?php if ($isAdminUser): ?>
                        <button type="button" class="saas-btn saas-btn--secondary" id="btnQuickTrainerTab">
                            ➕ Cấp tài khoản PT
                        </button>
                        <button type="button" class="saas-btn saas-btn--primary" id="btnQuickStaffTab">
                            👥 Thêm Nhân viên
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- OVERVIEW 4 KPI STAT CARDS -->
            <div class="saas-kpi-grid">
                <div class="saas-kpi-card">
                    <div>
                        <div class="saas-kpi-label">Tổng số Booking</div>
                        <div class="saas-kpi-value" id="kpiTotal">0</div>
                        <div class="saas-kpi-sub">Toàn bộ lịch trong hệ thống</div>
                    </div>
                    <div class="saas-kpi-icon-wrap saas-kpi-icon--total">
                        📅
                    </div>
                </div>

                <div class="saas-kpi-card">
                    <div>
                        <div class="saas-kpi-label">Chờ xác nhận</div>
                        <div class="saas-kpi-value" id="kpiPending" style="color:#d97706;">0</div>
                        <div class="saas-kpi-sub">Cần xử lý phê duyệt</div>
                    </div>
                    <div class="saas-kpi-icon-wrap saas-kpi-icon--pending">
                        ⏳
                    </div>
                </div>

                <div class="saas-kpi-card">
                    <div>
                        <div class="saas-kpi-label">Đã xác nhận</div>
                        <div class="saas-kpi-value" id="kpiConfirmed" style="color:#2563eb;">0</div>
                        <div class="saas-kpi-sub">Sẵn sàng thực hiện ca tập</div>
                    </div>
                    <div class="saas-kpi-icon-wrap saas-kpi-icon--confirmed">
                        ⚡
                    </div>
                </div>

                <div class="saas-kpi-card">
                    <div>
                        <div class="saas-kpi-label">Buổi tập hoàn thành</div>
                        <div class="saas-kpi-value" id="kpiCompleted" style="color:#16a34a;">0</div>
                        <div class="saas-kpi-sub">Đã hoàn tất huấn luyện</div>
                    </div>
                    <div class="saas-kpi-icon-wrap saas-kpi-icon--completed">
                        🎯
                    </div>
                </div>
            </div>

            <!-- FEEDBACK ALERT NOTIFICATION -->
            <div id="adminBookingFeedback" class="booking-feedback" role="status" aria-live="polite" style="margin-bottom: 20px;"></div>

            <!-- SAAS NAVIGATION TABS -->
            <div class="saas-nav-tabs">
                <button type="button" class="saas-tab-btn active" data-saas-tab="bookings">
                    <span>📋</span> Danh sách Booking
                    <span class="saas-tab-badge" id="tabCountBookings">0</span>
                </button>
                <?php if ($isAdminUser): ?>
                    <button type="button" class="saas-tab-btn" data-saas-tab="trainer-access">
                        <span>🏋️</span> Cấp tài khoản PT
                    </button>
                    <button type="button" class="saas-tab-btn" data-saas-tab="staff-access">
                        <span>🛡️</span> Nhân viên & Phân quyền
                        <span class="saas-tab-badge" id="tabCountStaff">0</span>
                    </button>
                <?php endif; ?>
            </div>

            <!-- ========================================== -->
            <!-- TAB 1: DANH SÁCH BOOKING (CHÍNH)          -->
            <!-- ========================================== -->
            <div id="tabPaneBookings" class="saas-tab-content active">
                <div class="saas-card">
                    <div class="saas-card-header">
                        <div>
                            <h2 class="saas-card-title">Lịch tập luyện của Hội viên</h2>
                            <p class="saas-card-desc">Quản lý và điều phối các phiên tập giữa Hội viên và Huấn luyện viên.</p>
                        </div>
                    </div>

                    <!-- Filter Toolbar -->
                    <div class="saas-toolbar">
                        <div class="saas-filter-group" id="filterPillGroup">
                            <button type="button" class="saas-pill-btn active" data-filter="all">Tất cả</button>
                            <button type="button" class="saas-pill-btn" data-filter="pending">Chờ xác nhận</button>
                            <button type="button" class="saas-pill-btn" data-filter="confirmed">Đã xác nhận</button>
                            <button type="button" class="saas-pill-btn" data-filter="completed">Đã hoàn thành</button>
                            <button type="button" class="saas-pill-btn" data-filter="closed">Đã hủy / Từ chối</button>
                            <button type="button" class="saas-pill-btn" data-filter="change">Có yêu cầu đổi lịch</button>
                        </div>

                        <div class="saas-search-wrap">
                            <span class="saas-search-icon">🔍</span>
                            <input type="text" id="saasSearchInput" class="saas-search-input" placeholder="Tìm theo tên hội viên, PT, SĐT...">
                        </div>
                    </div>

                    <!-- Hidden status filter for compatibility -->
                    <select id="bookingStatusFilter" class="d-none">
                        <option value="">Tất cả</option>
                        <option value="pending">Chờ xác nhận</option>
                        <option value="confirmed">Đã xác nhận</option>
                        <option value="rejected">Đã từ chối</option>
                        <option value="cancelled">Đã hủy</option>
                        <option value="completed">Đã hoàn thành</option>
                    </select>

                    <!-- SaaS Data Table -->
                    <div class="saas-table-wrap">
                        <table class="saas-table" id="bookingsTable">
                            <thead>
                                <tr>
                                    <th style="width:75px;">Mã</th>
                                    <th>Hội viên</th>
                                    <th>Huấn luyện viên</th>
                                    <th>Lịch tập</th>
                                    <th>Gói tập & Thu nhập</th>
                                    <th>Trạng thái</th>
                                    <th style="text-align:right;">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody id="adminBookings">
                                <tr>
                                    <td colspan="7" style="text-align:center; padding: 2.5rem; color:#64748b;">
                                        <span class="spinner-border spinner-border-sm text-success" role="status"></span>
                                        <span style="margin-left:8px;">Đang tải dữ liệu booking...</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ========================================== -->
            <!-- TAB 2: TẠO TÀI KHOẢN ĐĂNG NHẬP PT         -->
            <!-- ========================================== -->
            <?php if ($isAdminUser): ?>
                <div id="tabPaneTrainerAccess" class="saas-tab-content" style="display:none;">
                    <div class="saas-card">
                        <div class="saas-card-header">
                            <div>
                                <h2 class="saas-card-title">Cấp tài khoản đăng nhập cho Huấn luyện viên (PT)</h2>
                                <p class="saas-card-desc">Liên kết hồ sơ PT với tài khoản hệ thống để PT có thể tự quản lý ca tập và xem thu nhập.</p>
                            </div>
                        </div>

                        <form id="trainerAccountForm">
                            <div class="saas-form-grid">
                                <div class="saas-form-group" style="grid-column: 1 / -1;">
                                    <label for="trainerAccountTrainer" class="saas-form-label">Chọn hồ sơ Huấn luyện viên <span style="color:#ef4444;">*</span></label>
                                    <select id="trainerAccountTrainer" class="saas-form-control" required>
                                        <option value="">Đang tải hồ sơ PT...</option>
                                    </select>
                                    <div style="font-size:0.75rem; color:#64748b; margin-top:4px;">Chỉ hiển thị các PT đang hoạt động chưa được liên kết tài khoản.</div>
                                </div>

                                <div class="saas-form-group">
                                    <label for="trainerAccountEmail" class="saas-form-label">Email đăng nhập <span style="color:#ef4444;">*</span></label>
                                    <input type="email" id="trainerAccountEmail" class="saas-form-control" placeholder="pt@fitness.local" required maxlength="150">
                                </div>

                                <div class="saas-form-group">
                                    <label for="trainerAccountPhone" class="saas-form-label">Số điện thoại <span style="color:#ef4444;">*</span></label>
                                    <input type="text" id="trainerAccountPhone" class="saas-form-control" placeholder="0901234567" required maxlength="20">
                                </div>

                                <div class="saas-form-group" style="grid-column: 1 / -1;">
                                    <label for="trainerAccountPassword" class="saas-form-label">Mật khẩu khởi tạo <span style="color:#ef4444;">*</span></label>
                                    <input type="password" id="trainerAccountPassword" class="saas-form-control" placeholder="Tối thiểu 8 ký tự" required minlength="8">
                                </div>
                            </div>

                            <div style="padding: 16px 24px; background: #f8fafc; border-top: 1px solid var(--saas-border); display:flex; justify-content:flex-end;">
                                <button type="submit" class="saas-btn saas-btn--primary">
                                    ➕ Tạo tài khoản PT
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- TAB 3: TẠO STAFF & QUẢN LÝ QUYỀN          -->
                <!-- ========================================== -->
                <div id="tabPaneStaffAccess" class="saas-tab-content" style="display:none;">
                    <!-- FORM TẠO STAFF -->
                    <div class="saas-card" style="margin-bottom:24px;">
                        <div class="saas-card-header">
                            <div>
                                <h2 class="saas-card-title">Thêm Nhân viên vận hành mới</h2>
                                <p class="saas-card-desc">Thiết lập tài khoản nhân viên và chỉ định quyền thao tác trên booking.</p>
                            </div>
                        </div>

                        <form id="staffAccountForm">
                            <div class="saas-form-grid">
                                <div class="saas-form-group">
                                    <label for="staffFullName" class="saas-form-label">Họ và tên <span style="color:#ef4444;">*</span></label>
                                    <input type="text" id="staffFullName" class="saas-form-control" placeholder="Nguyễn Văn A" required maxlength="100">
                                </div>

                                <div class="saas-form-group">
                                    <label for="staffEmail" class="saas-form-label">Email đăng nhập <span style="color:#ef4444;">*</span></label>
                                    <input type="email" id="staffEmail" class="saas-form-control" placeholder="staff@fitness.local" required maxlength="150">
                                </div>

                                <div class="saas-form-group">
                                    <label for="staffPhone" class="saas-form-label">Số điện thoại <span style="color:#ef4444;">*</span></label>
                                    <input type="text" id="staffPhone" class="saas-form-control" placeholder="0909876543" required maxlength="20">
                                </div>

                                <div class="saas-form-group">
                                    <label for="staffPassword" class="saas-form-label">Mật khẩu (ít nhất 8 ký tự) <span style="color:#ef4444;">*</span></label>
                                    <input type="password" id="staffPassword" class="saas-form-control" placeholder="Tối thiểu 8 ký tự" required minlength="8">
                                </div>

                                <div class="saas-form-group" style="grid-column: 1 / -1;">
                                    <label class="saas-form-label">Quyền hạn thao tác Booking</label>
                                    <div style="display:flex; gap:20px; flex-wrap:wrap; margin-top:6px;">
                                        <label style="display:flex; align-items:center; gap:8px; font-size:0.875rem; cursor:pointer; font-weight:600;">
                                            <input type="checkbox" id="staffCanConfirm" style="width:17px; height:17px; accent-color:#16a34a;">
                                            <span>Được quyền Xác nhận booking</span>
                                        </label>
                                        <label style="display:flex; align-items:center; gap:8px; font-size:0.875rem; cursor:pointer; font-weight:600;">
                                            <input type="checkbox" id="staffCanCancel" style="width:17px; height:17px; accent-color:#16a34a;">
                                            <span>Được quyền Hủy booking</span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <div style="padding: 16px 24px; background: #f8fafc; border-top: 1px solid var(--saas-border); display:flex; justify-content:flex-end;">
                                <button type="submit" class="saas-btn saas-btn--primary">
                                    ➕ Tạo tài khoản Staff
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- DANH SÁCH STAFF & PHÂN QUYỀN -->
                    <div class="saas-card">
                        <div class="saas-card-header">
                            <div>
                                <h2 class="saas-card-title">Danh sách Nhân viên & Phân quyền vận hành</h2>
                                <p class="saas-card-desc">Cập nhật quyền xác nhận hoặc hủy booking cho từng nhân viên.</p>
                            </div>
                        </div>

                        <div id="staffPermissions" style="display:flex; flex-direction:column; gap:0;">
                            <div class="saas-empty-state">
                                <span class="spinner-border spinner-border-sm text-success" role="status"></span>
                                <span style="margin-left:8px;">Đang tải danh sách Staff...</span>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <footer class="dashboard-footer" style="text-align:center; padding:2rem 0; color:#94a3b8; font-size:0.85rem;">
                © <?= date('Y') ?> FitZone SaaS Platform. Hệ thống quản trị phòng tập & điều phối Huấn luyện viên chuyên nghiệp.
            </footer>

        </main>

    </div>

</div>

<div class="sidebar-overlay" id="sidebarOverlay"></div>
<?php include __DIR__ . '/../../layouts/booking-confirmation.php'; ?>

<!-- Modal Chi tiết Booking -->
<div class="modal fade" id="saasDetailModal" tabindex="-1" aria-labelledby="saasDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:16px; border:1px solid #e2e8f0; overflow:hidden;">
            <div class="modal-header" style="background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:16px 22px;">
                <h5 class="modal-title" id="saasDetailModalLabel" style="font-weight:800; font-size:1.15rem; color:#0f172a;">
                    📋 Chi tiết buổi tập #<span id="detailBookingId"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body" id="detailModalBody" style="padding:22px;">
                <!-- Filled dynamically -->
            </div>
            <div class="modal-footer" style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:12px 22px;">
                <button type="button" class="saas-btn saas-btn--secondary" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<!-- Data cho JS -->
<input type="hidden" id="bookingCsrfToken" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
<input type="hidden" id="isAdminUser"      value="<?= $isAdminUser ? '1' : '0' ?>">

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<script src="../../assets/js/api-client.js"></script>
<script src="../../assets/js/dashboard.js"></script>
<script src="../../assets/js/booking-confirmation.js"></script>

<script>
document.addEventListener("DOMContentLoaded", function () {
    'use strict';

    const csrfToken     = document.getElementById("bookingCsrfToken").value;
    const isAdmin       = document.getElementById("isAdminUser").value === "1";
    const api           = new FitzoneAPI("../../../backend/api/", csrfToken);
    const feedback      = document.getElementById("adminBookingFeedback");
    const bookingsEl    = document.getElementById("adminBookings");
    const trainerSelect = document.getElementById("trainerAccountTrainer");
    const staffList     = document.getElementById("staffPermissions");
    const statusFilter  = document.getElementById("bookingStatusFilter");
    const searchInput   = document.getElementById("saasSearchInput");

    let allBookingsCache = [];
    let currentFilterState = 'all';
    let currentSearchTerm  = '';

    function showFeedback(msg, isError = false) {
        FitzoneUI.showFeedback(feedback, msg, isError ? "error" : "success");
        if (!isError) {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }

    // ==========================================
    // TAB SWITCHING LOGIC
    // ==========================================
    const tabButtons = document.querySelectorAll('.saas-tab-btn');
    const tabPanes   = {
        'bookings': document.getElementById('tabPaneBookings'),
        'trainer-access': document.getElementById('tabPaneTrainerAccess'),
        'staff-access': document.getElementById('tabPaneStaffAccess')
    };

    function switchTab(targetTab) {
        tabButtons.forEach(btn => {
            btn.classList.toggle('active', btn.dataset.saasTab === targetTab);
        });
        Object.keys(tabPanes).forEach(k => {
            if (tabPanes[k]) {
                tabPanes[k].style.display = (k === targetTab) ? 'block' : 'none';
            }
        });
    }

    tabButtons.forEach(btn => {
        btn.addEventListener('click', () => switchTab(btn.dataset.saasTab));
    });

    // Quick header action buttons to switch tabs
    const btnQuickTrainer = document.getElementById('btnQuickTrainerTab');
    if (btnQuickTrainer) btnQuickTrainer.addEventListener('click', () => switchTab('trainer-access'));
    const btnQuickStaff = document.getElementById('btnQuickStaffTab');
    if (btnQuickStaff) btnQuickStaff.addEventListener('click', () => switchTab('staff-access'));

    // ==========================================
    // FILTER PILLS & SEARCH
    // ==========================================
    document.querySelectorAll('#filterPillGroup .saas-pill-btn').forEach(pill => {
        pill.addEventListener('click', () => {
            document.querySelectorAll('#filterPillGroup .saas-pill-btn').forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            currentFilterState = pill.dataset.filter;
            renderBookings();
        });
    });

    searchInput.addEventListener('input', (e) => {
        currentSearchTerm = e.target.value.toLowerCase().trim();
        renderBookings();
    });

    document.getElementById('btnRefreshAll').addEventListener('click', async () => {
        await Promise.all([loadBookings(), loadAccessData()]);
        FitzoneUI.showFeedback(feedback, "Đã làm mới dữ liệu mới nhất.", "success");
    });

    // ==========================================
    // KPI CALCULATOR
    // ==========================================
    function updateKpis(bookings) {
        const total = bookings.length;
        let pending = 0;
        let confirmed = 0;
        let completed = 0;

        bookings.forEach(b => {
            if (b.status === 'pending') pending++;
            else if (b.status === 'confirmed') confirmed++;
            else if (b.status === 'completed') completed++;
        });

        document.getElementById('kpiTotal').textContent = total;
        document.getElementById('kpiPending').textContent = pending;
        document.getElementById('kpiConfirmed').textContent = confirmed;
        document.getElementById('kpiCompleted').textContent = completed;
        document.getElementById('tabCountBookings').textContent = total;
    }

    // ==========================================
    // LOAD & RENDER BOOKINGS
    // ==========================================
    async function loadBookings() {
        try {
            const params = {};
            if (isAdmin && statusFilter && statusFilter.value) {
                params.status = statusFilter.value;
            }
            const res = await api.getQuery("booking/admin-bookings.php", params);
            allBookingsCache = Array.isArray(res) ? res : (res.data ?? []);
            updateKpis(allBookingsCache);
            renderBookings();
        } catch (err) {
            bookingsEl.innerHTML = `
                <tr>
                    <td colspan="7" style="text-align:center; padding: 2.5rem; color:#ef4444;">
                        ⚠️ Không thể tải danh sách booking: ${FitzoneUI.escape(err.message)}
                    </td>
                </tr>`;
        }
    }

    function renderBookings() {
        let list = [...allBookingsCache];

        // 1. Status Filter
        if (currentFilterState === 'pending') {
            list = list.filter(b => b.status === 'pending');
        } else if (currentFilterState === 'confirmed') {
            list = list.filter(b => b.status === 'confirmed');
        } else if (currentFilterState === 'completed') {
            list = list.filter(b => b.status === 'completed');
        } else if (currentFilterState === 'closed') {
            list = list.filter(b => ['cancelled', 'rejected', 'expired'].includes(b.status));
        } else if (currentFilterState === 'change') {
            list = list.filter(b => Boolean(b.pending_change_request_id));
        }

        // 2. Search Query
        if (currentSearchTerm !== '') {
            list = list.filter(b =>
                (b.member_name || '').toLowerCase().includes(currentSearchTerm) ||
                (b.trainer_name || '').toLowerCase().includes(currentSearchTerm) ||
                (b.member_phone || '').toLowerCase().includes(currentSearchTerm) ||
                String(b.booking_id).includes(currentSearchTerm)
            );
        }

        if (list.length === 0) {
            bookingsEl.innerHTML = `
                <tr>
                    <td colspan="7">
                        <div class="saas-empty-state">
                            <div class="saas-empty-icon">🔍</div>
                            <h3 class="saas-empty-title">Không tìm thấy booking phù hợp</h3>
                            <p class="saas-empty-text">Hãy thử chọn bộ lọc trạng thái khác hoặc xóa từ khóa tìm kiếm.</p>
                        </div>
                    </td>
                </tr>`;
            return;
        }

        bookingsEl.innerHTML = list.map(function (b) {
            const actions = [];
            const mayConfirm = isAdmin
                ? b.status === "pending"
                : b.status === "pending" && Number(b.can_confirm) === 1;

            if (mayConfirm) {
                actions.push(`
                    <button type="button" class="saas-btn saas-btn--primary saas-btn--sm"
                            data-action="confirm" data-booking-id="${FitzoneUI.escape(b.booking_id)}">
                        ✅ Xác nhận
                    </button>`);
            }

            const mayCancel = isAdmin
                ? ["pending", "confirmed"].includes(b.status)
                : Number(b.can_cancel) === 1 && ["pending", "confirmed"].includes(b.status);

            if (mayCancel) {
                actions.push(`
                    <button type="button" class="saas-btn saas-btn--danger saas-btn--sm"
                            data-action="cancel" data-booking-id="${FitzoneUI.escape(b.booking_id)}">
                        🚫 Hủy lịch
                    </button>`);
            }

            actions.push(`
                <button type="button" class="saas-btn saas-btn--secondary saas-btn--sm"
                        data-action="detail" data-booking-id="${FitzoneUI.escape(b.booking_id)}">
                    👁️
                </button>`);

            const memberInitial = (b.member_name || 'U').trim().charAt(0).toUpperCase();
            const trainerInitial = (b.trainer_name || 'T').trim().charAt(0).toUpperCase();

            // Status Badge mapping
            let statusBadgeClass = 'saas-badge--pending';
            let statusLabel = 'Chờ xác nhận';
            if (b.status === 'confirmed') {
                statusBadgeClass = 'saas-badge--confirmed';
                statusLabel = 'Đã xác nhận';
            } else if (b.status === 'completed') {
                statusBadgeClass = 'saas-badge--completed';
                statusLabel = 'Đã hoàn thành';
            } else if (b.status === 'cancelled') {
                statusBadgeClass = 'saas-badge--cancelled';
                statusLabel = 'Đã hủy';
            } else if (b.status === 'rejected') {
                statusBadgeClass = 'saas-badge--rejected';
                statusLabel = 'Đã từ chối';
            }

            const changeAlert = b.pending_change_request_id ? `
                <div style="font-size:0.75rem; color:#b45309; background:#fffbeb; border:1px solid #fde68a; border-radius:6px; padding:3px 8px; margin-top:4px; display:inline-block;">
                    🔔 Đổi sang: ${FitzoneUI.escape(FitzoneUI.formatDate(b.requested_work_date))} (${FitzoneUI.escape((b.requested_start_time||"").slice(0,5))}-${FitzoneUI.escape((b.requested_end_time||"").slice(0,5))})
                </div>` : '';

            const feeDisplay = b.fee_snapshot && Number(b.fee_snapshot) > 0
                ? `<span style="font-weight:700; color:#16a34a;">${FitzoneUI.formatCurrency(b.fee_snapshot)} đ</span>`
                : '<span style="color:#94a3b8;">Theo gói</span>';

            return `
                <tr>
                    <td>
                        <strong style="color:#64748b; font-size:0.8rem;">#${b.booking_id}</strong>
                    </td>
                    <td>
                        <div class="person-cell">
                            <div class="person-avatar">${memberInitial}</div>
                            <div class="person-info">
                                <span class="person-name">${FitzoneUI.escape(b.member_name)}</span>
                                <span class="person-sub">${b.member_phone ? '📞 ' + FitzoneUI.escape(b.member_phone) : FitzoneUI.escape(b.member_email || '')}</span>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="person-cell">
                            <div class="person-avatar person-avatar--trainer">${trainerInitial}</div>
                            <div class="person-info">
                                <span class="person-name">${FitzoneUI.escape(b.trainer_name)}</span>
                                <span class="person-sub">HLV Cá nhân</span>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div style="font-weight:600; color:#0f172a; font-size:0.85rem;">
                            📅 ${FitzoneUI.escape(FitzoneUI.formatDate(b.work_date))}
                        </div>
                        <div style="color:#16a34a; font-weight:700; font-size:0.8rem;">
                            ⏰ ${FitzoneUI.escape((b.start_time||"").slice(0,5))} - ${FitzoneUI.escape((b.end_time||"").slice(0,5))}
                            ${b.duration_minutes ? `(${b.duration_minutes}p)` : ''}
                        </div>
                        ${changeAlert}
                    </td>
                    <td>
                        <div style="font-weight:600; color:#0f172a; font-size:0.825rem;">
                            ${FitzoneUI.escape(b.package_name || 'Gói PT')}
                        </div>
                        <div style="font-size:0.8rem;">${feeDisplay}</div>
                    </td>
                    <td>
                        <span class="saas-badge ${statusBadgeClass}">
                            ● ${statusLabel}
                        </span>
                        ${b.cancel_reason ? `<div style="font-size:0.75rem; color:#b91c1c; margin-top:3px; max-width:180px; text-overflow:ellipsis; overflow:hidden; white-space:nowrap;" title="${FitzoneUI.escape(b.cancel_reason)}">Lý do: "${FitzoneUI.escape(b.cancel_reason)}"</div>` : ''}
                    </td>
                    <td style="text-align:right;">
                        <div style="display:inline-flex; gap:6px; align-items:center;">
                            ${actions.join("")}
                        </div>
                    </td>
                </tr>`;
        }).join("");
    }

    // ==========================================
    // DETAIL MODAL LOGIC
    // ==========================================
    function showBookingDetail(bookingId) {
        const b = allBookingsCache.find(x => x.booking_id == bookingId);
        if (!b) return;

        document.getElementById('detailBookingId').textContent = b.booking_id;
        document.getElementById('detailModalBody').innerHTML = `
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; padding-bottom:12px; border-bottom:1px solid #e2e8f0;">
                <div>
                    <span style="font-size:0.75rem; color:#64748b; font-weight:700; text-transform:uppercase;">Trạng thái booking</span>
                    <div style="margin-top:3px;">
                        ${FitzoneUI.statusBadge(b.status, FitzoneUI.bookingStatusLabel(b.status))}
                    </div>
                </div>
                <div style="text-align:right;">
                    <span style="font-size:0.75rem; color:#64748b;">Thời gian tạo:</span>
                    <div style="font-weight:600; font-size:0.85rem; color:#0f172a;">${b.created_at || 'Hôm nay'}</div>
                </div>
            </div>

            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:12px; margin-bottom:16px;">
                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px;">
                    <div style="font-size:0.75rem; color:#64748b; font-weight:700;">HỘI VIÊN</div>
                    <div style="font-weight:700; color:#0f172a; margin-top:2px;">${FitzoneUI.escape(b.member_name)}</div>
                    <div style="font-size:0.8rem; color:#475569; margin-top:2px;">📞 ${FitzoneUI.escape(b.member_phone || 'Chưa cập nhật')}</div>
                    <div style="font-size:0.78rem; color:#64748b;">✉️ ${FitzoneUI.escape(b.member_email || '')}</div>
                </div>

                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px;">
                    <div style="font-size:0.75rem; color:#64748b; font-weight:700;">HUẤN LUYỆN VIÊN</div>
                    <div style="font-weight:700; color:#0f172a; margin-top:2px;">${FitzoneUI.escape(b.trainer_name)}</div>
                    <div style="font-size:0.8rem; color:#16a34a; font-weight:600; margin-top:2px;">PT Chuyên nghiệp FitZone</div>
                </div>
            </div>

            <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:10px; padding:12px; margin-bottom:14px;">
                <div style="font-size:0.75rem; color:#166534; font-weight:700;">LỊCH TẬP & GÓI TẬP</div>
                <div style="display:flex; justify-content:space-between; margin-top:4px; font-size:0.875rem;">
                    <span>📅 Ngày: <strong>${FitzoneUI.formatDate(b.work_date)}</strong></span>
                    <span>⏰ Giờ: <strong>${(b.start_time||'').slice(0,5)} - ${(b.end_time||'').slice(0,5)}</strong></span>
                </div>
                <div style="display:flex; justify-content:space-between; margin-top:6px; font-size:0.85rem;">
                    <span>Gói tập: <strong>${FitzoneUI.escape(b.package_name || 'Gói PT tiêu chuẩn')}</strong></span>
                    <span>Phí/Thu nhập: <strong style="color:#16a34a;">${b.fee_snapshot ? FitzoneUI.formatCurrency(b.fee_snapshot) + ' đ' : 'Theo gói'}</strong></span>
                </div>
            </div>

            ${b.note ? `
            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px 12px; margin-bottom:10px; font-size:0.85rem;">
                <strong style="color:#475569;">Ghi chú hội viên:</strong>
                <p style="margin:2px 0 0; color:#0f172a;">${FitzoneUI.escape(b.note)}</p>
            </div>` : ''}

            ${b.cancel_reason ? `
            <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:10px 12px; margin-bottom:10px; font-size:0.85rem;">
                <strong style="color:#991b1b;">Lý do hủy / từ chối:</strong>
                <p style="margin:2px 0 0; color:#b91c1c;">${FitzoneUI.escape(b.cancel_reason)}</p>
            </div>` : ''}

            ${b.pending_change_request_id ? `
            <div style="background:#fffbeb; border:1px solid #fde68a; border-radius:8px; padding:10px 12px; font-size:0.85rem;">
                <strong style="color:#b45309;">Yêu cầu đổi lịch đang chờ:</strong>
                <p style="margin:2px 0 0; color:#78350f;">Chuyển sang: ${FitzoneUI.formatDate(b.requested_work_date)} lúc ${(b.requested_start_time||'').slice(0,5)} - ${(b.requested_end_time||'').slice(0,5)}</p>
                <p style="margin:2px 0 0; font-size:0.8rem; color:#92400e;">Lý do: "${FitzoneUI.escape(b.change_request_reason || 'Không nêu lý do')}"</p>
            </div>` : ''}
        `;

        const modal = new bootstrap.Modal(document.getElementById('saasDetailModal'));
        modal.show();
    }

    // ==========================================
    // LOAD ACCESS DATA (ADMIN ONLY)
    // ==========================================
    async function loadAccessData() {
        if (!isAdmin) return;
        try {
            const access = await api.get("booking/admin-access.php");
            const unlinked = (access.trainers || []).filter(t => t.member_id === null && Number(t.is_active) === 1);

            trainerSelect.innerHTML = '<option value="">-- Chọn PT chưa có tài khoản đăng nhập --</option>';
            unlinked.forEach(function (t) {
                const opt = document.createElement("option");
                opt.value = t.trainer_id;
                opt.textContent = `${t.full_name} (${t.specialty || 'HLV Cá nhân'})`;
                trainerSelect.appendChild(opt);
            });
            if (unlinked.length === 0) {
                trainerSelect.options[0].textContent = "Tất cả hồ sơ PT hiện tại đã có tài khoản liên kết";
            }

            const staffArray = access.staff || [];
            const staffBadge = document.getElementById('tabCountStaff');
            if (staffBadge) staffBadge.textContent = staffArray.length;

            if (staffArray.length === 0) {
                staffList.innerHTML = `
                    <div class="saas-empty-state">
                        <div class="saas-empty-icon">👥</div>
                        <h3 class="saas-empty-title">Chưa có tài khoản Staff nào</h3>
                        <p class="saas-empty-text">Hãy sử dụng form phía trên để thêm tài khoản nhân viên vận hành.</p>
                    </div>`;
                return;
            }

            staffList.innerHTML = `
                <div class="saas-table-wrap">
                    <table class="saas-table">
                        <thead>
                            <tr>
                                <th>Nhân viên</th>
                                <th>Email liên hệ</th>
                                <th style="text-align:center;">Quyền xác nhận</th>
                                <th style="text-align:center;">Quyền hủy</th>
                                <th style="text-align:right;">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${staffArray.map(function (s) {
                                const initial = (s.full_name || 'S').trim().charAt(0).toUpperCase();
                                return `
                                    <tr>
                                        <td>
                                            <div class="person-cell">
                                                <div class="person-avatar" style="background:#e0e7ff; color:#3730a3;">${initial}</div>
                                                <div class="person-info">
                                                    <span class="person-name">${FitzoneUI.escape(s.full_name)}</span>
                                                    <span class="person-sub">Nhân viên vận hành</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span style="color:#475569; font-size:0.85rem;">${FitzoneUI.escape(s.email)}</span>
                                        </td>
                                        <td style="text-align:center;">
                                            <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer;">
                                                <input type="checkbox" data-staff-confirm="${FitzoneUI.escape(s.member_id)}"${Number(s.can_confirm) ? " checked" : ""} style="width:17px; height:17px; accent-color:#16a34a;">
                                                <span style="font-size:0.8rem; font-weight:600; color:#334155;">Cho phép</span>
                                            </label>
                                        </td>
                                        <td style="text-align:center;">
                                            <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer;">
                                                <input type="checkbox" data-staff-cancel="${FitzoneUI.escape(s.member_id)}"${Number(s.can_cancel) ? " checked" : ""} style="width:17px; height:17px; accent-color:#16a34a;">
                                                <span style="font-size:0.8rem; font-weight:600; color:#334155;">Cho phép</span>
                                            </label>
                                        </td>
                                        <td style="text-align:right;">
                                            <button type="button" class="saas-btn saas-btn--primary saas-btn--sm" data-save-staff="${FitzoneUI.escape(s.member_id)}">
                                                💾 Lưu quyền
                                            </button>
                                        </td>
                                    </tr>
                                `;
                            }).join("")}
                        </tbody>
                    </table>
                </div>
            `;
        } catch (err) {
            console.error("Load access data error:", err);
        }
    }

    // ==========================================
    // ACTION EVENTS: CONFIRM / CANCEL / DETAIL
    // ==========================================
    bookingsEl.addEventListener("click", async function (event) {
        // Detail action
        const detailBtn = event.target.closest("[data-action='detail']");
        if (detailBtn) {
            showBookingDetail(detailBtn.dataset.bookingId);
            return;
        }

        // Confirm / Cancel action
        const btn = event.target.closest("[data-action]");
        if (!btn) return;
        const action = btn.dataset.action;
        const confirming = action === "confirm";
        const reason = await confirmBookingAction({
            heading: confirming ? "Xác nhận lịch tập?" : "Hủy lịch tập?",
            detail: "Lý do được lưu trong lịch sử xử lý booking và thông báo đến các bên liên quan.",
            action: confirming ? "Xác nhận" : "Hủy lịch",
            requireReason: true,
            danger: !confirming
        });
        if (reason === null) return;
        try {
            await api.post("booking/admin-bookings.php", { booking_id: btn.dataset.bookingId, action, reason });
            await loadBookings();
            showFeedback(confirming ? "Đã xác nhận booking thành công!" : "Đã hủy booking thành công.");
        } catch (err) {
            showFeedback(err.message, true);
        }
    });

    // ==========================================
    // ADMIN ACCOUNT MANAGEMENT SUBMISSIONS
    // ==========================================
    if (isAdmin) {
        document.getElementById("trainerAccountForm").addEventListener("submit", async function (e) {
            e.preventDefault();
            if (!this.reportValidity()) return;
            try {
                await api.post("booking/admin-access.php", {
                    action:     "create_trainer",
                    trainer_id: trainerSelect.value,
                    email:      document.getElementById("trainerAccountEmail").value,
                    phone:      document.getElementById("trainerAccountPhone").value,
                    password:   document.getElementById("trainerAccountPassword").value,
                });
                this.reset();
                await loadAccessData();
                showFeedback("Đã tạo tài khoản đăng nhập cho PT thành công! PT có thể sử dụng thông tin này để đăng nhập.");
            } catch (err) {
                showFeedback(err.message, true);
            }
        });

        document.getElementById("staffAccountForm").addEventListener("submit", async function (e) {
            e.preventDefault();
            if (!this.reportValidity()) return;
            try {
                await api.post("booking/admin-access.php", {
                    action:      "create_staff",
                    full_name:   document.getElementById("staffFullName").value,
                    email:       document.getElementById("staffEmail").value,
                    phone:       document.getElementById("staffPhone").value,
                    password:    document.getElementById("staffPassword").value,
                    can_confirm: document.getElementById("staffCanConfirm").checked,
                    can_cancel:  document.getElementById("staffCanCancel").checked,
                });
                this.reset();
                await loadAccessData();
                showFeedback("Đã tạo tài khoản Staff mới và lưu quyền hạn thành công.");
            } catch (err) {
                showFeedback(err.message, true);
            }
        });

        staffList.addEventListener("click", async function (event) {
            const btn = event.target.closest("[data-save-staff]");
            if (!btn) return;
            const staffId = btn.dataset.saveStaff;
            const confirmInput = staffList.querySelector(`[data-staff-confirm="${CSS.escape(staffId)}"]`);
            const cancelInput  = staffList.querySelector(`[data-staff-cancel="${CSS.escape(staffId)}"]`);
            try {
                await api.put("booking/admin-access.php", {
                    action:      "update_staff_permissions",
                    staff_id:    staffId,
                    can_confirm: confirmInput.checked,
                    can_cancel:  cancelInput.checked,
                });
                await loadAccessData();
                showFeedback("Đã cập nhật quyền hạn của Nhân viên thành công.");
            } catch (err) {
                showFeedback(err.message, true);
            }
        });
    }

    // INITIAL LOAD
    Promise.all([loadBookings(), loadAccessData()]).catch(e => showFeedback(e.message, true));
});
</script>
</body>
</html>
