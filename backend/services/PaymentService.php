<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/NotificationService.php';

class PaymentService
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDBConnection();
    }

    private function sameAmount(string $a, string $b): bool
    {
        // DECIMAL(12,2) values: normalize as strings, never use floats for money.
        $normalize = static function (string $value): string {
            if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $value)) {
                throw new DomainException('So tien khong hop le');
            }
            [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
            $whole = ltrim($whole, '0');
            return ($whole === '' ? '0' : $whole) . '.' . str_pad($fraction, 2, '0');
        };
        return $normalize($a) === $normalize($b);
    }

    public function getOrCreatePendingMembershipPayment(int $memberId, int $membershipId): array
    {
        if ($memberId <= 0 || $membershipId <= 0) {
            throw new InvalidArgumentException('Thong tin thanh toan khong hop le');
        }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT id, price_snapshot, status FROM memberships WHERE id = ? AND member_id = ? FOR UPDATE');
            $stmt->execute([$membershipId, $memberId]);
            $membership = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$membership) {
                throw new InvalidArgumentException('Khong tim thay goi tap');
            }
            if ($membership['status'] !== 'PendingPayment') {
                throw new DomainException('Goi tap khong o trang thai cho thanh toan');
            }
            $stmt = $this->pdo->prepare("SELECT id, amount, status, transaction_code FROM payments WHERE membership_id = ? AND member_id = ? AND status = 'Pending' LIMIT 1 FOR UPDATE");
            $stmt->execute([$membershipId, $memberId]);
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($payment) {
                if (!$this->sameAmount((string)$payment['amount'], (string)$membership['price_snapshot'])) {
                    throw new DomainException('So tien giao dich khong khop goi tap');
                }
                $this->pdo->commit();
                return $payment;
            }
            $stmt = $this->pdo->prepare("SELECT id FROM payments WHERE membership_id = ? AND status = 'Success' LIMIT 1");
            $stmt->execute([$membershipId]);
            if ($stmt->fetch()) {
                throw new DomainException('Goi tap da duoc thanh toan');
            }
            $stmt = $this->pdo->prepare("INSERT INTO payments (member_id, membership_id, amount, status) VALUES (?, ?, ?, 'Pending')");
            $stmt->execute([$memberId, $membershipId, $membership['price_snapshot']]);
            $paymentId = (int)$this->pdo->lastInsertId();
            $this->pdo->commit();
            return ['id' => $paymentId, 'amount' => $membership['price_snapshot'], 'status' => 'Pending', 'transaction_code' => null];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function settleDemoMembershipPayment(int $memberId, int $paymentId, bool $succeed): array
    {
        if ($memberId <= 0 || $paymentId <= 0) {
            throw new InvalidArgumentException('Thong tin thanh toan khong hop le');
        }
        $this->pdo->beginTransaction();
        try {
            // First read without locking to discover the membership; then lock
            // membership before payment, matching the create-payment lock order.
            $stmt = $this->pdo->prepare('SELECT membership_id FROM payments WHERE id = ? AND member_id = ? AND membership_id IS NOT NULL');
            $stmt->execute([$paymentId, $memberId]);
            $lookup = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$lookup) throw new InvalidArgumentException('Khong tim thay giao dich');

            $stmt = $this->pdo->prepare('SELECT id, member_id, plan_name_snapshot, price_snapshot, duration_days_snapshot, status FROM memberships WHERE id = ? AND member_id = ? FOR UPDATE');
            $stmt->execute([(int)$lookup['membership_id'], $memberId]);
            $membership = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$membership) throw new InvalidArgumentException('Khong tim thay goi tap');

            $stmt = $this->pdo->prepare('SELECT id, member_id, membership_id, amount, status FROM payments WHERE id = ? AND member_id = ? FOR UPDATE');
            $stmt->execute([$paymentId, $memberId]);
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$payment || (int)$payment['membership_id'] !== (int)$membership['id']) {
                throw new InvalidArgumentException('Khong tim thay giao dich');
            }
            if ($payment['status'] !== 'Pending') throw new DomainException('Giao dich da duoc xu ly');
            if ($membership['status'] !== 'PendingPayment') throw new DomainException('Goi tap khong cho thanh toan');
            if (!$this->sameAmount((string)$payment['amount'], (string)$membership['price_snapshot'])) {
                throw new DomainException('So tien thanh toan khong khop');
            }
            if ($succeed) {
                if ((int)$membership['duration_days_snapshot'] < 1) throw new DomainException('Thoi han goi tap khong hop le');
                // end_date là ngày cuối cùng còn hiệu lực (inclusive); chỉ hết hạn từ ngày kế tiếp.
                $expired = $this->pdo->prepare(
                    "SELECT id FROM memberships WHERE member_id = ? AND status = 'Active'
                     AND end_date < DATE(UTC_TIMESTAMP() + INTERVAL 7 HOUR) FOR UPDATE"
                );
                $expired->execute([$memberId]);
                foreach ($expired->fetchAll(PDO::FETCH_COLUMN) as $expiredId) {
                    $this->pdo->prepare("UPDATE memberships SET status = 'Expired' WHERE id = ?")->execute([$expiredId]);
                    $this->pdo->prepare("INSERT INTO membership_status_history (membership_id,old_status,new_status,reason,changed_by) VALUES (?,'Active','Expired','Membership hết hạn',NULL)")->execute([$expiredId]);
                }
                $stmt = $this->pdo->prepare("SELECT id FROM memberships WHERE member_id = ? AND status = 'Active' LIMIT 1");
                $stmt->execute([$memberId]);
                if ($stmt->fetch()) throw new DomainException('Hoi vien da co goi tap Active');

                $stmt = $this->pdo->prepare("UPDATE payments SET status = 'Success', transaction_code = ?, paid_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'Pending'");
                $stmt->execute(['DEMO-' . bin2hex(random_bytes(12)), $paymentId]);
                if ($stmt->rowCount() !== 1) throw new RuntimeException('Khong the cap nhat giao dich');

                // Ngày bắt đầu tính từ ngày thanh toán thành công; end_date là ngày cuối được sử dụng (tính cả ngày bắt đầu).
                $stmt = $this->pdo->prepare("UPDATE memberships SET status = 'Active', start_date = DATE(UTC_TIMESTAMP() + INTERVAL 7 HOUR), end_date = DATE_ADD(DATE(UTC_TIMESTAMP() + INTERVAL 7 HOUR), INTERVAL (duration_days_snapshot - 1) DAY) WHERE id = ? AND status = 'PendingPayment'");
                $stmt->execute([$membership['id']]);
                if ($stmt->rowCount() !== 1) throw new RuntimeException('Khong the kich hoat goi tap');

                $stmt = $this->pdo->prepare("INSERT INTO membership_status_history (membership_id, old_status, new_status, reason, changed_by) VALUES (?, 'PendingPayment', 'Active', ?, NULL)");
                $stmt->execute([$membership['id'], 'Demo payment successful']);
            } else {
                $stmt = $this->pdo->prepare("UPDATE payments SET status = 'Failed' WHERE id = ? AND status = 'Pending'");
                $stmt->execute([$paymentId]);
                if ($stmt->rowCount() !== 1) throw new RuntimeException('Khong the cap nhat giao dich');
            }
            $this->pdo->commit();

            $planName = (string) ($membership['plan_name_snapshot'] ?? ('#' . $membership['id']));
            if ($succeed) {
                NotificationService::notifyUser(
                    $this->pdo,
                    $memberId,
                    'Membership',
                    'Kích hoạt gói hội viên thành công',
                    'Gói ' . $planName . ' đã được kích hoạt sau khi thanh toán thành công.',
                    (int) $membership['id']
                );
                NotificationService::notifyAdmins(
                    $this->pdo,
                    'Membership',
                    'Hội viên kích hoạt gói ' . $planName,
                    'Hội viên #' . $memberId . ' đã thanh toán thành công gói ' . $planName . ' (' . number_format((float) $payment['amount'], 0, ',', '.') . ' ₫).',
                    (int) $membership['id']
                );
            } else {
                NotificationService::notifyUser(
                    $this->pdo,
                    $memberId,
                    'Payment',
                    'Thanh toán gói hội viên thất bại',
                    'Giao dịch cho gói ' . $planName . ' chưa thành công. Bạn có thể thử thanh toán lại.',
                    $paymentId
                );
                NotificationService::notifyAdmins(
                    $this->pdo,
                    'Payment',
                    'Thanh toán gói hội viên thất bại',
                    'Giao dịch #' . $paymentId . ' cho gói ' . $planName . ' của hội viên #' . $memberId . ' thất bại.',
                    $paymentId
                );
            }

            return ['payment_id' => $paymentId, 'membership_id' => (int)$membership['id'], 'payment_status' => $succeed ? 'Success' : 'Failed', 'membership_status' => $succeed ? 'Active' : 'PendingPayment'];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function getMemberPaymentHistory(int $memberId): array
    {
        if ($memberId <= 0) throw new InvalidArgumentException('Hoi vien khong hop le');
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.membership_id, p.booking_id, p.amount, p.status, p.transaction_code,
                    p.paid_at, p.created_at,
                    ms.plan_name_snapshot AS plan_name,
                    b.start_at AS booking_start_at, b.end_at AS booking_end_at, b.status AS booking_status,
                    pt.full_name AS trainer_name,
                    r.id AS refund_id, r.status AS refund_status, r.amount AS refund_amount,
                    r.reason AS refund_reason
             FROM payments p
             LEFT JOIN memberships ms ON ms.id = p.membership_id
             LEFT JOIN bookings b ON b.id = p.booking_id
             LEFT JOIN users pt ON pt.id = b.pt_id
             LEFT JOIN refunds r ON r.payment_id = p.id
             WHERE p.member_id = ? ORDER BY p.created_at DESC, p.id DESC LIMIT 100'
        );
        $stmt->execute([$memberId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function settlePendingDemoRefunds(): void
    {
        $settledNotifications = [];
        $failedNotifications = [];
        $this->pdo->beginTransaction();
        try {
            $refunds = $this->pdo->query(
                "SELECT r.id, r.booking_id, r.amount, p.member_id, p.status AS payment_status
                 FROM refunds r
                 LEFT JOIN payments p ON p.id = r.payment_id
                 WHERE r.status = 'Pending'
                 ORDER BY r.id
                 LIMIT 100
                 FOR UPDATE"
            )->fetchAll(PDO::FETCH_ASSOC);
            $settle = $this->pdo->prepare("UPDATE refunds SET status = 'Success' WHERE id = ? AND status = 'Pending'");
            $fail = $this->pdo->prepare("UPDATE refunds SET status = 'Failed' WHERE id = ? AND status = 'Pending'");

            foreach ($refunds as $refund) {
                $isValid = ($refund['payment_status'] ?? '') === 'Success' && (float) $refund['amount'] > 0;
                if (!$isValid) {
                    $fail->execute([$refund['id']]);
                    $failedNotifications[] = $refund;
                    continue;
                }
                $settle->execute([$refund['id']]);
                $settledNotifications[] = $refund;
            }
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }

        foreach ($settledNotifications as $refund) {
            NotificationService::notifyUser(
                $this->pdo,
                (int) $refund['member_id'],
                'Refund',
                'Hoàn tiền demo thành công',
                'FitZone đã ghi nhận hoàn tiền mô phỏng ' . number_format((float) $refund['amount'], 0, ',', '.') . ' ₫ cho Booking #' . (int) $refund['booking_id'] . '.',
                (int) $refund['booking_id']
            );
        }

        foreach ($failedNotifications as $refund) {
            NotificationService::notifyAdmins(
                $this->pdo,
                'Refund',
                'Hoàn tiền lỗi cần xử lý · Booking #' . (int) $refund['booking_id'],
                'Yêu cầu hoàn tiền #' . (int) $refund['id'] . ' (' . number_format((float) $refund['amount'], 0, ',', '.') . ' ₫) cho Booking #' . (int) $refund['booking_id'] . ' gặp lỗi thanh toán gốc.',
                (int) $refund['booking_id']
            );
        }
    }

    public function adminUpdateRefundStatus(int $refundId, string $targetStatus, ?string $note, int $actorId): array
    {
        if ($refundId <= 0 || $actorId <= 0 || !in_array($targetStatus, ['Success', 'Failed'], true)) {
            throw new InvalidArgumentException('Thông tin cập nhật hoàn tiền không hợp lệ.');
        }

        $note = $note !== null ? trim($note) : '';
        if (mb_strlen($note, 'UTF-8') > 255) {
            throw new InvalidArgumentException('Ghi chú hoàn tiền không được vượt quá 255 ký tự.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                "SELECT r.id, r.payment_id, r.booking_id, r.amount, r.status, r.reason,
                        p.member_id, p.status AS payment_status
                 FROM refunds r
                 JOIN payments p ON p.id = r.payment_id
                 WHERE r.id = ?
                 FOR UPDATE"
            );
            $stmt->execute([$refundId]);
            $refund = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$refund) {
                throw new DomainException('Không tìm thấy yêu cầu hoàn tiền.');
            }
            if ($targetStatus === 'Success' && $refund['payment_status'] !== 'Success') {
                throw new DomainException('Không thể hoàn tất hoàn tiền khi thanh toán gốc chưa thành công.');
            }
            if ($refund['status'] === $targetStatus) {
                $this->pdo->commit();
                return ['refund_id' => $refundId, 'status' => $targetStatus];
            }

            $newReason = $note !== '' ? $note : (string) $refund['reason'];
            $this->pdo->prepare('UPDATE refunds SET status = ?, reason = ? WHERE id = ?')
                ->execute([$targetStatus, $newReason, $refundId]);

            $this->pdo->prepare(
                "INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, old_value, new_value)
                 VALUES (?, ?, 'Refund', ?, ?, ?)"
            )->execute([
                $actorId,
                $targetStatus === 'Failed' ? 'REFUND_FAILED' : 'REFUND_SUCCEEDED',
                $refundId,
                json_encode(['status' => $refund['status'], 'reason' => $refund['reason']], JSON_UNESCAPED_UNICODE),
                json_encode(['status' => $targetStatus, 'reason' => $newReason], JSON_UNESCAPED_UNICODE),
            ]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }

        $bookingId = (int) $refund['booking_id'];
        $memberId = (int) $refund['member_id'];
        $amountText = number_format((float) $refund['amount'], 0, ',', '.') . ' ₫';

        if ($targetStatus === 'Failed') {
            NotificationService::notifyAdmins(
                $this->pdo,
                'Refund',
                'Hoàn tiền lỗi cần theo dõi · Booking #' . $bookingId,
                'Giao dịch hoàn tiền #' . $refundId . ' (' . $amountText . ') cho Booking #' . $bookingId . ' bị lỗi: ' . $newReason,
                $bookingId
            );
            NotificationService::notifyUser(
                $this->pdo,
                $memberId,
                'Refund',
                'Hoàn tiền gặp sự cố · Booking #' . $bookingId,
                'Khoản hoàn tiền ' . $amountText . ' cho Booking #' . $bookingId . ' đang gặp lỗi và đã được chuyển cho quản trị viên xử lý.',
                $bookingId
            );
        } else {
            NotificationService::notifyUser(
                $this->pdo,
                $memberId,
                'Refund',
                'Hoàn tiền thành công · Booking #' . $bookingId,
                'FitZone đã hoàn tất khoản hoàn tiền ' . $amountText . ' cho Booking #' . $bookingId . '.',
                $bookingId
            );
        }

        return ['refund_id' => $refundId, 'status' => $targetStatus];
    }
}
