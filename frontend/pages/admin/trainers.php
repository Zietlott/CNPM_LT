<?php
/**
 * FITZONE - ADMIN TRAINER MANAGEMENT DASHBOARD (SAAS DESIGN)
 * Role: admin, staff (with PT_MANAGE)
 * ActiveNav: trainers-ad
 */

require_once __DIR__ . '/../../../backend/helpers/auth.php';
require_once __DIR__ . '/../../../backend/helpers/permissions.php';
require_once __DIR__ . '/../../layouts/role-guard.php';

if (!hasStaffPermission('PT_MANAGE')) {
    header('Location: ../auth/login.php');
    exit;
}

$isAdminUser = isAdmin();
$pageTitle   = 'Quản lý Huấn luyện viên';
$sidebarRole = $isAdminUser ? 'admin' : 'staff';
$activeNav   = 'trainers-ad';
$topbarLabel = $isAdminUser ? 'ADMIN AREA' : 'STAFF AREA';
$topbarTitle = 'Quản lý Huấn luyện viên';
$csrfToken   = getCsrfToken();
$extraCss    = [
    '../../assets/css/admin-saas.css?v=' . substr(hash_file('sha256', __DIR__ . '/../../assets/css/admin-saas.css'), 0, 12),
];

include __DIR__ . '/../../layouts/head.php';
?>
<body class="dashboard-page">
<input type="hidden" id="pageCsrfToken" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

<div class="dashboard-layout">

    <?php include __DIR__ . '/../../layouts/sidebar.php'; ?>

    <div class="main-area">

        <?php include __DIR__ . '/../../layouts/topbar.php'; ?>

        <main class="dashboard-content">

            <style>
                :root {
                    --sidebar-width: 260px;
                }
                .dashboard-layout {
                    display: flex;
                    min-height: 100vh;
                    overflow-x: hidden;
                }
                .main-area {
                    flex: 1;
                    min-width: 0;
                    margin-left: var(--sidebar-width);
                    overflow-x: hidden;
                }
                @media (max-width: 768px) {
                    .main-area {
                        margin-left: 0;
                    }
                }
                .topbar {
                    width: 100% !important;
                }
                .saas-table {
                    min-width: 820px;
                }
                .saas-feedback {
                    display: none;
                    padding: 12px 16px;
                    border-radius: 10px;
                    font-size: 0.875rem;
                    font-weight: 600;
                    margin-bottom: 20px;
                }
                .saas-feedback.visible { display: block; }
                .saas-feedback.success {
                    background: #dcfce7;
                    color: #166534;
                    border: 1px solid #bbf7d0;
                }
                .saas-feedback.error {
                    background: #fee2e2;
                    color: #991b1b;
                    border: 1px solid #fecaca;
                }
            </style>

            <!-- PAGE HERO HEADER -->
            <header class="fz-card fz-page-header fz-page-header--panel">
                <div>

                    <h2 class="fz-page-header__title">Quản lý Huấn luyện viên (PT)</h2>
                    <p class="fz-page-header__subtitle">
                        Thêm mới hồ sơ PT, cập nhật chuyên môn, kinh nghiệm và kiểm soát trạng thái nhận lịch của từng huấn luyện viên.
                    </p>
                </div>
                <div class="fz-page-header__actions">
                    <button type="button" class="fz-btn fz-btn--primary" id="btnOpenAddTrainer">
                        Thêm Huấn luyện viên
                    </button>
                </div>
            </header>

            <!-- KPI STAT CARDS -->
            <div class="saas-kpi-grid">
                <div class="saas-kpi-card">
                    <div>
                        <div class="saas-kpi-label">Tổng số PT</div>
                        <div class="saas-kpi-value" id="kpiTotalTrainers">0</div>
                        <div class="saas-kpi-sub">Hồ sơ huấn luyện viên</div>
                    </div>
                    <div class="saas-kpi-icon-wrap saas-kpi-icon--total">🏋️</div>
                </div>

                <div class="saas-kpi-card">
                    <div>
                        <div class="saas-kpi-label">Đang nhận lịch</div>
                        <div class="saas-kpi-value" id="kpiActiveTrainers" style="color:#16a34a;">0</div>
                        <div class="saas-kpi-sub">Hiển thị cho hội viên đặt</div>
                    </div>
                    <div class="saas-kpi-icon-wrap saas-kpi-icon--completed">✅</div>
                </div>

                <div class="saas-kpi-card">
                    <div>
                        <div class="saas-kpi-label">Tài khoản đã khóa</div>
                        <div class="saas-kpi-value" id="kpiInactiveTrainers" style="color:#d97706;">0</div>
                        <div class="saas-kpi-sub">Đang tắt nhận lịch mới</div>
                    </div>
                    <div class="saas-kpi-icon-wrap saas-kpi-icon--pending">⏸️</div>
                </div>

                <div class="saas-kpi-card">
                    <div>
                        <div class="saas-kpi-label">Kinh nghiệm TB</div>
                        <div class="saas-kpi-value" id="kpiAvgExp" style="color:#2563eb;">0 năm</div>
                        <div class="saas-kpi-sub">Trung bình đội ngũ PT</div>
                    </div>
                    <div class="saas-kpi-icon-wrap saas-kpi-icon--confirmed">⭐</div>
                </div>
            </div>

            <!-- FEEDBACK ALERT -->
            <div id="trainerFeedback" class="saas-feedback" role="status" aria-live="polite"></div>

            <!-- DATA CARD -->
            <div class="saas-card">
                <div class="saas-card-header">
                    <div>
                        <h2 class="saas-card-title">Danh sách Huấn luyện viên</h2>
                        <p class="saas-card-desc" id="trainerCountText">Đang tải dữ liệu...</p>
                    </div>
                </div>

                <!-- TOOLBAR -->
                <div class="saas-toolbar">
                    <div class="saas-filter-group" id="trainerFilterGroup">
                        <button type="button" class="saas-pill-btn active" data-filter="all">Tất cả</button>
                        <button type="button" class="saas-pill-btn" data-filter="active">Đang hoạt động</button>
                        <button type="button" class="saas-pill-btn" data-filter="inactive">Đã khóa</button>
                    </div>

                    <div class="saas-search-wrap">
                        <span class="saas-search-icon fz-search-icon" aria-hidden="true"></span>
                        <input type="text" id="trainerSearchInput" class="saas-search-input" placeholder="Tìm theo tên PT, chuyên môn, email...">
                    </div>
                </div>

                <!-- TABLE -->
                <div class="saas-table-wrap saas-table-scroll" role="region" tabindex="0" aria-label="Danh sách huấn luyện viên">
                    <table class="saas-table fit-directory-table fit-trainer-table">
                        <thead>
                            <tr>
                                <th>Mã PT</th>
                                <th>Huấn luyện viên</th>
                                <th>Liên hệ</th>
                                <th>Chuyên môn</th>
                                <th>Kinh nghiệm</th>
                                <th>Trạng thái</th>
                                <th class="table-action-cell">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody id="trainerTableBody">
                            <tr>
                                <td colspan="7" style="text-align:center; padding:2.5rem; color:#64748b;">
                                    <span class="spinner-border spinner-border-sm text-success" role="status"></span>
                                    <span style="margin-left:8px;">Đang tải danh sách huấn luyện viên...</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <footer class="dashboard-footer" style="text-align:center; padding:2rem 0; color:#94a3b8; font-size:0.85rem;">
                &copy; <?= date('Y') ?> FitZone SaaS Platform. Hệ thống quản trị đội ngũ Huấn luyện viên chuyên nghiệp.
            </footer>

        </main>
    </div>
</div>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- MODAL: THÊM / SỬA HUẤN LUYỆN VIÊN -->
<div class="modal admin-form-modal" id="trainerFormModal" tabindex="-1" aria-labelledby="trainerFormModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form novalidate id="trainerForm" class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="trainerFormModalLabel">Thêm huấn luyện viên</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body trainer-form-grid" data-form-errors>
                <input type="hidden" id="formTrainerId">
                <div class="trainer-form-wide">
                    <label for="trainerFullName" class="saas-form-label">Họ và tên <span class="admin-form-required" aria-hidden="true">*</span></label>
                    <input type="text" id="trainerFullName" class="saas-form-control" required maxlength="150" placeholder="Ví dụ: Nguyễn Minh Anh">
                </div>
                <?php if ($isAdminUser): ?>
                    <div data-trainer-create-field>
                        <label for="trainerNewEmail" class="saas-form-label">Email đăng nhập <span class="admin-form-required" aria-hidden="true">*</span></label>
                        <input type="email" name="email" id="trainerNewEmail" class="saas-form-control" placeholder="pt@example.com" maxlength="255" required>
                    </div>
                    <div data-trainer-create-field>
                        <label for="trainerNewPhone" class="saas-form-label">Số điện thoại <span class="admin-form-required" aria-hidden="true">*</span></label>
                        <input type="tel" name="phone" id="trainerNewPhone" class="saas-form-control" placeholder="0901234567" maxlength="20" required>
                    </div>
                <?php endif; ?>
                <div>
                    <label for="trainerSpecialty" class="saas-form-label">Chuyên môn <span class="admin-form-required" aria-hidden="true">*</span></label>
                    <input type="text" id="trainerSpecialty" class="saas-form-control" required maxlength="255" placeholder="Ví dụ: Tăng cơ, Yoga">
                </div>
                <?php if ($isAdminUser): ?>
                    <div class="trainer-form-wide" data-trainer-create-field>
                        <label for="trainerNewPassword" class="saas-form-label">Mật khẩu khởi tạo <span class="admin-form-required" aria-hidden="true">*</span></label>
                        <input type="password" name="password" id="trainerNewPassword" class="saas-form-control" placeholder="Tối thiểu 8 ký tự" minlength="8" maxlength="72" autocomplete="new-password" required>
                    </div>
                <?php endif; ?>
                <div class="trainer-form-wide">
                    <label for="trainerExperience" class="saas-form-label">Số năm kinh nghiệm <span class="admin-form-required" aria-hidden="true">*</span></label>
                    <input type="number" id="trainerExperience" class="saas-form-control" required min="0" max="60" value="1">
                </div>
                <div>
                    <label for="trainerDescription" class="saas-form-label">Giới thiệu / Mô tả</label>
                    <textarea id="trainerDescription" class="saas-form-control" rows="3" maxlength="1000" placeholder="Mô tả kinh nghiệm, chứng chỉ hoặc thế mạnh huấn luyện..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="fz-btn fz-btn--secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="fz-btn fz-btn--primary" id="btnSaveTrainer">Lưu hồ sơ PT</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: CHI TIẾT PT -->
<div class="modal fade" id="trainerDetailModal" tabindex="-1" aria-labelledby="trainerDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:16px; border:1px solid #e2e8f0; overflow:hidden;">
            <div class="modal-header" style="background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:16px 22px;">
                <h5 class="modal-title" id="trainerDetailModalLabel" style="font-weight:800; font-size:1.1rem; color:#0f172a;">
                    🏋️ Hồ sơ Huấn luyện viên #<span id="detailTrainerId"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body" id="trainerDetailBody" style="padding:22px;"></div>
            <div class="modal-footer" style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:12px 22px;">
                <button type="button" class="saas-btn saas-btn--secondary" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: XÁC NHẬN ĐỔI TRẠNG THÁI PT -->
<div class="modal fade" id="trainerStatusModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content" style="border-radius:16px; border:1px solid #e2e8f0; overflow:hidden;">
            <div class="modal-header" style="background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:14px 20px;">
                <h5 class="modal-title" id="trainerStatusModalTitle" style="font-weight:800; font-size:1rem; color:#0f172a;">Xác nhận</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body" id="trainerStatusModalText" style="padding:20px; font-size:0.9rem; color:#334155;"></div>
            <div class="modal-footer" style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:12px 20px;">
                <button type="button" class="saas-btn saas-btn--secondary saas-btn--sm" data-bs-dismiss="modal">Hủy</button>
                <button type="button" class="saas-btn saas-btn--primary saas-btn--sm" id="btnConfirmTrainerStatus">Xác nhận</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<script src="../../assets/js/api-client.js?v=<?= substr(hash_file('sha256', __DIR__ . '/../../assets/js/api-client.js'), 0, 12) ?>"></script>
<script src="../../assets/js/dashboard.js"></script>

<script>
"use strict";

document.addEventListener("DOMContentLoaded", () => {
    const csrfToken = document.getElementById("pageCsrfToken").value;
    const api = new FitzoneAPI("../../../backend/api/", csrfToken);

    const tableBody = document.getElementById("trainerTableBody");
    const countText = document.getElementById("trainerCountText");
    const feedbackEl = document.getElementById("trainerFeedback");
    const searchInput = document.getElementById("trainerSearchInput");

    const formModal = new bootstrap.Modal(document.getElementById("trainerFormModal"));
    const trainerForm = document.getElementById("trainerForm");
    const createAccountInputs = trainerForm.querySelectorAll("[data-trainer-create-field] input");
    document.getElementById("trainerFormModal").addEventListener("hidden.bs.modal", () => trainerForm.reset());
    const detailModal = new bootstrap.Modal(document.getElementById("trainerDetailModal"));
    const statusModal = new bootstrap.Modal(document.getElementById("trainerStatusModal"));

    let allTrainers = [];
    let currentFilter = "all";
    let searchTerm = "";
    let pendingStatusAction = null;

    function showNotice(msg, isError = false) {
        feedbackEl.textContent = msg;
        feedbackEl.className = "saas-feedback visible " + (isError ? "error" : "success");
        if (!isError) {
            setTimeout(() => {
                feedbackEl.classList.remove("visible");
            }, 4000);
        }
    }

    function updateKpis(trainers) {
        let activeCount = 0;
        let inactiveCount = 0;
        let totalExp = 0;

        trainers.forEach(t => {
            const isActive = Number(t.is_active) === 1;
            if (isActive) activeCount++;
            if (t.user_status === "Locked") inactiveCount++;
            totalExp += Number(t.experience_years || 0);
        });

        const avgExp = trainers.length > 0 ? (totalExp / trainers.length).toFixed(1) : 0;

        document.getElementById("kpiTotalTrainers").textContent = trainers.length;
        document.getElementById("kpiActiveTrainers").textContent = activeCount;
        document.getElementById("kpiInactiveTrainers").textContent = inactiveCount;
        document.getElementById("kpiAvgExp").textContent = `${avgExp} năm`;
    }

    function renderTrainers() {
        let list = [...allTrainers];

        if (currentFilter === "active") {
            list = list.filter(t => Number(t.is_active) === 1);
        } else if (currentFilter === "inactive") {
            list = list.filter(t => t.user_status === "Locked");
        }

        if (searchTerm !== "") {
            list = list.filter(t =>
                (t.full_name || "").toLowerCase().includes(searchTerm) ||
                (t.specialty || "").toLowerCase().includes(searchTerm) ||
                (t.email || "").toLowerCase().includes(searchTerm) ||
                (t.phone || "").toLowerCase().includes(searchTerm) ||
                String(t.trainer_id).includes(searchTerm)
            );
        }

        countText.textContent = `Hiển thị ${list.length} / ${allTrainers.length} huấn luyện viên`;

        if (list.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="7">
                        <div class="saas-empty-state">
                            <div class="saas-empty-icon">🏋️</div>
                            <h3 class="saas-empty-title">Không tìm thấy huấn luyện viên</h3>
                            <p class="saas-empty-text">Thử thay đổi bộ lọc hoặc bấm "Thêm Huấn luyện viên" để tạo hồ sơ mới.</p>
                        </div>
                    </td>
                </tr>`;
            return;
        }

        tableBody.innerHTML = list.map(t => {
            const isActive = Number(t.is_active) === 1;
            const initial = (t.initials || (t.full_name || "PT").trim().charAt(0)).toUpperCase();
            const badgeClass = isActive ? "saas-badge--completed" : "saas-badge--pending";
            const archived = t.approval_status === "Archived";
            const badgeLabel = trainerStatusLabel(t);
            const locked = t.user_status === "Locked";
            const next = archived ? "restore" : locked ? "unlock" : "lock";
            const action = (icon, label, attributes, tone) => FitzoneUI.tableAction(icon, label,
                { id: t.trainer_id, ...attributes }, { tone });
            const toggleBtn = ["Active", "Locked"].includes(t.user_status)
                ? action(next, archived ? "Khôi phục hồ sơ" : locked ? "Mở khóa tài khoản" : "Khóa tài khoản",
                    { action: "toggle-status", next }, next === "lock" ? "danger" : "primary")
                : "";
            const name = FitzoneUI.escape(t.full_name);
            const email = FitzoneUI.escape(t.email || "—");

            return `
                <tr>
                    <td><strong style="color:#64748b; font-size:0.8rem;">#${t.trainer_id}</strong></td>
                    <td>
                        <div class="person-cell">
                            <div class="person-avatar person-avatar--trainer">${FitzoneUI.escape(initial)}</div>
                            <div class="person-info">
                                <span class="person-name" title="${name}">${name}</span>
                            </div>
                        </div>
                    </td>
                    <td class="fit-contact"><span title="${email}">${email}</span>${t.phone ? `<small>${FitzoneUI.escape(t.phone)}</small>` : ""}</td>
                    <td><span class="fit-table-truncate" title="${FitzoneUI.escape(t.specialty || "—")}">${FitzoneUI.escape(t.specialty || "—")}</span></td>
                    <td><strong>${Number(t.experience_years || 0)}</strong> năm</td>
                    <td><span class="saas-badge ${badgeClass}">● ${badgeLabel}</span></td>
                    <td class="table-action-cell">
                        <div class="fit-table-actions">
                            ${action("detail", "Xem chi tiết", { action: "detail" })}
                            ${action("edit", "Sửa hồ sơ PT", { action: "edit" })}
                            ${toggleBtn}
                            ${action("trash", "Xóa tài khoản", { action: "delete" }, "danger")}
                        </div>
                    </td>
                </tr>
            `;
        }).join("");
    }

    async function loadTrainers() {
        try {
            const res = await api.getQuery("trainer/trainers.php", { all: 1 });
            allTrainers = res?.data || (Array.isArray(res) ? res : []);
            updateKpis(allTrainers);
            renderTrainers();
        } catch (err) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="7" style="text-align:center; padding:2.5rem; color:#ef4444;">
                        ⚠️ Không thể tải danh sách huấn luyện viên: ${FitzoneUI.escape(err.message)}
                    </td>
                </tr>`;
            countText.textContent = "Lỗi tải dữ liệu";
        }
    }

    function prepareTrainerForm(creating) {
        trainerForm.reset();
        createAccountInputs.forEach(input => {
            input.disabled = input.parentElement.hidden = !creating;
        });
    }

    function openAddModal() {
        prepareTrainerForm(true);
        document.getElementById("formTrainerId").value = "";
        document.getElementById("trainerExperience").value = "1";
        document.getElementById("trainerFormModalLabel").textContent = "Thêm huấn luyện viên";
        formModal.show();
    }

    function openEditModal(trainerId) {
        const t = allTrainers.find(x => String(x.trainer_id) === String(trainerId));
        if (!t) return;

        prepareTrainerForm(false);
        document.getElementById("formTrainerId").value = t.trainer_id;
        document.getElementById("trainerFullName").value = t.full_name || "";
        document.getElementById("trainerSpecialty").value = t.specialty || "";
        document.getElementById("trainerExperience").value = Number(t.experience_years || 0);
        document.getElementById("trainerDescription").value = t.description || "";
        document.getElementById("trainerFormModalLabel").textContent = `Cập nhật PT #${t.trainer_id}`;
        formModal.show();
    }

    function openDetailModal(trainerId) {
        const t = allTrainers.find(x => String(x.trainer_id) === String(trainerId));
        if (!t) return;

        const isActive = Number(t.is_active) === 1;
        document.getElementById("detailTrainerId").textContent = t.trainer_id;
        document.getElementById("trainerDetailBody").innerHTML = `
            <div style="display:flex; align-items:center; gap:14px; margin-bottom:18px; padding-bottom:14px; border-bottom:1px solid #e2e8f0;">
                <div class="person-avatar person-avatar--trainer" style="width:48px; height:48px; font-size:1.1rem;">
                    ${FitzoneUI.escape((t.initials || (t.full_name || "PT").trim().charAt(0)).toUpperCase())}
                </div>
                <div>
                    <h4 style="margin:0; font-weight:800; color:#0f172a; font-size:1.15rem;">${FitzoneUI.escape(t.full_name)}</h4>
                    <span class="saas-badge ${isActive ? "saas-badge--completed" : "saas-badge--pending"}" style="margin-top:4px;">
                        ● ${trainerStatusLabel(t)}
                    </span>
                </div>
            </div>
            <div style="display:grid; gap:10px; font-size:0.9rem;">
                <div style="display:flex; justify-content:space-between; padding:8px 12px; background:#f8fafc; border-radius:8px;">
                    <span style="color:#64748b;">Chuyên môn</span>
                    <strong>${FitzoneUI.escape(t.specialty || "—")}</strong>
                </div>
                <div style="display:flex; justify-content:space-between; padding:8px 12px; background:#f8fafc; border-radius:8px;">
                    <span style="color:#64748b;">Kinh nghiệm</span>
                    <strong>${Number(t.experience_years || 0)} năm</strong>
                </div>
                <div style="display:flex; justify-content:space-between; padding:8px 12px; background:#f8fafc; border-radius:8px;">
                    <span style="color:#64748b;">Email liên kết</span>
                    <strong>${FitzoneUI.escape(t.email || "Chưa có")}</strong>
                </div>
                <div style="display:flex; justify-content:space-between; padding:8px 12px; background:#f8fafc; border-radius:8px;">
                    <span style="color:#64748b;">Số điện thoại</span>
                    <strong>${FitzoneUI.escape(t.phone || "Chưa có")}</strong>
                </div>
                <div style="display:flex; justify-content:space-between; padding:8px 12px; background:#f8fafc; border-radius:8px;">
                    <span style="color:#64748b;">Ngày tham gia</span>
                    <strong>${FitzoneUI.formatDateTime(t.created_at) || "—"}</strong>
                </div>
                <div style="padding:10px 12px; background:#f8fafc; border-radius:8px;">
                    <div style="color:#64748b; font-size:0.8rem; font-weight:700; margin-bottom:4px;">GIỚI THIỆU / MÔ TẢ</div>
                    <div style="color:#0f172a; line-height:1.5;">${FitzoneUI.escape(t.description || "Chưa có mô tả chi tiết.")}</div>
                </div>
            </div>
        `;
        detailModal.show();
    }

    trainerForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        const saveBtn = document.getElementById("btnSaveTrainer");
        if (saveBtn.disabled) return;

        const trainerId = document.getElementById("formTrainerId").value;
        const fullName = document.getElementById("trainerFullName").value.trim();
        const specialty = document.getElementById("trainerSpecialty").value.trim();
        const experienceYears = Number(document.getElementById("trainerExperience").value);
        const description = document.getElementById("trainerDescription").value.trim();

        if (!fullName || !specialty || Number.isNaN(experienceYears) || experienceYears < 0) {
            const id = !fullName ? "trainerFullName" : !specialty ? "trainerSpecialty" : "trainerExperience";
            const field = document.getElementById(id);
            FormErrors.show(field, "Vui lòng điền thông tin hợp lệ.");
            field.focus();
            return;
        }

        try {
            saveBtn.disabled = true;
            const fields = { full_name: fullName, specialty, experience_years: experienceYears, description: description || null };
            if (trainerId) {
                await api.post("trainer/update-trainer.php", { trainer_id: Number(trainerId), ...fields });
            } else {
                if (createAccountInputs.length) fields.account = Object.fromEntries(new FormData(trainerForm));
                await api.post("trainer/create-trainer.php", fields);
            }
            formModal.hide();
            showNotice(trainerId ? "Đã cập nhật thông tin huấn luyện viên." : "Đã thêm huấn luyện viên.");
            await loadTrainers();
        } catch (err) {
            FormErrors.summary(trainerForm, err.message || "Không thể lưu thông tin huấn luyện viên.");
        } finally {
            saveBtn.disabled = false;
        }
    });

    function trainerStatusLabel(trainer) {
        if (trainer.approval_status === "Archived") return "Đã lưu trữ";
        if (trainer.user_status === "Locked") return "Đã khóa";
        if (trainer.user_status === "Disabled") return "Đã vô hiệu hóa";
        return Number(trainer.is_active) === 1 ? "Đang hoạt động" : "Chưa nhận lịch";
    }

    function openStatusConfirm(trainerId, nextActive) {
        const t = allTrainers.find(x => String(x.trainer_id) === String(trainerId));
        if (!t) return;

        const archive = nextActive === "archive";
        const lock = nextActive === "lock";
        const restore = nextActive === "restore";
        const label = archive ? "Lưu trữ hồ sơ PT" : restore ? "Khôi phục hồ sơ PT" : lock ? "Khóa tài khoản" : "Mở khóa";
        pendingStatusAction = { type: "status", trainerId: Number(trainerId), isActive: archive || lock ? 0 : 1, archive };
        if (!archive && !restore) pendingStatusAction.accountLock = lock;

        document.getElementById("trainerStatusModalTitle").textContent = label;
        document.getElementById("trainerStatusModalText").textContent = label + " cho " + t.full_name + "?";

        const confirmBtn = document.getElementById("btnConfirmTrainerStatus");
        confirmBtn.style.display = "";
        confirmBtn.className = archive || lock ? "saas-btn saas-btn--danger saas-btn--sm" : "saas-btn saas-btn--primary saas-btn--sm";
        confirmBtn.textContent = label;
        statusModal.show();
    }

    async function openDeleteTrainerFlow(trainerId) {
        const t = allTrainers.find(x => String(x.trainer_id) === String(trainerId));
        if (!t) return;

        try {
            const check = await api.post("trainer/delete-trainer.php", {
                trainer_id: Number(trainerId),
                check_only: true
            });
            const modalTitle = document.getElementById("trainerStatusModalTitle");
            const modalBody = document.getElementById("trainerStatusModalText");
            const confirmBtn = document.getElementById("btnConfirmTrainerStatus");

            if (!check.eligible) {
                pendingStatusAction = null;
                modalTitle.textContent = "Không thể xóa tài khoản PT";
                const reasonsHtml = (check.reasons || ["Tài khoản vẫn còn ràng buộc nghiệp vụ."])
                    .map(r => `<li>${FitzoneUI.escape(r)}</li>`)
                    .join("");
                modalBody.innerHTML = `
                    <p style="margin:0 0 8px;">Tài khoản PT <strong>${FitzoneUI.escape(t.full_name)}</strong> được giữ lại vì:</p>
                    <ul style="margin:0; padding-left:18px; color:#991b1b; display:grid; gap:4px;">${reasonsHtml}</ul>
                `;
                confirmBtn.style.display = "none";
                statusModal.show();
                showNotice("Không thể xóa tài khoản PT " + t.full_name + ": " + (check.reasons || []).join(" "), true);
                return;
            }

            pendingStatusAction = { type: "delete", trainerId: Number(trainerId), fullName: t.full_name };
            modalTitle.textContent = "Xác nhận xóa tài khoản PT";
            modalBody.innerHTML = `
                <p style="margin:0;">Bạn có chắc chắn muốn xóa vĩnh viễn tài khoản PT <strong>${FitzoneUI.escape(t.full_name)}</strong>?</p>
                <p style="margin:8px 0 0; color:#64748b; font-size:0.82rem;">Hồ sơ PT này chưa có lịch làm việc, lịch tập hay thu nhập phát sinh nên có thể xóa an toàn.</p>
            `;
            confirmBtn.style.display = "";
            confirmBtn.className = "saas-btn saas-btn--danger saas-btn--sm";
            confirmBtn.textContent = "Xóa tài khoản";
            statusModal.show();
        } catch (err) {
            showNotice(err.message || "Không thể kiểm tra điều kiện xóa tài khoản PT.", true);
        }
    }

    document.getElementById("btnConfirmTrainerStatus").addEventListener("click", async () => {
        if (!pendingStatusAction) return;
        const btn = document.getElementById("btnConfirmTrainerStatus");
        try {
            btn.disabled = true;
            if (pendingStatusAction.type === "delete") {
                const res = await api.post("trainer/delete-trainer.php", {
                    trainer_id: pendingStatusAction.trainerId
                });
                statusModal.hide();
                showNotice(res.message || "Đã xóa tài khoản PT.");
                await loadTrainers();
            } else {
                const res = await api.post("trainer/update-trainer-status.php", {
                    trainer_id: pendingStatusAction.trainerId,
                    is_active: pendingStatusAction.isActive,
                    archive: pendingStatusAction.archive,
                    account_lock: pendingStatusAction.accountLock
                });
                statusModal.hide();
                showNotice(res.message || "Cập nhật trạng thái PT thành công.");
                await loadTrainers();
            }
        } catch (err) {
            statusModal.hide();
            showNotice(err.message || "Không thể thực hiện thao tác.", true);
        } finally {
            btn.disabled = false;
            pendingStatusAction = null;
        }
    });

    tableBody.addEventListener("click", (e) => {
        const btn = e.target.closest("[data-action]");
        if (!btn) return;
        const action = btn.dataset.action;
        const id = btn.dataset.id;

        if (action === "detail") openDetailModal(id);
        else if (action === "edit") openEditModal(id);
        else if (action === "toggle-status") openStatusConfirm(id, btn.dataset.next);
        else if (action === "delete") openDeleteTrainerFlow(id);
    });

    document.querySelectorAll("#trainerFilterGroup .saas-pill-btn").forEach(pill => {
        pill.addEventListener("click", () => {
            document.querySelectorAll("#trainerFilterGroup .saas-pill-btn").forEach(p => p.classList.remove("active"));
            pill.classList.add("active");
            currentFilter = pill.dataset.filter;
            renderTrainers();
        });
    });

    searchInput.addEventListener("input", (e) => {
        searchTerm = e.target.value.toLowerCase().trim();
        renderTrainers();
    });

    document.getElementById("btnOpenAddTrainer").addEventListener("click", openAddModal);

    loadTrainers();
});
</script>

</body>
</html>
