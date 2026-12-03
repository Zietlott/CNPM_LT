<?php

require_once __DIR__ . '/../../../backend/helpers/auth.php';

/* Bảo vệ trang - phải đăng nhập */
if (!isLoggedIn()) {
    header('Location: ../auth/login.php');
    exit;
}

$role      = $_SESSION['role'] ?? 'member';
$csrfToken = getCsrfToken();

/* Biến layout dùng chung */
$pageTitle   = "Thông tin cá nhân";
$sidebarRole = $role;
$activeNav   = 'profile';
$topbarLabel = match ($role) {
    'admin'   => 'ADMIN AREA',
    'staff'   => 'STAFF AREA',
    'trainer' => 'TRAINER AREA',
    default   => 'MEMBER AREA',
};
$topbarTitle = 'Thông tin cá nhân';
?>
<?php $extraCss = ['../../assets/css/profile.css']; include __DIR__ . '/../../layouts/head.php'; ?>

<body class="dashboard-page">
<div class="dashboard-layout">

    <?php include __DIR__ . '/../../layouts/sidebar.php'; ?>

    <div class="main-area">

        <?php include __DIR__ . '/../../layouts/topbar.php'; ?>

        <main class="dashboard-content">

            <!-- PAGE INTRO -->
            <header class="fz-card fz-page-header fz-page-header--panel">
                <div>
                    <h2 class="fz-page-header__title">Thông tin cá nhân</h2>
                    <p class="fz-page-header__subtitle">Xem thông tin tài khoản và cập nhật thông tin liên hệ.</p>
                </div>
            </header>

            <!-- FEEDBACK THÔNG BÁO -->
            <div id="profileFeedback" class="profile-feedback" role="status" aria-live="polite"></div>

            <section class="section-block">
                <div class="profile-layout">

                    <aside class="profile-summary-card">
                        <div class="profile-identity">
                            <div class="profile-avatar" id="summaryAvatar" aria-hidden="true">FZ</div>
                            <div class="profile-summary-info">
                                <h2 id="summaryName">Đang tải…</h2>
                                <div class="profile-identity-badges">
                                    <span class="profile-role-badge" id="summaryRole"></span>
                                    <span class="profile-status-badge" id="summaryStatus"></span>
                                </div>
                            </div>
                        </div>

                        <div class="profile-summary-list">
                            <div class="profile-summary-item">
                                <span class="item-label">Mã tài khoản</span>
                                <span class="item-value" id="summaryId">#---</span>
                            </div>
                            <div class="profile-summary-item">
                                <span class="item-label">Email liên hệ</span>
                                <span class="item-value" id="summaryEmail">Đang tải...</span>
                            </div>
                            <div class="profile-summary-item">
                                <span class="item-label">Số điện thoại</span>
                                <span class="item-value" id="summaryPhone">Đang tải...</span>
                            </div>
                            <div class="profile-summary-item">
                                <span class="item-label">Ngày tham gia</span>
                                <span class="item-value" id="summaryCreated">-</span>
                            </div>
                        </div>
                    </aside>

                    <div class="profile-form-card">
                        <div class="form-heading">
                            <h2>Cập nhật thông tin</h2>
                        </div>

                        <form id="profileForm" novalidate>
                            <div class="profile-form-grid">

                                <!-- Họ và tên -->
                                <div class="profile-field">
                                    <label for="fullName" class="form-label">
                                        <span>Họ và tên <strong class="text-danger">*</strong></span>
                                    </label>
                                    <input
                                        type="text"
                                        id="fullName"
                                        name="full_name"
                                        class="form-control"
                                        required
                                        maxlength="100"
                                        minlength="2"
                                        placeholder="Nhập họ và tên đầy đủ"
                                        autocomplete="name"
                                    >
                                </div>

                                <!-- Số điện thoại -->
                                <div class="profile-field">
                                    <label for="phone" class="form-label">
                                        <span>Số điện thoại <strong class="text-danger">*</strong></span>
                                    </label>
                                    <input
                                        type="tel"
                                        id="phone"
                                        name="phone"
                                        class="form-control"
                                        required
                                        inputmode="numeric"
                                        pattern="[0-9]{10}"
                                        title="Số điện thoại phải có đúng 10 chữ số."
                                        minlength="10"
                                        maxlength="10"
                                        placeholder="Ví dụ: 0901234567"
                                        autocomplete="tel"
                                    >
                                </div>

                                <?php if (in_array($role, ['member', 'trainer'], true)): ?>
                                <div class="profile-field">
                                    <label for="profileBirthDate" class="form-label">Ngày sinh <span>(không bắt buộc)</span></label>
                                    <input type="date" id="profileBirthDate" class="form-control">
                                </div>
                                <div class="profile-field">
                                    <label for="profileGender" class="form-label">Giới tính <span>(không bắt buộc)</span></label>
                                    <select id="profileGender" class="form-control">
                                        <option value="">Chưa cung cấp</option>
                                        <option value="Male">Nam</option>
                                        <option value="Female">Nữ</option>
                                        <option value="Other">Khác</option>
                                    </select>
                                </div>
                                <?php if ($role === 'member'): ?>
                                <div class="profile-field">
                                    <label for="profileAddress" class="form-label">Địa chỉ <span>(không bắt buộc)</span></label>
                                    <input type="text" id="profileAddress" class="form-control" maxlength="255">
                                </div>
                                <div class="profile-field">
                                    <label for="profileEmergency" class="form-label">Người liên hệ khẩn cấp <span>(không bắt buộc)</span></label>
                                    <input type="text" id="profileEmergency" class="form-control" maxlength="150">
                                </div>
                                <?php endif; ?>

                                <?php endif; ?>

                                <?php if ($role === 'trainer'): ?>
                                <div class="profile-field">
                                    <label for="ptSpecialty" class="form-label">Chuyên môn PT</label>
                                    <input type="text" id="ptSpecialty" class="form-control" maxlength="255" required>
                                </div>
                                <div class="profile-field">
                                    <label for="ptExperience" class="form-label">Số năm kinh nghiệm</label>
                                    <input type="number" id="ptExperience" class="form-control" min="0" max="255" step="1" required>
                                </div>
                                <div class="profile-field full-width">
                                    <label for="ptBio" class="form-label">Giới thiệu bản thân</label>
                                    <textarea id="ptBio" class="form-control" rows="4" maxlength="5000"></textarea>
                                </div>
                                <?php endif; ?>

                            </div>

                            <!-- Nút thao tác -->
                            <div class="profile-actions">
                                <button type="submit" class="profile-submit-btn" id="saveBtn">
                                    <span>Lưu thay đổi</span>
                                    <span aria-hidden="true">→</span>
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="profile-form-card">
                        <div class="form-heading">
                            <h2>Đổi mật khẩu</h2>
                            <p>Nhập mật khẩu hiện tại để thiết lập mật khẩu mới cho tài khoản.</p>
                        </div>

                        <div id="passwordFeedback" class="profile-feedback" role="status" aria-live="polite"></div>

                        <form id="passwordForm" novalidate>
                            <div class="profile-form-grid">
                                <div class="profile-field full-width">
                                    <label for="currentPassword" class="form-label">
                                        <span>Mật khẩu hiện tại <strong class="text-danger">*</strong></span>
                                    </label>
                                    <div class="input-with-toggle">
                                        <input
                                            type="password"
                                            id="currentPassword"
                                            name="current_password"
                                            class="form-control"
                                            required
                                            autocomplete="current-password"
                                            placeholder="Nhập mật khẩu hiện tại"
                                        >
                                        <button type="button" class="toggle-password" data-target="currentPassword"
                                                aria-label="Hiện/ẩn mật khẩu hiện tại" aria-pressed="false">Hiện</button>
                                    </div>
                                </div>

                                <div class="profile-field">
                                    <label for="newPassword" class="form-label">
                                        <span>Mật khẩu mới <strong class="text-danger">*</strong></span>
                                    </label>
                                    <div class="input-with-toggle">
                                        <input
                                            type="password"
                                            id="newPassword"
                                            name="new_password"
                                            class="form-control"
                                            required
                                            minlength="8"
                                            maxlength="72"
                                            autocomplete="new-password"
                                            placeholder="Tối thiểu 8 ký tự"
                                        >
                                        <button type="button" class="toggle-password" data-target="newPassword"
                                                aria-label="Hiện/ẩn mật khẩu mới" aria-pressed="false">Hiện</button>
                                    </div>
                                </div>

                                <div class="profile-field">
                                    <label for="confirmNewPassword" class="form-label">
                                        <span>Xác nhận mật khẩu mới <strong class="text-danger">*</strong></span>
                                    </label>
                                    <div class="input-with-toggle">
                                        <input
                                            type="password"
                                            id="confirmNewPassword"
                                            name="confirm_password"
                                            class="form-control"
                                            required
                                            minlength="8"
                                            maxlength="72"
                                            autocomplete="new-password"
                                            placeholder="Nhập lại mật khẩu mới"
                                        >
                                        <button type="button" class="toggle-password" data-target="confirmNewPassword"
                                                aria-label="Hiện/ẩn xác nhận mật khẩu mới" aria-pressed="false">Hiện</button>
                                    </div>
                                </div>
                            </div>

                            <div class="profile-actions">
                                <button type="submit" class="profile-submit-btn" id="changePasswordBtn">
                                    <span>Đổi mật khẩu</span>
                                    <span aria-hidden="true">→</span>
                                </button>
                            </div>
                        </form>
                    </div>

                </div>
            </section>

            <!-- FOOTER DÙNG CHUNG -->
            <footer class="dashboard-footer">
                &copy; <?= date('Y') ?> FitZone. All rights reserved.
            </footer>

        </main>

    </div>

</div>

<!-- OVERLAY MOBILE -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- CSRF TOKEN -->
<input type="hidden" id="pageCsrfToken" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<script src="../../assets/js/api-client.js"></script>
<script src="../../assets/js/dashboard.js"></script>
<script>
document.addEventListener("DOMContentLoaded", () => {
    const csrfToken = document.getElementById("pageCsrfToken")?.value || "";
    const api       = new FitzoneAPI("../../../backend/api/", csrfToken);

    const feedbackEl    = document.getElementById("profileFeedback");
    const formEl        = document.getElementById("profileForm");
    const saveBtn       = document.getElementById("saveBtn");

    const inputName     = document.getElementById("fullName");
    const inputPhone    = document.getElementById("phone");
    const ptSpecialty = document.getElementById("ptSpecialty");
    const ptExperience = document.getElementById("ptExperience");
    const ptBio = document.getElementById("ptBio");
    const profileBirthDate = document.getElementById("profileBirthDate");
    const profileGender = document.getElementById("profileGender");
    const profileAddress = document.getElementById("profileAddress");
    const profileEmergency = document.getElementById("profileEmergency");

    const summaryAvatar = document.getElementById("summaryAvatar");
    const summaryName   = document.getElementById("summaryName");
    const summaryRole   = document.getElementById("summaryRole");
    const summaryStatus = document.getElementById("summaryStatus");
    const summaryId     = document.getElementById("summaryId");
    const summaryEmail  = document.getElementById("summaryEmail");
    const summaryPhone  = document.getElementById("summaryPhone");
    const summaryCreated= document.getElementById("summaryCreated");

    const roleNameMap = {
        admin:   "Quản trị viên",
        PT:      "Huấn luyện viên",
        staff:   "Nhân viên",
        trainer: "Huấn luyện viên",
        member:  "Hội viên"
    };

    function showNotice(text, isError = false) {
        if (!feedbackEl) return;
        feedbackEl.textContent = text;
        feedbackEl.classList.toggle("is-error", isError);
        feedbackEl.classList.add("is-visible");
        feedbackEl.scrollIntoView({ behavior: "smooth", block: "nearest" });
    }

    function hideNotice() {
        if (!feedbackEl) return;
        feedbackEl.textContent = "";
        feedbackEl.classList.remove("is-visible", "is-error");
    }

    function getInitials(name) {
        if (!name) return "FZ";
        const tokens = name.trim().split(/\s+/);
        if (tokens.length >= 2) {
            return (tokens[0][0] + tokens[tokens.length - 1][0]).toUpperCase();
        }
        return name.slice(0, 2).toUpperCase();
    }

    function renderProfile(profile) {
        const roleText = roleNameMap[profile.role] || profile.role || "Hội viên";
        const createdDate = profile.created_at ? FitzoneUI.formatDate(profile.created_at.split(" ")[0]) : "-";

        // Cập nhật form
        inputName.value    = profile.full_name || "";
        inputPhone.value   = profile.phone || "";
        if (profileBirthDate) profileBirthDate.value = profile.role === 'PT' ? (profile.pt_date_of_birth || '') : (profile.member_date_of_birth || '');
        if (profileGender) profileGender.value = profile.role === 'PT' ? (profile.pt_gender || '') : (profile.member_gender || '');
        if (profileAddress) profileAddress.value = profile.address || '';
        if (profileEmergency) profileEmergency.value = profile.emergency_contact || '';

        // Cập nhật tóm tắt bên trái
        summaryAvatar.textContent  = getInitials(profile.full_name);
        summaryName.textContent    = profile.full_name || "-";
        summaryRole.textContent    = roleText;
        summaryStatus.textContent  = (profile.status === "active") ? "Đang hoạt động" : "Tạm khóa";
        summaryId.textContent      = "#" + (profile.member_id || "---");
        summaryEmail.textContent   = profile.email || "-";
        summaryPhone.textContent   = profile.phone || "-";
        summaryCreated.textContent = createdDate;

        // Cập nhật tên hiển thị ở Topbar (nếu có)
        const topbarNameEl = document.querySelector(".topbar .user-text strong");
        if (topbarNameEl && profile.full_name) {
            topbarNameEl.textContent = profile.full_name;
        }
    }

    async function fetchProfile() {
        try {
            hideNotice();
            const data = await api.get("profile/me.php");
            renderProfile(data);
            if (ptSpecialty && ptExperience && ptBio) {
                const ptData = await api.get("trainer/my-profile.php");
                ptSpecialty.value = ptData.specialty || "";
                ptExperience.value = ptData.experience_years ?? 0;
                ptBio.value = ptData.description || "";
                if (profileBirthDate) profileBirthDate.value = ptData.date_of_birth || '';
                if (profileGender) profileGender.value = ptData.gender || '';
            }
        } catch (error) {
            showNotice(error.message || "Không thể tải thông tin hồ sơ.", true);
        }
    }

    formEl.addEventListener("submit", async (e) => {
        e.preventDefault();

        const fullName = inputName.value.trim();
        const phone    = inputPhone.value.trim();

        if (!fullName || !phone) {
            const field = !fullName ? inputName : inputPhone;
            FormErrors.show(field, "Vui lòng điền thông tin này.");
            field.focus();
            return;
        }

        saveBtn.disabled = true;
        saveBtn.innerHTML = `<span>Đang lưu...</span>`;
        hideNotice();

        try {
            const res = await api.post("profile/update.php", {
                full_name: fullName,
                phone:     phone,
                date_of_birth: profileBirthDate?.value || null,
                gender: profileGender?.value || null,
                address: profileAddress?.value || null,
                emergency_contact: profileEmergency?.value || null
            });

            if (ptSpecialty && ptExperience && ptBio) {
                await api.put("trainer/my-profile.php", {
                    full_name: fullName,
                    specialty: ptSpecialty.value.trim(),
                    experience_years: Number(ptExperience.value),
                    description: ptBio.value,
                    date_of_birth: profileBirthDate?.value || null,
                    gender: profileGender?.value || null
                });
            }

            showNotice(res?.message || "Cập nhật thông tin cá nhân thành công!", false);
            await fetchProfile();
        } catch (error) {
            FormErrors.summary(formEl, error.message || "Cập nhật thông tin thất bại. Vui lòng thử lại.");
        } finally {
            saveBtn.disabled = false;
            saveBtn.innerHTML = `<span>Lưu thay đổi</span> <span aria-hidden="true">→</span>`;
        }
    });

    fetchProfile();

    const passwordForm = document.getElementById("passwordForm");
    const passwordFeedback = document.getElementById("passwordFeedback");
    const changePasswordBtn = document.getElementById("changePasswordBtn");
    const currentPasswordInput = document.getElementById("currentPassword");
    const newPasswordInput = document.getElementById("newPassword");
    const confirmNewPasswordInput = document.getElementById("confirmNewPassword");

    document.querySelectorAll("#passwordForm .toggle-password").forEach((btn) => {
        btn.addEventListener("click", () => {
            const input = document.getElementById(btn.dataset.target);
            if (!input) return;
            const isPassword = input.type === "password";
            input.type = isPassword ? "text" : "password";
            btn.textContent = isPassword ? "Ẩn" : "Hiện";
            btn.setAttribute("aria-pressed", String(isPassword));
        });
    });

    function showPasswordNotice(text, isError = false) {
        if (!passwordFeedback) return;
        passwordFeedback.textContent = text;
        passwordFeedback.classList.toggle("is-error", isError);
        passwordFeedback.classList.add("is-visible");
    }

    passwordForm?.addEventListener("submit", async (e) => {
        e.preventDefault();
        passwordFeedback?.classList.remove("is-visible", "is-error");

        const currentPassword = currentPasswordInput.value;
        const newPassword = newPasswordInput.value;
        const confirmPassword = confirmNewPasswordInput.value;

        if (!currentPassword || !newPassword || !confirmPassword) {
            const field = !currentPassword ? currentPasswordInput : !newPassword ? newPasswordInput : confirmNewPasswordInput;
            FormErrors.show(field, "Vui lòng điền thông tin này.");
            field.focus();
            return;
        }
        if (newPassword.length < 8 || newPassword.length > 72) {
            FormErrors.show(newPasswordInput, "Mật khẩu mới phải từ 8 đến 72 ký tự.");
            newPasswordInput.focus();
            return;
        }
        if (newPassword !== confirmPassword) {
            FormErrors.show(confirmNewPasswordInput, "Xác nhận mật khẩu mới không khớp.");
            confirmNewPasswordInput.focus();
            return;
        }
        if (currentPassword === newPassword) {
            FormErrors.show(newPasswordInput, "Mật khẩu mới phải khác mật khẩu hiện tại.");
            newPasswordInput.focus();
            return;
        }

        changePasswordBtn.disabled = true;
        changePasswordBtn.innerHTML = "<span>Đang cập nhật...</span>";
        try {
            const res = await api.post("profile/change-password.php", {
                current_password: currentPassword,
                new_password: newPassword,
                confirm_password: confirmPassword
            });
            passwordForm.reset();
            showPasswordNotice(res?.message || "Đổi mật khẩu thành công!", false);
        } catch (error) {
            showPasswordNotice(error.message || "Không thể đổi mật khẩu.", true);
        } finally {
            changePasswordBtn.disabled = false;
            changePasswordBtn.innerHTML = `<span>Đổi mật khẩu</span> <span aria-hidden="true">→</span>`;
        }
    });
});
</script>

</body>
</html>
