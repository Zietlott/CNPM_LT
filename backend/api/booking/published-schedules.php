<?php

require_once __DIR__ . '/common.php';
bookingRequireMethod('GET');
bookingRequireMember();

try {
    $rows = getDBConnection()->query(
        "SELECT s.id AS schedule_id, s.pt_id AS trainer_id, t.full_name AS trainer_name,
                DATE(s.start_at + INTERVAL 7 HOUR) AS work_date,
                TIME(s.start_at + INTERVAL 7 HOUR) AS start_time,
                TIME(s.end_at + INTERVAL 7 HOUR) AS end_time,
                CASE WHEN s.status = 'Closed' THEN 'unavailable' ELSE 'available' END AS status
         FROM schedules s JOIN personal_trainer t ON t.trainer_id = s.pt_id
         WHERE t.is_active = 1 AND s.end_at > UTC_TIMESTAMP()
           AND s.start_at < UTC_TIMESTAMP() + INTERVAL 30 DAY
         ORDER BY s.start_at, t.full_name LIMIT 500"
    )->fetchAll();
    bookingRespond(['success' => true, 'data' => $rows]);
} catch (Throwable $error) {
    bookingHandleError($error);
}
