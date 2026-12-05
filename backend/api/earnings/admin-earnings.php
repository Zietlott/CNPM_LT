<?php
/**
 * GET /backend/api/earnings/admin-earnings.php
 * Admin/Staff xem thu nhập của tất cả Huấn luyện viên
 *
 * Query params:
 *   ?pt_id=<int>      (tuỳ chọn) – lọc theo PT cụ thể
 *   ?month=YYYY-MM    (tuỳ chọn) – lọc theo tháng
 *
 * Response:
 *   { success: true, data: { summary_by_pt: [...], rows: [...], trainers: [...], filters: {...} } }
 */

require_once __DIR__ . '/../../middleware/auth-middleware.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/permissions.php';

AuthMiddleware::requireMethod('GET');
AuthMiddleware::requireRole(['admin', 'staff']);
if (!hasStaffPermission('REPORT_VIEW')) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Bạn không có quyền xem báo cáo.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$ptIdParam = isset($_GET['pt_id'])
    ? filter_var($_GET['pt_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : null;

$validMonth = $_GET['month'] ?? '';
if ($validMonth !== '' && (!is_string($validMonth) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $validMonth))) {
    AuthMiddleware::json(false, 'Tháng báo cáo không hợp lệ.', null, 422);
}

try {
    $db = getDBConnection();

    $conditions = [
        "b.status = 'Completed'",
        "EXISTS (SELECT 1 FROM payments p WHERE p.booking_id = b.id AND p.status = 'Success'
            AND NOT EXISTS (SELECT 1 FROM refunds r WHERE r.payment_id = p.id))",
    ];
    $bindParams = [];

    if ($ptIdParam === false) {
        AuthMiddleware::json(false, 'Huấn luyện viên không hợp lệ.', null, 422);
    }
    if ($ptIdParam !== null) {
        $conditions[] = 'e.pt_id = :pt_id';
        $bindParams['pt_id'] = $ptIdParam;
    }
    if ($validMonth !== '') {
        $monthStart = new DateTimeImmutable($validMonth . '-01', new DateTimeZone('Asia/Ho_Chi_Minh'));
        $utc = new DateTimeZone('UTC');
        $from = $monthStart->setTimezone($utc)->format('Y-m-d H:i:s');
        $until = $monthStart->modify('first day of next month')->setTimezone($utc)->format('Y-m-d H:i:s');
        $conditions[] = 'e.recorded_at >= :period_start AND e.recorded_at < :period_end';
        $bindParams['period_start'] = $from;
        $bindParams['period_end'] = $until;
    }

    $where = count($conditions) ? ' WHERE ' . implode(' AND ', $conditions) : '';

    // Chi tiết các buổi tập đã hoàn thành có thu nhập
    $sqlRows = "SELECT
                    e.id                AS earning_id,
                    e.booking_id,
                    e.pt_id,
                    e.amount,
                    e.payment_status,
                    e.paid_at + INTERVAL 7 HOUR     AS paid_at,
                    e.recorded_at + INTERVAL 7 HOUR AS recorded_at,
                    b.start_at + INTERVAL 7 HOUR    AS start_at,
                    b.end_at + INTERVAL 7 HOUR      AS end_at,
                    b.duration_minutes,
                    pt.full_name        AS trainer_name,
                    m.full_name         AS member_name
                FROM pt_earnings e
                JOIN bookings b          ON b.id  = e.booking_id
                JOIN personal_trainer pt ON pt.trainer_id = e.pt_id
                JOIN users m             ON m.id  = b.member_id
                {$where}
                ORDER BY e.recorded_at DESC, e.id DESC";

    $stmtRows = $db->prepare($sqlRows);
    $stmtRows->execute($bindParams);
    $rows = $stmtRows->fetchAll(PDO::FETCH_ASSOC);

    // Thống kê tổng hợp theo từng Huấn luyện viên
    $sqlSummary = "SELECT
                       e.pt_id,
                       pt.full_name               AS trainer_name,
                       COUNT(*)                   AS total_sessions,
                       COALESCE(SUM(e.amount), 0) AS total_earnings,
                       SUM(CASE WHEN e.payment_status = 'Paid' THEN e.amount ELSE 0 END) AS paid_earnings,
                       SUM(CASE WHEN e.payment_status = 'Pending' THEN e.amount ELSE 0 END) AS pending_earnings,
                       COALESCE(AVG(e.amount), 0) AS avg_per_session
                   FROM pt_earnings e
                   JOIN bookings b          ON b.id = e.booking_id
                   JOIN personal_trainer pt ON pt.trainer_id = e.pt_id
                   {$where}
                   GROUP BY e.pt_id, pt.full_name
                   ORDER BY total_earnings DESC";

    $stmtSum = $db->prepare($sqlSummary);
    $stmtSum->execute($bindParams);
    $summaryByPt = $stmtSum->fetchAll(PDO::FETCH_ASSOC);

    // Danh sách tất cả PT phục vụ dropdown bộ lọc
    $stmtPts = $db->query(
        "SELECT trainer_id, full_name FROM personal_trainer ORDER BY full_name"
    );
    $trainers = $stmtPts->fetchAll(PDO::FETCH_ASSOC);

    $formattedRows = array_map(function ($r) {
        return [
            'earning_id'       => (int) $r['earning_id'],
            'booking_id'       => (int) $r['booking_id'],
            'pt_id'            => (int) $r['pt_id'],
            'amount'           => (float) $r['amount'],
            'recorded_at'      => $r['recorded_at'],
            'start_at'         => $r['start_at'],
            'end_at'           => $r['end_at'],
            'duration_minutes' => (int) $r['duration_minutes'],
            'trainer_name'     => $r['trainer_name'],
            'member_name'      => $r['member_name'],
            'payment_status'   => $r['payment_status'] ?? 'Pending',
            'paid_at'          => $r['paid_at'] ?? null,
        ];
    }, $rows);

    $formattedSummary = array_map(function ($r) {
        return [
            'pt_id'           => (int) $r['pt_id'],
            'trainer_name'    => $r['trainer_name'],
            'total_sessions'  => (int) $r['total_sessions'],
            'total_earnings'  => (float) $r['total_earnings'],
            'paid_earnings'   => (float) $r['paid_earnings'],
            'pending_earnings' => (float) $r['pending_earnings'],
            'avg_per_session' => (float) $r['avg_per_session'],
        ];
    }, $summaryByPt);

    AuthMiddleware::json(true, 'Tải danh sách thu nhập thành công.', [
        'summary_by_pt' => $formattedSummary,
        'rows'          => $formattedRows,
        'trainers'      => $trainers,
        'filters'       => ['pt_id' => $ptIdParam, 'month' => $validMonth ?: null],
    ]);

} catch (Throwable $e) {
    AuthMiddleware::handleError($e, 'Không thể tải dữ liệu thu nhập.');
}
