<?php

require_once __DIR__ . '/../booking/common.php';
require_once __DIR__ . '/../../services/AuthService.php';
bookingRequireMethod('POST');
bookingRequireRole('admin');
bookingRequireCsrf();
$input = bookingReadJsonInput();
foreach (['full_name' => 150, 'email' => 255, 'phone' => 20, 'password' => 72] as $field => $limit) {
    if (!is_string($input[$field] ?? null) || mb_strlen($input[$field]) > $limit) {
        bookingRespond(['success' => false, 'message' => 'Thông tin hội viên không hợp lệ.'], 422);
    }
}
try {
    $result = (new AuthService())->register(
        $input['full_name'], $input['email'], $input['phone'], $input['password'], (int) $_SESSION['member_id']
    );
    bookingRespond($result, $result['success'] ? 201 : 422);
} catch (Throwable $error) {
    bookingHandleError($error);
}
