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
    'CREATE TABLE IF NOT EXISTS auth_login_attempts (
       attempt_key CHAR(64) NOT NULL PRIMARY KEY,
       attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
       first_attempt_at DATETIME NOT NULL,
       last_attempt_at DATETIME NOT NULL,
       locked_until DATETIME NULL,
       KEY idx_auth_login_locked_until (locked_until)
     ) ENGINE=InnoDB'
);
$db->exec('ALTER TABLE users ADD COLUMN IF NOT EXISTS must_change_password BOOLEAN NOT NULL DEFAULT FALSE');
$db->exec('ALTER TABLE memberships ADD INDEX IF NOT EXISTS idx_memberships_pending_expiry (status, created_at)');
$db->exec(
    "CREATE TABLE IF NOT EXISTS staff_profiles (
       user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
       date_of_birth DATE NULL,
       gender ENUM('Male','Female','Other') NULL,
       CONSTRAINT fk_staff_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
     ) ENGINE=InnoDB"
);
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
    "ALTER TABLE pt_profiles
       ADD COLUMN IF NOT EXISTS date_of_birth DATE NULL,
       ADD COLUMN IF NOT EXISTS gender ENUM('Male','Female','Other') NULL,
       MODIFY approval_status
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
$db->exec(
    "UPDATE pt_profiles p
     JOIN users u ON u.id = p.user_id
     JOIN (
       SELECT 'pt1@fitness.local' AS email, 'Male' AS gender
       UNION ALL SELECT 'pt2@fitness.local', 'Female'
       UNION ALL SELECT 'pt3@fitness.local', 'Male'
       UNION ALL SELECT 'pt.ha@fitness.local', 'Female'
       UNION ALL SELECT 'pt.phuc@fitness.local', 'Male'
       UNION ALL SELECT 'pt.thao@fitness.local', 'Female'
     ) demo ON demo.email = u.email
     SET p.gender = demo.gender
     WHERE p.gender IS NULL AND u.role = 'PT'"
);
echo "Local database schema is up to date.\n";
