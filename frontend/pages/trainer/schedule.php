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

$pageTitle   = 'Lịch PT';
$sidebarRole = 'member';
$activeNav   = 'schedule';
$topbarTitle = 'Lịch PT';
$csrfToken   = getCsrfToken();
$extraCss    = [
    '../../assets/css/schedule.css',
];

include __DIR__ . '/../../layouts/head.php';
?>
<body class="dashboard-page" style="background:#f8fafc; color:#0f172a;">
<input type="hidden" id="pageCsrfToken" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

<div class="dashboard-layout">

    <?php include __DIR__ . '/../../layouts/sidebar.php'; ?>

    <div class="main-area">

        <?php include __DIR__ . '/../../layouts/topbar.php'; ?>

        <main class="dashboard-content">

            <style>
                .pt-schedule-filter-bar {
                    display: flex;
                    gap: 0.75rem;
                    align-items: center;
                    flex-wrap: wrap;
                    margin-bottom: 1.25rem;
                }
                .pt-filter-btn {
                    padding: 6px 16px;
                    border-radius: 20px;
                    border: 1.5px solid #e2e8f0;
                    background: #fff;
                    color: #475569;
                    font-size: 0.875rem;
                    font-weight: 500;
                    cursor: pointer;
                    transition: all 0.15s;
                }
                .pt-filter-btn.active, .pt-filter-btn:hover {
                    border-color: #16a34a;
                    background: #16a34a;
                    color: #fff;
                }
                .pt-schedule-stats {
                    display: grid;
                    grid-template-columns: repeat(3, 1fr);
                    gap: 1rem;
                    margin-bottom: 1.5rem;
                }
                @media (max-width: 600px) {
                    .pt-schedule-stats { grid-template-columns: 1fr; }
                }
                .pt-stat-card {
                    background: #fff;
                    border: 1px solid #e2e8f0;
                    border-radius: 12px;
                    padding: 1.1rem 1.25rem;
                    text-align: center;
                }
                .pt-stat-card p { margin: 0; color: #64748b; font-size: 0.85rem; }
                .pt-stat-card h3 { margin: 4px 0 0; font-size: 1.75rem; font-weight: 800; color: #0f172a; }
                .pt-stat-card h3.available-num { color: #16a34a; }
                .pt-stat-card h3.booked-num { color: #ef4444; }

                .schedule-table-wrap { overflow-x: auto; }
                .schedule-table { width: 100%; border-collapse: collapse; }
                .schedule-table th,
                .schedule-table td {
                    padding: 11px 14px;
                    border-bottom: 1px solid #e2e8f0;
                    text-align: left;
                    font-size: 0.9rem;
                    white-space: nowrap;
                }
                .schedule-table th { background: #f8fafc; font-weight: 600; color: #374151; }
                .schedule-table tr:hover td { background: #f8fafc; }

                .pt-status {
                    display: inline-block;
                    padding: 3px 10px;
                    border-radius: 12px;
                    font-size: 0.8rem;
                    font-weight: 600;
                }
                .pt-status.available { background: #dcfce7; color: #16a34a; }
                .pt-status.booked { background: #fee2e2; color: #ef4444; }

                .pt-booking-button {
                    display: inline-block;
                    padding: 6px 16px;
                    background: #16a34a;
                    color: #fff;
                    border-radius: 8px;
                    font-size: 0.85rem;
                    font-weight: 600;
                    text-decoration: none;
                    border: none;
                    cursor: pointer;
                }
                .pt-booking-button.disabled {
                    background: #e2e8f0;
                    color: #94a3b8;
                    cursor: not-allowed;
                }

                .schedule-mobile-list { display: none; }
                @media (max-width: 768px) {
                    .schedule-table-wrap { display: none; }
                    .schedule-mobile-list { display: block; }
                }
                .pt-mobile-card {
                    background: #fff;
                    border: 1px solid #e2e8f0;
                    border-radius: 12px;
                    padding: 1rem 1.25rem;
                    margin-bottom: 0.75rem;
                }
                .schedule-mobile-top {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    margin-bottom: 0.5rem;
                }
                .pt-empty-state {
                    text-align: center;
                    padding: 3rem 1rem;
                    color: #64748b;
                    font-size: 0.95rem;
                }
            </style>

            <!-- GIỚI THIỆU -->
            <section class="page-intro pt-schedule-intro">
                <p class="banner-label">PERSONAL TRAINER AVAILABILITY</p>
                <h2>Lịch rảnh của huấn luyện viên</h2>
                <p>
                    Xem các khung giờ PT còn trống và lựa chọn thời gian
                    phù hợp để đặt buổi tập.
                </p>
            </section>

            <!-- THỐNG KÊ -->
            <div class="pt-schedule-stats">
                <article class="pt-stat-card">
                    <p>Tổng khung giờ</p>
                    <h3 id="statTotal">–</h3>
                </article>
                <article class="pt-stat-card">
                    <p>Khung giờ còn trống</p>
                    <h3 id="statAvailable" class="available-num">–</h3>
                </article>
                <article class="pt-stat-card">
                    <p>Khung giờ đã kín</p>
                    <h3 id="statBooked" class="booked-num">–</h3>
                </article>
            </div>

            <!-- DANH SÁCH LỊCH RẢNH -->
            <section class="section-block schedule-section">

                <div class="section-heading">
                    <div>
                        <h2>Các khung giờ của PT</h2>
                        <p id="scheduleCountText">Đang tải...</p>
                    </div>
                </div>

                <!-- BỘ LỌC -->
                <div class="pt-schedule-filter-bar">
                    <button type="button" class="pt-filter-btn active" data-filter="all">Tất cả</button>
                    <button type="button" class="pt-filter-btn" data-filter="available">Còn trống</button>
                    <button type="button" class="pt-filter-btn" data-filter="booked">Đã kín lịch</button>
                </div>

                <!-- TRAINER FILTER -->
                <div style="margin-bottom:1rem;">
                    <select id="trainerFilter" class="form-select" style="max-width:280px; font-size:0.9rem;">
                        <option value="">Tất cả huấn luyện viên</option>
                    </select>
                </div>

                <!-- BẢNG -->
                <div class="schedule-table-wrap">
                    <table class="schedule-table">
                        <thead>
                            <tr>
                                <th>Ngày</th>
                                <th>Khung giờ</th>
                                <th>Huấn luyện viên</th>
                                <th>Chuyên môn</th>
                                <th>Trạng thái</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>
                        <tbody id="scheduleTableBody">
                            <tr>
                                <td colspan="6" class="pt-empty-state">Đang tải dữ liệu...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- MOBILE CARDS -->
                <div class="schedule-mobile-list" id="scheduleMobileList">
                    <div class="pt-empty-state">Đang tải...</div>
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
    const csrfToken = document.getElementById('pageCsrfToken')?.value || '';
    const api = new FitzoneAPI('../../../backend/api/', csrfToken);
    const trainerApi = new FitzoneAPI('../../../backend/api/', csrfToken);

    const tableBody = document.getElementById('scheduleTableBody');
    const mobileList = document.getElementById('scheduleMobileList');
    const countText = document.getElementById('scheduleCountText');
    const trainerFilter = document.getElementById('trainerFilter');

    let allSchedules = [];
    let currentFilter = 'all';
    let currentTrainer = '';

    function formatDate(dateStr) {
        if (!dateStr) return '—';
        const d = new Date(dateStr + 'T00:00:00');
        return d.toLocaleDateString('vi-VN', { weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric' });
    }

    function applyFilters() {
        let list = [...allSchedules];

        // Filter by status
        if (currentFilter === 'available') {
            list = list.filter(s => s.status === 'available');
        } else if (currentFilter === 'booked') {
            list = list.filter(s => s.status !== 'available');
        }

        // Filter by trainer
        if (currentTrainer) {
            list = list.filter(s => String(s.trainer_id) === currentTrainer);
        }

        renderTable(list);
        countText.textContent = `${list.length} khung giờ`;
    }

    function renderTable(slots) {
        if (slots.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="6" class="pt-empty-state">Không tìm thấy khung giờ phù hợp.</td></tr>';
            mobileList.innerHTML = '<div class="pt-empty-state">Không tìm thấy khung giờ phù hợp.</div>';
            return;
        }

        const isAvailable = s => s.status === 'available';

        tableBody.innerHTML = slots.map(s => {
            const avail = isAvailable(s);
            const trainerName = FitzoneUI.escape(s.trainer_name || s.full_name || 'Chưa cập nhật');
            const specialty = FitzoneUI.escape(s.specialty || '—');
            const bookingLink = `booking.php?trainer_id=${encodeURIComponent(s.trainer_id || '')}&schedule_id=${encodeURIComponent(s.schedule_id || '')}`;
            return `
                <tr>
                    <td>${formatDate(s.work_date)}</td>
                    <td>${(s.start_time||'').slice(0,5)} – ${(s.end_time||'').slice(0,5)}</td>
                    <td>${trainerName}</td>
                    <td>${specialty}</td>
                    <td>
                        <span class="pt-status ${avail ? 'available' : 'booked'}">
                            ${avail ? 'Còn trống' : 'Đã kín lịch'}
                        </span>
                    </td>
                    <td>
                        ${avail
                            ? `<a class="pt-booking-button" href="${bookingLink}">Đặt lịch</a>`
                            : `<span class="pt-booking-button disabled">Đã kín</span>`
                        }
                    </td>
                </tr>
            `;
        }).join('');

        mobileList.innerHTML = slots.map(s => {
            const avail = isAvailable(s);
            const trainerName = FitzoneUI.escape(s.trainer_name || s.full_name || 'Chưa cập nhật');
            const specialty = FitzoneUI.escape(s.specialty || '—');
            const bookingLink = `booking.php?trainer_id=${encodeURIComponent(s.trainer_id || '')}&schedule_id=${encodeURIComponent(s.schedule_id || '')}`;
            return `
                <article class="pt-mobile-card">
                    <div class="schedule-mobile-top">
                        <strong>${formatDate(s.work_date)}</strong>
                        <span class="pt-status ${avail ? 'available' : 'booked'}">
                            ${avail ? 'Còn trống' : 'Đã kín lịch'}
                        </span>
                    </div>
                    <p><strong>Khung giờ:</strong> ${(s.start_time||'').slice(0,5)} – ${(s.end_time||'').slice(0,5)}</p>
                    <p><strong>Huấn luyện viên:</strong> ${trainerName}</p>
                    <p><strong>Chuyên môn:</strong> ${specialty}</p>
                    ${avail
                        ? `<a class="pt-booking-button" href="${bookingLink}">Đặt lịch với PT</a>`
                        : `<span class="pt-booking-button disabled">Khung giờ đã kín</span>`
                    }
                </article>
            `;
        }).join('');
    }

    function updateStats(slots) {
        const total = slots.length;
        const available = slots.filter(s => s.status === 'available').length;
        const booked = total - available;
        document.getElementById('statTotal').textContent = total;
        document.getElementById('statAvailable').textContent = available;
        document.getElementById('statBooked').textContent = booked;
    }

    // Filter button events
    document.querySelectorAll('.pt-filter-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.pt-filter-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            currentFilter = btn.dataset.filter;
            applyFilters();
        });
    });

    trainerFilter.addEventListener('change', () => {
        currentTrainer = trainerFilter.value;
        applyFilters();
    });

    // Load data
    try {
        // Load trainers for the filter dropdown
        const trainersResult = await trainerApi.get('trainer/trainers.php').catch(() => ({ data: [] }));
        const trainers = trainersResult?.data || (Array.isArray(trainersResult) ? trainersResult : []);

        trainers.forEach(t => {
            const opt = document.createElement('option');
            opt.value = t.trainer_id || '';
            opt.textContent = t.full_name || 'PT không tên';
            trainerFilter.appendChild(opt);
        });

        // Load schedules (all available slots for all trainers)
        const schedResult = await api.get('booking/availability.php').catch(() => ({ data: [] }));
        allSchedules = schedResult?.data || (Array.isArray(schedResult) ? schedResult : []);

        updateStats(allSchedules);
        applyFilters();

    } catch (err) {
        console.error('Load schedule error:', err);
        tableBody.innerHTML = `<tr><td colspan="6" class="pt-empty-state">Không thể tải dữ liệu lịch: ${FitzoneUI.escape(err.message)}</td></tr>`;
        mobileList.innerHTML = `<div class="pt-empty-state">Không thể tải dữ liệu lịch.</div>`;
        countText.textContent = 'Lỗi tải dữ liệu';
    }
});
</script>

</body>
</html>
