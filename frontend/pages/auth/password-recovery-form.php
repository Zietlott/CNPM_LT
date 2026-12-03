<?php
$resetPassword = $resetPassword ?? false;
$pageTitle = $resetPassword ? 'Đặt lại mật khẩu' : 'Quên mật khẩu';
$tokenValidation = null;
if ($resetPassword) {
    require_once __DIR__ . '/../../../backend/services/AuthService.php';
    $rawToken = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
    $tokenValidation = (new AuthService())->validatePasswordResetToken($rawToken);
}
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
            <?php if ($resetPassword && $tokenValidation && !$tokenValidation['valid']): ?>
                <div class="alert alert-danger mt-4 mb-3" role="alert">
                    <strong>Không thể đặt lại mật khẩu</strong>
                    <p class="mb-0 mt-1"><?= htmlspecialchars($tokenValidation['message'], ENT_QUOTES, 'UTF-8') ?></p>
                </div>
                <div class="fz-page-header__actions">
                    <a href="forgot-password.php" class="fz-btn fz-btn--primary">Gửi yêu cầu liên kết mới</a>
                    <a href="login.php" class="fz-btn fz-btn--secondary">Về trang đăng nhập</a>
                </div>
            <?php else: ?>
                <form novalidate id="passwordRecoveryForm" class="mt-4" data-reset="<?= $resetPassword ? '1' : '0' ?>">
                    <?php if ($resetPassword): ?>
                        <label for="newPassword" class="form-label">Mật khẩu mới</label>
                        <div class="input-with-toggle mb-3">
                            <input id="newPassword" name="new_password" class="form-control" type="password"
                                   autocomplete="new-password" minlength="8" maxlength="72" required>
                            <button type="button" class="toggle-password" data-target="newPassword"
                                    aria-label="Hiện/ẩn mật khẩu mới" aria-pressed="false">Hiện</button>
                        </div>
                        <label for="confirmPassword" class="form-label">Nhập lại mật khẩu</label>
                        <div class="input-with-toggle mb-3">
                            <input id="confirmPassword" name="confirm_password" class="form-control" type="password"
                                   autocomplete="new-password" minlength="8" maxlength="72" required>
                            <button type="button" class="toggle-password" data-target="confirmPassword"
                                    aria-label="Hiện/ẩn xác nhận mật khẩu" aria-pressed="false">Hiện</button>
                        </div>
                    <?php else: ?>
                        <label for="recoveryEmail" class="form-label">Email đăng ký</label>
                        <input id="recoveryEmail" name="email" class="form-control mb-3" type="email"
                               autocomplete="email" maxlength="255" placeholder="name@example.com" required>
                    <?php endif; ?>
                    <div class="fz-page-header__actions">
                        <button type="submit" class="fz-btn fz-btn--primary"><?= $resetPassword ? 'Lưu mật khẩu mới' : 'Gửi liên kết' ?></button>
                        <a href="login.php" class="fz-btn fz-btn--secondary">Về trang đăng nhập</a>
                    </div>
                    <p id="passwordRecoveryFeedback" class="mt-3 mb-0" role="status" aria-live="polite"></p>
                    <p id="passwordRecoveryAction" class="mt-2 mb-0" hidden>
                        <a href="forgot-password.php" class="small-link">Yêu cầu liên kết đặt lại mật khẩu mới</a>
                    </p>
                </form>
            <?php endif; ?>
        </section>
    </main>
    <script src="<?= fitzoneAssetUrl('../../assets/js/password-recovery.js') ?>" defer></script>
</body>
</html>
