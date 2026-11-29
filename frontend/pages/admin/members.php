<?php
/**
 * FITZONE - ADMIN MEMBER MANAGEMENT DASHBOARD (SAAS DESIGN)
 * Role: admin
 * ActiveNav: members
 */

require_once __DIR__ . '/../../../backend/helpers/auth.php';
require_once __DIR__ . '/../../layouts/role-guard.php';

requireRole('admin');

$pageTitle   = 'Quản lý hội viên';
$sidebarRole = 'admin';
$activeNav   = 'members';
$topbarLabel = 'ADMIN AREA';
$topbarTitle = 'Quản lý hội viên';
$csrfToken   = getCsrfToken();
$extraCss    = [
    '../../assets/css/admin-saas.css',
];

include __DIR__ . '/../../layouts/head.php';
?>
<body class="dashboard-page" style="background:#f8fafc; color:#0f172a;">
<input type="hidden" id="pageCsrfToken" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

<div class="dashboard-layout">

    <?php include __DIR__ . '/../../layouts/sidebar.php'; ?>

    <div class="main-area">

        <?php include __DIR__ . '/../../layouts/topbar.php'; ?>

        <main class="dashboard-content" style="padding: 1.75rem 2rem;">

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
                    min-width: 780px;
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
            <div class="saas-page-header">
                <div>
                    <span class="saas-page-header__tag">MEMBER DIRECTORY</span>
                    <h1 class="saas-page-header__title">Quản lý Hội viên</h1>
                    <p class="saas-page-header__subtitle">
                        Theo dõi danh sách hội viên, xem thông tin tài khoản, cập nhật liên hệ và kiểm soát trạng thái hoạt động.
                    </p>
                </div>
                <div class="saas-page-header__actions">
                    <button type="button" class="saas-btn saas-btn--secondary" id="btnRefreshMembers">
                        🔄 Làm mới
                    </button>
                </div>
            </div>

            <!-- KPI STAT CARDS -->
            <div class="saas-kpi-grid">
                <div class="saas-kpi-card">
                    <div>
                        <div class="saas-kpi-label">Tổng số Hội viên</div>
                        <div class="saas-kpi-value" id="kpiTotalMembers">0</div>
                        <div class="saas-kpi-sub">Tài khoản hội viên đã đăng ký</div>
                    </div>
                    <div class="saas-kpi-icon-wrap saas-kpi-icon--total">👥</div>
                </div>

                <div class="saas-kpi-card">
                    <div>
                        <div class="saas-kpi-label">Đang hoạt động</div>
                        <div class="saas-kpi-value" id="kpiActiveMembers" style="color:#16a34a;">0</div>
                        <div class="saas-kpi-sub">Có thể đăng nhập & đặt lịch</div>
                    </div>
                    <div class="saas-kpi-icon-wrap saas-kpi-icon--completed">✅</div>
                </div>

                <div class="saas-kpi-card">
                    <div>
                        <div class="saas-kpi-label">Đã bị khóa</div>
                        <div class="saas-kpi-value" id="kpiLockedMembers" style="color:#ef4444;">0</div>
                        <div class="saas-kpi-sub">Tạm ngưng quyền truy cập</div>
                    </div>
                    <div class="saas-kpi-icon-wrap" style="background:#fef2f2; color:#ef4444;">🔒</div>
                </div>

                <div class="saas-kpi-card">
                    <div>
                        <div class="saas-kpi-label">Đăng ký tháng này</div>
                        <div class="saas-kpi-value" id="kpiNewMembers" style="color:#2563eb;">0</div>
                        <div class="saas-kpi-sub">Hội viên mới trong tháng</div>
                    </div>
                    <div class="saas-kpi-icon-wrap saas-kpi-icon--confirmed">✨</div>
                </div>
            </div>

            <!-- FEEDBACK ALERT -->
            <div id="memberFeedback" class="saas-feedback" role="status" aria-live="polite"></div>

            <!-- DATA CARD -->
            <div class="saas-card">
                <div class="saas-card-header">
                    <div>
                        <h2 class="saas-card-title">Danh sách tài khoản Hội viên</h2>
                        <p class="saas-card-desc" id="memberCountText">Đang tải dữ liệu...</p>
                    </div>
                </div>

                <!-- TOOLBAR -->
                <div class="saas-toolbar">
                    <div class="saas-filter-group" id="memberFilterGroup">
                        <button type="button" class="saas-pill-btn active" data-filter="all">Tất cả</button>
                        <button type="button" class="saas-pill-btn" data-filter="Active">Đang hoạt động</button>
                        <button type="button" class="saas-pill-btn" data-filter="Locked">Đã khóa</button>
                    </div>

                    <div class="saas-search-wrap">
                        <span class="saas-search-icon">🔍</span>
                        <input type="text" id="memberSearchInput" class="saas-search-input" placeholder="Tìm theo tên, email, SĐT, mã...">
                    </div>
                </div>

                <!-- TABLE -->
                <div class="saas-table-wrap">
                    <table class="saas-table">
                        <thead>
                            <tr>
                                <th style="width:80px;">Mã HV</th>
                                <th>Hội viên</th>
                                <th>Email</th>
                                <th>Số điện thoại</th>
                                <th>Ngày tham gia</th>
                                <th>Trạng thái</th>
                                <th style="text-align:right;">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody id="memberTableBody">
                            <tr>
                                <td colspan="7" style="text-align:center; padding:2.5rem; color:#64748b;">
                                    <span class="spinner-border spinner-border-sm text-success" role="status"></span>
                                    <span style="margin-left:8px;">Đang tải danh sách hội viên...</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <footer class="dashboard-footer" style="text-align:center; padding:2rem 0; color:#94a3b8; font-size:0.85rem;">
                &copy; <?= date('Y') ?> FitZone SaaS Platform. Hệ thống quản trị hội viên &amp; điều phối phòng tập.
            </footer>

        </main>
    </div>
</div>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- MODAL: CHI TIẾT HỘI VIÊN -->
<div class="modal fade" id="memberDetailModal" tabindex="-1" aria-labelledby="memberDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:16px; border:1px solid #e2e8f0; overflow:hidden;">
            <div class="modal-header" style="background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:16px 22px;">
                <h5 class="modal-title" id="memberDetailModalLabel" style="font-weight:800; font-size:1.1rem; color:#0f172a;">
                    👤 Chi tiết Hội viên #<span id="detailMemberId"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body" id="memberDetailBody" style="padding:22px;"></div>
            <div class="modal-footer" style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:12px 22px;">
                <button type="button" class="saas-btn saas-btn--secondary" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: CHỈNH SỬA HỘI VIÊN -->
<div class="modal fade" id="memberEditModal" tabindex="-1" aria-labelledby="memberEditModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:16px; border:1px solid #e2e8f0; overflow:hidden;">
            <div class="modal-header" style="background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:16px 22px;">
                <h5 class="modal-title" id="memberEditModalLabel" style="font-weight:800; font-size:1.1rem; color:#0f172a;">
                    ✏️ Cập nhật thông tin Hội viên
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <form id="memberEditForm">
                <div class="modal-body" style="padding:22px;">
                    <input type="hidden" id="editMemberId">
                    <div class="mb-3">
                        <label for="editMemberEmail" class="saas-form-label">Email tài khoản</label>
                        <input type="text" id="editMemberEmail" class="saas-form-control" disabled style="background:#f1f5f9; color:#64748b;">
                    </div>
                    <div class="mb-3">
                        <label for="editMemberFullName" class="saas-form-label">Họ và tên <span style="color:#ef4444;">*</span></label>
                        <input type="text" id="editMemberFullName" class="saas-form-control" required maxlength="100" minlength="2" placeholder="Nhập họ và tên">
                    </div>
                    <div class="mb-1">
                        <label for="editMemberPhone" class="saas-form-label">Số điện thoại <span style="color:#ef4444;">*</span></label>
                        <input type="text" id="editMemberPhone" class="saas-form-control" required maxlength="20" placeholder="0901234567">
                    </div>
                    <div id="editModalError" class="saas-feedback error" style="margin-top:12px; margin-bottom:0;"></div>
                </div>
                <div class="modal-footer" style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:12px 22px;">
                    <button type="button" class="saas-btn saas-btn--secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="saas-btn saas-btn--primary" id="btnSaveMemberEdit">💾 Lưu thay đổi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: XÁC NHẬN KHÓA / MỞ KHÓA -->
<div class="modal fade" id="memberStatusModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content" style="border-radius:16px; border:1px solid #e2e8f0; overflow:hidden;">
            <div class="modal-header" style="background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:14px 20px;">
                <h5 class="modal-title" id="statusModalTitle" style="font-weight:800; font-size:1rem; color:#0f172a;">Xác nhận</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body" id="statusModalText" style="padding:20px; font-size:0.9rem; color:#334155;"></div>
            <div class="modal-footer" style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:12px 20px;">
                <button type="button" class="saas-btn saas-btn--secondary saas-btn--sm" data-bs-dismiss="modal">Hủy</button>
                <button type="button" class="saas-btn saas-btn--primary saas-btn--sm" id="btnConfirmStatusChange">Xác nhận</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<script src="../../assets/js/api-client.js"></script>
<script src="../../assets/js/dashboard.js"></script>

<script>
"use strict";

document.addEventListener("DOMContentLoaded", () => {
    const csrfToken = document.getElementById("pageCsrfToken").value;
    const api = new FitzoneAPI("../../../backend/api/", csrfToken);

    const tableBody = document.getElementById("memberTableBody");
    const countText = document.getElementById("memberCountText");
    const feedbackEl = document.getElementById("memberFeedback");
    const searchInput = document.getElementById("memberSearchInput");

    const detailModal = new bootstrap.Modal(document.getElementById("memberDetailModal"));
    const editModal = new bootstrap.Modal(document.getElementById("memberEditModal"));
    const statusModal = new bootstrap.Modal(document.getElementById("memberStatusModal"));

    let allMembers = [];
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

    function formatDate(dateStr) {
        if (!dateStr) return "—";
        const d = new Date(dateStr.replace(" ", "T"));
        if (isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString("vi-VN", { day: "2-digit", month: "2-digit", year: "numeric" });
    }

    function updateKpis(members) {
        const now = new Date();
        const ym = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}`;

        let activeCount = 0;
        let lockedCount = 0;
        let newThisMonth = 0;

        members.forEach(m => {
            if (m.status === "Active") activeCount++;
            else if (m.status === "Locked") lockedCount++;

            if ((m.created_at || "").startsWith(ym)) {
                newThisMonth++;
            }
        });

        document.getElementById("kpiTotalMembers").textContent = members.length;
        document.getElementById("kpiActiveMembers").textContent = activeCount;
        document.getElementById("kpiLockedMembers").textContent = lockedCount;
        document.getElementById("kpiNewMembers").textContent = newThisMonth;
    }

    function renderMembers() {
        let list = [...allMembers];

        if (currentFilter !== "all") {
            list = list.filter(m => m.status === currentFilter);
        }

        if (searchTerm !== "") {
            list = list.filter(m =>
                (m.full_name || "").toLowerCase().includes(searchTerm) ||
                (m.email || "").toLowerCase().includes(searchTerm) ||
                (m.phone || "").toLowerCase().includes(searchTerm) ||
                String(m.member_id).includes(searchTerm)
            );
        }

        countText.textContent = `Hiển thị ${list.length} / ${allMembers.length} hội viên`;

        if (list.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="7">
                        <div class="saas-empty-state">
                            <div class="saas-empty-icon">👥</div>
                            <h3 class="saas-empty-title">Không tìm thấy hội viên nào</h3>
                            <p class="saas-empty-text">Thử thay đổi bộ lọc trạng thái hoặc từ khóa tìm kiếm.</p>
                        </div>
                    </td>
                </tr>`;
            return;
        }

        tableBody.innerHTML = list.map(m => {
            const initial = (m.full_name || "H").trim().charAt(0).toUpperCase();
            const isActive = m.status === "Active";
            const badgeClass = isActive ? "saas-badge--completed" : "saas-badge--cancelled";
            const badgeLabel = isActive ? "Hoạt động" : "Đã khóa";

            const toggleBtn = isActive
                ? `<button type="button" class="saas-btn saas-btn--danger saas-btn--sm" data-action="toggle-status" data-id="${m.member_id}" data-next="Locked" title="Khóa tài khoản">🔒 Khóa</button>`
                : `<button type="button" class="saas-btn saas-btn--primary saas-btn--sm" data-action="toggle-status" data-id="${m.member_id}" data-next="Active" title="Mở khóa tài khoản">🔓 Mở khóa</button>`;

            return `
                <tr>
                    <td><strong style="color:#64748b; font-size:0.8rem;">#${m.member_id}</strong></td>
                    <td>
                        <div class="person-cell">
                            <div class="person-avatar">${FitzoneUI.escape(initial)}</div>
                            <div class="person-info">
                                <span class="person-name">${FitzoneUI.escape(m.full_name)}</span>
                                <span class="person-sub">Hội viên FitZone</span>
                            </div>
                        </div>
                    </td>
                    <td>${FitzoneUI.escape(m.email || "—")}</td>
                    <td>${m.phone ? `<span style="font-weight:600; color:#0f172a;">${FitzoneUI.escape(m.phone)}</span>` : '<span style="color:#94a3b8;">Chưa có</span>'}</td>
                    <td>${formatDate(m.created_at)}</td>
                    <td><span class="saas-badge ${badgeClass}">● ${badgeLabel}</span></td>
                    <td style="text-align:right;">
                        <div style="display:inline-flex; gap:6px; align-items:center;">
                            <button type="button" class="saas-btn saas-btn--secondary saas-btn--sm" data-action="detail" data-id="${m.member_id}" title="Xem chi tiết">👁️</button>
                            <button type="button" class="saas-btn saas-btn--secondary saas-btn--sm" data-action="edit" data-id="${m.member_id}" title="Chỉnh sửa">✏️ Sửa</button>
                            ${toggleBtn}
                        </div>
                    </td>
                </tr>
            `;
        }).join("");
    }

    async function loadMembers() {
        try {
            const res = await api.get("admin/members.php");
            allMembers = res?.data || (Array.isArray(res) ? res : []);
            updateKpis(allMembers);
            renderMembers();
        } catch (err) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="7" style="text-align:center; padding:2.5rem; color:#ef4444;">
                        ⚠️ Không thể tải danh sách hội viên: ${FitzoneUI.escape(err.message)}
                    </td>
                </tr>`;
            countText.textContent = "Lỗi tải dữ liệu";
        }
    }

    async function openDetail(memberId) {
        try {
            const res = await api.getQuery("admin/member-detail.php", { member_id: memberId });
            const m = res?.data || res;
            document.getElementById("detailMemberId").textContent = m.member_id;

            const isActive = m.status === "Active";
            document.getElementById("memberDetailBody").innerHTML = `
                <div style="display:flex; align-items:center; gap:14px; margin-bottom:18px; padding-bottom:14px; border-bottom:1px solid #e2e8f0;">
                    <div class="person-avatar" style="width:48px; height:48px; font-size:1.1rem;">
                        ${FitzoneUI.escape((m.full_name || "H").trim().charAt(0).toUpperCase())}
                    </div>
                    <div>
                        <h4 style="margin:0; font-weight:800; color:#0f172a; font-size:1.15rem;">${FitzoneUI.escape(m.full_name)}</h4>
                        <span class="saas-badge ${isActive ? "saas-badge--completed" : "saas-badge--cancelled"}" style="margin-top:4px;">
                            ● ${isActive ? "Đang hoạt động" : "Đã khóa"}
                        </span>
                    </div>
                </div>
                <div style="display:grid; gap:10px; font-size:0.9rem;">
                    <div style="display:flex; justify-content:space-between; padding:8px 12px; background:#f8fafc; border-radius:8px;">
                        <span style="color:#64748b;">Mã hội viên</span>
                        <strong>#${m.member_id}</strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; padding:8px 12px; background:#f8fafc; border-radius:8px;">
                        <span style="color:#64748b;">Email</span>
                        <strong>${FitzoneUI.escape(m.email || "—")}</strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; padding:8px 12px; background:#f8fafc; border-radius:8px;">
                        <span style="color:#64748b;">Số điện thoại</span>
                        <strong>${FitzoneUI.escape(m.phone || "Chưa cập nhật")}</strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; padding:8px 12px; background:#f8fafc; border-radius:8px;">
                        <span style="color:#64748b;">Ngày tạo tài khoản</span>
                        <strong>${formatDate(m.created_at)}</strong>
                    </div>
                </div>
            `;
            detailModal.show();
        } catch (err) {
            showNotice(err.message || "Không thể lấy chi tiết hội viên.", true);
        }
    }

    function openEdit(memberId) {
        const m = allMembers.find(x => String(x.member_id) === String(memberId));
        if (!m) return;

        document.getElementById("editMemberId").value = m.member_id;
        document.getElementById("editMemberEmail").value = m.email || "";
        document.getElementById("editMemberFullName").value = m.full_name || "";
        document.getElementById("editMemberPhone").value = m.phone || "";
        document.getElementById("editModalError").classList.remove("visible");
        editModal.show();
    }

    document.getElementById("memberEditForm").addEventListener("submit", async (e) => {
        e.preventDefault();
        const errBox = document.getElementById("editModalError");
        const saveBtn = document.getElementById("btnSaveMemberEdit");
        errBox.classList.remove("visible");

        const memberId = Number(document.getElementById("editMemberId").value);
        const fullName = document.getElementById("editMemberFullName").value.trim();
        const phone = document.getElementById("editMemberPhone").value.trim();

        if (!fullName || !phone) {
            errBox.textContent = "Vui lòng nhập đầy đủ họ tên và số điện thoại.";
            errBox.classList.add("visible");
            return;
        }

        try {
            saveBtn.disabled = true;
            const res = await api.post("admin/update-member.php", {
                member_id: memberId,
                full_name: fullName,
                phone: phone
            });
            editModal.hide();
            showNotice(res.message || "Cập nhật thông tin hội viên thành công.");
            await loadMembers();
        } catch (err) {
            errBox.textContent = err.message || "Không thể cập nhật hội viên.";
            errBox.classList.add("visible");
        } finally {
            saveBtn.disabled = false;
        }
    });

    function openStatusConfirm(memberId, nextStatus) {
        const m = allMembers.find(x => String(x.member_id) === String(memberId));
        if (!m) return;

        pendingStatusAction = { memberId: Number(memberId), status: nextStatus };
        const isLock = nextStatus === "Locked";

        document.getElementById("statusModalTitle").textContent = isLock ? "🔒 Khóa tài khoản hội viên" : "🔓 Mở khóa tài khoản";
        document.getElementById("statusModalText").innerHTML = isLock
            ? `Bạn có chắc chắn muốn <strong>khóa</strong> tài khoản của hội viên <strong>${FitzoneUI.escape(m.full_name)}</strong>?`
            : `Bạn có muốn <strong>mở khóa</strong> tài khoản cho hội viên <strong>${FitzoneUI.escape(m.full_name)}</strong>?`;

        const confirmBtn = document.getElementById("btnConfirmStatusChange");
        confirmBtn.className = isLock ? "saas-btn saas-btn--danger saas-btn--sm" : "saas-btn saas-btn--primary saas-btn--sm";
        confirmBtn.textContent = isLock ? "Khóa tài khoản" : "Mở khóa";
        statusModal.show();
    }

    document.getElementById("btnConfirmStatusChange").addEventListener("click", async () => {
        if (!pendingStatusAction) return;
        const btn = document.getElementById("btnConfirmStatusChange");
        try {
            btn.disabled = true;
            const res = await api.post("admin/update-status.php", {
                member_id: pendingStatusAction.memberId,
                status: pendingStatusAction.status
            });
            statusModal.hide();
            showNotice(res.message || "Đã cập nhật trạng thái hội viên.");
            await loadMembers();
        } catch (err) {
            statusModal.hide();
            showNotice(err.message || "Không thể cập nhật trạng thái.", true);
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

        if (action === "detail") openDetail(id);
        else if (action === "edit") openEdit(id);
        else if (action === "toggle-status") openStatusConfirm(id, btn.dataset.next);
    });

    document.querySelectorAll("#memberFilterGroup .saas-pill-btn").forEach(pill => {
        pill.addEventListener("click", () => {
            document.querySelectorAll("#memberFilterGroup .saas-pill-btn").forEach(p => p.classList.remove("active"));
            pill.classList.add("active");
            currentFilter = pill.dataset.filter;
            renderMembers();
        });
    });

    searchInput.addEventListener("input", (e) => {
        searchTerm = e.target.value.toLowerCase().trim();
        renderMembers();
    });

    document.getElementById("btnRefreshMembers").addEventListener("click", async () => {
        await loadMembers();
        showNotice("Đã làm mới danh sách hội viên.");
    });

    loadMembers();
});
</script>

</body>
</html>
