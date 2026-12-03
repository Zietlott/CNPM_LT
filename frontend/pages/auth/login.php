<?php

require_once __DIR__ . '/../../../backend/controllers/AuthController.php';

$pageTitle    = "Đăng nhập";
$errorMessage = "";

/* Nếu đã đăng nhập → redirect theo role */
if (isLoggedIn()) {
    $destination = match ($_SESSION['role'] ?? 'member') {
        'admin', 'staff' => '../admin/bookings.php',
        'trainer'        => '../trainer/pt-bookings.php',
        default          => '../member/dashboard.php',
    };
    header('Location: ' . $destination);
    exit;
}

/* Xử lý POST đăng nhập */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $errorMessage = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';

    } else {
        try {
            $controller = new AuthController();
            $result     = $controller->login();

            if ($result['success']) {
                $destination = match ($result['user']['role']) {
                    'admin', 'staff' => '../admin/bookings.php',
                    'trainer'        => '../trainer/pt-bookings.php',
                    default          => '../member/dashboard.php',
                };
                header('Location: ' . $destination);
                exit;
            }

            $errorMessage = $result['message'];

        } catch (Throwable $e) {
            error_log('Login error: ' . $e->getMessage());
            http_response_code(500);
            $errorMessage = 'Hệ thống đang gặp sự cố. Vui lòng thử lại sau.';
        }
    }
}
?>
<?php $extraCss = ['../../assets/css/auth.css']; include __DIR__ . '/../../layouts/head.php'; ?>

<body class="auth-page">
<main class="container-fluid">

    <!-- Panel hình ảnh bên trái (ẩn trên mobile) -->
    <aside class="auth-visual" aria-hidden="true">
        <div class="auth-visual-content">
            <div class="auth-visual-brand">
                <?php include __DIR__ . '/../../layouts/brand.php'; ?>
            </div>
            <p class="auth-visual-title">Quản lý gói tập và đặt lịch PT</p>
        </div>
    </aside>

    <!-- Panel form đăng nhập -->
    <section class="auth-form-side">
        <div class="auth-card">

            <!-- Mobile brand -->
            <div class="mobile-brand" aria-hidden="true">
                <?php include __DIR__ . '/../../layouts/brand.php'; ?>
            </div>

            <div class="auth-heading">
                <h1>Đăng nhập</h1>
                <p>Dùng email đã đăng ký với FitZone.</p>
            </div>

            <form action="#" method="post" id="loginForm" novalidate>
                <input type="hidden" name="csrf_token"
                       value="<?= htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">

                <!-- Email -->
                <div class="mb-3">
                    <label for="email" class="form-label">Email</label>
                    <input
                        type="email"
                        class="form-control form-control-lg"
                        id="email"
                        name="email"
                        placeholder="name@example.com"
                        autocomplete="email"
                        required
                        value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    >
                </div>

                <!-- Mật khẩu -->
                <div class="mb-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <label for="password" class="form-label">Mật khẩu</label>
                        <a class="small-link" href="forgot-password.php">
                            Quên mật khẩu?
                        </a>
                    </div>

                    <div class="input-with-toggle">
                        <input
                            type="password"
                            class="form-control form-control-lg"
                            id="password"
                            name="password"
                            placeholder="Nhập mật khẩu"
                            autocomplete="current-password"
                            required
                            minlength="8"
                        >
                        <button
                            type="button"
                            class="toggle-password"
                            data-target="password"
                            aria-label="Hiện/ẩn mật khẩu"
                            aria-pressed="false"
                        >Hiện</button>
                    </div>
                    <p class="fz-field-error" id="loginFeedback" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
                </div>

                <!-- Ghi nhớ -->
                <div class="form-check my-4">
                    <input class="form-check-input" type="checkbox" id="remember" name="remember">
                    <label class="form-check-label" for="remember">
                        Ghi nhớ đăng nhập
                    </label>
                </div>

                <!-- Submit -->
                <button type="submit" class="btn btn-primary btn-lg w-100">
                    Đăng nhập <span aria-hidden="true">→</span>
                </button>

            </form>

            <!-- Demo accounts info -->
            <details class="demo-accounts">
                <summary>Tài khoản demo</summary>
                <ul>
                    <li><strong>Hội viên:</strong> member1@fitness.local</li>
                    <li><strong>Huấn luyện viên:</strong> pt1@fitness.local</li>
                    <li><strong>Nhân viên:</strong> staff1@fitness.local</li>
                    <li><strong>Quản trị viên:</strong> admin@fitness.local</li>
                    <li><strong>Mật khẩu chung:</strong> Fitness@123</li>
                </ul>
            </details>

            <p class="auth-switch">
                Chưa có tài khoản?
                <a href="register.php">Tạo tài khoản</a>
            </p>

            <p class="terms-note">
                Bằng việc tiếp tục, bạn đồng ý với các
                <a href="legal.php?document=terms" class="terms-link">điều khoản sử dụng</a> và
                <a href="legal.php?document=privacy" class="terms-link">chính sách quyền riêng tư</a> của FitZone.
            </p>

        </div>
    </section>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<script src="../../assets/js/auth.js"></script>
</body>
</html>
