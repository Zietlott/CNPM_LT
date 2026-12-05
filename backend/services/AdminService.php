<?php

require_once __DIR__ . '/../config/database.php';

class AdminService
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? getDBConnection();
    }

    // Lấy danh sách hội viên
    public function getAllMembers(): array
    {
        $sql = "SELECT id AS member_id, full_name, email,
                       phone, role, status, created_at
                FROM users
                WHERE role = 'Member'
                ORDER BY id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();

        return $stmt->fetchAll();
    }


    // Lấy thông tin chi tiết hội viên theo ID
    public function getMemberById(int $memberId): ?array
    {
        $sql = "SELECT id AS member_id, full_name, email,
                       phone, role, status, created_at
                FROM users
                WHERE id = :member_id
                  AND role = 'Member'
                LIMIT 1";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'member_id' => $memberId
        ]);

        $member = $stmt->fetch();

        return $member ?: null;
    }


    // Cập nhật thông tin hội viên
    public function updateMember(
        int $memberId,
        string $fullName,
        string $phone,
        int $actorId
    ): bool {
        $fullName = trim($fullName);
        $phone = trim($phone);

        if ($memberId <= 0 || $fullName === '' || $phone === '') {
            throw new InvalidArgumentException(
                'Thong tin hoi vien khong hop le'
            );
        }

        if ($actorId <= 0) {
            throw new InvalidArgumentException(
                'Nguoi thuc hien khong hop le'
            );
        }

        $ownsTransaction = !$this->db->inTransaction();

        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT id, full_name, phone
                 FROM users
                 WHERE id = :member_id AND role = 'Member'
                 FOR UPDATE"
            );
            $stmt->execute(['member_id' => $memberId]);
            $before = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$before) {
                throw new InvalidArgumentException(
                    'Khong tim thay hoi vien'
                );
            }

            $stmt = $this->db->prepare(
                "SELECT id FROM users
                 WHERE phone = :phone AND id != :member_id
                 LIMIT 1"
            );
            $stmt->execute([
                'phone' => $phone,
                'member_id' => $memberId
            ]);

            if ($stmt->fetch()) {
                throw new InvalidArgumentException(
                    'So dien thoai da duoc su dung'
                );
            }

            $changed = $before['full_name'] !== $fullName
                || $before['phone'] !== $phone;

            if (!$changed) {
                if ($ownsTransaction) {
                    $this->db->commit();
                }
                return true;
            }

            $stmt = $this->db->prepare(
                "UPDATE users
                 SET full_name = :full_name, phone = :phone
                 WHERE id = :member_id AND role = 'Member'"
            );

            $stmt->execute([
                'full_name' => $fullName,
                'phone' => $phone,
                'member_id' => $memberId
            ]);

            $this->recordMemberAudit(
                $actorId,
                $memberId,
                'MEMBER_UPDATE',
                [
                    'full_name' => $before['full_name'],
                    'phone' => $before['phone']
                ],
                [
                    'full_name' => $fullName,
                    'phone' => $phone
                ]
            );

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return true;

        } catch (Throwable $e) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }


    // Khóa hoặc mở khóa tài khoản hội viên
    public function updateMemberStatus(
        int $memberId,
        string $status,
        int $actorId,
        bool $staffActor = false
    ): bool {
        if ($memberId <= 0 || !in_array($status, ['Active', 'Locked', 'Disabled'], true)) {
            throw new InvalidArgumentException(
                'Trang thai tai khoan khong hop le'
            );
        }

        if ($actorId <= 0) {
            throw new InvalidArgumentException(
                'Nguoi thuc hien khong hop le'
            );
        }

        $ownsTransaction = !$this->db->inTransaction();

        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT status FROM users
                 WHERE id = :member_id AND role = 'Member'
                 FOR UPDATE"
            );
            $stmt->execute(['member_id' => $memberId]);

            $before = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$before) {
                throw new InvalidArgumentException(
                    'Khong tim thay hoi vien'
                );
            }

            if ($staffActor && $before['status'] === 'Disabled' && $status !== 'Disabled') {
                throw new DomainException('Chỉ Admin có thể kích hoạt lại tài khoản đã ngừng hoạt động.');
            }

            if ($before['status'] === $status) {
                if ($ownsTransaction) {
                    $this->db->commit();
                }
                return true;
            }

            $stmt = $this->db->prepare(
                "UPDATE users SET status = :status
                 WHERE id = :member_id AND role = 'Member'"
            );

            $stmt->execute([
                'status' => $status,
                'member_id' => $memberId
            ]);

            $this->recordMemberAudit(
                $actorId,
                $memberId,
                'MEMBER_STATUS_CHANGE',
                ['status' => $before['status']],
                ['status' => $status]
            );

            if ($status !== 'Active' && function_exists('revokeUserAuthSessions')) {
                revokeUserAuthSessions($memberId);
            }

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return true;

        } catch (Throwable $e) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Kiểm tra điều kiện xóa tài khoản hội viên và thực hiện xóa nếu đủ điều kiện.
     */
    public function deleteMember(
        int $memberId,
        int $actorId,
        bool $checkOnly = false
    ): array {
        if ($memberId <= 0) {
            throw new InvalidArgumentException('ID hội viên không hợp lệ.');
        }

        if ($actorId <= 0) {
            throw new InvalidArgumentException('Người thực hiện không hợp lệ.');
        }

        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT id, full_name, email, phone, status
                 FROM users
                 WHERE id = :member_id AND role = 'Member'
                 FOR UPDATE"
            );
            $stmt->execute(['member_id' => $memberId]);
            $member = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$member) {
                if ($ownsTransaction && $this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                return [
                    'success' => false,
                    'not_found' => true,
                    'eligible' => false,
                    'reasons' => ['Không tìm thấy tài khoản hội viên.'],
                    'message' => 'Không tìm thấy tài khoản hội viên.'
                ];
            }

            $reasons = $this->collectMemberDeletionConstraints($memberId);
            $eligible = count($reasons) === 0;

            if ($checkOnly) {
                if ($ownsTransaction) {
                    $this->db->commit();
                }
                return [
                    'success' => true,
                    'eligible' => $eligible,
                    'reasons' => $reasons,
                    'message' => $eligible
                        ? 'Tài khoản hội viên đủ điều kiện để xóa.'
                        : 'Không thể xóa tài khoản vì còn dữ liệu liên quan.'
                ];
            }

            if (!$eligible) {
                if ($ownsTransaction && $this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                return [
                    'success' => false,
                    'eligible' => false,
                    'reasons' => $reasons,
                    'message' => 'Không thể xóa tài khoản vì còn dữ liệu liên quan.'
                ];
            }

            foreach ([
                'DELETE FROM member_profiles WHERE user_id = ?',
                'DELETE FROM notifications WHERE user_id = ?',
                'DELETE FROM auth_sessions WHERE user_id = ?',
                'DELETE FROM password_reset_tokens WHERE user_id = ?',
            ] as $sql) {
                $this->db->prepare($sql)->execute([$memberId]);
            }

            $del = $this->db->prepare("DELETE FROM users WHERE id = ? AND role = 'Member'");
            $del->execute([$memberId]);
            if ($del->rowCount() !== 1) {
                throw new RuntimeException('Không thể xóa tài khoản hội viên.');
            }

            $this->recordMemberAudit(
                $actorId,
                $memberId,
                'MEMBER_DELETED',
                [
                    'full_name' => $member['full_name'],
                    'email' => $member['email'],
                    'phone' => $member['phone'],
                    'status' => $member['status']
                ],
                ['deleted' => true]
            );

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return [
                'success' => true,
                'eligible' => true,
                'reasons' => [],
                'message' => 'Đã xóa tài khoản hội viên thành công.'
            ];
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function collectMemberDeletionConstraints(int $memberId): array
    {
        $reasons = [];

        $check = function (string $sql, array $params): int {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        };

        if ($check('SELECT COUNT(*) FROM bookings WHERE member_id = ? OR cancelled_by = ?', [$memberId, $memberId]) > 0) {
            $reasons[] = 'Hội viên đã có lịch tập (Booking) trong hệ thống.';
        }
        if ($check('SELECT COUNT(*) FROM payments WHERE member_id = ?', [$memberId]) > 0) {
            $reasons[] = 'Hội viên đã phát sinh giao dịch thanh toán hoặc hoàn tiền.';
        }
        if ($check('SELECT COUNT(*) FROM memberships WHERE member_id = ?', [$memberId]) > 0) {
            $reasons[] = 'Hội viên đã có gói tập (Membership) hoặc lịch sử đăng ký gói.';
        }
        if ($check('SELECT COUNT(*) FROM booking_change_requests WHERE requested_by = ? OR reviewed_by = ?', [$memberId, $memberId]) > 0) {
            $reasons[] = 'Hội viên đã có yêu cầu đổi lịch tập.';
        }
        $otherRefs = $check('SELECT COUNT(*) FROM membership_status_history WHERE changed_by = ?', [$memberId])
            + $check('SELECT COUNT(*) FROM staff_permissions WHERE staff_id = ? OR granted_by = ?', [$memberId, $memberId])
            + $check('SELECT COUNT(*) FROM audit_logs WHERE actor_id = ?', [$memberId]);
        if ($otherRefs > 0) {
            $reasons[] = 'Tài khoản có dữ liệu lịch sử nghiệp vụ gắn với hệ thống.';
        }

        return $reasons;
    }


    private function recordMemberAudit(
        int $actorId,
        int $memberId,
        string $action,
        array $before,
        array $after
    ): void {
        $stmt = $this->db->prepare(
            "INSERT INTO audit_logs
                (actor_id, action, entity_type, entity_id,
                 old_value, new_value)
             VALUES
                (:actor_id, :action, 'Member', :entity_id,
                 :old_value, :new_value)"
        );

        $stmt->execute([
            'actor_id' => $actorId,
            'action' => $action,
            'entity_id' => $memberId,
            'old_value' => json_encode(
                $before,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
            ),
            'new_value' => json_encode(
                $after,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
            )
        ]);
    }

}
