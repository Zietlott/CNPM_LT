<?php
require_once __DIR__ . '/common.php';
paymentRequireMethod('POST');
// Fail closed: both conditions are required, and neither should be enabled in production.
if (getenv('APP_ENV') !== 'local' || getenv('PAYMENT_DEMO_ENABLED') !== '1') {
    paymentResponse(404, ['success' => false, 'message' => 'Demo payment disabled']);
}
paymentRequireMember();
$input = paymentReadJson();
$paymentId = paymentPositiveInt($input['payment_id'] ?? null);

$method = $input['method'] ?? 'card';
if ($method === 'card') {
    $card = $input['test_card'] ?? null;
    if (!in_array($card, [PaymentService::DEMO_CARD_SUCCESS, PaymentService::DEMO_CARD_FAILURE], true)) {
        paymentResponse(422, ['success' => false, 'message' => 'Vui lòng nhập một trong hai số thẻ thử nghiệm.']);
    }
    $succeed = $card === PaymentService::DEMO_CARD_SUCCESS;
} elseif ($method === 'qr') {
    $outcome = $input['outcome'] ?? null;
    if (!in_array($outcome, ['success', 'failure'], true)) {
        paymentResponse(422, ['success' => false, 'message' => 'Vui lòng chọn kết quả thanh toán QR thử nghiệm.']);
    }
    $succeed = $outcome === 'success';
} else {
    paymentResponse(422, ['success' => false, 'message' => 'Phương thức thanh toán không hợp lệ.']);
}

paymentHandle(static fn() => (new PaymentController())->payDemo($paymentId, $succeed));
