<?php
/**
 * GET /backend/api/earnings/my-earnings.php
 * Thu nhập của Huấn luyện viên (trainer xem thu nhập của chính mình)
 *
 * Query params:
 *   ?from_date=YYYY-MM-DD (tuỳ chọn) – lọc từ ngày
 *   ?to_date=YYYY-MM-DD   (tuỳ chọn) – lọc đến ngày
 *   ?month=YYYY-MM        (tuỳ chọn) – lọc theo tháng (khi không truyền from_date/to_date)
 *   ?status=Paid|Pending  (tuỳ chọn) – lọc theo trạng thái thanh toán
 *   ?search=xxx           (tuỳ chọn) – tìm kiếm theo tên hoặc SĐT hội viên
 */

require_once __DIR__ . '/../../middleware/auth-middleware.php';
require_once __DIR__ . '/../../config/database.php';

AuthMiddleware::requireMethod('GET');
$user = AuthMiddleware::requireRole('trainer');

$parseDate = static function (string $value): ?string {
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $value);
    if (!$dt || $dt->format('Y-m-d') !== $value) {
        return null;
    }
    return $value;
};

$fromDateRaw = trim($_GET['from_date'] ?? '');
$toDateRaw   = trim($_GET['to_date'] ?? '');
$fromDate    = $parseDate($fromDateRaw);
$toDate      = $parseDate($toDateRaw);

if (($fromDateRaw !== '' && $fromDate === null) || ($toDateRaw !== '' && $toDate === null)) {
    AuthMiddleware::json(false, 'Định dạng ngày lọc không hợp lệ (YYYY-MM-DD).', null, 422, 'INVALID_DATE_RANGE');
}

if ($fromDate !== null && $toDate !== null && $fromDate > $toDate) {
    AuthMiddleware::json(false, 'Từ ngày không được lớn hơn Đến ngày.', null, 422, 'INVALID_DATE_RANGE');
}

$monthParam = trim($_GET['month'] ?? '');
$validMonth = null;
if ($fromDate === null && $toDate === null && $monthParam !== '' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthParam)) {
    $validMonth = $monthParam;
}

$statusParam = trim($_GET['status'] ?? '');
$validStatus = null;
if (in_array($statusParam, ['Paid', 'Pending'], true)) {
    $validStatus = $statusParam;
}

$searchParam = trim($_GET['search'] ?? '');

try {
    $db = getDBConnection();

    // 1. Xác thực trainer_id từ user_id (member_id) trong session
    $stmtPt = $db->prepare(
        "SELECT trainer_id FROM personal_trainer WHERE member_id = :member_id LIMIT 1"
    );
    $stmtPt->execute(['member_id' => (int) $user['member_id']]);
    $ptRow = $stmtPt->fetch(PDO::FETCH_ASSOC);

    if (!$ptRow) {
        AuthMiddleware::json(false, 'Không tìm thấy thông tin huấn luyện viên.', null, 404, 'TRAINER_NOT_FOUND');
    }

    $trainerId = (int) $ptRow['trainer_id'];

    // 2. Điều kiện lọc thống nhất cho KPI, Biểu đồ và Bảng chi tiết
    $baseFrom = "FROM pt_earnings e
                 JOIN bookings b ON b.id = e.booking_id
                 JOIN users m    ON m.id = b.member_id";

    $conditions = [
        'e.pt_id = :trainer_id',
        "b.status = 'Completed'",
        "EXISTS (SELECT 1 FROM payments p WHERE p.booking_id = b.id AND p.status = 'Success'
            AND NOT EXISTS (SELECT 1 FROM refunds r WHERE r.payment_id = p.id))",
    ];
    $params     = ['trainer_id' => $trainerId];
    $localZone = new DateTimeZone('Asia/Ho_Chi_Minh');
    $utcZone = new DateTimeZone('UTC');
    $utcDateTime = static fn(DateTimeImmutable $date): string => $date->setTimezone($utcZone)->format('Y-m-d H:i:s');

    if ($fromDate !== null) {
        $conditions[] = 'e.recorded_at >= :from_dt';
        $params['from_dt'] = $utcDateTime(new DateTimeImmutable($fromDate, $localZone));
    }
    if ($toDate !== null) {
        $conditions[] = 'e.recorded_at < :to_dt';
        $params['to_dt'] = $utcDateTime((new DateTimeImmutable($toDate, $localZone))->modify('+1 day'));
    }
    if ($validMonth !== null) {
        $monthStart = new DateTimeImmutable($validMonth . '-01', $localZone);
        $conditions[] = 'e.recorded_at >= :month_start AND e.recorded_at < :month_end';
        $params['month_start'] = $utcDateTime($monthStart);
        $params['month_end'] = $utcDateTime($monthStart->modify('first day of next month'));
    }
    if ($validStatus !== null) {
        $conditions[] = 'e.payment_status = :filter_status';
        $params['filter_status'] = $validStatus;
    }
    if ($searchParam !== '') {
        $conditions[] = '(m.full_name LIKE :search_name OR m.phone LIKE :search_phone)';
        $params['search_name']  = '%' . $searchParam . '%';
        $params['search_phone'] = '%' . $searchParam . '%';
    }

    $whereClause = ' WHERE ' . implode(' AND ', $conditions);

    // 3. 4 THẺ THỐNG KÊ (đồng bộ hoàn toàn với bảng & biểu đồ)
    $sqlSummary = "SELECT
                       COALESCE(SUM(e.amount), 0) AS total_earnings,
                       COALESCE(SUM(CASE WHEN e.payment_status = 'Paid' THEN e.amount ELSE 0 END), 0) AS paid_earnings,
                       COALESCE(SUM(CASE WHEN e.payment_status = 'Pending' THEN e.amount ELSE 0 END), 0) AS pending_earnings,
                       COUNT(*)                   AS total_sessions,
                       COALESCE(AVG(e.amount), 0) AS avg_per_session
                   {$baseFrom}
                   {$whereClause}";

    $stmtSum = $db->prepare($sqlSummary);
    $stmtSum->execute($params);
    $summary = $stmtSum->fetch(PDO::FETCH_ASSOC) ?: [
        'total_earnings'   => 0,
        'paid_earnings'    => 0,
        'pending_earnings' => 0,
        'total_sessions'   => 0,
        'avg_per_session'  => 0,
    ];

    // 4. BIỂU ĐỒ THU NHẬP (khớp 100% số liệu với bảng theo khoảng lọc)
    $groupByDay = false;

    if ($fromDate !== null && $toDate !== null) {
        $d1 = new DateTime($fromDate);
        $d2 = new DateTime($toDate);
        $diffDays = (int) $d1->diff($d2)->days;
        $groupByDay = ($diffDays <= 31);
    }

    $chartData = [];
    if ((int) $summary['total_sessions'] > 0) {
        if ($groupByDay) {
            $sqlChart = "SELECT
                             DATE(e.recorded_at + INTERVAL 7 HOUR) AS period_key,
                             COALESCE(SUM(e.amount), 0) AS total_earnings,
                             COALESCE(SUM(CASE WHEN e.payment_status = 'Paid' THEN e.amount ELSE 0 END), 0) AS paid_earnings,
                             COALESCE(SUM(CASE WHEN e.payment_status = 'Pending' THEN e.amount ELSE 0 END), 0) AS pending_earnings,
                             COUNT(*) AS sessions_count
                         {$baseFrom}
                         {$whereClause}
                         GROUP BY period_key
                         ORDER BY period_key ASC";
            $stmtChart = $db->prepare($sqlChart);
            $stmtChart->execute($params);
            $chartRaw = $stmtChart->fetchAll(PDO::FETCH_ASSOC);

            $chartDict = [];
            foreach ($chartRaw as $cr) {
                $chartDict[$cr['period_key']] = $cr;
            }

            $iter = new DateTime($fromDate);
            $end  = new DateTime($toDate);
            while ($iter <= $end) {
                $k = $iter->format('Y-m-d');
                $label = $iter->format('d/m');
                $row = $chartDict[$k] ?? null;
                $chartData[] = [
                    'period'           => $k,
                    'label'            => $label,
                    'total_earnings'   => $row ? (float) $row['total_earnings'] : 0.0,
                    'paid_earnings'    => $row ? (float) $row['paid_earnings'] : 0.0,
                    'pending_earnings' => $row ? (float) $row['pending_earnings'] : 0.0,
                    'sessions_count'   => $row ? (int) $row['sessions_count'] : 0,
                ];
                $iter->modify('+1 day');
            }
        } else {
            $sqlChart = "SELECT
                             DATE_FORMAT(e.recorded_at + INTERVAL 7 HOUR, '%Y-%m') AS period_key,
                             COALESCE(SUM(e.amount), 0) AS total_earnings,
                             COALESCE(SUM(CASE WHEN e.payment_status = 'Paid' THEN e.amount ELSE 0 END), 0) AS paid_earnings,
                             COALESCE(SUM(CASE WHEN e.payment_status = 'Pending' THEN e.amount ELSE 0 END), 0) AS pending_earnings,
                             COUNT(*) AS sessions_count
                         {$baseFrom}
                         {$whereClause}
                         GROUP BY period_key
                         ORDER BY period_key ASC";
            $stmtChart = $db->prepare($sqlChart);
            $stmtChart->execute($params);
            $chartRaw = $stmtChart->fetchAll(PDO::FETCH_ASSOC);

            foreach ($chartRaw as $cr) {
                $mKey = $cr['period_key'];
                $dt = DateTime::createFromFormat('Y-m', $mKey);
                $label = $dt ? ('T' . $dt->format('m/Y')) : $mKey;
                $chartData[] = [
                    'period'           => $mKey,
                    'label'            => $label,
                    'total_earnings'   => (float) $cr['total_earnings'],
                    'paid_earnings'    => (float) $cr['paid_earnings'],
                    'pending_earnings' => (float) $cr['pending_earnings'],
                    'sessions_count'   => (int) $cr['sessions_count'],
                ];
            }
        }
    }

    // 5. DANH SÁCH CHI TIẾT (LỊCH SỬ THU NHẬP)
    $sqlRows = "SELECT
                    e.id                AS earning_id,
                    e.booking_id,
                    e.amount,
                    e.payment_status,
                    e.paid_at + INTERVAL 7 HOUR     AS paid_at,
                    e.recorded_at + INTERVAL 7 HOUR AS recorded_at,
                    b.start_at + INTERVAL 7 HOUR    AS start_at,
                    b.end_at + INTERVAL 7 HOUR      AS end_at,
                    b.duration_minutes,
                    b.fee_snapshot,
                    b.note              AS booking_note,
                    b.status            AS booking_status,
                    m.id                AS member_id,
                    m.full_name         AS member_name,
                    m.phone             AS member_phone,
                    m.email             AS member_email
                {$baseFrom}
                {$whereClause}
                ORDER BY e.recorded_at DESC, e.id DESC";

    $stmtRows = $db->prepare($sqlRows);
    $stmtRows->execute($params);
    $rows = $stmtRows->fetchAll(PDO::FETCH_ASSOC);

    $formattedRows = array_map(function ($r) {
        $startDate = !empty($r['start_at']) ? new DateTime($r['start_at']) : null;
        $endDate   = !empty($r['end_at'])   ? new DateTime($r['end_at'])   : null;

        $sessionDate = $startDate ? $startDate->format('d/m/Y') : '—';
        $sessionTime = ($startDate && $endDate)
            ? $startDate->format('H:i') . ' - ' . $endDate->format('H:i')
            : ($startDate ? $startDate->format('H:i') : '—');

        $status = $r['payment_status'] ?? 'Pending';
        $statusText = ($status === 'Paid') ? 'Đã thanh toán' : 'Chờ thanh toán';

        return [
            'earning_id'          => (int) $r['earning_id'],
            'booking_id'          => (int) $r['booking_id'],
            'session_date'        => $sessionDate,
            'session_time'        => $sessionTime,
            'start_at'            => $r['start_at'],
            'end_at'              => $r['end_at'],
            'duration_minutes'    => (int) $r['duration_minutes'],
            'member_id'           => (int) $r['member_id'],
            'member_name'         => $r['member_name'],
            'member_phone'        => $r['member_phone'] ?: '',
            'member_email'        => $r['member_email'] ?: '',
            'sessions_count'      => 1,
            'amount'              => (float) $r['amount'],
            'fee_snapshot'        => (float) $r['fee_snapshot'],
            'payment_status'      => $status,
            'payment_status_text' => $statusText,
            'recorded_at'         => $r['recorded_at'],
            'paid_at'             => $r['paid_at'],
            'note'                => $r['booking_note'] ?: '',
        ];
    }, $rows);

    AuthMiddleware::json(true, 'Tải thu nhập thành công.', [
        'summary' => [
            'total_earnings'   => (float) $summary['total_earnings'],
            'paid_earnings'    => (float) $summary['paid_earnings'],
            'pending_earnings' => (float) $summary['pending_earnings'],
            'total_sessions'   => (int) $summary['total_sessions'],
            'avg_per_session'  => (float) $summary['avg_per_session'],
        ],
        'chart'   => $chartData,
        'chart_mode' => $groupByDay ? 'day' : 'month',
        'rows'    => $formattedRows,
        'filters' => [
            'from_date' => $fromDate,
            'to_date'   => $toDate,
            'month'     => $validMonth,
            'status'    => $validStatus ?? 'all',
            'search'    => $searchParam,
        ],
    ]);

} catch (Throwable $e) {
    AuthMiddleware::handleError($e, 'Không thể tải dữ liệu thu nhập.');
}
