<?php

class NotificationService
{
    public const TYPE_LABELS = [
        'Booking' => 'Đặt lịch',
        'Reschedule' => 'Đổi lịch',
        'Payment' => 'Thanh toán',
        'Refund' => 'Hoàn tiền',
        'Membership' => 'Gói hội viên',
        'System' => 'Hệ thống',
    ];

    public function __construct(
        private PDO $db
    ) {}

    public static function classifyNotification(array $row): array
    {
        $type = (string) ($row['type'] ?? 'System');
        $haystack = mb_strtolower(
            trim((string) ($row['title'] ?? '') . ' ' . (string) ($row['content'] ?? '')),
            'UTF-8'
        );

        if ($type === 'Reschedule' || ($type === 'Booking' && !empty($row['reference_id']) && str_contains($haystack, 'đổi lịch'))) {
            return ['category' => 'Reschedule', 'category_label' => 'Đổi lịch'];
        }
        if ($type === 'Membership') {
            return ['category' => 'Membership', 'category_label' => 'Gói hội viên'];
        }
        if ($type === 'Payment' || $type === 'Refund') {
            return ['category' => 'PaymentRefund', 'category_label' => 'Thanh toán/Hoàn tiền'];
        }
        if ($type === 'Booking') {
            return ['category' => 'Booking', 'category_label' => 'Đặt lịch'];
        }

        return ['category' => 'System', 'category_label' => 'Hệ thống'];
    }

    public static function resolveTargetUrl(array $row, string $role): ?string
    {
        $role = strtolower(trim($role));
        $refId = isset($row['reference_id']) && $row['reference_id'] !== null
            ? (int) $row['reference_id']
            : 0;
        $type = (string) ($row['type'] ?? 'System');
        ['category' => $category] = self::classifyNotification($row);
        $haystack = mb_strtolower(
            trim((string) ($row['title'] ?? '') . ' ' . (string) ($row['content'] ?? '')),
            'UTF-8'
        );

        if ($category === 'Reschedule') {
            $suffix = $refId > 0 ? '&booking_id=' . $refId . '&highlight=change' : '';
            return match ($role) {
                'trainer' => '/frontend/pages/trainer/pt-bookings.php?filter=change' . $suffix,
                'admin', 'staff' => '/frontend/pages/admin/bookings.php?filter=change' . $suffix,
                default => '/frontend/pages/member/my-bookings.php?filter=change' . $suffix,
            };
        }

        if ($category === 'Booking') {
            $suffix = $refId > 0 ? '?booking_id=' . $refId : '';
            return match ($role) {
                'trainer' => '/frontend/pages/trainer/pt-bookings.php' . $suffix,
                'admin', 'staff' => '/frontend/pages/admin/bookings.php' . $suffix,
                default => '/frontend/pages/member/my-bookings.php' . $suffix,
            };
        }

        if ($category === 'Membership') {
            return match ($role) {
                'admin', 'staff' => '/frontend/pages/admin/memberships.php' . ($refId > 0 ? '?highlight=' . $refId : ''),
                default => '/frontend/pages/member/my-membership.php' . ($refId > 0 ? '?membership_id=' . $refId : ''),
            };
        }

        if ($category === 'PaymentRefund') {
            $isBookingRelated = $type === 'Refund'
                || str_contains($haystack, 'booking')
                || str_contains($haystack, 'hoàn tiền')
                || str_contains($haystack, 'lịch tập');
            if ($role === 'trainer') {
                return '/frontend/pages/trainer/earnings.php';
            }
            if ($role === 'admin' || $role === 'staff') {
                $parameter = $isBookingRelated ? 'booking_id' : 'highlight';
                return '/frontend/pages/admin/payments.php'
                    . ($refId > 0 ? '?' . $parameter . '=' . $refId : '');
            }
            if ($isBookingRelated) {
                return '/frontend/pages/member/pt-payments.php' . ($refId > 0 ? '?booking_id=' . $refId : '');
            }
            return '/frontend/pages/member/membership-transactions.php' . ($refId > 0 ? '?highlight=' . $refId : '');
        }

        return null;
    }

    public static function notifyUser(
        PDO $db,
        int $userId,
        string $type,
        string $title,
        string $content,
        ?int $referenceId = null
    ): void {
        if ($userId <= 0) {
            return;
        }

        $title = mb_substr(trim($title), 0, 150, 'UTF-8');
        $content = mb_substr(trim($content), 0, 500, 'UTF-8');
        if ($title === '' || $content === '') {
            return;
        }

        $safeType = isset(self::TYPE_LABELS[$type]) ? $type : 'System';

        try {
            $stmt = $db->prepare(
                'INSERT INTO notifications (user_id, type, title, content, reference_id)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$userId, $safeType, $title, $content, $referenceId]);
        } catch (Throwable $e) {
            // Tương thích ngược nếu DB cũ chưa chạy migration ENUM 'Reschedule'.
            if ($safeType === 'Reschedule') {
                try {
                    $fallback = $db->prepare(
                        "INSERT INTO notifications (user_id, type, title, content, reference_id)
                         VALUES (?, 'Booking', ?, ?, ?)"
                    );
                    $fallback->execute([$userId, $title, $content, $referenceId]);
                    return;
                } catch (Throwable $inner) {
                    error_log('Notification fallback failed: ' . $inner->getMessage());
                }
            }
            error_log('Notification insert failed: ' . $e->getMessage());
        }
    }

    public static function notifyAdmins(
        PDO $db,
        string $type,
        string $title,
        string $content,
        ?int $referenceId = null
    ): void {
        try {
            $stmt = $db->query("SELECT id FROM users WHERE role = 'Admin' AND status = 'Active'");
            $adminIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
            foreach ($adminIds as $adminId) {
                self::notifyUser($db, (int) $adminId, $type, $title, $content, $referenceId);
            }
        } catch (Throwable $e) {
            error_log('Notify admins failed: ' . $e->getMessage());
        }
    }

    public function getNotifications(int $userId, int $limit = 30, string $role = ''): array
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Invalid user ID');
        }

        $limit = max(1, min($limit, 100));

        $countStmt = $this->db->prepare(
            'SELECT COUNT(*)
             FROM notifications
             WHERE user_id = :user_id AND is_read = 0'
        );
        $countStmt->execute(['user_id' => $userId]);

        $stmt = $this->db->prepare(
            "SELECT id, user_id, type, title, content,
                    reference_id, is_read, created_at
             FROM notifications
             WHERE user_id = :user_id
             ORDER BY created_at DESC, id DESC
             LIMIT $limit"
        );
        $stmt->execute(['user_id' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $classified = self::classifyNotification($row);
            $row['category'] = $classified['category'];
            $row['category_label'] = $classified['category_label'];
            $row['target_url'] = self::resolveTargetUrl($row, $role);
        }
        unset($row);

        return [
            'notifications' => $rows,
            'unread_count' => (int) $countStmt->fetchColumn()
        ];
    }

    public function markAsRead(int $userId, int $notificationId): int
    {
        if ($userId <= 0 || $notificationId <= 0) {
            throw new InvalidArgumentException('Invalid notification ID');
        }

        $stmt = $this->db->prepare(
            'UPDATE notifications
             SET is_read = 1
             WHERE id = :id
               AND user_id = :user_id
               AND is_read = 0'
        );

        $stmt->execute([
            'id' => $notificationId,
            'user_id' => $userId
        ]);

        return $stmt->rowCount();
    }

    public function markAllAsRead(int $userId): int
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Invalid user ID');
        }

        $stmt = $this->db->prepare(
            'UPDATE notifications
             SET is_read = 1
             WHERE user_id = :user_id
               AND is_read = 0'
        );

        $stmt->execute(['user_id' => $userId]);

        return $stmt->rowCount();
    }
}
