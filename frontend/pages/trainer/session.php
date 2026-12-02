<?php
require_once __DIR__ . '/../../../backend/helpers/auth.php';
if (!isMember()) {
    header('Location: ../auth/login.php');
    exit;
}
$trainerId = filter_var($_GET['trainer_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$trainerId) {
    header('Location: trainer.php');
    exit;
}
$pageTitle = $topbarTitle = 'Thông tin buổi tập';
$sidebarRole = 'member';
$activeNav = 'trainers';
$calendarParams = array_filter(array_intersect_key($_GET, ['work_date' => true, 'duration' => true]), 'is_string');
$calendarHref = 'calendar.php?' . http_build_query(['trainer_id' => $trainerId] + $calendarParams);
$csrfToken = getCsrfToken();
$extraCss = ['../../assets/css/member-calendar.css'];
include __DIR__ . '/../../layouts/membership-gate.php';
include __DIR__ . '/../../layouts/head.php';
?>
<body class="dashboard-page">
<div class="dashboard-layout">
    <?php include __DIR__ . '/../../layouts/sidebar.php'; ?>
    <div class="main-area">
        <?php include __DIR__ . '/../../layouts/topbar.php'; ?>
        <?php if (!$hasActiveMembership): ?>
        <main class="dashboard-content pt-flow">
            <?php renderMembershipPreviewBar($previewMode, $realMembership, $buildPreviewUrl); ?>
            <a class="pt-back-link" href="trainer.php"><span aria-hidden="true">←</span> Quay lại danh sách PT</a>
            <?php renderMembershipGateCard('Cần có gói hội viên để đặt buổi tập PT'); ?>
        </main>
        <?php else: ?>
        <main class="dashboard-content pt-flow" id="ptSession" data-trainer="<?= $trainerId ?>" data-csrf="<?= e($csrfToken) ?>">
            <?php renderMembershipPreviewBar($previewMode, $realMembership, $buildPreviewUrl); ?>
            <a class="pt-back-link" href="<?= e($calendarHref) ?>"><span aria-hidden="true">←</span> Chọn lại lịch</a>
            <header class="fz-card fz-page-header fz-page-header--panel">
                <div>
                    <h2 class="fz-page-header__title">Thông tin buổi tập</h2>
                    <p class="fz-page-header__subtitle">Kiểm tra giờ tập và tổng phí trước khi giữ chỗ.</p>
                </div>
            </header>
            <div class="pt-calendar-layout pt-session-layout">
                <section class="fz-card pt-surface">
                    <h2>Thông tin đã chọn</h2>
                    <dl class="pt-session-details" id="sessionDetails" aria-live="polite"></dl>
                    <p class="fz-field-error" id="sessionFeedback" role="status"></p>
                    <form id="sessionForm" novalidate hidden>
                        <label class="form-label" for="sessionNote">Ghi chú cho PT <span>(không bắt buộc)</span></label>
                        <textarea class="form-control" id="sessionNote" name="note" rows="4" maxlength="500"></textarea>
                        <button class="fz-btn fz-btn--primary" type="submit">Giữ chỗ 15 phút</button>
                    </form>
                </section>
                <aside class="fz-card pt-surface pt-session-summary">
                    <h2>Chi phí buổi tập</h2>
                    <dl id="sessionQuote" class="pt-session-quote" aria-live="polite" hidden></dl>
                    <div class="pt-session-guidance">
                        <p>Giờ tập phải cách thời điểm đặt ít nhất 24 giờ và gói hội viên cần còn hiệu lực vào ngày tập.</p>
                        <p>Sau khi giữ chỗ, bạn có 15 phút để thanh toán mô phỏng trong <a href="../member/my-bookings.php">Lịch tập của tôi</a>.</p>
                    </div>
                </aside>
            </div>
        </main>
        <?php endif; ?>
    </div>
</div>
<div id="sidebarOverlay" class="sidebar-overlay"></div>
<script src="../../assets/js/dashboard.js"></script>
<script src="../../assets/js/api-client.js"></script>
<?php if ($hasActiveMembership): ?>
<script src="<?= fitzoneAssetUrl('../../assets/js/member-calendar.js') ?>"></script>
<?php endif; ?>
</body>
</html>
