<?php

require_once __DIR__ . '/common.php';
bookingRequireMethod('GET');
bookingRequireMember();

try {
    $id = filter_var($_GET['trainer_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $month = $_GET['month'] ?? '';
    if ($id === false || !is_string($month) || !preg_match('/^[1-9]\d{3}-(?:0[1-9]|1[0-2])$/D', $month)) {
        throw new BookingException('Huấn luyện viên hoặc tháng không hợp lệ.', 'INVALID_BOOKING_DATA', 422);
    }
    bookingRespond(['success' => true, 'data' => (new BookingController())->getMonthlyAvailability($id, $month)]);
} catch (Throwable $error) {
    bookingHandleError($error);
}
