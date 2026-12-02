<?php
require_once __DIR__ . '/../../../backend/helpers/auth.php';

if (!isMember()) {
    header('Location: ../auth/login.php');
    exit;
}

$pageTitle = $topbarTitle = 'Huấn luyện viên';
$sidebarRole = 'member';
$activeNav = 'trainers';
$extraCss = ['../../assets/css/member-calendar.css'];
include __DIR__ . '/../../layouts/head.php';
?>
<body class="dashboard-page">
<div class="dashboard-layout">
    <?php include __DIR__ . '/../../layouts/sidebar.php'; ?>
    <div class="main-area">
        <?php include __DIR__ . '/../../layouts/topbar.php'; ?>
        <main class="dashboard-content pt-flow">
            <header class="fz-card fz-page-header fz-page-header--panel">
                <div>
                    <h2 class="fz-page-header__title">Chọn huấn luyện viên</h2>
                    <p class="fz-page-header__subtitle">Xem chuyên môn của từng PT rồi chọn lịch tập phù hợp.</p>
                </div>
            </header>
            <section aria-label="Huấn luyện viên">
                <p id="trainerCountText" class="pt-directory-count" aria-live="polite"></p>
                <div id="trainerGrid" class="pt-directory-grid">
                    <p class="fz-card pt-surface pt-directory-message">Đang tải danh sách huấn luyện viên…</p>
                </div>
            </section>
        </main>
    </div>
</div>
<div id="sidebarOverlay" class="sidebar-overlay"></div>
<script src="../../assets/js/api-client.js"></script>
<script src="../../assets/js/dashboard.js"></script>
<script>
(async () => {
    const grid = document.getElementById("trainerGrid");
    const count = document.getElementById("trainerCountText");
    const api = new FitzoneAPI("../../../backend/api/");
    const escape = FitzoneUI.escape;

    try {
        const trainers = await api.get("trainer/trainers.php");
        count.textContent = trainers.length + " huấn luyện viên";
        grid.innerHTML = trainers.map(trainer => {
            const name = trainer.full_name || "Huấn luyện viên";
            const initials = name.trim().split(/\s+/).slice(-2).map(word => word.charAt(0)).join("").toUpperCase();
            return `
                <article class="fz-card pt-surface pt-trainer-card">
                    <div class="pt-trainer-card-header">
                        <span class="pt-calendar-avatar" aria-hidden="true">${escape(initials || "PT")}</span>
                        <div>
                            <h3>${escape(name)}</h3>
                            <p class="pt-trainer-specialty">${escape(trainer.specialty || "Chưa cập nhật chuyên môn")}</p>
                        </div>
                    </div>
                    ${trainer.experience_years ? `<p class="pt-trainer-experience">${escape(trainer.experience_years)} năm kinh nghiệm</p>` : ""}
                    <p class="pt-trainer-description">${escape(trainer.description || "Chưa có phần giới thiệu.")}</p>
                    <p class="pt-trainer-rate"><strong>Đơn giá:</strong> ${trainer.hourly_rate ? new Intl.NumberFormat("vi-VN", {style:"currency",currency:"VND",maximumFractionDigits:0}).format(Number(trainer.hourly_rate)) + " / giờ" : "Chưa cập nhật"}</p>
                    <a class="fz-btn fz-btn--primary" href="calendar.php?trainer_id=${encodeURIComponent(trainer.trainer_id)}"
                        aria-label="Chọn huấn luyện viên ${escape(name)}">Chọn PT <span aria-hidden="true">→</span></a>
                </article>`;
        }).join("") || '<p class="fz-card pt-surface pt-directory-message">Hiện chưa có huấn luyện viên đang hoạt động.</p>';
    } catch (error) {
        grid.innerHTML = '<p class="fz-card pt-surface pt-directory-message">Không thể tải danh sách huấn luyện viên.</p>';
        count.textContent = error.message;
    }
})();
</script>
</body>
</html>
