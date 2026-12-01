<?php
$resetPassword = $resetPassword ?? false;
$pageTitle = $resetPassword ? 'Đặt lại mật khẩu' : 'Quên mật khẩu';
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
$extraCss = ['../../assets/css/auth.css'];
include __DIR__ . '/../../layouts/head.php';
?>
<body class="auth-page">
    <main class="auth-recovery">
        <section class="auth-card">
            <?php include __DIR__ . '/../../layouts/brand.php'; ?>
            <h1 class="fz-page-header__title"><?= $pageTitle ?></h1>
            <form novalidate id="passwordRecoveryForm" class="mt-4" data-reset="<?= $resetPassword ? '1' : '0' ?>">
                <?php if ($resetPassword): ?>
                    <label for="newPassword" class="form-label">Mật khẩu mới</label>
                    <input id="newPassword" name="new_password" class="form-control mb-3" type="password"
                           autocomplete="new-password" minlength="8" maxlength="72" required>
                    <label for="confirmPassword" class="form-label">Nhập lại mật khẩu</label>
                    <input id="confirmPassword" name="confirm_password" class="form-control mb-3" type="password"
                           autocomplete="new-password" minlength="8" maxlength="72" required>
                <?php else: ?>
                    <label for="recoveryEmail" class="form-label">Email đăng ký</label>
                    <input id="recoveryEmail" name="email" class="form-control mb-3" type="email"
                           autocomplete="email" maxlength="255" required>
                <?php endif; ?>
                <div class="fz-page-header__actions">
                    <button type="submit" class="fz-btn fz-btn--primary"><?= $resetPassword ? 'Lưu mật khẩu mới' : 'Gửi liên kết' ?></button>
                    <a href="login.php" class="fz-btn fz-btn--secondary">Về trang đăng nhập</a>
                </div>
                <p id="passwordRecoveryFeedback" class="mt-3 mb-0" role="status" aria-live="polite"></p>
            </form>
        </section>
    </main>
    <script src="../../assets/js/password-recovery.js"></script>
</body>
</html>
