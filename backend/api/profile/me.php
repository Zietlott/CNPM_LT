<?php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode([
        'success' => false,
        'message' => 'Phương thức không được hỗ trợ.'
    ]);
    exit;
}

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Vui lòng đăng nhập.'
    ]);
    exit;
}

try {
    $user = currentUser();

    $pdo = getDBConnection();

    $stmt = $pdo->prepare(
        'SELECT u.id AS member_id, u.full_name, u.email, u.phone, u.role, u.status, u.created_at,
                mp.date_of_birth AS member_date_of_birth, mp.gender AS member_gender, mp.address, mp.emergency_contact,
                pp.date_of_birth AS pt_date_of_birth, pp.gender AS pt_gender,
                sp.date_of_birth AS staff_date_of_birth, sp.gender AS staff_gender
         FROM users u
         LEFT JOIN member_profiles mp ON mp.user_id = u.id
         LEFT JOIN pt_profiles pp ON pp.user_id = u.id
         LEFT JOIN staff_profiles sp ON sp.user_id = u.id
         WHERE u.id = ? AND u.status = ? LIMIT 1'
    );
    
    $stmt->execute([
        $user['member_id'],
        'Active'
    ]);

    $profile = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$profile) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Không tìm thấy tài khoản.'
        ]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'data' => $profile
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    error_log('Profile API error: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Lỗi hệ thống.'
    ], JSON_UNESCAPED_UNICODE);
}
