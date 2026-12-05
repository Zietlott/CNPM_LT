<?php

require_once __DIR__ . '/../../helpers/permissions.php';
require_once __DIR__ . '/../../services/NotificationService.php';
require_once __DIR__ . '/../booking/common.php';

if (!isLoggedIn()) bookingRespond(['success' => false, 'message' => 'Bạn cần đăng nhập.'], 401);

$section = $_GET['section'] ?? '';
$permission = match ($section) {
    'payments' => 'PAYMENT_VIEW',
    'membership-revenue' => 'REPORT_VIEW',
    'overview' => null,
    'notifications' => 'NOTIFICATION_MANAGE',
    'accounts' => null,
    default => false,
};
if ($permission === false) bookingRespond(['success' => false, 'message' => 'Mục quản lý không hợp lệ.'], 404);
if ($permission === null ? !isAdmin() : !hasStaffPermission($permission)) {
    bookingRespond(['success' => false, 'message' => 'Bạn không có quyền cho thao tác này.'], 403);
}

$db = getDBConnection();
$managedPermissions = [
    'BOOKING_VIEW', 'BOOKING_CONFIRM', 'BOOKING_CANCEL', 'MEMBERSHIP_MANAGE',
    'PT_MANAGE', 'MEMBER_MANAGE', 'ACCOUNT_LOCK', 'MEMBERSHIP_VIEW', 'PLAN_VIEW', 'PLAN_MANAGE', 'PAYMENT_VIEW', 'REPORT_VIEW', 'NOTIFICATION_MANAGE',
];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    if ($method === 'GET') {
        if (in_array($section, ['payments', 'notifications', 'overview'], true)) {
            $from = $_GET['from'] ?? '';
            $to = $_GET['to'] ?? '';
            foreach ([$from, $to] as $date) {
                if ($date === '') continue;
                $parsed = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
                if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                    throw new BookingException('Ngày lọc không hợp lệ.', 'INVALID_DATE_RANGE', 422);
                }
            }
            if ($from !== '' && $to !== '' && $from > $to) {
                throw new BookingException('Ngày bắt đầu phải trước hoặc bằng ngày kết thúc.', 'INVALID_DATE_RANGE', 422);
            }
            $start = $from === '' ? '1000-01-01' : $from;
            $end = $to === '' ? '9999-12-31' : $to;
        }
        if ($section === 'overview') {
            $query = $db->prepare(
                "SELECT 'Gói hội viên' AS category, status, COUNT(*) AS total, NULL AS amount
                 FROM memberships WHERE created_at BETWEEN ? AND ? GROUP BY status
                 UNION ALL
                 SELECT 'Lịch tập PT', status, COUNT(*), NULL
                 FROM bookings WHERE created_at BETWEEN ? AND ? GROUP BY status
                 UNION ALL
                 SELECT 'Giao dịch', status, COUNT(*), SUM(CASE WHEN status = 'Success' THEN amount ELSE 0 END)
                 FROM payments WHERE created_at BETWEEN ? AND ? GROUP BY status"
            );
            $zone = new DateTimeZone('Asia/Ho_Chi_Minh');
            $utc = new DateTimeZone('UTC');
            $startUtc = $from === '' ? '1000-01-01 00:00:00'
                : (new DateTimeImmutable($from . ' 00:00:00', $zone))->setTimezone($utc)->format('Y-m-d H:i:s');
            $endUtc = $to === '' ? '9999-12-31 23:59:59'
                : (new DateTimeImmutable($to . ' 23:59:59', $zone))->setTimezone($utc)->format('Y-m-d H:i:s');
            $query->execute([$startUtc, $endUtc, $startUtc, $endUtc, $startUtc, $endUtc]);
            bookingRespond(['success' => true, 'data' => $query->fetchAll()]);
        }
        if ($section === 'membership-revenue') {
            $rows = $db->query(
                "SELECT DATE(COALESCE(p.paid_at, p.created_at) + INTERVAL 7 HOUR) AS paid_at,
                        m.plan_name_snapshot AS plan_name, COUNT(*) AS transaction_count, SUM(p.amount) AS amount
                 FROM payments p JOIN memberships m ON m.id = p.membership_id
                 WHERE p.status = 'Success'
                 GROUP BY paid_at, m.plan_name_snapshot
                 ORDER BY paid_at DESC"
            )->fetchAll();
            bookingRespond(['success' => true, 'data' => $rows]);
        }
        if ($section === 'payments') {
            $type = $_GET['type'] ?? '';
            $email = $_GET['email'] ?? '';
            if (!in_array($type, ['', 'membership', 'booking'], true)
                || !is_string($email) || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                throw new BookingException('Bộ lọc thanh toán không hợp lệ.', 'INVALID_PAYMENT_FILTER', 422);
            }
            $query = $db->prepare(
                "SELECT p.id, u.full_name, p.membership_id, p.booking_id, p.amount, p.status,
                        p.transaction_code, p.paid_at + INTERVAL 7 HOUR AS paid_at,
                        COALESCE(purchased.plan_name_snapshot, booked.plan_name_snapshot) AS plan_name,
                        b.start_at + INTERVAL 7 HOUR AS booking_start_at,
                        p.created_at, r.status AS refund_status, r.amount AS refund_amount
                 FROM payments p JOIN users u ON u.id = p.member_id
                 LEFT JOIN memberships purchased ON purchased.id = p.membership_id
                 LEFT JOIN bookings b ON b.id = p.booking_id
                 LEFT JOIN memberships booked ON booked.id = b.membership_id
                 LEFT JOIN refunds r ON r.payment_id = p.id
                 WHERE p.created_at BETWEEN ? AND CONCAT(?, ' 23:59:59')
                   AND (? = '' OR u.email = ?)
                   AND (? = '' OR (? = 'membership' AND p.membership_id IS NOT NULL)
                               OR (? = 'booking' AND p.booking_id IS NOT NULL))
                 ORDER BY p.id DESC"
            );
            $query->execute([$start, $end, $email, $email, $type, $type, $type]);
            bookingRespond(['success' => true, 'data' => $query->fetchAll()]);
        }
        if ($section === 'notifications') {
            $type = $_GET['type'] ?? '';
            if (!is_string($type) || ($type !== '' && !isset(NotificationService::TYPE_LABELS[$type]))) {
                throw new BookingException('Loại thông báo không hợp lệ.', 'INVALID_NOTIFICATION_TYPE', 422);
            }
            // Older reschedule notifications can be stored as Booking.
            $typeSql = "CASE WHEN n.type = 'Booking' AND n.reference_id IS NOT NULL
                           AND LOCATE('đổi lịch', LOWER(CONCAT_WS(' ', n.title, n.content)) COLLATE utf8mb4_bin) > 0
                         THEN 'Reschedule' ELSE n.type END";
            $conditions = [];
            $params = [];
            if ($type !== '') {
                $conditions[] = "($typeSql) = ?";
                $params[] = $type;
            }
            if ($from !== '') {
                $conditions[] = "n.created_at >= (TIMESTAMP(?) - INTERVAL 7 HOUR)";
                $params[] = $from;
            }
            if ($to !== '') {
                $conditions[] = "n.created_at < (TIMESTAMP(?) + INTERVAL 1 DAY - INTERVAL 7 HOUR)";
                $params[] = $to;
            }
            $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
            $query = $db->prepare(
                "SELECT n.id, u.email, n.title, n.content, n.is_read,
                    ($typeSql) AS type, n.created_at + INTERVAL 7 HOUR AS created_at,
                    EXISTS (SELECT 1 FROM audit_logs a WHERE a.entity_id = n.id
                        AND a.entity_type = 'Notification' AND a.action = 'NOTIFICATION_CREATED') AS editable
                 FROM notifications n JOIN users u ON u.id = n.user_id
                 $where ORDER BY n.created_at DESC, n.id DESC"
            );
            $query->execute($params);
            bookingRespond(['success' => true, 'data' => $query->fetchAll()]);
        }
        $data = $db->query(
            "SELECT u.id, u.email, u.full_name, u.role, u.status,
                (SELECT GROUP_CONCAT(p.permission) FROM staff_permissions p WHERE p.staff_id = u.id) AS permissions
             FROM users u WHERE u.role IN ('Admin', 'Staff') ORDER BY u.id"
        )->fetchAll();
        bookingRespond(['success' => true, 'data' => $data]);
    }
    $deletingStaff = $method === 'DELETE' && $section === 'accounts';
    if (!$deletingStaff && ($method !== 'POST' || !in_array($section, ['accounts', 'notifications'], true))) {
        bookingRespond(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], 405);
    }
    bookingRequireCsrf();
    $input = bookingReadJsonInput();
    $actor = (int) $_SESSION['member_id'];
    $db->beginTransaction();

    if ($deletingStaff) {
        $entityId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($entityId === false) {
            throw new BookingException('Tài khoản nhân viên không hợp lệ.', 'INVALID_STAFF_ID', 422);
        }
        $query = $db->prepare("SELECT role, status FROM users WHERE id = ? AND role = 'Staff' FOR UPDATE");
        $query->execute([$entityId]);
        $before = $query->fetch();
        if (!$before) {
            throw new BookingException('Không tìm thấy tài khoản nhân viên.', 'STAFF_NOT_FOUND', 404);
        }

        foreach ([
            'DELETE FROM staff_permissions WHERE staff_id = ?',
            'DELETE FROM auth_sessions WHERE user_id = ?',
            'DELETE FROM password_reset_tokens WHERE user_id = ?',
            'DELETE FROM notifications WHERE user_id = ?',
        ] as $sql) {
            $db->prepare($sql)->execute([$entityId]);
        }
        // Foreign keys keep business and audit history intact. Any conflict rolls back the cleanup above.
        $db->prepare("DELETE FROM users WHERE id = ? AND role = 'Staff'")->execute([$entityId]);
        $after = ['deleted' => true];
        $action = 'STAFF_DELETED';
        $entity = 'User';
    } elseif ($section === 'notifications') {
        $entityId = filter_var($input['notification_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $email = $input['email'] ?? null;
        $title = $input['title'] ?? null;
        $content = $input['content'] ?? null;
        $type = $input['type'] ?? 'System';
        if ($entityId === false || !is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !is_string($title) || trim($title) === '' || mb_strlen($title) > 150
            || !is_string($content) || trim($content) === '' || mb_strlen($content) > 500
            || !is_string($type) || !isset(NotificationService::TYPE_LABELS[$type])) {
            throw new BookingException('Thông tin thông báo không hợp lệ.', 'INVALID_NOTIFICATION', 422);
        }
        $after = ['type' => $type, 'title' => trim($title), 'content' => trim($content), 'recipient' => trim($email)];
        $before = null;
        $action = 'NOTIFICATION_CREATED';
        if ($entityId > 0) {
            $query = $db->prepare(
                "SELECT n.type, n.title, n.content, u.email AS recipient
                 FROM notifications n JOIN users u ON u.id = n.user_id
                 WHERE n.id = ? AND u.email = ?
                   AND EXISTS (SELECT 1 FROM audit_logs a WHERE a.entity_id = n.id
                      AND a.entity_type = 'Notification' AND a.action = 'NOTIFICATION_CREATED')
                 FOR UPDATE"
            );
            $query->execute([$entityId, $after['recipient']]);
            $before = $query->fetch();
            if (!$before) throw new BookingException('Không tìm thấy thông báo có thể sửa.', 'NOTIFICATION_NOT_FOUND', 404);
            $db->prepare('UPDATE notifications SET type = ?, title = ?, content = ? WHERE id = ?')
                ->execute([$type, $after['title'], $after['content'], $entityId]);
            $action = 'NOTIFICATION_UPDATED';
        } else {
            $query = $db->prepare(
                "INSERT INTO notifications (user_id, type, title, content)
                 SELECT id, ?, ?, ? FROM users WHERE email = ? AND status = 'Active'"
            );
            $query->execute([$type, $after['title'], $after['content'], $after['recipient']]);
            if ($query->rowCount() !== 1) {
                throw new BookingException('Không tìm thấy người nhận đang hoạt động.', 'RECIPIENT_NOT_FOUND', 404);
            }
            $entityId = (int) $db->lastInsertId();
        }
        $entity = 'Notification';
    } else {
        $entityId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $role = $input['role'] ?? null;
        $status = $input['status'] ?? null;
        $password = $input['temporary_password'] ?? '';
        $permissions = $input['permissions'] ?? null;
        if ($entityId === false || !in_array($role, ['Staff', 'Admin'], true)
            || !in_array($status, ['Active', 'Locked', 'Disabled'], true)
            || !is_array($permissions)
            || count(array_filter($permissions, static fn($value) => !in_array($value, $managedPermissions, true))) > 0
            || !is_string($password) || ($password !== '' && (strlen($password) < 8 || strlen($password) > 72))) {
            throw new BookingException('Thông tin tài khoản không hợp lệ.', 'INVALID_ACCOUNT_DATA', 422);
        }
        $rows = $db->query("SELECT id, role, status FROM users WHERE role IN ('Admin','Staff') ORDER BY id FOR UPDATE")->fetchAll();
        $before = null;
        $activeAdmins = 0;
        foreach ($rows as $row) {
            if ((int) $row['id'] === $entityId) $before = $row;
            if ($row['role'] === 'Admin' && $row['status'] === 'Active') $activeAdmins++;
        }
        if (!$before) throw new BookingException('Không tìm thấy tài khoản.', 'ACCOUNT_NOT_FOUND', 404);
        if ($activeAdmins <= 1 && $before['role'] === 'Admin' && $before['status'] === 'Active'
            && ($role !== 'Admin' || $status !== 'Active')) {
            throw new BookingException('Phải giữ ít nhất một Admin đang hoạt động.', 'LAST_ACTIVE_ADMIN', 409);
        }
        $db->prepare('UPDATE users SET role = ?, status = ? WHERE id = ?')->execute([$role, $status, $entityId]);
        $getPermissions = $db->prepare('SELECT permission FROM staff_permissions WHERE staff_id = ? ORDER BY permission FOR UPDATE');
        $getPermissions->execute([$entityId]);
        $before['permissions'] = $getPermissions->fetchAll(PDO::FETCH_COLUMN);
        $permissions = $role === 'Staff' ? array_values(array_unique(array_merge(
            $permissions,
            array_diff($before['permissions'], [...$managedPermissions, 'BOOKING_MANAGE'])
        ))) : [];
        $db->prepare('DELETE FROM staff_permissions WHERE staff_id = ?')->execute([$entityId]);
        $grant = $db->prepare('INSERT INTO staff_permissions (staff_id, permission, granted_by) VALUES (?, ?, ?)');
        foreach ($permissions as $value) $grant->execute([$entityId, $value, $actor]);
        if ($password !== '') {
            $db->prepare('UPDATE users SET password_hash = ?, must_change_password = TRUE WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $entityId]);
            $db->prepare('UPDATE auth_sessions SET revoked_at = UTC_TIMESTAMP() WHERE user_id = ? AND revoked_at IS NULL')
                ->execute([$entityId]);
            $db->prepare('UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL')
                ->execute([$entityId]);
        }
        $after = ['role' => $role, 'status' => $status, 'permissions' => $permissions, 'password_reset' => $password !== ''];
        $action = 'ACCOUNT_ADMIN_UPDATED';
        $entity = 'User';
    }
    $db->prepare('INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, old_value, new_value) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$actor, $action, $entity, $entityId, $before === null ? null : json_encode($before), json_encode($after)]);
    $db->commit();
    bookingRespond(['success' => true, 'message' => $deletingStaff ? 'Đã xóa tài khoản nhân viên.' : 'Đã lưu thay đổi.']);
} catch (Throwable $error) {
    if ($db->inTransaction()) $db->rollBack();
    if (!empty($deletingStaff) && $error instanceof PDOException && (int) ($error->errorInfo[1] ?? 0) === 1451) {
        bookingRespond(['success' => false, 'errorCode' => 'STAFF_HAS_HISTORY',
            'message' => 'Không thể xóa nhân viên vì còn dữ liệu nghiệp vụ liên quan.'], 409);
    }
    bookingHandleError($error);
}
