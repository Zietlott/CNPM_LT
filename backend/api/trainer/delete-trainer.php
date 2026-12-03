<?php

require_once __DIR__ . '/../../controllers/TrainerController.php';
require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../helpers/permissions.php';

header('Content-Type: application/json; charset=utf-8');

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['POST', 'DELETE'], true)) {
    header('Allow: POST, DELETE');
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Phương thức không được hỗ trợ.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!hasStaffPermission('PT_MANAGE')) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Bạn không có quyền quản lý PT.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!verifyCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'CSRF token không hợp lệ hoặc bị thiếu.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (!preg_match('/^application\/json(?:\s*;|$)/i', $contentType)) {
    http_response_code(415);
    echo json_encode([
        'success' => false,
        'message' => 'Content-Type phải là application/json.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Dữ liệu JSON không hợp lệ.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$trainerId = filter_var(
    $input['trainer_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$checkOnly = ($input['check_only'] ?? false) === true;

if ($trainerId === false || $trainerId === null) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'ID huấn luyện viên không hợp lệ.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $actor = currentUser();
    $actorId = (int) ($actor['member_id'] ?? 0);
    if ($actorId <= 0) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'Phiên đăng nhập không hợp lệ.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $controller = new TrainerController();
    $result = $controller->deleteTrainer((int) $trainerId, $actorId, $checkOnly);

    if (!empty($result['not_found'])) {
        http_response_code(404);
    } elseif ($result['success'] === false) {
        http_response_code(409);
    } else {
        http_response_code(200);
    }

    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Delete trainer API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Lỗi hệ thống.'
    ], JSON_UNESCAPED_UNICODE);
}
