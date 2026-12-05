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
$canManagePayment = $isAdminUser && getenv('APP_ENV') === 'local' && getenv('PAYMENT_DEMO_ENABLED') === '1';
$sidebarRole = $isAdminUser ? 'admin' : 'staff';
$csrfToken   = getCsrfToken();
$fullName    = $_SESSION['full_name'] ?? ($isAdminUser ? 'Quản trị viên' : 'Nhân viên');

/* Biến layout dùng chung */
$pageTitle = 'Quản lý booking';
$activeNav = 'bookings';
$topbarTitle = $pageTitle;
$pageDescription = 'Theo dõi và xử lý lịch tập của hội viên.';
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

            <!-- ========================================== -->
            <!-- TAB 1: DANH SÁCH BOOKING (CHÍNH)          -->
            <!-- ========================================== -->
            <div id="tabPaneBookings">
                <div class="saas-card">
                    <div class="saas-card-header">
                        <div>
                            <h2 class="saas-card-title">Lịch tập luyện của Hội viên</h2>
                        </div>
                    </div>

                    <!-- Filter Toolbar -->
                    <div class="saas-toolbar">
                        <div class="saas-filter-group" id="filterPillGroup">
                            <button type="button" class="saas-pill-btn active" data-filter="all">Tất cả</button>
                            <?php if ($isAdminUser): ?>
                            <button type="button" class="saas-pill-btn" data-filter="awaitingpayment">Chờ thanh toán</button>
                            <?php endif; ?>
                            <button type="button" class="saas-pill-btn" data-filter="pending">Chờ xác nhận</button>
                            <button type="button" class="saas-pill-btn" data-filter="confirmed">Đã xác nhận</button>
                            <button type="button" class="saas-pill-btn" data-filter="completed">Đã hoàn thành</button>
                            <button type="button" class="saas-pill-btn" data-filter="closed">Đã hủy / Từ chối</button>
                            <button type="button" class="saas-pill-btn" data-filter="change">Có yêu cầu đổi lịch</button>
                        </div>

                        <div class="saas-search-wrap">
                            <span class="saas-search-icon fz-search-icon" aria-hidden="true"></span>
                            <input type="text" id="saasSearchInput" class="saas-search-input" placeholder="Tìm theo tên hội viên hoặc PT">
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
                    <div class="saas-table-wrap saas-table-scroll" role="region" aria-label="Lịch tập luyện của hội viên" tabindex="0">
                        <table class="saas-table" id="bookingsTable">
                            <colgroup>
                                <col class="booking-col-id"><col><col>
                                <col class="booking-col-time"><col class="booking-col-fee"><col class="booking-col-status"><col class="booking-col-actions">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>Mã</th>
                                    <th>Hội viên</th>
                                    <th>Huấn luyện viên</th>
                                    <th>Lịch tập</th>
                                    <th>Thu nhập</th>
                                    <th>Trạng thái</th>
                                    <th class="table-action-cell">Thao tác</th>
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
                <nav class="fz-table-pager" id="bookingsPager" aria-label="Phân trang booking"></nav>
                </div>
            </div>

        </main>
        <?php include __DIR__ . '/../../layouts/footer.php'; ?>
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
<input type="hidden" id="canManageBookingPayment" value="<?= $canManagePayment ? '1' : '0' ?>">

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<script src="../../assets/js/api-client.js?v=<?= substr(hash_file('sha256', __DIR__ . '/../../assets/js/api-client.js'), 0, 12) ?>"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/components.js') ?>"></script>
<script src="../../assets/js/dashboard.js"></script>
<script src="../../assets/js/booking-confirmation.js"></script>

<script>
document.addEventListener("DOMContentLoaded", function () {
    'use strict';

    const csrfToken     = document.getElementById("bookingCsrfToken").value;
    const isAdmin       = document.getElementById("isAdminUser").value === "1";
    const canManagePayment = document.getElementById("canManageBookingPayment").value === "1";
    const api           = new FitzoneAPI("../../../backend/api/", csrfToken);
    const feedback      = document.getElementById("adminBookingFeedback");
    const bookingsEl    = document.getElementById("adminBookings");
    const pager = document.getElementById("bookingsPager");
    const statusFilter  = document.getElementById("bookingStatusFilter");
    const searchInput   = document.getElementById("saasSearchInput");
    const detailModal = document.getElementById("saasDetailModal");
    detailModal.addEventListener('shown.bs.modal', () => {
        detailModal.querySelectorAll('[data-payment-status]').forEach(button => { button.disabled = false; });
    });

    let allBookingsCache = [];
    let currentFilterState = 'all';
    let currentSearchTerm  = '';

    function showFeedback(msg, isError = false) {
        if (isError) {
            FitzoneUI.showFeedback(feedback, msg, "error");
        } else {
            FitzoneUI.clearFeedback(feedback);
            FitzoneToast.show(msg, "success");
        }
        if (!isError) {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }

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

    searchInput?.addEventListener('input', (e) => {
        currentSearchTerm = e.target.value.toLowerCase().trim();
        renderBookings();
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
            pager.replaceChildren();
            bookingsEl.innerHTML = `
                <tr>
                    <td colspan="7" style="text-align:center; padding: 2.5rem; color:#ef4444;">
                        ⚠️ Không thể tải danh sách booking: ${FitzoneUI.escape(err.message)}
                    </td>
                </tr>`;
        }
    }

    function renderBookings() {
        pager.replaceChildren();
        let list = [...allBookingsCache];

        // 1. Status Filter
        if (['awaitingpayment', 'pending', 'confirmed', 'completed'].includes(currentFilterState)) {
            list = list.filter(b => b.status === currentFilterState);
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
                String(b.booking_id).includes(currentSearchTerm)
            );
        }

        if (list.length === 0) {
            bookingsEl.innerHTML = `
                <tr>
                    <td colspan="7">
                        <div class="saas-empty-state">
                            <div class="saas-empty-icon" aria-hidden="true"><span class="fz-search-icon"></span></div>
                            <h3 class="saas-empty-title">Không tìm thấy booking phù hợp</h3>
                            <p class="saas-empty-text">Hãy thử chọn bộ lọc trạng thái khác hoặc xóa từ khóa tìm kiếm.</p>
                        </div>
                    </td>
                </tr>`;
            return;
        }

        bookingsEl.innerHTML = list.map(function (b) {
            const compactActions = !isAdmin && (Number(b.can_confirm) !== 1 || Number(b.can_cancel) !== 1);
            const actions = [];
            actions.push(FitzoneUI.tableAction("detail", "Xem chi tiết", { action: "detail", "booking-id": b.booking_id }));

            const mayConfirm = isAdmin
                ? b.status === "pending"
                : b.status === "pending" && Number(b.can_confirm) === 1;

            if (mayConfirm) {
                actions.push(FitzoneUI.tableAction("confirm", "Xác nhận lịch",
                    { action: "confirm", "booking-id": b.booking_id }, { tone: "primary" }));
            }

            const mayCancel = isAdmin
                ? ["pending", "confirmed"].includes(b.status)
                : Number(b.can_cancel) === 1 && ["pending", "confirmed"].includes(b.status);

            if (mayCancel) {
                actions.push(FitzoneUI.tableAction("cancel", "Hủy lịch",
                    { action: "cancel", "booking-id": b.booking_id }, { tone: "danger" }));
            }

            const memberInitial = (b.member_name || 'U').trim().charAt(0).toUpperCase();
            const trainerInitial = (b.trainer_name || 'T').trim().charAt(0).toUpperCase();

            // Status Badge mapping
            const statusBadgeClass = {
                confirmed: 'saas-badge--confirmed',
                completed: 'saas-badge--completed',
                cancelled: 'saas-badge--cancelled',
                expired: 'saas-badge--cancelled',
                rejected: 'saas-badge--rejected'
            }[b.status] || 'saas-badge--pending';
            const statusLabel = FitzoneUI.bookingStatusLabel(b.status);

            const changeAlert = b.pending_change_request_id ? `
                <div class="booking-table-change">
                    <span>Đề nghị ${FitzoneUI.escape(FitzoneUI.formatDate(b.requested_work_date))}</span>
                    <span>${FitzoneUI.escape(FitzoneUI.formatTime(b.requested_start_time))} – ${FitzoneUI.escape(FitzoneUI.formatTime(b.requested_end_time))}</span>
                </div>` : '';

            const feeDisplay = b.fee_snapshot && Number(b.fee_snapshot) > 0
                ? `<span style="font-weight:700; color:#16a34a;">${FitzoneUI.formatCurrency(b.fee_snapshot)}</span>`
                : '<span style="color:#94a3b8;">Theo gói</span>';

            return `
                <tr>
                    <td>
                        <strong style="color:#64748b; font-size:0.8rem;">#${b.booking_id}</strong>
                    </td>
                    <td>
                        <div class="person-cell">
                            <div class="person-avatar">${FitzoneUI.escape(memberInitial)}</div>
                            <div class="person-info">
                                <span class="person-name" title="${FitzoneUI.escape(b.member_name)}">${FitzoneUI.escape(b.member_name)}</span>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="person-cell">
                            <div class="person-avatar person-avatar--trainer">${FitzoneUI.escape(trainerInitial)}</div>
                            <div class="person-info">
                                <span class="person-name" title="${FitzoneUI.escape(b.trainer_name)}">${FitzoneUI.escape(b.trainer_name)}</span>
                            </div>
                        </div>
                    </td>
                    <td class="booking-table-time">
                        <div class="booking-table-date">${FitzoneUI.escape(FitzoneUI.formatDate(b.work_date))}</div>
                        <div class="booking-table-hours">
                            <span>${FitzoneUI.escape(FitzoneUI.formatTime(b.start_time))} – ${FitzoneUI.escape(FitzoneUI.formatTime(b.end_time))}</span>
                            ${b.duration_minutes ? `<span class="booking-table-duration">${Number(b.duration_minutes)} phút</span>` : ''}
                        </div>
                        ${changeAlert}
                    </td>
                    <td>
                        <div style="font-size:0.8rem;">${feeDisplay}</div>
                    </td>
                    <td>
                        <span class="saas-badge ${statusBadgeClass}">
                            ● ${statusLabel}
                        </span>
                    </td>
                    <td class="table-action-cell">
                        <div class="fit-table-actions${compactActions ? ' fit-table-actions--compact' : ''}">
                            ${actions.join("")}
                        </div>
                    </td>
                </tr>`;
        }).join("");
        FitzoneTable.paginate(bookingsEl.closest("table"), pager);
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
                    <div style="font-weight:600; font-size:0.85rem; color:#0f172a;">${FitzoneUI.formatDateTime(b.created_at) || '—'}</div>
                </div>
            </div>

            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:12px; margin-bottom:16px;">
                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px;">
                    <div style="font-size:0.75rem; color:#64748b; font-weight:700;">HỘI VIÊN</div>
                    <div style="font-weight:700; color:#0f172a; margin-top:2px;">${FitzoneUI.escape(b.member_name)}</div>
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
                    <span>⏰ Giờ: <strong>${FitzoneUI.formatTime(b.start_time)} - ${FitzoneUI.formatTime(b.end_time)}</strong></span>
                </div>
                <div style="display:flex; justify-content:space-between; margin-top:6px; font-size:0.85rem;">
                    <span>Phí/Thu nhập: <strong style="color:#16a34a;">${b.fee_snapshot ? FitzoneUI.formatCurrency(b.fee_snapshot) : 'Theo gói'}</strong></span>
                </div>
            </div>

            ${isAdmin ? renderBookingPayment(b) : ''}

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
                <p style="margin:2px 0 0; color:#78350f;">Chuyển sang: ${FitzoneUI.formatDate(b.requested_work_date)} lúc ${FitzoneUI.formatTime(b.requested_start_time)} - ${FitzoneUI.formatTime(b.requested_end_time)}</p>
                <p style="margin:2px 0 0; font-size:0.8rem; color:#92400e;">Lý do: "${FitzoneUI.escape(b.change_request_reason || 'Không nêu lý do')}"</p>
            </div>` : ''}
        `;

        const modal = bootstrap.Modal.getOrCreateInstance(detailModal);
        modal.show();
    }

    function renderBookingPayment(booking) {
        const labels = { Pending: 'Chờ xử lý', Success: 'Thành công', Failed: 'Thất bại' };
        const label = labels[booking.payment_status] ?? 'Chưa có giao dịch';
        const editable = canManagePayment && booking.payment_status === 'Pending' &&
            booking.status === 'awaitingpayment' && Number(booking.hold_active) === 1;
        return `<section class="booking-detail-payment" aria-label="Thanh toán PT">
            <div>
                <h3>Thanh toán PT</h3>
                <p>${FitzoneUI.escape(label)}${booking.payment_id
                    ? ` · ${FitzoneUI.formatCurrency(booking.payment_amount)}` : ''}</p>
            </div>
            ${editable ? `<div class="booking-detail-payment-actions" data-payment-id="${Number(booking.payment_id)}"
                data-booking-id="${Number(booking.booking_id)}">
                <button type="button" class="fz-btn fz-btn--primary fz-btn--sm" data-payment-status="Success" disabled>Xác nhận đã thanh toán</button>
                <button type="button" class="fz-btn fz-btn--secondary fz-btn--sm" data-payment-status="Failed" disabled>Đánh dấu thất bại</button>
            </div>` : ''}
        </section>`;
    }

    document.getElementById('detailModalBody').addEventListener('click', async event => {
        const button = event.target.closest('[data-payment-status]');
        if (!canManagePayment || !button) return;
        const { bookingId, paymentId } = button.closest('[data-payment-id]').dataset;
        const status = button.dataset.paymentStatus;
        const paid = status === 'Success';
        const answer = await confirmBookingAction({
            heading: paid ? 'Xác nhận thanh toán demo?' : 'Đánh dấu thanh toán thất bại?',
            detail: paid ? 'Lịch tập sẽ chuyển sang chờ xác nhận.' : 'Hội viên có thể thử lại khi khung giờ còn được giữ.',
            action: paid ? 'Xác nhận' : 'Đánh dấu thất bại',
            danger: !paid
        });
        if (answer === null) return;
        const buttons = button.parentElement.querySelectorAll('button');
        buttons.forEach(item => { item.disabled = true; });
        try {
            await api.post('booking/admin-payment.php', { booking_id: bookingId, payment_id: paymentId, status });
            bootstrap.Modal.getInstance(detailModal)?.hide();
            await loadBookings();
            showFeedback('Đã cập nhật trạng thái thanh toán.');
        } catch (error) {
            FitzoneToast.show(error.message, 'error');
        } finally {
            buttons.forEach(item => { item.disabled = false; });
        }
    });

    // ==========================================
    // ACTION EVENTS: CONFIRM / CANCEL / DETAIL
    // ==========================================
    bookingsEl?.addEventListener("click", async function (event) {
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

    loadBookings().then(() => {
        const params = new URLSearchParams(location.search);
        const bookingId = Number(params.get("booking_id"));
        const booking = allBookingsCache.find(item => Number(item.booking_id) === bookingId);
        if (params.get("filter") === "change" && (!booking || booking.pending_change_request_id)) {
            document.querySelector('#filterPillGroup [data-filter="change"]').click();
        }
        if (booking) showBookingDetail(bookingId);
    });
});
</script>
</body>
</html>
