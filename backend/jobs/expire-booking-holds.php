<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../services/BookingService.php';
require_once __DIR__ . '/../services/PaymentService.php';

$service = new BookingService();
$service->cancelInvalidFutureBookings();
$service->expireHolds();
(new PaymentService())->expirePendingMemberships();
if (getenv('APP_ENV') === 'local' && getenv('PAYMENT_DEMO_ENABLED') === '1') {
    (new PaymentService())->settlePendingDemoRefunds();
}
