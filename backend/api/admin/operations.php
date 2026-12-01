<?php

require_once __DIR__ . '/../../helpers/permissions.php';
require_once __DIR__ . '/../booking/common.php';

if (!isLoggedIn()) bookingRespond(['success' => false, 'message' => 'Bạn cần đăng nhập.'], 401);

$section = $_GET['section'] ?? '';
$permission = match ($section) {
    'payments' => 'PAYMENT_VIEW',
    'reports' => 'REPORT_VIEW',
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
    'PT_MANAGE', 'PLAN_VIEW', 'PLAN_MANAGE', 'PAYMENT_VIEW', 'REPORT_VIEW', 'NOTIFICATION_MANAGE',
];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    if ($method === 'GET') {
        if (in_array($section, ['payments', 'reports'], true)) {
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
        if ($section === 'payments') {
            $type = $_GET['type'] ?? '';
            $email = $_GET['email'] ?? '';
            if (!in_array($type, ['', 'membership', 'booking'], true)
                || !is_string($email) || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                throw new BookingException('Bộ lọc thanh toán không hợp lệ.', 'INVALID_PAYMENT_FILTER', 422);
            }
            $query = $db->prepare(
                "SELECT p.id, u.full_name, p.membership_id, p.booking_id, p.amount, p.status,
                        p.created_at, r.status AS refund_status, r.amount AS refund_amount
                 FROM payments p JOIN users u ON u.id = p.member_id
                 LEFT JOIN refunds r ON r.payment_id = p.id
                 WHERE p.created_at BETWEEN ? AND CONCAT(?, ' 23:59:59')
                   AND (? = '' OR u.email = ?)
                   AND (? = '' OR (? = 'membership' AND p.membership_id IS NOT NULL)
                               OR (? = 'booking' AND p.booking_id IS NOT NULL))
                 ORDER BY p.id DESC LIMIT 200"
            );
            $query->execute([$start, $end, $email, $email, $type, $type, $type]);
            bookingRespond(['success' => true, 'data' => $query->fetchAll()]);
        }
        if ($section === 'reports') {
            $query = $db->prepare(
                "SELECT 'Hội viên' AS metric, COUNT(*) AS total FROM users WHERE role = 'Member'
                 UNION ALL SELECT 'PT', COUNT(*) FROM users WHERE role = 'PT'
                 UNION ALL SELECT 'Gói đang hoạt động', COUNT(*) FROM memberships WHERE status = 'Active'
                    AND created_at BETWEEN ? AND CONCAT(?, ' 23:59:59')
                 UNION ALL SELECT 'Booking', COUNT(*) FROM bookings WHERE created_at BETWEEN ? AND CONCAT(?, ' 23:59:59')
                 UNION ALL SELECT 'Thanh toán thành công', COUNT(*) FROM payments WHERE status = 'Success'
                    AND created_at BETWEEN ? AND CONCAT(?, ' 23:59:59')
                 UNION ALL SELECT 'Giá trị thanh toán thành công (₫)', COALESCE(SUM(amount), 0)
                    FROM payments WHERE status = 'Success' AND created_at BETWEEN ? AND CONCAT(?, ' 23:59:59')"
            );
            $query->execute([$start, $end, $start, $end, $start, $end, $start, $end]);
            bookingRespond(['success' => true, 'data' => $query->fetchAll()]);
        }
        $data = match ($section) {
            'notifications' => $db->query(
                "SELECT n.id, u.email, n.title, n.content, n.is_read, n.created_at,
                    EXISTS (SELECT 1 FROM audit_logs a WHERE a.entity_id = n.id
                        AND a.entity_type = 'Notification' AND a.action = 'NOTIFICATION_CREATED') AS editable
                 FROM notifications n JOIN users u ON u.id = n.user_id ORDER BY n.id DESC LIMIT 200"
            )->fetchAll(),
            'accounts' => $db->query(
                "SELECT u.id, u.email, u.full_name, u.role, u.status,
                    (SELECT GROUP_CONCAT(p.permission) FROM staff_permissions p WHERE p.staff_id = u.id) AS permissions
                 FROM users u WHERE u.role IN ('Admin', 'Staff') ORDER BY u.id"
            )->fetchAll(),
        };
        bookingRespond(['success' => true, 'data' => $data]);
    }
    if ($method !== 'POST' || !in_array($section, ['accounts', 'notifications'], true)) {
        bookingRespond(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], 405);
    }
    bookingRequireCsrf();
    $input = bookingReadJsonInput();
    $actor = (int) $_SESSION['member_id'];
    $db->beginTransaction();

    if ($section === 'notifications') {
        $entityId = filter_var($input['notification_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $email = $input['email'] ?? null;
        $title = $input['title'] ?? null;
        $content = $input['content'] ?? null;
        if ($entityId === false || !is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !is_string($title) || trim($title) === '' || mb_strlen($title) > 150
            || !is_string($content) || trim($content) === '' || mb_strlen($content) > 500) {
            throw new BookingException('Thông tin thông báo không hợp lệ.', 'INVALID_NOTIFICATION', 422);
        }
        $after = ['title' => trim($title), 'content' => trim($content), 'recipient' => trim($email)];
        $before = null;
        $action = 'NOTIFICATION_CREATED';
        if ($entityId > 0) {
            $query = $db->prepare(
                "SELECT n.title, n.content, u.email AS recipient
                 FROM notifications n JOIN users u ON u.id = n.user_id
                 WHERE n.id = ? AND u.email = ?
                   AND EXISTS (SELECT 1 FROM audit_logs a WHERE a.entity_id = n.id
                      AND a.entity_type = 'Notification' AND a.action = 'NOTIFICATION_CREATED')
                 FOR UPDATE"
            );
            $query->execute([$entityId, $after['recipient']]);
            $before = $query->fetch();
            if (!$before) throw new BookingException('Không tìm thấy thông báo có thể sửa.', 'NOTIFICATION_NOT_FOUND', 404);
            $db->prepare('UPDATE notifications SET title = ?, content = ? WHERE id = ?')
                ->execute([$after['title'], $after['content'], $entityId]);
            $action = 'NOTIFICATION_UPDATED';
        } else {
            $query = $db->prepare(
            "INSERT INTO notifications (user_id, type, title, content)
             SELECT id, 'System', ?, ? FROM users WHERE email = ? AND status = 'Active'"
        );
            $query->execute([$after['title'], $after['content'], $after['recipient']]);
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
            $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $entityId]);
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
    bookingRespond(['success' => true, 'message' => 'Đã lưu thay đổi.']);
} catch (Throwable $error) {
    if ($db->inTransaction()) $db->rollBack();
    bookingHandleError($error);
}
