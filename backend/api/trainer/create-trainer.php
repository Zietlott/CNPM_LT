<?php

require_once __DIR__ . '/../../controllers/TrainerController.php';
require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../helpers/permissions.php';

header('Content-Type: application/json; charset=utf-8');

// Chỉ chấp nhận POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);

    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Admin hoặc Staff có quyền PT_MANAGE
if (!hasStaffPermission('PT_MANAGE')) {
    http_response_code(403);

    echo json_encode([
        'success' => false,
        'message' => 'Bạn không có quyền quản lý PT.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Kiểm tra CSRF token
$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

if (!verifyCsrfToken($csrfToken)) {
    http_response_code(403);

    echo json_encode([
        'success' => false,
        'message' => 'CSRF token không hợp lệ hoặc bị thiếu.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Chỉ nhận JSON
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';

if (!preg_match('/^application\/json(?:\s*;|$)/i', $contentType)) {
    http_response_code(415);

    echo json_encode([
        'success' => false,
        'message' => 'Content-Type phải là application/json.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Đọc dữ liệu JSON
$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Dữ liệu JSON không hợp lệ.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Kiểm tra dữ liệu đầu vào
$fullName = $input['full_name'] ?? null;
$specialty = $input['specialty'] ?? null;
$experienceYears = filter_var(
    $input['experience_years'] ?? null,
    FILTER_VALIDATE_INT
);
$description = $input['description'] ?? null;
$account = $input['account'] ?? null;

if ($account !== null && !isAdmin()) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Chỉ Admin được cấp tài khoản đăng nhập cho PT.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (
    !is_string($fullName) ||
    !is_string($specialty) ||
    $experienceYears === false ||
    !array_key_exists('experience_years', $input) ||
    ($description !== null && !is_string($description)) ||
    ($account !== null && (!is_array($account)
        || !is_string($account['email'] ?? null)
        || !is_string($account['phone'] ?? null)
        || !is_string($account['password'] ?? null)))
) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Thông tin huấn luyện viên không hợp lệ.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $controller = new TrainerController();

    $result = $controller->createTrainer(
        $fullName,
        $specialty,
        (int) $experienceYears,
        $description,
        $account
    );

    http_response_code($result['success'] ? 201 : 400);

    echo json_encode($result, JSON_UNESCAPED_UNICODE);

} catch (BookingException $e) {
    http_response_code($e->httpStatus);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log($e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Lỗi hệ thống.'
    ], JSON_UNESCAPED_UNICODE);
}
