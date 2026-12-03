<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (getenv('APP_ENV') !== 'local') {
    fwrite(STDERR, "This upgrade command is for the local MariaDB environment.\n");
    exit(1);
}

require_once __DIR__ . '/../config/database.php';

$db = getDBConnection();
$db->exec(
    "ALTER TABLE pt_earnings
       ADD COLUMN IF NOT EXISTS payment_status ENUM('Paid','Pending') NOT NULL DEFAULT 'Pending',
       ADD COLUMN IF NOT EXISTS paid_at DATETIME NULL,
       ADD INDEX IF NOT EXISTS idx_pt_earnings_status (payment_status)"
);
$db->exec(
    'ALTER TABLE bookings
       DROP INDEX IF EXISTS uq_bookings_active_schedule,
       DROP COLUMN IF EXISTS active_schedule_id,
       ADD INDEX IF NOT EXISTS idx_bookings_schedule_time (schedule_id, start_at, end_at)'
);
$db->exec(
    "ALTER TABLE pt_profiles MODIFY approval_status
       ENUM('Pending','Approved','Rejected','Archived') NOT NULL DEFAULT 'Pending'"
);
$db->exec(
    "ALTER TABLE notifications MODIFY type
       ENUM('Booking','Reschedule','Payment','Refund','Membership','System') NOT NULL"
);
$db->exec(
    'CREATE TABLE IF NOT EXISTS trainer_leaves (
       id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
       pt_id BIGINT UNSIGNED NOT NULL,
       leave_date DATE NOT NULL,
       start_time TIME NULL,
       end_time TIME NULL,
       reason VARCHAR(255) NOT NULL,
       created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
       KEY idx_trainer_leaves_pt (pt_id, leave_date),
       CONSTRAINT fk_trainer_leaves_pt FOREIGN KEY (pt_id) REFERENCES users(id) ON DELETE CASCADE
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
echo "Local database schema is up to date.\n";
