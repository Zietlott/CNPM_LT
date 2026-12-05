<?php

require_once __DIR__ . '/common.php';

bookingRequireMethod('POST');
bookingRequireRole('admin');
bookingRequireCsrf();

if (getenv('APP_ENV') !== 'local' || getenv('PAYMENT_DEMO_ENABLED') !== '1') {
    bookingRespond(['success' => false, 'message' => 'Thanh toán demo chưa được bật.'], 403);
}

$input = bookingReadJsonInput();
$positiveId = ['options' => ['min_range' => 1]];
$bookingId = filter_var($input['booking_id'] ?? null, FILTER_VALIDATE_INT, $positiveId);
$paymentId = filter_var($input['payment_id'] ?? null, FILTER_VALIDATE_INT, $positiveId);
$status = $input['status'] ?? null;
if ($bookingId === false || $paymentId === false || !in_array($status, ['Success', 'Failed'], true)) {
    bookingRespond(['success' => false, 'message' => 'Thông tin thanh toán không hợp lệ.'], 422);
}

try {
    (new BookingService())->settleAdminDemoPayment((int) $_SESSION['member_id'], $bookingId, $paymentId, $status === 'Success');
    bookingRespond(['success' => true, 'message' => 'Đã cập nhật trạng thái thanh toán.']);
} catch (Throwable $error) {
    bookingHandleError($error);
}
