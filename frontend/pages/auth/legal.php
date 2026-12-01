<?php
$document = $_GET['document'] ?? 'terms';
$documents = [
    'terms' => [
        'Điều khoản sử dụng',
        [
            'Tài khoản' => 'Hãy cung cấp thông tin chính xác và bảo mật thông tin đăng nhập. Bạn có thể dùng chức năng quên mật khẩu nếu mất quyền truy cập.',
            'Gói tập và đặt lịch' => 'Kiểm tra thời hạn gói tập, khung giờ, giá và trạng thái thanh toán trước khi xác nhận. Việc hủy hoặc đổi lịch phụ thuộc vào thời điểm gửi yêu cầu, trạng thái lịch và khung giờ còn trống.',
            'Thanh toán thử nghiệm' => 'Các giao dịch được ghi là thanh toán demo dùng để kiểm thử. Không nhập thông tin thẻ hay tài khoản ngân hàng thật vào luồng demo.',
        ],
    ],
    'privacy' => [
        'Chính sách quyền riêng tư',
        [
            'Thông tin hệ thống sử dụng' => 'FitZone lưu họ tên, email, số điện thoại và thông tin hồ sơ để quản lý tài khoản. Hệ thống lưu thông tin gói tập, lịch hẹn, thông báo và trạng thái giao dịch để hiển thị lịch sử và hỗ trợ xử lý yêu cầu.',
            'Quyền truy cập và bảo vệ tài khoản' => 'PT được xem thông tin cần thiết của hội viên đã đặt lịch với mình. Nhân viên được truy cập theo quyền được cấp. Mật khẩu được lưu dưới dạng băm và email dùng để gửi liên kết đặt lại mật khẩu khi có yêu cầu.',
            'Cập nhật dữ liệu' => 'Bạn có thể chỉnh sửa thông tin trong hồ sơ. Với yêu cầu về dữ liệu ngoài các thao tác trong hồ sơ, hãy liên hệ quản trị viên của bản FitZone bạn sử dụng.',
        ],
    ],
];
if (!is_string($document) || !isset($documents[$document])) {
    http_response_code(404);
    exit('Không tìm thấy tài liệu.');
}
[$pageTitle, $sections] = $documents[$document];
$extraCss = ['../../assets/css/legal.css'];
$h = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
include __DIR__ . '/../../layouts/head.php';
?>
<body class="dashboard-page legal-page">
    <header class="legal-header">
        <div class="legal-bar">
            <a class="legal-brand" href="login.php"><?php include __DIR__ . '/../../layouts/brand.php'; ?></a>
            <nav aria-label="Tài khoản">
                <a href="login.php">Đăng nhập</a>
                <a class="fz-btn fz-btn--primary" href="register.php">Đăng ký</a>
            </nav>
        </div>
    </header>
    <main class="legal-main">
        <nav class="legal-documents" aria-label="Tài liệu FitZone">
            <?php foreach ($documents as $key => [$title]): ?>
                <a href="legal.php?document=<?= $key ?>" <?= $key === $document ? 'aria-current="page"' : '' ?>><?= $h($title) ?></a>
            <?php endforeach; ?>
        </nav>
        <h1><?= $h($pageTitle) ?></h1>
        <article class="legal-article">
            <?php $index = 0; foreach ($sections as $title => $content): ?>
                <section id="section-<?= ++$index ?>">
                    <h2><?= $h($title) ?></h2>
                    <p><?= $h($content) ?></p>
                </section>
            <?php endforeach; ?>
        </article>
    </main>
</body>
</html>
