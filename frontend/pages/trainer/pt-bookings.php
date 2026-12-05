<?php
/**
 * PERSONAL TRAINER WORKSPACE - BOOKINGS & SCHEDULES
 * FitZone - Fitness Center Membership & PT Booking App
 *
 * Role: trainer
 * ActiveNav: pt-bookings
 */

require_once __DIR__ . '/../../../backend/helpers/auth.php';
require_once __DIR__ . '/../../../backend/config/database.php';
require_once __DIR__ . '/../../layouts/role-guard.php';

requireRole('trainer');

$showWorkSchedule = $showWorkSchedule ?? false;
$pageTitle   = $showWorkSchedule ? 'Lịch làm việc của tôi' : 'Booking hội viên';
$topbarTitle = $pageTitle;
$topbarLabel = 'TRAINER AREA';
$sidebarRole = 'trainer';
$activeNav   = $showWorkSchedule ? 'pt-schedule' : 'pt-bookings';
$csrfToken   = getCsrfToken();
$extraCss    = [
    '../../assets/css/components.css?v=' . substr(hash_file('sha256', __DIR__ . '/../../assets/css/components.css'), 0, 12),
    '../../assets/css/booking.css',
    '../../assets/css/pt-calendar.css?v=' . substr(hash_file('sha256', __DIR__ . '/../../assets/css/pt-calendar.css'), 0, 12),
];

include __DIR__ . '/../../layouts/head.php';
?>
<body class="dashboard-page">
<div class="dashboard-layout">

    <?php include __DIR__ . '/../../layouts/sidebar.php'; ?>

    <div class="main-area">

        <?php include __DIR__ . '/../../layouts/topbar.php'; ?>

        <main class="dashboard-content" id="mainContent">
            <input type="hidden" id="pageCsrfToken" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

            <!-- Page Intro & Header -->
            <header class="fz-card fz-page-header fz-page-header--panel">
                <div>

                    <h2 class="fz-page-header__title"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?>
                    </h2>
                    <p class="fz-page-header__subtitle">
                        <?= $showWorkSchedule ? 'Thiết lập khung giờ và quản lý ngày nghỉ.' : 'Xử lý booking, yêu cầu đổi lịch và xem lịch sử buổi tập.' ?>
                    </p>
                </div>
                <div class="fz-page-header__actions">
                    <?php if ($showWorkSchedule): ?>
                    <button type="button" class="fz-btn fz-btn--primary" id="btnOpenScheduleModal">
                        <span aria-hidden="true">+</span> Thêm ca làm việc
                    </button>
                    <button type="button" class="fz-btn fz-btn--secondary" id="btnOpenLeaveModal">
                        Đăng ký nghỉ
                    </button>
                    <?php else: ?>
                    <a href="earnings.php" class="fz-btn fz-btn--secondary">
                        Thu nhập PT
                    </a>
                    <?php endif; ?>
                </div>
            </header>

            <?php if (!$showWorkSchedule): ?>
            <div class="fz-summary-cards pt-booking-summary">
                <div class="fz-summary-card pt-summary-today">
                    <div class="fz-summary-card__label">Lịch tập hôm nay</div>
                    <div class="fz-summary-card__value" id="kpiToday">0</div>
                    <div class="fz-summary-card__sub" id="kpiTodaySub">Không có ca tập nào</div>
                </div>
                <div class="fz-summary-card pt-summary-pending">
                    <div class="fz-summary-card__label">Chờ bạn xác nhận</div>
                    <div class="fz-summary-card__value" id="kpiPending">0</div>
                    <div class="fz-summary-card__sub">Booking hội viên gửi</div>
                </div>
                <div class="fz-summary-card pt-summary-change">
                    <div class="fz-summary-card__label">Yêu cầu đổi lịch</div>
                    <div class="fz-summary-card__value" id="kpiChange">0</div>
                    <div class="fz-summary-card__sub">Cần bạn xem xét</div>
                </div>
                <div class="fz-summary-card pt-summary-completed">
                    <div class="fz-summary-card__label">Buổi tập hoàn thành</div>
                    <div class="fz-summary-card__value fz-summary-card__value--accent" id="kpiCompleted">0</div>
                    <div class="fz-summary-card__sub">Đã ghi nhận thu nhập</div>
                </div>
            </div>
            <?php endif; ?>

            <!-- View Mode Tabs -->
            <div class="view-mode-nav">
                <?php if ($showWorkSchedule): ?>
                <button type="button" class="view-mode-btn active" data-tab="calendar">
                    Lịch làm việc
                </button>
                <button type="button" class="view-mode-btn" data-tab="leaves">
                    Ngày nghỉ <span class="calendar-tab-count" id="tabCountLeaves">0</span>
                </button>
                <?php else: ?>
                <button type="button" class="view-mode-btn active" data-tab="bookings">
                    <span>📋</span> Danh sách Booking (<span id="tabCountActiveBookings">0</span>)
                </button>
                <button type="button" class="view-mode-btn" data-tab="history">
                    <span>📜</span> Lịch sử buổi tập (<span id="tabCountHistory">0</span>)
                </button>
                <?php endif; ?>
            </div>

            <!-- ========================================== -->
            <!-- TAB 1: WEEKLY CALENDAR VIEW                -->
            <!-- ========================================== -->
            <?php if ($showWorkSchedule): ?>
            <section id="tabContentCalendar" class="tab-pane active pt-week-card" aria-labelledby="calendarRangeTitle">
                <div class="calendar-nav-bar">
                    <h2 class="calendar-range-title" id="calendarRangeTitle" aria-live="polite">Đang tải lịch tuần…</h2>
                    <div class="calendar-nav-controls">
                        <button type="button" class="fz-btn fz-btn--secondary fz-btn--sm calendar-week-arrow" id="btnPrevWeek" aria-label="Tuần trước" title="Tuần trước">
                            <span aria-hidden="true">‹</span>
                        </button>
                        <button type="button" class="fz-btn fz-btn--secondary fz-btn--sm" id="btnCurrentWeek">
                            Tuần này
                        </button>
                        <button type="button" class="fz-btn fz-btn--secondary fz-btn--sm calendar-week-arrow" id="btnNextWeek" aria-label="Tuần sau" title="Tuần sau">
                            <span aria-hidden="true">›</span>
                        </button>
                    </div>

                    <div class="calendar-legend">
                        <div class="legend-item"><span class="legend-dot open"></span> Có thể đặt</div>
                        <div class="legend-item"><span class="legend-dot confirmed"></span> Đã xác nhận</div>
                        <div class="legend-item"><span class="legend-dot pending"></span> Đang chờ</div>
                        <div class="legend-item"><span class="legend-dot leave"></span> Nghỉ / Đã khóa</div>
                    </div>
                </div>

                <!-- 7-Column Weekly Grid -->
                <div class="calendar-week-grid" id="calendarWeekGrid" role="region" tabindex="0" aria-label="Lịch làm việc theo tuần">
                    <div style="grid-column: 1 / -1; padding: 3rem; text-align: center; color: #64748b;">
                        <span class="fz-spinner"></span> Đang tải lịch tuần...
                    </div>
                </div>
            </section>

            <!-- ========================================== -->
            <!-- TAB 2: BOOKING LIST VIEW                   -->
            <!-- ========================================== -->
            <?php else: ?>
            <div id="tabContentBookings" class="tab-pane active">
                <div class="card-box" style="margin-bottom: 1.5rem;">
                    <div class="card-box-header" style="flex-wrap:wrap; gap:1rem;">
                        <div>
                            <span class="fz-badge fz-badge--neutral mb-1">BOOKING MANAGEMENT</span>
                            <h2 class="card-box-title">Quản lý Booking của Hội viên</h2>
                        </div>
                        <div class="pt-booking-search">
                            <button type="button" id="bookingSearchButton" class="fz-btn fz-btn--secondary" aria-label="Tìm hội viên" title="Tìm hội viên"><span class="fz-search-icon" aria-hidden="true"></span></button>
                            <input type="search" id="bookingSearchInput" class="fz-form-control" aria-label="Tìm hội viên theo tên hoặc số điện thoại" placeholder="Tên hoặc số điện thoại">
                        </div>
                    </div>

                    <!-- Filter Tabs -->
                    <div class="fz-filter-tabs" id="bookingFilterTabs">
                        <button type="button" class="fz-filter-tab active" data-filter="all">Tất cả (<span id="countAll">0</span>)</button>
                        <button type="button" class="fz-filter-tab" data-filter="pending">Chờ xác nhận (<span id="countPending">0</span>)</button>
                        <button type="button" class="fz-filter-tab" data-filter="confirmed">Đã xác nhận (<span id="countConfirmed">0</span>)</button>
                        <button type="button" class="fz-filter-tab" data-filter="ready-to-complete">Chờ xác nhận hoàn thành (<span id="countReadyToComplete">0</span>)</button>
                        <button type="button" class="fz-filter-tab" data-filter="change">Có yêu cầu đổi lịch (<span id="countChange">0</span>)</button>
                    </div>

                    <!-- Bookings List -->
                    <div id="trainerBookings" style="display:flex; flex-direction:column; gap:0.85rem;" aria-live="polite">
                        <div class="fz-loading-row">
                            <span class="fz-spinner"></span>
                            <span>Đang tải danh sách booking...</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ========================================== -->
            <!-- TAB 3: SESSION HISTORY VIEW                -->
            <!-- ========================================== -->
            <div id="tabContentHistory" class="tab-pane" style="display:none;">
                <div class="card-box" style="margin-bottom: 1.5rem;">
                    <div class="card-box-header" style="flex-wrap:wrap; gap:1rem;">
                        <div>
                            <h2 class="card-box-title">Lịch sử các buổi tập đã qua</h2>
                        </div>
                    </div>
                    <form id="sessionHistoryFilters" class="fz-history-filters" novalidate>
                        <div>
                            <label for="historyFilterSelect">Trạng thái</label>
                            <select id="historyFilterSelect" name="status" class="fz-form-control">
                                <option value="all">Tất cả lịch sử</option>
                                <option value="completed">Buổi tập hoàn thành</option>
                                <option value="cancelled">Lịch đã hủy</option>
                                <option value="rejected">Lịch bị từ chối</option>
                            </select>
                        </div>
                        <div>
                            <label for="sessionHistoryFrom">Từ ngày tập</label>
                            <input id="sessionHistoryFrom" name="from" type="date" class="fz-form-control">
                        </div>
                        <div>
                            <label for="sessionHistoryTo">Đến ngày tập</label>
                            <input id="sessionHistoryTo" name="to" type="date" class="fz-form-control">
                        </div>
                        <div class="fz-history-filter-actions">
                            <button type="submit" class="fz-btn fz-btn--primary">Lọc</button>
                            <button type="reset" class="fz-btn fz-btn--secondary">Xóa lọc</button>
                        </div>
                    </form>

                    <div id="historyBookingsList" class="pt-session-history-list" aria-live="polite">
                        <div class="fz-loading-row">
                            <span class="fz-spinner"></span>
                            <span>Đang tải lịch sử buổi tập...</span>
                        </div>
                    </div>
                    <nav id="historyBookingsPager" class="fz-table-pager" aria-label="Phân trang lịch sử buổi tập"></nav>
                </div>
            </div>

            <!-- ========================================== -->
            <!-- TAB 4: LEAVES & TIME OFF VIEW              -->
            <!-- ========================================== -->
            <?php endif; ?>
            <?php if ($showWorkSchedule): ?>
            <div id="tabContentLeaves" class="tab-pane" style="display:none;">
                <div class="card-box" style="margin-bottom: 1.5rem;">
                    <div class="card-box-header">
                        <div>
                            <span class="fz-badge fz-badge--neutral mb-1">TIME-OFF MANAGEMENT</span>
                            <h2 class="card-box-title">Danh sách ngày nghỉ & ca đã khóa</h2>
                        </div>
                        <button type="button" class="fz-btn fz-btn--primary fz-btn--sm" id="btnRegisterLeaveFromTab">
                            🏖️ Đăng ký nghỉ mới
                        </button>
                    </div>

                    <div id="trainerLeavesList" style="display:flex; flex-direction:column; gap:0.75rem;">
                        <div class="fz-loading-row">
                            <span class="fz-spinner"></span>
                            <span>Đang tải danh sách ngày nghỉ...</span>
                        </div>
                    </div>
                </div>
            </div>

            <?php endif; ?>
        </main>
        <?php include __DIR__ . '/../../layouts/footer.php'; ?>
    </div>
</div>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- ========================================== -->
<!-- MODAL 1: THIẾT LẬP LỊCH LÀM VIỆC           -->
<!-- ========================================== -->
<?php if ($showWorkSchedule): ?>
<div class="fz-modal-backdrop" id="modalSchedule" role="dialog" aria-modal="true" aria-labelledby="modalScheduleTitle">
    <div class="fz-modal-dialog">
        <div class="fz-modal-header">
            <h3 class="fz-modal-title" id="modalScheduleTitle">➕ Thiết lập khung giờ làm việc</h3>
            <button type="button" class="btn-close" id="btnCloseScheduleModal" aria-label="Đóng"></button>
        </div>
        <form novalidate id="formScheduleModal">
            <div class="fz-modal-body">
                <input type="hidden" id="modalScheduleId">

                <!-- Quick Presets -->
                <div style="margin-bottom:1.1rem;">
                    <label class="fz-form-label" style="font-size:0.8rem; text-transform:uppercase; color:#64748b;">Chọn nhanh ca mẫu:</label>
                    <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                        <button type="button" class="fz-btn fz-btn--secondary fz-btn--sm" data-modal-preset="morning">🌅 Sáng (08:00 - 10:00)</button>
                        <button type="button" class="fz-btn fz-btn--secondary fz-btn--sm" data-modal-preset="afternoon">☀️ Chiều (14:00 - 16:00)</button>
                        <button type="button" class="fz-btn fz-btn--secondary fz-btn--sm" data-modal-preset="evening">🌙 Tối (18:00 - 20:00)</button>
                    </div>
                </div>

                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:1rem; margin-bottom:1rem;">
                    <div class="fz-form-group" style="grid-column: 1 / -1; margin-bottom:0;">
                        <label for="modalWorkDate" class="fz-form-label">Ngày làm việc <span style="color:#ef4444;">*</span></label>
                        <input type="date" id="modalWorkDate" class="fz-form-control" required>
                    </div>
                    <div class="fz-form-group" style="margin-bottom:0;">
                        <label for="modalStartTime" class="fz-form-label">Giờ bắt đầu <span style="color:#ef4444;">*</span></label>
                        <input type="time" id="modalStartTime" class="fz-form-control" required>
                    </div>
                    <div class="fz-form-group" style="margin-bottom:0;">
                        <label for="modalEndTime" class="fz-form-label">Giờ kết thúc <span style="color:#ef4444;">*</span></label>
                        <input type="time" id="modalEndTime" class="fz-form-control" required>
                    </div>
                </div>

                <!-- Lặp lại theo thứ trong tuần -->
                <div id="recurringWrap" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px; margin-top:1rem;">
                    <label style="display:flex; align-items:center; gap:8px; font-weight:700; font-size:0.9rem; color:#0f172a; cursor:pointer;">
                        <input type="checkbox" id="chkRecurring" style="width:16px; height:16px; accent-color:#16a34a;">
                        Lặp lại theo thứ trong tuần
                    </label>

                    <div id="recurringDetails" style="display:none; margin-top:10px; padding-top:10px; border-top:1px dashed #cbd5e1;">
                        <div style="font-size:0.8rem; color:#64748b; margin-bottom:6px;">Chọn các ngày trong tuần:</div>
                        <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
                            <label style="font-size:0.85rem; font-weight:600;"><input type="checkbox" name="recurDay" value="1"> T2</label>
                            <label style="font-size:0.85rem; font-weight:600;"><input type="checkbox" name="recurDay" value="2"> T3</label>
                            <label style="font-size:0.85rem; font-weight:600;"><input type="checkbox" name="recurDay" value="3"> T4</label>
                            <label style="font-size:0.85rem; font-weight:600;"><input type="checkbox" name="recurDay" value="4"> T5</label>
                            <label style="font-size:0.85rem; font-weight:600;"><input type="checkbox" name="recurDay" value="5"> T6</label>
                            <label style="font-size:0.85rem; font-weight:600;"><input type="checkbox" name="recurDay" value="6"> T7</label>
                            <label style="font-size:0.85rem; font-weight:600;"><input type="checkbox" name="recurDay" value="0"> CN</label>
                        </div>
                        <div style="display:flex; align-items:center; gap:8px;">
                            <span style="font-size:0.85rem; color:#475569;">Thời gian áp dụng:</span>
                            <select id="selRecurWeeks" class="fz-form-control" style="width:auto; font-size:0.85rem; padding:3px 8px;">
                                <option value="1">1 tuần tới</option>
                                <option value="2" selected>2 tuần tới</option>
                                <option value="4">4 tuần tới (1 tháng)</option>
                            </select>
                        </div>
                    </div>
                </div>

            </div>
            <div class="fz-modal-footer">
                <button type="button" class="fz-btn fz-btn--secondary" id="btnScheduleOptions" hidden>Tùy chọn ca</button>
                <button type="button" class="fz-btn fz-btn--secondary" id="btnCancelScheduleModal">Hủy</button>
                <button type="submit" class="fz-btn fz-btn--primary" id="btnSaveScheduleModal">💾 Lưu khung giờ</button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================== -->
<!-- MODAL 2: ĐĂNG KÝ NGHỈ / KHÓA LỊCH          -->
<!-- ========================================== -->
<div class="fz-modal-backdrop" id="modalLeave">
    <div class="fz-modal-dialog">
        <div class="fz-modal-header">
            <h3 class="fz-modal-title">🏖️ Đăng ký nghỉ / Khóa lịch</h3>
            <button type="button" class="btn-close" id="btnCloseLeaveModal" aria-label="Đóng"></button>
        </div>
        <form novalidate id="formLeaveModal">
            <div class="fz-modal-body">
                <p style="font-size:0.85rem; color:#64748b; margin-bottom:1rem;">
                    Hội viên sẽ không thể đặt lịch trong thời gian bạn nghỉ.
                </p>

                <div class="fz-form-group">
                    <label for="leaveDate" class="fz-form-label">Ngày nghỉ <span style="color:#ef4444;">*</span></label>
                    <input type="date" id="leaveDate" class="fz-form-control" required>
                </div>

                <div style="margin-bottom:1rem;">
                    <label class="fz-form-label">Phạm vi nghỉ</label>
                    <div style="display:flex; gap:16px;">
                        <label style="display:flex; align-items:center; gap:6px; font-size:0.9rem; cursor:pointer;">
                            <input type="radio" name="leaveScope" value="all_day" checked style="accent-color:#16a34a;"> Nghỉ cả ngày
                        </label>
                        <label style="display:flex; align-items:center; gap:6px; font-size:0.9rem; cursor:pointer;">
                            <input type="radio" name="leaveScope" value="partial" style="accent-color:#16a34a;"> Nghỉ theo khung giờ
                        </label>
                    </div>
                </div>

                <div id="leavePartialTimes" style="display:none; grid-template-columns: 1fr 1fr; gap:1rem; margin-bottom:1rem;">
                    <div class="fz-form-group" style="margin-bottom:0;">
                        <label for="leaveStartTime" class="fz-form-label">Từ giờ</label>
                        <input type="time" id="leaveStartTime" class="fz-form-control">
                    </div>
                    <div class="fz-form-group" style="margin-bottom:0;">
                        <label for="leaveEndTime" class="fz-form-label">Đến giờ</label>
                        <input type="time" id="leaveEndTime" class="fz-form-control">
                    </div>
                </div>

                <div class="fz-form-group" style="margin-bottom:0;">
                    <label for="leaveReason" class="fz-form-label">Lý do nghỉ <span style="color:#ef4444;">*</span></label>
                    <textarea id="leaveReason" class="fz-form-control" placeholder="Ví dụ: Bận việc gia đình, ốm, đi công tác..." required rows="3"></textarea>
                </div>

                <div id="leaveModalFeedback" style="margin-top:12px; display:none; padding:10px; border-radius:8px; font-size:0.85rem;"></div>
            </div>
            <div class="fz-modal-footer">
                <button type="button" class="fz-btn fz-btn--secondary" id="btnCancelLeaveModal">Hủy</button>
                <button type="submit" class="fz-btn fz-btn--primary" id="btnSaveLeaveModal">🏖️ Xác nhận nghỉ</button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================== -->
<!-- MODAL 3: CHI TIẾT BOOKING & HỘI VIÊN       -->
<!-- ========================================== -->
<?php endif; ?>
<div class="fz-modal-backdrop" id="modalBookingDetail">
    <div class="fz-modal-dialog">
        <div class="fz-modal-header">
            <h3 class="fz-modal-title">📋 Chi tiết lịch hẹn huấn luyện</h3>
            <button type="button" class="btn-close" id="btnCloseDetailModal" aria-label="Đóng"></button>
        </div>
        <div class="fz-modal-body" id="modalDetailContent">
            <!-- Dynamic Content -->
        </div>
        <div class="fz-modal-footer" id="modalDetailActions">
            <!-- Dynamic Actions -->
        </div>
    </div>
</div>

<script src="<?= fitzoneAssetUrl('../../assets/js/api-client.js') ?>"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/booking-history.js') ?>"></script>
<script src="../../assets/js/dashboard.js"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/components.js') ?>"></script>

<script>
document.addEventListener("DOMContentLoaded", function () {
    'use strict';

    const API = new FitzoneAPI('../../../backend/api/booking/', document.getElementById('pageCsrfToken').value);

    // DOM Elements
    const calendarGrid = document.getElementById("calendarWeekGrid");
    const calendarRangeTitle = document.getElementById("calendarRangeTitle");
    const btnPrevWeek = document.getElementById("btnPrevWeek");
    const btnCurrentWeek = document.getElementById("btnCurrentWeek");
    const btnNextWeek = document.getElementById("btnNextWeek");

    const bookingsElement = document.getElementById("trainerBookings");
    const historyElement = document.getElementById("historyBookingsList");
    const leavesElement = document.getElementById("trainerLeavesList");
    const searchInput = document.getElementById("bookingSearchInput");
    const historyFilters = document.getElementById("sessionHistoryFilters");
    const historyPager = document.getElementById("historyBookingsPager");

    // Modals & Forms
    const modalSchedule = document.getElementById("modalSchedule");
    const formScheduleModal = document.getElementById("formScheduleModal");
    const modalWorkDate = document.getElementById("modalWorkDate");
    const modalStartTime = document.getElementById("modalStartTime");
    const modalEndTime = document.getElementById("modalEndTime");
    const modalScheduleId = document.getElementById("modalScheduleId");
    const chkRecurring = document.getElementById("chkRecurring");
    const recurringDetails = document.getElementById("recurringDetails");
    const recurringWrap = document.getElementById("recurringWrap");

    const modalLeave = document.getElementById("modalLeave");
    const formLeaveModal = document.getElementById("formLeaveModal");
    const leaveDate = document.getElementById("leaveDate");
    const leaveStartTime = document.getElementById("leaveStartTime");
    const leaveEndTime = document.getElementById("leaveEndTime");
    const leaveReason = document.getElementById("leaveReason");
    const leavePartialTimes = document.getElementById("leavePartialTimes");

    const modalBookingDetail = document.getElementById("modalBookingDetail");
    const modalDetailContent = document.getElementById("modalDetailContent");
    const modalDetailActions = document.getElementById("modalDetailActions");

    // State Variables
    let allSchedules = [];
    let allBookings = [];
    let allLeaves = [];
    let currentWeekOffset = 0; // 0 = current week, -1 = last week, 1 = next week
    let currentBookingFilter = 'all';
    let bookingSearchQuery = '';
    let sessionFilters = { status: 'all', from: '', to: '' };
    const canCompleteBooking = booking =>
        booking.status === 'confirmed' && !booking.pending_change_request_id && Number(booking.can_complete) === 1;

    // Initialize Minimum Date
    const todayIso = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Ho_Chi_Minh', year: 'numeric', month: '2-digit', day: '2-digit'
    }).format(new Date());
    const calendarDay = value => new Date(value + 'T00:00:00Z');
    const dateKey = value => value.toISOString().slice(0, 10);
    if (modalWorkDate) {
        modalWorkDate.min = todayIso;
        modalWorkDate.value = todayIso;
        leaveDate.min = todayIso;
        leaveDate.value = todayIso;
    }

    // ==========================================
    // TAB NAVIGATION
    // ==========================================
    document.querySelectorAll('.view-mode-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.view-mode-btn').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.tab-pane').forEach(p => p.style.display = 'none');

            btn.classList.add('active');
            const targetTab = btn.dataset.tab;
            if (targetTab === 'calendar') document.getElementById('tabContentCalendar').style.display = 'block';
            if (targetTab === 'bookings') document.getElementById('tabContentBookings').style.display = 'block';
            if (targetTab === 'history') document.getElementById('tabContentHistory').style.display = 'block';
            if (targetTab === 'leaves') document.getElementById('tabContentLeaves').style.display = 'block';
        });
    });

    // ==========================================
    // DATA LOADING
    // ==========================================
    async function loadAllData() {
        try {
            const [schedulesRes, bookingsRes, leavesRes] = await Promise.all([
                calendarGrid ? API.get('trainer-schedules.php').catch(() => ({ data: [] })) : [],
                API.get('trainer-bookings.php').catch(() => ({ data: [] })),
                calendarGrid ? API.get('trainer-leaves.php').catch(() => ({ data: [] })) : []
            ]);

            allSchedules = (schedulesRes && schedulesRes.data) ? schedulesRes.data : (Array.isArray(schedulesRes) ? schedulesRes : []);
            allBookings  = (bookingsRes && bookingsRes.data) ? bookingsRes.data : (Array.isArray(bookingsRes) ? bookingsRes : []);
            allLeaves    = (leavesRes && leavesRes.data) ? leavesRes.data : (Array.isArray(leavesRes) ? leavesRes : []);

            updateKpis(allBookings);
            renderCalendar(!calendarGrid?.querySelector('.calendar-day-col'));
            renderBookings();
            renderHistory();
            renderLeaves();
        } catch (err) {
            console.error("Load data error:", err);
            FitzoneToast.show("Không thể tải toàn bộ dữ liệu: " + err.message, "error");
        }
    }

    function updateKpis(bookings) {
        let todayCount = 0;
        let pendingCount = 0;
        let changeCount = 0;
        let completedCount = 0;
        let activeBookingsCount = 0;
        let historyCount = 0;

        bookings.forEach(b => {
            if (b.work_date === todayIso && b.status !== 'cancelled' && b.status !== 'rejected') {
                todayCount++;
            }
            if (b.status === 'pending') {
                pendingCount++;
                activeBookingsCount++;
            }
            if (b.status === 'confirmed') {
                activeBookingsCount++;
            }
            if (b.status === 'completed') {
                completedCount++;
                historyCount++;
            }
            if (['cancelled', 'rejected', 'expired'].includes(b.status)) {
                historyCount++;
            }
            if (b.pending_change_request_id) {
                changeCount++;
            }
        });

        const setCount = (id, count) => {
            const element = document.getElementById(id);
            if (element) element.textContent = count;
        };
        setCount('kpiToday', todayCount);
        setCount('kpiTodaySub', todayCount > 0 ? `${todayCount} ca tập cần thực hiện` : 'Không có ca tập nào');
        setCount('kpiPending', pendingCount);
        setCount('kpiChange', changeCount);
        setCount('kpiCompleted', completedCount);

        // Tab counts
        setCount('tabCountActiveBookings', activeBookingsCount);
        setCount('tabCountHistory', historyCount);
        setCount('tabCountLeaves', allLeaves.length);

        // Sub filter counts
        setCount('countAll', activeBookingsCount);
        setCount('countPending', pendingCount);
        setCount('countConfirmed', bookings.filter(b => b.status === 'confirmed').length);
        setCount('countReadyToComplete', bookings.filter(canCompleteBooking).length);
        setCount('countChange', changeCount);
    }

    // ==========================================
    // 1. WEEKLY CALENDAR RENDERING
    // ==========================================
    function getStartOfWeek(date, offsetWeeks = 0) {
        const d = new Date(date);
        const day = d.getUTCDay();
        const diff = d.getUTCDate() - day + (day === 0 ? -6 : 1);
        d.setUTCDate(diff + (offsetWeeks * 7));
        return d;
    }

    function canEditSlot(slot) {
        return slot.status === 'available' && !Number(slot.has_booking) && !Number(slot.has_pending_change)
            && Date.parse(`${slot.work_date}T${slot.start_time}+07:00`) > Date.now();
    }

    function renderCalendar(showToday = false) {
        if (!calendarGrid) return;
        const startMonday = getStartOfWeek(calendarDay(todayIso), currentWeekOffset);
        const weekDays = [];

        for (let i = 0; i < 7; i++) {
            const d = new Date(startMonday);
            d.setUTCDate(startMonday.getUTCDate() + i);
            weekDays.push(d);
        }

        const endSunday = weekDays[6];

        const formatDate = d => FitzoneUI.formatDate(dateKey(d));
        calendarRangeTitle.textContent = `${formatDate(startMonday)} – ${formatDate(endSunday)}`;
        btnCurrentWeek.textContent = currentWeekOffset === 0 ? 'Tuần này' : 'Về tuần này';

        const dayNames = ['Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7', 'Chủ nhật'];

        calendarGrid.innerHTML = weekDays.map((dateObj, idx) => {
            const dateStr = dateKey(dateObj);
            const isToday = dateStr === todayIso;

            const dayLeaves = allLeaves.filter(leave => leave.leave_date === dateStr);
            const daySchedules = allSchedules.filter(s => s.work_date === dateStr);
            const dayBookings = allBookings.filter(b => b.work_date === dateStr
                && !['cancelled', 'rejected', 'expired'].includes(b.status));

            const hours = slot => `${slot.start_time.slice(0, 5)}–${slot.end_time.slice(0, 5)}`;
            const cards = dayLeaves.map(leave => ({
                start: leave.start_time || '',
                html: `
                    <div class="cal-card leave" title="${FitzoneUI.escape(leave.reason || '')}">
                        <span class="cal-card-time">${leave.start_time ? hours(leave) : 'Cả ngày'}</span>
                        <span class="cal-card-title">Đã đăng ký nghỉ</span>
                        <span class="cal-card-sub">${FitzoneUI.escape(leave.reason || '')}</span>
                    </div>
                `
            }));

            dayBookings.forEach(booking => {
                const tones = { confirmed: 'confirmed', pending: 'pending', awaitingpayment: 'pending', completed: 'past' };
                const badgeLabel = FitzoneUI.bookingStatusLabel(booking.status);

                cards.push({
                    start: booking.start_time,
                    html: `
                        <button type="button" class="cal-card ${tones[booking.status] || 'past'}" data-click-booking="${Number(booking.booking_id)}">
                            <span class="cal-card-time">${hours(booking)}</span>
                            <span class="cal-card-title" title="${FitzoneUI.escape(booking.member_name)}">${FitzoneUI.escape(booking.member_name)}</span>
                            <span class="cal-card-sub">${badgeLabel}${booking.pending_change_request_id ? ' · Chờ đổi lịch' : ''}</span>
                        </button>
                    `
                });
            });

            daySchedules.forEach(slot => {
                if (dayBookings.some(b => b.schedule_id == slot.schedule_id)) return;
                const isOpen = slot.status === 'available';
                const editable = canEditSlot(slot);
                const proposed = Number(slot.has_pending_change);
                const past = Date.parse(`${slot.work_date}T${slot.start_time}+07:00`) <= Date.now();
                const tone = !isOpen ? 'leave' : proposed ? 'pending' : past ? 'past' : 'open';
                const label = !isOpen ? 'Đã khóa' : proposed ? 'Chờ đổi lịch' : past ? 'Đã bắt đầu' : 'Ca mở';
                cards.push({
                    start: slot.start_time,
                    html: `
                        <button type="button" class="cal-card ${tone}" data-click-slot="${Number(slot.schedule_id)}">
                            <span class="cal-card-time">${hours(slot)}</span>
                            <span class="cal-card-title">${label}</span>
                            <span class="cal-card-sub">${editable ? 'Chỉnh ca' : 'Tùy chọn ca'}</span>
                        </button>`
                });
            });

            const cardsHtml = cards.sort((a, b) => a.start.localeCompare(b.start)).map(card => card.html).join('');

            return `
                <section class="calendar-day-col ${isToday ? 'is-today' : ''}" aria-label="${dayNames[idx]}, ${formatDate(dateObj)}">
                    <div class="calendar-day-header">
                        <div class="calendar-day-name">${dayNames[idx]}</div>
                        <time class="calendar-day-number" datetime="${dateStr}">${String(dateObj.getUTCDate()).padStart(2, '0')}</time>
                        ${isToday ? '<span class="calendar-today">Hôm nay</span>' : ''}
                    </div>
                    <div class="calendar-day-body">
                        ${cardsHtml || '<p class="calendar-day-empty">Chưa có lịch</p>'}
                        ${dateStr >= todayIso ? `<button type="button" class="cal-add-btn" data-add-date="${dateStr}" aria-label="Thêm ca ngày ${formatDate(dateObj)}">
                            <span aria-hidden="true">+</span> Thêm ca
                        </button>` : ''}
                    </div>
                </section>
            `;
        }).join('');
        if (showToday) {
            const today = calendarGrid.querySelector('.is-today');
            calendarGrid.scrollLeft = today
                ? calendarGrid.scrollLeft + today.getBoundingClientRect().left - calendarGrid.getBoundingClientRect().left
                : 0;
        }
    }

    // Week navigation controls
    btnPrevWeek?.addEventListener('click', () => {
        currentWeekOffset--;
        renderCalendar();
        calendarGrid.scrollLeft = 0;
    });
    btnCurrentWeek?.addEventListener('click', () => {
        currentWeekOffset = 0;
        renderCalendar(true);
    });
    btnNextWeek?.addEventListener('click', () => {
        currentWeekOffset++;
        renderCalendar();
        calendarGrid.scrollLeft = 0;
    });

    // Calendar item clicks
    calendarGrid?.addEventListener('click', function (e) {
        // 1. Click Add Slot on a specific day
        const addBtn = e.target.closest('[data-add-date]');
        if (addBtn) {
            openScheduleModal(addBtn.dataset.addDate);
            return;
        }

        // 2. Click Booking Card
        const bookingCard = e.target.closest('[data-click-booking]');
        if (bookingCard) {
            const bookingId = bookingCard.dataset.clickBooking;
            const booking = allBookings.find(b => b.booking_id == bookingId);
            if (booking) openBookingDetailModal(booking);
            return;
        }

        // 3. Click Open Slot
        const slotCard = e.target.closest('[data-click-slot]');
        if (slotCard) {
            const slot = allSchedules.find(item => String(item.schedule_id) === slotCard.dataset.clickSlot);
            if (!slot) return;
            if (canEditSlot(slot)) openScheduleModal(slot.work_date, slot);
            else handleSlotAction(slot);
        }
    });

    async function handleSlotAction(slot) {
        const slotId = slot.schedule_id;
        const date = FitzoneUI.formatDate(slot.work_date);
        const hours = `${slot.start_time.slice(0, 5)} – ${slot.end_time.slice(0, 5)}`;
        const isOpen = slot.status === 'available';
        const choice = await FitzoneModal.confirmAsync(
            "Tùy chọn khung giờ làm việc",
            `Khung giờ: ${hours} ngày ${date}\nBạn muốn thực hiện thao tác nào?`,
            {
                confirmLabel: "🗑️ Xóa vĩnh viễn",
                confirmClass: "fz-btn fz-btn--danger",
                cancelLabel: isOpen ? "Khóa nhận lịch" : "Đóng"
            }
        );

        if (choice === true) {
            // Delete permanently
            try {
                await API.delete('trainer-schedules.php', { schedule_id: slotId, permanent: true });
                FitzoneToast.show("Đã xóa khung giờ làm việc thành công.", "success");
                await loadAllData();
            } catch (err) {
                FitzoneToast.show(err.message, "error");
            }
        } else if (choice === false && isOpen) {
            // Deactivate
            try {
                await API.delete('trainer-schedules.php', { schedule_id: slotId });
                FitzoneToast.show("Đã khóa khung giờ làm việc thành công.", "success");
                await loadAllData();
            } catch (err) {
                FitzoneToast.show(err.message, "error");
            }
        }
    }

    // ==========================================
    // 2. BOOKINGS TAB RENDERING
    // ==========================================
    function renderBookings() {
        if (!bookingsElement) return;

        let activeList = allBookings.filter(b => ['pending', 'confirmed'].includes(b.status));

        // Filter tabs
        if (currentBookingFilter === 'pending') {
            activeList = activeList.filter(b => b.status === 'pending');
        } else if (currentBookingFilter === 'confirmed') {
            activeList = activeList.filter(b => b.status === 'confirmed');
        } else if (currentBookingFilter === 'ready-to-complete') {
            activeList = activeList.filter(canCompleteBooking);
        } else if (currentBookingFilter === 'change') {
            activeList = activeList.filter(b => Boolean(b.pending_change_request_id));
        }

        // Search
        if (bookingSearchQuery.trim() !== '') {
            const q = bookingSearchQuery.toLowerCase().trim();
            activeList = activeList.filter(b =>
                (b.member_name || '').toLowerCase().includes(q) ||
                (b.member_phone || '').toLowerCase().includes(q)
            );
        }

        if (activeList.length === 0) {
            bookingsElement.innerHTML = `
                <div class="fz-empty-state" style="border:1px dashed #e2e8f0; padding:2.5rem 1rem;">
                    <div class="fz-empty-state__title">Không có booking nào</div>
                    <div class="fz-empty-state__text">Hiện không có lịch tập nào khớp với bộ lọc của bạn.</div>
                </div>`;
            return;
        }

        bookingsElement.innerHTML = activeList.map(booking => {
            const actions = [];

            if (booking.pending_change_request_id) {
                actions.push(renderChangeActions(booking));
            } else if (booking.status === 'pending') {
                actions.push(`
                    <button type="button" class="fz-btn fz-btn--primary fz-btn--sm" data-action="confirm" data-booking-id="${booking.booking_id}">
                        ✅ Xác nhận
                    </button>
                    <button type="button" class="fz-btn fz-btn--danger fz-btn--sm" data-action="reject" data-booking-id="${booking.booking_id}">
                        ❌ Từ chối
                    </button>
                `);
            }

            if (!booking.pending_change_request_id && booking.status === 'confirmed') {
                if (canCompleteBooking(booking)) actions.push(`
                    <button type="button" class="fz-btn fz-btn--primary fz-btn--sm" data-action="complete" data-booking-id="${booking.booking_id}">
                        🎯 Hoàn thành
                    </button>
                `);
                if (Number(booking.can_cancel) === 1) actions.push(`
                    <button type="button" class="fz-btn fz-btn--secondary fz-btn--sm" style="color:#ef4444; border-color:#fca5a5;" data-action="cancel" data-booking-id="${booking.booking_id}">
                        🚫 Hủy lịch
                    </button>
                `);
            }

            actions.push(`
                <button type="button" class="fz-btn fz-btn--secondary fz-btn--sm" data-action="view-detail" data-booking-id="${booking.booking_id}">
                    👁️ Chi tiết
                </button>
            `);

            return `
                <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:14px; padding:1.25rem; display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:1rem; box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                    <div style="flex:1; min-width:min(100%, 280px);">
                        <div style="display:flex; align-items:center; gap:0.65rem; margin-bottom:0.4rem; flex-wrap:wrap;">
                            <div style="background:#16a34a; color:#ffffff; width:34px; height:34px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:0.9rem;">
                                ${(booking.member_name || 'U').trim().charAt(0).toUpperCase()}
                            </div>
                            <h3 style="margin:0; font-size:1.05rem; font-weight:700; color:#0f172a;">
                                ${FitzoneUI.escape(booking.member_name)}
                            </h3>
                            ${FitzoneUI.statusBadge(booking.status, FitzoneUI.bookingStatusLabel(booking.status))}
                            ${booking.member_phone ? `<a href="tel:${FitzoneUI.escape(booking.member_phone)}" style="font-size:0.85rem; color:#2563eb; text-decoration:none; font-weight:600;">📞 ${FitzoneUI.escape(booking.member_phone)}</a>` : ''}
                        </div>

                        ${booking.pending_change_request_id ? renderChangeComparison(booking) : `
                        <div style="color:#475569; font-size:0.875rem; line-height:1.6; margin-top:0.3rem;">
                            📅 Ngày tập: <strong style="color:#0f172a;">${FitzoneUI.formatDate(booking.work_date)}</strong> ·
                            ⏰ Giờ tập: <strong style="color:#0f172a;">${booking.start_time.slice(0, 5)} - ${booking.end_time.slice(0, 5)}</strong>
                        </div>`}

                        ${booking.note ? `<div style="background:#f8fafc; border-left:3px solid #cbd5e1; padding:0.4rem 0.75rem; border-radius:4px; margin-top:0.4rem; font-size:0.825rem; color:#475569;"><strong>Ghi chú:</strong> ${FitzoneUI.escape(booking.note)}</div>` : ''}
                    </div>

                    <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap; align-self:center;">
                        ${actions.join('')}
                    </div>
                </div>
            `;
        }).join('');
    }

    // Filter tabs click
    document.querySelectorAll('#bookingFilterTabs .fz-filter-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            document.querySelectorAll('#bookingFilterTabs .fz-filter-tab').forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            currentBookingFilter = tab.dataset.filter;
            renderBookings();
        });
    });

    // Search input
    searchInput?.addEventListener('input', (e) => {
        bookingSearchQuery = e.target.value;
        renderBookings();
    });
    document.getElementById('bookingSearchButton')?.addEventListener('click', () => {
        bookingSearchQuery = searchInput.value;
        renderBookings();
    });

    // ==========================================
    // 3. SESSION HISTORY RENDERING
    // ==========================================
    function renderChangeComparison(booking) {
        const duration = booking.duration_minutes ? ` (${Number(booking.duration_minutes)} phút)` : '';
        return `
            <section class="booking-change-comparison" aria-label="Yêu cầu đổi lịch">
                <dl class="booking-change-slot">
                    <dt>Lịch hiện tại</dt>
                    <dd class="booking-change-slot__date">${FitzoneUI.formatDate(booking.work_date)}</dd>
                    <dd>${FitzoneUI.formatTime(booking.start_time)} – ${FitzoneUI.formatTime(booking.end_time)}${duration}</dd>
                </dl>
                <dl class="booking-change-slot booking-change-slot--proposed">
                    <dt>Lịch đề nghị</dt>
                    <dd class="booking-change-slot__date">${FitzoneUI.formatDate(booking.requested_work_date)}</dd>
                    <dd>${FitzoneUI.formatTime(booking.requested_start_time)} – ${FitzoneUI.formatTime(booking.requested_end_time)}</dd>
                </dl>
                <p class="booking-change-reason"><strong>Lý do:</strong> ${FitzoneUI.escape(booking.change_request_reason || 'Không có')}</p>
            </section>`;
    }

    function renderChangeActions(booking) {
        const ids = `data-booking-id="${Number(booking.booking_id)}" data-request-id="${Number(booking.pending_change_request_id)}"`;
        return `
            <button type="button" class="fz-btn fz-btn--primary fz-btn--sm" data-change-action="approve" ${ids}>Duyệt đổi lịch</button>
            <button type="button" class="fz-btn fz-btn--danger fz-btn--sm" data-change-action="reject" ${ids}>Từ chối đổi lịch</button>
        `;
    }

    function renderHistory() {
        if (!historyElement) return;
        historyPager.replaceChildren();
        const { status, from, to } = sessionFilters;
        const historyList = allBookings.filter(booking =>
            ['completed', 'cancelled', 'rejected', 'expired'].includes(booking.status) &&
            (status === 'all' || booking.status === status) &&
            (!from || booking.work_date >= from) &&
            (!to || booking.work_date <= to)
        ).sort((a, b) => b.work_date.localeCompare(a.work_date) || b.start_time.localeCompare(a.start_time));

        if (historyList.length === 0) {
            historyElement.innerHTML = `
                <div class="fz-empty-state" style="border:1px dashed #e2e8f0; padding:2.5rem 1rem;">
                    <div class="fz-empty-state__icon">📜</div>
                    <div class="fz-empty-state__title">Không có buổi tập phù hợp</div>
                    <div class="fz-empty-state__text">Bạn có thể đổi khoảng ngày hoặc trạng thái để tìm lại.</div>
                </div>`;
            return;
        }

        historyElement.innerHTML = historyList.map(booking => {
            const isCompleted = booking.status === 'completed';
            const iconBg = isCompleted ? '#dcfce7' : '#fee2e2';
            const iconColor = isCompleted ? '#16a34a' : '#ef4444';
            const icon = isCompleted ? '🎯' : '🚫';

            return `
                <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:12px; padding:1.15rem; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem;">
                    <div style="display:flex; align-items:center; gap:0.85rem;">
                        <div style="background:${iconBg}; color:${iconColor}; width:42px; height:42px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:1.3rem;">
                            ${icon}
                        </div>
                        <div>
                            <div style="display:flex; align-items:center; gap:0.6rem; flex-wrap:wrap;">
                                <strong style="color:#0f172a; font-size:1rem;">${FitzoneUI.escape(booking.member_name)}</strong>
                                ${FitzoneUI.statusBadge(booking.status, booking.status === 'expired' ? 'Hết hạn giữ chỗ' : FitzoneUI.bookingStatusLabel(booking.status))}
                                ${booking.fee_snapshot && Number(booking.fee_snapshot) > 0 ? `<span class="fz-badge fz-badge--success" style="font-size:0.75rem;">+${FitzoneUI.formatCurrency(booking.fee_snapshot)}</span>` : ''}
                            </div>
                            <div style="color:#64748b; font-size:0.85rem; margin-top:2px;">
                                📅 ${FitzoneUI.formatDate(booking.work_date)} (${booking.start_time.slice(0, 5)} - ${booking.end_time.slice(0, 5)})
                                ${booking.member_phone ? `· 📞 ${FitzoneUI.escape(booking.member_phone)}` : ''}
                            </div>
                            ${booking.cancel_reason ? `<div style="font-size:0.8rem; color:#991b1b; margin-top:3px;"><em>Lý do hủy/từ chối: "${FitzoneUI.escape(booking.cancel_reason)}"</em></div>` : ''}
                        </div>
                    </div>
                    <div>
                        <button type="button" class="fz-btn fz-btn--secondary fz-btn--sm" data-action="view-detail" data-booking-id="${booking.booking_id}">
                            Chi tiết
                        </button>
                    </div>
                </div>
            `;
        }).join('');
        FitzoneTable.paginate(historyElement, historyPager);
    }

    historyFilters?.addEventListener('submit', event => {
        event.preventDefault();
        const next = Object.fromEntries(new FormData(historyFilters));
        const end = historyFilters.elements.namedItem('to');
        FormErrors.clear(end);
        if (next.from && next.to && next.from > next.to) {
            FormErrors.show(end, 'Ngày kết thúc phải từ ngày bắt đầu trở đi.');
            end.focus();
            return;
        }
        sessionFilters = next;
        renderHistory();
    });
    historyFilters?.addEventListener('reset', () => {
        FormErrors.clear(historyFilters.elements.namedItem('to'));
        sessionFilters = { status: 'all', from: '', to: '' };
        renderHistory();
    });

    // ==========================================
    // 4. LEAVES RENDERING
    // ==========================================
    function renderLeaves() {
        if (!leavesElement) return;
        if (!leavesElement) return;

        if (allLeaves.length === 0) {
            leavesElement.innerHTML = `
                <div class="fz-empty-state" style="border:1px dashed #e2e8f0; padding:2rem 1rem;">
                    <div class="fz-empty-state__icon">🏖️</div>
                    <div class="fz-empty-state__title">Chưa có ngày nghỉ nào</div>
                </div>`;
            return;
        }

        leavesElement.innerHTML = allLeaves.map(leave => {
            const timeDesc = leave.start_time && leave.end_time
                ? `${leave.start_time.slice(0, 5)} - ${leave.end_time.slice(0, 5)}`
                : 'Cả ngày';

            return `
                <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:12px; padding:1rem 1.25rem; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem;">
                    <div style="display:flex; align-items:center; gap:0.85rem;">
                        <div style="background:#fef2f2; width:44px; height:44px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:1.3rem;">
                            🏖️
                        </div>
                        <div>
                            <div style="display:flex; align-items:center; gap:0.6rem;">
                                <strong style="color:#0f172a; font-size:1rem;">${FitzoneUI.formatDate(leave.leave_date)}</strong>
                                <span class="fz-badge fz-badge--neutral">${timeDesc}</span>
                            </div>
                            <div style="color:#64748b; font-size:0.85rem; margin-top:2px;">
                                Lý do: <strong>${FitzoneUI.escape(leave.reason)}</strong>
                            </div>
                        </div>
                    </div>
                    <div>
                        <button type="button" class="fz-btn fz-btn--danger fz-btn--sm" data-cancel-leave="${leave.id}">
                            🗑️ Hủy nghỉ
                        </button>
                    </div>
                </div>
            `;
        }).join('');
    }

    // Cancel Leave
    leavesElement?.addEventListener('click', async function (e) {
        const btn = e.target.closest('[data-cancel-leave]');
        if (!btn) return;
        const leaveId = btn.dataset.cancelLeave;

        const confirmed = await FitzoneModal.confirmAsync(
            "Hủy ngày nghỉ",
            "Bạn có chắc chắn muốn hủy đăng ký nghỉ này?",
            { confirmLabel: "Xác nhận hủy", confirmClass: "fz-btn fz-btn--danger" }
        );
        if (!confirmed) return;

        try {
            await API.delete('trainer-leaves.php', { id: leaveId });
            FitzoneToast.show("Đã hủy đăng ký nghỉ thành công.", "success");
            await loadAllData();
        } catch (err) {
            FitzoneToast.show(err.message, "error");
        }
    });

    // ==========================================
    // 5. SCHEDULE MODAL (ADD / EDIT / RECURRING)
    // ==========================================
    const scheduleOptions = document.getElementById('btnScheduleOptions');

    function openScheduleModal(presetDate = todayIso, slot = null) {
        formScheduleModal.reset();
        modalScheduleId.value = slot?.schedule_id || '';
        document.getElementById('modalScheduleTitle').textContent = slot ? 'Chỉnh ca làm việc' : 'Thêm ca làm việc';
        recurringWrap.hidden = Boolean(slot);
        recurringDetails.style.display = 'none';
        scheduleOptions.hidden = !slot;
        modalWorkDate.value = presetDate;
        modalStartTime.value = slot?.start_time.slice(0, 5) || '08:00';
        modalEndTime.value = slot?.end_time.slice(0, 5) || '10:00';
        modalSchedule.style.display = 'flex';
        modalWorkDate.focus();
    }

    document.getElementById('btnOpenScheduleModal')?.addEventListener('click', () => openScheduleModal());
    document.getElementById('btnCloseScheduleModal')?.addEventListener('click', () => modalSchedule.style.display = 'none');
    document.getElementById('btnCancelScheduleModal')?.addEventListener('click', () => modalSchedule.style.display = 'none');
    scheduleOptions?.addEventListener('click', () => {
        const slot = allSchedules.find(item => String(item.schedule_id) === modalScheduleId.value);
        if (!slot) return;
        modalSchedule.style.display = 'none';
        handleSlotAction(slot);
    });
    modalSchedule?.addEventListener('keydown', event => {
        if (event.key === 'Escape') modalSchedule.style.display = 'none';
    });

    // Preset buttons
    document.querySelectorAll('[data-modal-preset]').forEach(btn => {
        btn.addEventListener('click', () => {
            const p = btn.dataset.modalPreset;
            if (p === 'morning') {
                modalStartTime.value = '08:00';
                modalEndTime.value = '10:00';
            } else if (p === 'afternoon') {
                modalStartTime.value = '14:00';
                modalEndTime.value = '16:00';
            } else if (p === 'evening') {
                modalStartTime.value = '18:00';
                modalEndTime.value = '20:00';
            }
        });
    });

    // Toggle recurring
    chkRecurring?.addEventListener('change', () => {
        recurringDetails.style.display = chkRecurring.checked ? 'block' : 'none';
        if (chkRecurring.checked && modalWorkDate.value) {
            // Auto check current date day of week
            const jsDay = calendarDay(modalWorkDate.value).getUTCDay();
            const chk = document.querySelector(`input[name="recurDay"][value="${jsDay}"]`);
            if (chk) chk.checked = true;
        }
    });

    // Submit schedule form
    formScheduleModal?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const save = document.getElementById('btnSaveScheduleModal');
        if (save.disabled) return;

        const workDate = modalWorkDate.value;
        const startTime = modalStartTime.value;
        const endTime = modalEndTime.value;

        // Validations
        if (endTime <= startTime) {
            FormErrors.show(modalEndTime, 'Giờ kết thúc phải lớn hơn giờ bắt đầu.');
            modalEndTime.focus();
            return;
        }

        const scheduleId = Number(modalScheduleId.value);
        const payload = { work_date: workDate, start_time: startTime, end_time: endTime };

        try {
            save.disabled = true;

            if (scheduleId > 0) {
                await API.put('trainer-schedules.php', { ...payload, schedule_id: scheduleId });
                FitzoneToast.show('Đã cập nhật ca làm việc.', 'success');
            } else if (chkRecurring.checked) {
                // Generate batch slots
                const selectedDays = Array.from(document.querySelectorAll('input[name="recurDay"]:checked')).map(cb => parseInt(cb.value));
                if (selectedDays.length === 0) {
                    const day = formScheduleModal.querySelector('[name="recurDay"]');
                    FormErrors.show(day, 'Vui lòng chọn ít nhất một thứ trong tuần để lặp lại.');
                    day.focus();
                    return;
                }

                const weeks = parseInt(document.getElementById('selRecurWeeks').value) || 2;
                const batch = [];
                const startDate = calendarDay(workDate);

                for (let dayOffset = 0; dayOffset < weeks * 7; dayOffset++) {
                    const checkDate = new Date(startDate);
                    checkDate.setUTCDate(startDate.getUTCDate() + dayOffset);
                    const jsDay = checkDate.getUTCDay();

                    if (selectedDays.includes(jsDay)) {
                        batch.push({ ...payload, work_date: dateKey(checkDate) });
                    }
                }

                const res = await API.post('trainer-schedules.php', { batch: batch });
                FitzoneToast.show(res.message || `Đã tạo ${batch.length} khung giờ làm việc thành công!`, "success");
            } else {
                // Single slot
                await API.post('trainer-schedules.php', payload);
                FitzoneToast.show("Đã thêm khung giờ làm việc thành công!", "success");
            }

            modalSchedule.style.display = 'none';
            currentWeekOffset = Math.round(
                (getStartOfWeek(calendarDay(workDate)) - getStartOfWeek(calendarDay(todayIso))) / (7 * 86400000)
            );
            await loadAllData();
        } catch (err) {
            FormErrors.summary(formScheduleModal, err.message || 'Lỗi khi lưu khung giờ.');
        } finally {
            save.disabled = false;
        }
    });

    // ==========================================
    // 6. LEAVE MODAL LOGIC
    // ==========================================
    function openLeaveModal() {
        formLeaveModal.reset();
        leaveDate.value = todayIso;
        leavePartialTimes.style.display = 'none';
        document.getElementById('leaveModalFeedback').style.display = 'none';
        modalLeave.style.display = 'flex';
    }

    document.getElementById('btnOpenLeaveModal')?.addEventListener('click', openLeaveModal);
    document.getElementById('btnRegisterLeaveFromTab')?.addEventListener('click', openLeaveModal);
    document.getElementById('btnCloseLeaveModal')?.addEventListener('click', () => modalLeave.style.display = 'none');
    document.getElementById('btnCancelLeaveModal')?.addEventListener('click', () => modalLeave.style.display = 'none');

    document.querySelectorAll('input[name="leaveScope"]').forEach(radio => {
        radio.addEventListener('change', (e) => {
            leavePartialTimes.style.display = e.target.value === 'partial' ? 'grid' : 'none';
        });
    });

    formLeaveModal?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const feedback = document.getElementById('leaveModalFeedback');
        feedback.style.display = 'none';

        const isPartial = document.querySelector('input[name="leaveScope"]:checked').value === 'partial';
        const payload = {
            leave_date: leaveDate.value,
            reason: leaveReason.value.trim()
        };

        if (isPartial) {
            payload.start_time = leaveStartTime.value;
            payload.end_time = leaveEndTime.value;
            if (!payload.start_time || !payload.end_time) {
                const field = !payload.start_time ? leaveStartTime : leaveEndTime;
                FormErrors.show(field, 'Vui lòng chọn giờ.');
                field.focus();
                return;
            }
            if (payload.end_time <= payload.start_time) {
                FormErrors.show(leaveEndTime, 'Giờ kết thúc phải lớn hơn giờ bắt đầu.');
                leaveEndTime.focus();
                return;
            }
        }

        try {
            document.getElementById('btnSaveLeaveModal').disabled = true;
            await API.post('trainer-leaves.php', payload);
            FitzoneToast.show("Đã đăng ký nghỉ thành công!", "success");
            modalLeave.style.display = 'none';
            await loadAllData();
        } catch (err) {
            FormErrors.summary(formLeaveModal, err.message || 'Lỗi khi đăng ký nghỉ.');
        } finally {
            document.getElementById('btnSaveLeaveModal').disabled = false;
        }
    });

    // ==========================================
    // 7. BOOKING DETAIL MODAL & ACTIONS
    // ==========================================
    function openBookingDetailModal(b) {
        modalDetailContent.innerHTML = `
            <div style="display:flex; align-items:center; gap:12px; margin-bottom:16px; padding-bottom:14px; border-bottom:1px solid #f1f5f9;">
                <div style="background:#16a34a; color:#fff; width:46px; height:46px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:1.1rem;">
                    ${(b.member_name || 'U').trim().charAt(0).toUpperCase()}
                </div>
                <div>
                    <h4 style="margin:0; font-size:1.15rem; font-weight:800; color:#0f172a;">${FitzoneUI.escape(b.member_name)}</h4>
                    <div style="margin-top:2px;">${FitzoneUI.statusBadge(b.status, b.status === 'expired' ? 'Hết hạn giữ chỗ' : FitzoneUI.bookingStatusLabel(b.status))}</div>
                </div>
            </div>

            <div class="detail-row">
                <span class="detail-label">Số điện thoại:</span>
                <span class="detail-val">
                    ${b.member_phone ? `<a href="tel:${FitzoneUI.escape(b.member_phone)}" style="color:#2563eb; text-decoration:none;">📞 ${FitzoneUI.escape(b.member_phone)}</a>` : 'Chưa cập nhật'}
                </span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Email:</span>
                <span class="detail-val">${FitzoneUI.escape(b.member_email || 'Chưa có')}</span>
            </div>
            ${b.pending_change_request_id ? renderChangeComparison(b) : `
            <div class="detail-row">
                <span class="detail-label">Ngày tập:</span>
                <span class="detail-val">${FitzoneUI.formatDate(b.work_date)}</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Khung giờ:</span>
                <span class="detail-val" style="color:#16a34a;">${b.start_time.slice(0, 5)} - ${b.end_time.slice(0, 5)} ${b.duration_minutes ? `(${b.duration_minutes} phút)` : ''}</span>
            </div>`}
            ${b.fee_snapshot ? `
            <div class="detail-row">
                <span class="detail-label">Thu nhập dự kiến:</span>
                <span class="detail-val" style="color:#16a34a; font-size:1rem;">${FitzoneUI.formatCurrency(b.fee_snapshot)}</span>
            </div>` : ''}

            ${b.note ? `
            <div style="margin-top:12px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px 12px;">
                <div style="font-size:0.8rem; font-weight:700; color:#64748b;">GHI CHÚ CỦA HỘI VIÊN:</div>
                <div style="font-size:0.875rem; color:#334155; margin-top:2px;">${FitzoneUI.escape(b.note)}</div>
            </div>` : ''}

            ${b.cancel_reason ? `
            <div style="margin-top:12px; background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:10px 12px;">
                <div style="font-size:0.8rem; font-weight:700; color:#991b1b;">LÝ DO HỦY / TỪ CHỐI:</div>
                <div style="font-size:0.875rem; color:#b91c1c; margin-top:2px;">${FitzoneUI.escape(b.cancel_reason)}</div>
            </div>` : ''}

            <div class="pt-detail-change-history">${renderChangeHistory(b.change_history)}</div>
        `;

        // Render Action Buttons
        const btns = [];
        if (b.pending_change_request_id) {
            btns.push(renderChangeActions(b));
        } else if (b.status === 'pending') {
            btns.push(`
                <button type="button" class="fz-btn fz-btn--primary" data-action="confirm" data-booking-id="${b.booking_id}">
                    ✅ Xác nhận booking
                </button>
                <button type="button" class="fz-btn fz-btn--danger" data-action="reject" data-booking-id="${b.booking_id}">
                    ❌ Từ chối
                </button>
            `);
        } else if (b.status === 'confirmed') {
            if (canCompleteBooking(b)) btns.push(`
                <button type="button" class="fz-btn fz-btn--primary" data-action="complete" data-booking-id="${b.booking_id}">
                    🎯 Đánh dấu hoàn thành
                </button>
            `);
            if (Number(b.can_cancel) === 1) btns.push(`
                <button type="button" class="fz-btn fz-btn--danger" data-action="cancel" data-booking-id="${b.booking_id}">
                    🚫 Hủy lịch tập
                </button>
            `);
        }

        btns.push(`<button type="button" class="fz-btn fz-btn--secondary" id="btnCloseDetailFooter">Đóng</button>`);
        modalDetailActions.innerHTML = btns.join('');

        modalBookingDetail.style.display = 'flex';
    }

    document.getElementById('btnCloseDetailModal').addEventListener('click', () => modalBookingDetail.style.display = 'none');
    modalBookingDetail.addEventListener('click', (e) => {
        if (e.target.id === 'btnCloseDetailFooter') {
            modalBookingDetail.style.display = 'none';
        }
    });

    // Delegate Booking Actions across main views & modal
    document.addEventListener('click', async function (event) {
        // 1. View detail button
        const viewBtn = event.target.closest('[data-action="view-detail"]');
        if (viewBtn) {
            const bId = viewBtn.dataset.bookingId;
            const b = allBookings.find(x => x.booking_id == bId);
            if (b) openBookingDetailModal(b);
            return;
        }

        // 2. Change Request actions (approve / reject)
        const changeBtn = event.target.closest('[data-change-action]');
        if (changeBtn) {
            const action = changeBtn.dataset.changeAction;
            const bId = changeBtn.dataset.bookingId;
            const reqId = changeBtn.dataset.requestId;
            let reason = "";

            if (action === "reject") {
                reason = await FitzoneModal.prompt(
                    "Từ chối đổi lịch",
                    "Vui lòng nhập lý do từ chối yêu cầu đổi lịch của hội viên:",
                    "",
                    "Nhập lý do..."
                );
                if (reason === null) return;
                if (!reason.trim()) {
                    FitzoneToast.show("Vui lòng nhập lý do từ chối.", "warning");
                    return;
                }
            } else {
                const confirmed = await FitzoneModal.confirmAsync(
                    "Duyệt yêu cầu đổi lịch",
                    "Bạn đồng ý chuyển buổi tập của hội viên sang khung giờ mới?",
                    { confirmLabel: "Đồng ý chuyển lịch", confirmClass: "fz-btn fz-btn--primary" }
                );
                if (!confirmed) return;
            }

            try {
                await API.post('change-request-action.php', {
                    booking_id: bId,
                    request_id: reqId,
                    action: action,
                    reason: reason
                });
                FitzoneToast.show(action === 'approve' ? "Đã duyệt đổi lịch." : "Đã từ chối yêu cầu đổi lịch.", "success", 1600)
                    .classList.add("fz-toast--compact");
                modalBookingDetail.style.display = 'none';
                await loadAllData();
            } catch (err) {
                FitzoneToast.show(err.message, "error");
            }
            return;
        }

        // 3. Primary Booking actions: confirm, reject, complete, cancel
        const actBtn = event.target.closest('[data-action]');
        if (!actBtn || actBtn.dataset.action === 'view-detail') return;

        const action = actBtn.dataset.action;
        const bId = actBtn.dataset.bookingId;
        let reason = "";

        if (action === "reject" || action === "cancel") {
            const title = action === "reject" ? "Từ chối booking" : "Hủy lịch tập";
            const promptLabel = action === "reject" ? "Vui lòng nhập lý do từ chối lịch tập:" : "Vui lòng nhập lý do hủy buổi tập:";
            reason = await FitzoneModal.prompt(title, promptLabel, "", "Nhập lý do...");
            if (reason === null) return;
            if (!reason.trim()) {
                FitzoneToast.show("Vui lòng nhập lý do.", "warning");
                return;
            }
        } else if (action === "confirm") {
            const confirmed = await FitzoneModal.confirmAsync(
                "Xác nhận lịch tập",
                "Bạn có chắc chắn muốn xác nhận lịch tập với hội viên này?",
                { confirmLabel: "Xác nhận lịch", confirmClass: "fz-btn fz-btn--primary" }
            );
            if (!confirmed) return;
        } else if (action === "complete") {
            const confirmed = await FitzoneModal.confirmAsync(
                "Hoàn thành buổi tập",
                "Xác nhận buổi tập này đã hoàn thành?",
                { confirmLabel: "Hoàn tất buổi tập", confirmClass: "fz-btn fz-btn--primary" }
            );
            if (!confirmed) return;
        }

        try {
            await API.post('trainer-action.php', {
                booking_id: bId,
                action: action,
                reason: reason
            });

            if (action === "complete") {
                FitzoneToast.show("Đã hoàn thành buổi tập.", "success");
            } else if (action === "confirm") {
                FitzoneToast.show("Đã xác nhận booking thành công!", "success");
            } else if (action === "cancel") {
                FitzoneToast.show("Đã hủy lịch tập thành công.", "info");
            } else {
                FitzoneToast.show("Đã từ chối booking.", "info");
            }

            modalBookingDetail.style.display = 'none';
            await loadAllData();
        } catch (err) {
            FitzoneToast.show(err.message, "error");
        }
    });

    // Close modals when clicking backdrop
    window.addEventListener('click', function (e) {
        if (e.target === modalSchedule) modalSchedule.style.display = 'none';
        if (e.target === modalLeave) modalLeave.style.display = 'none';
        if (e.target === modalBookingDetail) modalBookingDetail.style.display = 'none';
    });

    // Initial Load
    loadAllData().then(() => {
        if (!bookingsElement) return;
        const params = new URLSearchParams(location.search);
        const bookingId = Number(params.get("booking_id"));
        const booking = allBookings.find(item => Number(item.booking_id) === bookingId);
        const changeLink = params.get("filter") === "change";
        if (changeLink && (!booking || booking.pending_change_request_id)) {
            document.querySelector('#bookingFilterTabs [data-filter="change"]').click();
        }
        if (!booking) return;
        if (!["pending", "confirmed"].includes(booking.status)) {
            document.querySelector('.view-mode-btn[data-tab="history"]').click();
        }
        openBookingDetailModal(booking);
        const history = modalDetailContent.querySelector("details.booking-change-pending");
        if (changeLink && history && !booking.pending_change_request_id) history.open = true;
    });
});
</script>
</body>
</html>
