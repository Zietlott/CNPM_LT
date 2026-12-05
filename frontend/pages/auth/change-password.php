<?php
require_once __DIR__ . '/../../../backend/helpers/auth.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}
if (empty($_SESSION['must_change_password'])) {
    header('Location: login.php');
    exit;
}
header('Cache-Control: no-store');
$pageTitle = 'Đổi mật khẩu tạm';
$extraCss = ['../../assets/css/auth.css'];
include __DIR__ . '/../../layouts/head.php';
?>
<body class="auth-page">
<main class="auth-recovery temporary-password">
    <section class="auth-card" aria-labelledby="temporaryPasswordTitle">
        <?php include __DIR__ . '/../../layouts/brand.php'; ?>
        <header class="auth-heading temporary-password__heading">
            <h1 id="temporaryPasswordTitle">Đổi mật khẩu tạm</h1>
            <p>Tài khoản đang dùng mật khẩu tạm. Hãy đặt mật khẩu mới để tiếp tục sử dụng FitZone.</p>
        </header>
        <form method="post" id="temporaryPasswordForm" class="temporary-password__form"
              data-csrf="<?= htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8') ?>" novalidate>
            <div>
                <label class="form-label" for="currentPassword">Mật khẩu tạm <span class="text-danger" aria-hidden="true">*</span></label>
                <div class="input-with-toggle">
                    <input id="currentPassword" name="current_password" class="form-control" type="password"
                           autocomplete="current-password" placeholder="Nhập mật khẩu tạm" required>
                    <button type="button" class="toggle-password" data-target="currentPassword"
                            aria-label="Hiện hoặc ẩn mật khẩu tạm" aria-pressed="false">Hiện</button>
                </div>
            </div>
            <div>
                <label class="form-label" for="newPassword">Mật khẩu mới <span class="text-danger" aria-hidden="true">*</span></label>
                <div class="input-with-toggle">
                    <input id="newPassword" name="new_password" class="form-control" type="password" autocomplete="new-password"
                           placeholder="Ít nhất 8 ký tự" minlength="8" maxlength="72" required>
                    <button type="button" class="toggle-password" data-target="newPassword"
                            aria-label="Hiện hoặc ẩn mật khẩu mới" aria-pressed="false">Hiện</button>
                </div>
            </div>
            <div>
                <label class="form-label" for="confirmPassword">Nhập lại mật khẩu mới <span class="text-danger" aria-hidden="true">*</span></label>
                <div class="input-with-toggle">
                    <input id="confirmPassword" name="confirm_password" class="form-control" type="password"
                           autocomplete="new-password" placeholder="Gõ lại mật khẩu mới" required>
                    <button type="button" class="toggle-password" data-target="confirmPassword"
                            aria-label="Hiện hoặc ẩn mật khẩu xác nhận" aria-pressed="false">Hiện</button>
                </div>
            </div>
            <div data-form-errors></div>
            <button type="submit" class="fz-btn fz-btn--primary" disabled>Lưu mật khẩu mới</button>
        </form>
        <form action="logout.php" method="post" novalidate class="temporary-password__logout">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="fz-btn fz-btn--secondary">Đăng xuất</button>
        </form>
    </section>
</main>
<script src="<?= fitzoneAssetUrl('../../assets/js/api-client.js') ?>"></script>
<script src="<?= fitzoneAssetUrl('../../assets/js/auth.js') ?>" defer></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('temporaryPasswordForm');
    const api = new FitzoneAPI('../../../backend/api/', form.dataset.csrf);
    const button = form.querySelector('[type=submit]');
    const buttonLabel = button.textContent;
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (button.disabled || !form.checkValidity()) return;
        const body = Object.fromEntries(new FormData(form));
        if (body.new_password !== body.confirm_password) {
            FormErrors.show(form.elements.confirm_password, 'Hai mật khẩu chưa khớp.');
            form.elements.confirm_password.focus();
            return;
        }
        if (body.new_password === body.current_password) {
            FormErrors.show(form.elements.new_password, 'Mật khẩu mới phải khác mật khẩu tạm.');
            form.elements.new_password.focus();
            return;
        }
        button.disabled = true;
        button.textContent = 'Đang lưu…';
        try {
            await api.post('profile/change-password.php', body);
            window.location.replace('login.php');
        } catch (error) {
            FormErrors.summary(form, error.message);
            button.disabled = false;
            button.textContent = buttonLabel;
        }
    });
    button.disabled = false;
});
</script>
</body>
</html>
