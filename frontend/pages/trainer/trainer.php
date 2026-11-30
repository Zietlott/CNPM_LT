<?php

require_once __DIR__ . '/../../../backend/helpers/auth.php';

if (!isLoggedIn()) {
    header('Location: ../auth/login.php');
    exit;
}

if (!isMember()) {
    header('Location: ../auth/login.php');
    exit;
}

$pageTitle   = 'Huấn luyện viên';
$sidebarRole = 'member';
$activeNav   = 'trainers';
$topbarTitle = 'Huấn luyện viên';
$csrfToken   = getCsrfToken();
$extraCss    = [];

include __DIR__ . '/../../layouts/head.php';
?>
<body class="dashboard-page" style="background:#f8fafc; color:#0f172a;">
<input type="hidden" id="pageCsrfToken" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

<div class="dashboard-layout">

    <?php include __DIR__ . '/../../layouts/sidebar.php'; ?>

    <div class="main-area">

        <?php include __DIR__ . '/../../layouts/topbar.php'; ?>

        <main class="dashboard-content">

            <section class="page-intro">
                <p class="banner-label">MEET OUR TRAINERS</p>
                <h2>Tìm huấn luyện viên phù hợp</h2>
                <p>
                    Tìm hiểu chuyên môn của từng PT và lựa chọn người
                    đồng hành cùng kế hoạch tập luyện của bạn.
                </p>
            </section>

            <section class="section-block">
                <div class="section-heading">
                    <div>
                        <h2>Đội ngũ huấn luyện viên</h2>
                        <p id="trainerCountText">Đang tải...</p>
                    </div>
                </div>

                <div id="trainerGrid" class="trainer-grid">
                    <div style="grid-column:1/-1; text-align:center; padding:3rem; color:#64748b;">
                        <span class="fz-spinner"></span> Đang tải danh sách huấn luyện viên...
                    </div>
                </div>
            </section>

            <footer class="dashboard-footer">
                &copy; <?= date('Y') ?> FitZone. All rights reserved.
            </footer>

        </main>
    </div>
</div>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<script src="../../assets/js/api-client.js"></script>
<script src="../../assets/js/dashboard.js"></script>

<script>
"use strict";

document.addEventListener("DOMContentLoaded", async () => {
    const grid = document.getElementById("trainerGrid");
    const countText = document.getElementById("trainerCountText");

    const avatarColors = [
        { bg: '#dcfce7', color: '#16a34a' },
        { bg: '#dbeafe', color: '#2563eb' },
        { bg: '#ffedd5', color: '#ea580c' },
        { bg: '#f3e8ff', color: '#9333ea' },
        { bg: '#fce7f3', color: '#db2777' },
        { bg: '#e0f2fe', color: '#0284c7' },
    ];

    function getInitials(name) {
        if (!name) return 'PT';
        const parts = name.trim().split(/\s+/);
        if (parts.length >= 2) return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
        return parts[0].slice(0, 2).toUpperCase();
    }

    try {
        const csrfToken = document.getElementById('pageCsrfToken')?.value || '';
        const api = new FitzoneAPI('../../../backend/api/', csrfToken);
        const result = await api.get('trainer/trainers.php');

        const trainers = result?.data || (Array.isArray(result) ? result : []);

        if (!trainers || trainers.length === 0) {
            grid.innerHTML = `
                <div style="grid-column:1/-1; text-align:center; padding:3rem 1rem; color:#64748b;">
                    <div style="font-size:2.5rem; margin-bottom:0.75rem;">🏋️</div>
                    <strong style="display:block; color:#334155; font-size:1.1rem;">Chưa có huấn luyện viên</strong>
                    <p style="margin-top:0.3rem; font-size:0.9rem;">Hiện tại chưa có PT nào đang hoạt động.</p>
                </div>`;
            countText.textContent = '0 huấn luyện viên';
            return;
        }

        countText.textContent = `${trainers.length} huấn luyện viên`;

        grid.innerHTML = trainers.map((trainer, idx) => {
            const color = avatarColors[idx % avatarColors.length];
            const initials = getInitials(trainer.full_name);
            const name = FitzoneUI.escape(trainer.full_name || 'Chưa cập nhật');
            const specialty = FitzoneUI.escape(trainer.specialty || 'Đa chuyên môn');
            const experience = trainer.experience_years ? `${trainer.experience_years} năm kinh nghiệm` : '';
            const description = FitzoneUI.escape(trainer.description || 'Huấn luyện viên chuyên nghiệp tại FitZone.');
            const trainerId = trainer.trainer_id || '';

            return `
                <article class="trainer-card">
                    <div class="trainer-avatar" style="background:${color.bg}; color:${color.color};">
                        ${initials}
                    </div>

                    <div class="trainer-info">
                        <span class="trainer-tag">PERSONAL TRAINER</span>
                        <h3>${name}</h3>
                        <p class="trainer-specialty">${specialty}</p>
                        ${experience ? `<p class="trainer-experience">${experience}</p>` : ''}
                        <p class="trainer-description">${description}</p>
                    </div>

                    <a href="booking.php${trainerId ? '?trainer_id=' + encodeURIComponent(trainerId) : ''}" class="trainer-button">
                        Xem lịch / Đặt lịch <span>→</span>
                    </a>
                </article>
            `;
        }).join('');

    } catch (err) {
        console.error('Load trainers error:', err);
        grid.innerHTML = `
            <div style="grid-column:1/-1; text-align:center; padding:3rem 1rem; color:#64748b;">
                <div style="font-size:2rem; margin-bottom:0.5rem;">⚠️</div>
                <strong style="color:#334155;">Không thể tải danh sách huấn luyện viên</strong>
                <p style="font-size:0.875rem; margin-top:0.3rem;">${FitzoneUI.escape(err.message || 'Lỗi kết nối.')}</p>
            </div>`;
        countText.textContent = 'Lỗi tải dữ liệu';
    }
});
</script>

</body>
</html>
