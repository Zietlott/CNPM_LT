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
$pageTitle = $topbarTitle = 'Lịch huấn luyện viên';
$sidebarRole = 'member';
$activeNav = 'trainers';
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
            <?php renderMembershipGateCard('Cần có gói hội viên để đặt lịch với PT'); ?>
        </main>
        <?php else: ?>
        <main class="dashboard-content pt-flow" id="ptCalendar" data-trainer="<?= $trainerId ?>">
            <?php renderMembershipPreviewBar($previewMode, $realMembership, $buildPreviewUrl); ?>
            <a class="pt-back-link" href="trainer.php"><span aria-hidden="true">←</span> Chọn lại PT</a>
            <header class="fz-card fz-page-header fz-page-header--panel">
                <div>
                    <h2 class="fz-page-header__title" id="calendarTrainer">Lịch tập PT</h2>
                    <p class="fz-page-header__subtitle" id="calendarSpecialty"></p>
                </div>
            </header>
            <p id="calendarFeedback" class="fz-field-error" role="status"></p>
            <div class="pt-calendar-layout">
                <section class="fz-card pt-surface" aria-labelledby="calendarMonth">
                    <div class="pt-month-toolbar">
                        <div>
                            <h3 id="calendarMonth" aria-live="polite"></h3>
                            <p id="calendarSummary" class="pt-calendar-summary"></p>
                        </div>
                        <div class="pt-month-actions">
                            <button type="button" id="previousMonth" class="fz-btn fz-btn--secondary" aria-label="Tháng trước">‹</button>
                            <button type="button" id="currentMonth" class="fz-btn fz-btn--secondary">Hôm nay</button>
                            <button type="button" id="nextMonth" class="fz-btn fz-btn--secondary" aria-label="Tháng sau">›</button>
                        </div>
                    </div>
                    <table class="pt-calendar">
                        <thead><tr>
                            <th scope="col">T2</th><th scope="col">T3</th><th scope="col">T4</th><th scope="col">T5</th>
                            <th scope="col">T6</th><th scope="col" class="is-weekend">T7</th><th scope="col" class="is-weekend">CN</th>
                        </tr></thead>
                        <tbody id="calendarDays"></tbody>
                    </table>
                    <ul class="pt-calendar-legend" aria-label="Chú thích lịch">
                        <li><span class="legend-open" aria-hidden="true"></span>Có giờ trống</li>
                        <li><span class="legend-today" aria-hidden="true"></span>Hôm nay</li>
                        <li><span class="legend-selected" aria-hidden="true"></span>Đang chọn</li>
                    </ul>
                </section>
                <section class="fz-card pt-surface pt-slots" aria-labelledby="slotHeading">
                    <h3 id="slotHeading">Chọn giờ tập</h3>
                    <div class="pt-duration">
                        <label for="calendarDuration" class="form-label">Thời lượng buổi tập</label>
                        <select id="calendarDuration" class="form-select">
                            <?php for ($minutes = 30; $minutes <= 180; $minutes += 15): ?>
                                <option value="<?= $minutes ?>" <?= $minutes === 60 ? 'selected' : '' ?>><?= $minutes ?> phút</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <p class="pt-selected-date" id="selectedDate" aria-live="polite"></p>
                    <div id="calendarSlots" aria-live="polite"><p>Chọn một ngày trên lịch.</p></div>
                </section>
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
