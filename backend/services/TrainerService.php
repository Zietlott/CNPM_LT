<?php

require_once __DIR__ . '/../config/database.php';

class TrainerService
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? getDBConnection();
    }


    /**
     * Lấy danh sách PT đang hoạt động.
     */
    public function getAllTrainers(): array
    {
        $sql = "SELECT
                    pt.trainer_id, pt.full_name, pt.specialty,
                    pt.experience_years, pt.description, pt.initials,
                    pt.color_class, pt.is_active, pp.hourly_rate
                FROM personal_trainer pt
                INNER JOIN pt_profiles pp ON pp.user_id = pt.trainer_id
                WHERE pt.is_active = 1
                ORDER BY pt.trainer_id ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy danh sách tất cả PT (cả đang hoạt động và tạm ngưng) cho Admin/Staff.
     */
    public function getAllTrainersForAdmin(): array
    {
        $sql = "SELECT
                    pt.trainer_id,
                    pt.member_id,
                    pt.full_name,
                    u.email,
                    u.phone,
                    pt.specialty,
                    pt.experience_years,
                    pt.description,
                    pt.initials,
                    pt.color_class,
                    pt.is_active,
                    p.approval_status,
                    p.accepting_bookings,
                    p.hourly_rate,
                    u.status AS user_status,
                    u.created_at
                FROM personal_trainer pt
                INNER JOIN users u ON u.id = pt.trainer_id
                INNER JOIN pt_profiles p ON p.user_id = pt.trainer_id
                ORDER BY pt.trainer_id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    /**
     * Lấy thông tin chi tiết một PT đang hoạt động.
     */
    public function getTrainerById(int $trainerId): ?array
    {
        $sql = "SELECT
                    pt.trainer_id, pt.full_name, pt.specialty,
                    pt.experience_years, pt.description, pt.initials,
                    pt.color_class, pt.is_active, pp.hourly_rate,
                    pp.bio, pp.approval_status, pp.accepting_bookings
                FROM personal_trainer pt
                INNER JOIN pt_profiles pp ON pp.user_id = pt.trainer_id
                WHERE pt.trainer_id = :trainer_id
                  AND pt.is_active = 1
                LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':trainer_id', $trainerId, PDO::PARAM_INT);
        $stmt->execute();

        $trainer = $stmt->fetch(PDO::FETCH_ASSOC);

        return $trainer ?: null;
    }


    /**
     * Thêm huấn luyện viên mới.
     */
    public function createTrainer(
        string $fullName,
        string $specialty,
        int $experienceYears,
        ?string $description = null,
        ?array $account = null
    ): int {
        $this->db->beginTransaction();
        try {
            $user = $this->db->prepare(
                "INSERT INTO users (full_name, password_hash, role) VALUES (?, ?, 'PT')"
            );
            $user->execute([$fullName, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]);
            $trainerId = (int) $this->db->lastInsertId();
            $profile = $this->db->prepare(
                "INSERT INTO pt_profiles (user_id, specialty, experience_years, bio, hourly_rate, approval_status)
                 VALUES (?, ?, ?, ?, NULL, 'Approved')"
            );
            $profile->execute([$trainerId, $specialty, $experienceYears, $description]);
            if ($account !== null) {
                require_once __DIR__ . '/BookingService.php';
                (new BookingService($this->db))->createTrainerAccount(
                    $trainerId,
                    $account['email'],
                    $account['phone'],
                    $account['password']
                );
            }
            $this->db->commit();
            return $trainerId;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function updateTrainer(
        int $trainerId,
        string $fullName,
        string $specialty,
        int $experienceYears,
        ?string $description = null
    ): bool {
        $stmt = $this->db->prepare(
            "UPDATE pt_profiles p JOIN users u ON u.id = p.user_id
             SET u.full_name = ?, p.specialty = ?, p.experience_years = ?, p.bio = ?
             WHERE p.user_id = ?"
        );
        return $stmt->execute([$fullName, $specialty, $experienceYears, $description, $trainerId]);
    }

    public function updateTrainerStatus(int $trainerId, bool $isActive, bool $archive = false): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE pt_profiles SET accepting_bookings = ?,
                approval_status = CASE WHEN ? = 1 THEN 'Archived'
                    WHEN ? = 1 AND approval_status = 'Archived' THEN 'Approved'
                    ELSE approval_status END
             WHERE user_id = ?"
        );
        return $stmt->execute([(int) ($isActive && !$archive), (int) $archive, (int) $isActive, $trainerId]);
    }

    public function setTrainerAccountLocked(int $trainerId, bool $locked): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE users u JOIN pt_profiles p ON p.user_id = u.id
             SET u.status = ?
             WHERE u.id = ? AND u.role = 'PT' AND u.status = ?
               AND p.approval_status <> 'Archived'"
        );
        $stmt->execute([$locked ? 'Locked' : 'Active', $trainerId, $locked ? 'Active' : 'Locked']);
        if ($stmt->rowCount() === 1) {
            if ($locked && function_exists('revokeUserAuthSessions')) {
                revokeUserAuthSessions($trainerId);
            }
            return true;
        }
        return false;
    }

    /**
     * Kiểm tra điều kiện xóa tài khoản PT và thực hiện xóa nếu đủ điều kiện.
     */
    public function deleteTrainer(
        int $trainerId,
        int $actorId,
        bool $checkOnly = false
    ): array {
        if ($trainerId <= 0 || $actorId <= 0) {
            throw new InvalidArgumentException('Thông tin xóa huấn luyện viên không hợp lệ.');
        }

        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT u.id, u.full_name, u.email, u.phone, u.status,
                        p.specialty, p.approval_status
                 FROM users u
                 LEFT JOIN pt_profiles p ON p.user_id = u.id
                 WHERE u.id = ? AND u.role = 'PT'
                 FOR UPDATE"
            );
            $stmt->execute([$trainerId]);
            $trainer = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$trainer) {
                if ($ownsTransaction && $this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                return [
                    'success' => false,
                    'not_found' => true,
                    'eligible' => false,
                    'reasons' => ['Không tìm thấy tài khoản huấn luyện viên.'],
                    'message' => 'Không tìm thấy tài khoản huấn luyện viên.'
                ];
            }

            $reasons = $this->collectTrainerDeletionConstraints($trainerId);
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
                        ? 'Tài khoản PT đủ điều kiện để xóa.'
                        : 'Không thể xóa tài khoản PT vì còn ràng buộc nghiệp vụ.'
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
                    'message' => 'Không thể xóa tài khoản PT và tài khoản đã được giữ lại: ' . implode(' ', $reasons)
                ];
            }

            foreach ([
                'DELETE FROM pt_profiles WHERE user_id = ?',
                'DELETE FROM notifications WHERE user_id = ?',
                'DELETE FROM auth_sessions WHERE user_id = ?',
                'DELETE FROM password_reset_tokens WHERE user_id = ?',
            ] as $sql) {
                $this->db->prepare($sql)->execute([$trainerId]);
            }

            $del = $this->db->prepare("DELETE FROM users WHERE id = ? AND role = 'PT'");
            $del->execute([$trainerId]);
            if ($del->rowCount() !== 1) {
                throw new RuntimeException('Không thể xóa tài khoản huấn luyện viên.');
            }

            $this->db->prepare(
                "INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, old_value, new_value)
                 VALUES (?, 'TRAINER_DELETED', 'PT', ?, ?, ?)"
            )->execute([
                $actorId,
                $trainerId,
                json_encode([
                    'full_name' => $trainer['full_name'],
                    'email' => $trainer['email'],
                    'phone' => $trainer['phone'],
                    'specialty' => $trainer['specialty'],
                    'approval_status' => $trainer['approval_status'],
                    'status' => $trainer['status'],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                json_encode(['deleted' => true], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
            ]);

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return [
                'success' => true,
                'eligible' => true,
                'reasons' => [],
                'message' => 'Đã xóa tài khoản huấn luyện viên thành công.'
            ];
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function collectTrainerDeletionConstraints(int $trainerId): array
    {
        $reasons = [];

        $check = function (string $sql, array $params): int {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        };

        if ($check('SELECT COUNT(*) FROM bookings WHERE pt_id = ? OR cancelled_by = ?', [$trainerId, $trainerId]) > 0) {
            $reasons[] = 'Huấn luyện viên đã có lịch tập (Booking) gắn với hội viên.';
        }
        if ($check('SELECT COUNT(*) FROM schedules WHERE pt_id = ?', [$trainerId]) > 0) {
            $reasons[] = 'Huấn luyện viên đã có khung giờ làm việc được tạo.';
        }
        if ($check('SELECT COUNT(*) FROM pt_earnings WHERE pt_id = ?', [$trainerId]) > 0) {
            $reasons[] = 'Huấn luyện viên đã có dữ liệu thu nhập PT.';
        }
        if ($check('SELECT COUNT(*) FROM booking_change_requests WHERE requested_by = ? OR reviewed_by = ?', [$trainerId, $trainerId]) > 0) {
            $reasons[] = 'Huấn luyện viên đã có dữ liệu yêu cầu đổi lịch.';
        }
        if ($check('SELECT COUNT(*) FROM trainer_leaves WHERE pt_id = ?', [$trainerId]) > 0) {
            $reasons[] = 'Huấn luyện viên đã có lịch nghỉ / khóa lịch.';
        }
        $otherRefs = $check('SELECT COUNT(*) FROM payments WHERE member_id = ?', [$trainerId])
            + $check('SELECT COUNT(*) FROM memberships WHERE member_id = ?', [$trainerId])
            + $check('SELECT COUNT(*) FROM membership_status_history WHERE changed_by = ?', [$trainerId])
            + $check('SELECT COUNT(*) FROM staff_permissions WHERE staff_id = ? OR granted_by = ?', [$trainerId, $trainerId])
            + $check('SELECT COUNT(*) FROM audit_logs WHERE actor_id = ?', [$trainerId]);
        if ($otherRefs > 0) {
            $reasons[] = 'Tài khoản có dữ liệu giao dịch hoặc ràng buộc nghiệp vụ khác trong hệ thống.';
        }

        return $reasons;
    }

    public function findTrainerById(int $trainerId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT trainer_id, is_active
            FROM personal_trainer
            WHERE trainer_id = :trainer_id
            LIMIT 1"
        );

        $stmt->execute([':trainer_id' => $trainerId]);

        $trainer = $stmt->fetch(PDO::FETCH_ASSOC);

        return $trainer ?: null;
    }



    /**
     * PT tự xem hồ sơ tài khoản của mình.
     */
    public function getOwnProfile(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT u.id AS trainer_id, u.full_name, u.email, u.phone,
                    p.specialty, p.experience_years, p.bio AS description,
                    p.hourly_rate, p.approval_status, p.accepting_bookings, p.date_of_birth, p.gender
             FROM users u
             INNER JOIN pt_profiles p ON p.user_id = u.id
             WHERE u.id = ? AND u.role = 'PT' AND u.status = 'Active'
             LIMIT 1"
        );
        $stmt->execute([$userId]);
        $profile = $stmt->fetch(PDO::FETCH_ASSOC);
        return $profile ?: null;
    }

    /**
     * PT chỉ được cập nhật thông tin công khai của chính mình.
     * Không cho phép thay đổi role, trạng thái duyệt, đơn giá hoặc quyền nhận booking.
     */
    public function updateOwnProfile(
        int $userId,
        string $fullName,
        string $specialty,
        int $experienceYears,
        ?string $bio,
        ?string $dateOfBirth = null,
        ?string $gender = null
    ): bool {
        $fullName = trim($fullName);
        $specialty = trim($specialty);
        $bio = $bio !== null ? trim($bio) : null;

        if ($userId <= 0 || $fullName === '' || mb_strlen($fullName) > 150
            || $specialty === '' || mb_strlen($specialty) > 255
            || $experienceYears < 0 || $experienceYears > 255
            || ($bio !== null && mb_strlen($bio) > 5000)) {
            throw new InvalidArgumentException('Thông tin hồ sơ PT không hợp lệ.');
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                "SELECT u.id
                 FROM users u
                 INNER JOIN pt_profiles p ON p.user_id = u.id
                 WHERE u.id = ? AND u.role = 'PT' AND u.status = 'Active'
                 FOR UPDATE"
            );
            $stmt->execute([$userId]);
            if (!$stmt->fetch()) {
                throw new InvalidArgumentException('Không tìm thấy tài khoản PT đang hoạt động.');
            }

            $stmt = $this->db->prepare(
                'UPDATE users SET full_name = ? WHERE id = ?'
            );
            $stmt->execute([$fullName, $userId]);

            $stmt = $this->db->prepare(
                'UPDATE pt_profiles
                 SET specialty = ?, experience_years = ?, bio = ?, date_of_birth = ?, gender = ?
                 WHERE user_id = ?'
            );
            $stmt->execute([$specialty, $experienceYears, $bio, $dateOfBirth, $gender, $userId]);
            $this->db->commit();
            return true;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

}
