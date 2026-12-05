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
        <?php include __DIR__ . '/../../layouts/footer.php'; ?>
    </div>
</div>
<div id="sidebarOverlay" class="sidebar-overlay"></div>
<script src="<?= fitzoneAssetUrl('../../assets/js/api-client.js') ?>"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/components.js') ?>"></script>
<script src="../../assets/js/dashboard.js"></script>
<script>
(async () => {
    const grid = document.getElementById("trainerGrid");
    const count = document.getElementById("trainerCountText");
    const api = new FitzoneAPI("../../../backend/api/");
    const escape = FitzoneUI.escape;
    const rate = value => Number(value) > 0 ? FitzoneUI.formatCurrency(value) + " / giờ" : "Chưa cập nhật";
    const genders = { Male: "Nam", Female: "Nữ", Other: "Khác" };

    try {
        const trainers = await api.get("trainer/trainers.php");
        grid.addEventListener("click", event => {
            const button = event.target.closest("[data-trainer-details]");
            if (!button) return;
            const trainer = trainers.find(item => String(item.trainer_id) === button.dataset.trainerDetails);
            if (!trainer) return;
            FitzoneModal.alert(trainer.full_name || "Thông tin huấn luyện viên", `
                <dl class="pt-trainer-details">
                    <div><dt>Giới tính</dt><dd>${escape(genders[trainer.gender] ?? "Chưa cập nhật")}</dd></div>
                    <div><dt>Chuyên môn</dt><dd>${escape(trainer.specialty || "Chưa cập nhật")}</dd></div>
                    <div><dt>Kinh nghiệm</dt><dd>${trainer.experience_years ? escape(trainer.experience_years) + " năm" : "Chưa cập nhật"}</dd></div>
                    <div><dt>Đơn giá</dt><dd>${escape(rate(trainer.hourly_rate))}</dd></div>
                    <div><dt>Giới thiệu</dt><dd>${escape(trainer.description || "Chưa có phần giới thiệu.")}</dd></div>
                </dl>`);
        });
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
                    <p class="pt-trainer-rate"><strong>Đơn giá:</strong> ${escape(rate(trainer.hourly_rate))}</p>
                    <div class="pt-trainer-actions">
                        <button type="button" class="fz-btn fz-btn--secondary" data-trainer-details="${escape(trainer.trainer_id)}"
                            aria-label="Xem thông tin ${escape(name)}">Xem thông tin</button>
                        <a class="fz-btn fz-btn--primary" href="calendar.php?trainer_id=${encodeURIComponent(trainer.trainer_id)}"
                            aria-label="Chọn huấn luyện viên ${escape(name)}">Chọn PT <span aria-hidden="true">→</span></a>
                    </div>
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
