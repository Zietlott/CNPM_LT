<?php

require_once __DIR__ . '/../booking/common.php';
require_once __DIR__ . '/../../services/AuthService.php';
require_once __DIR__ . '/../../helpers/permissions.php';
bookingRequireMethod('POST');
if (!hasStaffPermission('MEMBER_MANAGE')) bookingRespond(['success' => false, 'message' => 'Bạn không có quyền thêm hội viên.'], 403);
bookingRequireCsrf();
$input = bookingReadJsonInput();
$planId = ($input['plan_id'] ?? '') === '' ? null : filter_var(
    $input['plan_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]
);
if ($planId === false) bookingRespond(['success' => false, 'message' => 'Gói hội viên không hợp lệ.'], 422);
if ($planId !== null && !hasStaffPermission('MEMBERSHIP_MANAGE')) {
    bookingRespond(['success' => false, 'message' => 'Bạn không có quyền đăng ký gói cho hội viên.'], 403);
}
foreach (['full_name' => 150, 'email' => 255, 'phone' => 20, 'password' => 72] as $field => $limit) {
    if (!is_string($input[$field] ?? null) || mb_strlen($input[$field]) > $limit) {
        bookingRespond(['success' => false, 'message' => 'Thông tin hội viên không hợp lệ.'], 422);
    }
}
try {
    $result = (new AuthService())->register(
        $input['full_name'], $input['email'], $input['phone'], $input['password'], (int) $_SESSION['member_id'], $planId
    );
    bookingRespond($result, $result['success'] ? 201 : 422);
} catch (InvalidArgumentException | DomainException $error) {
    bookingRespond(['success' => false, 'message' => $error->getMessage()], 422);
} catch (Throwable $error) {
    bookingHandleError($error);
}
