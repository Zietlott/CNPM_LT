<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/NotificationService.php';

class AuthService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = getDBConnection();
    }

    public function register(
        string $fullName,
        string $email,
        string $phone,
        string $password,
        ?int $actorId = null,
        ?int $planId = null
    ): array {

        // Xóa khoảng trắng thừa
        $fullName = trim($fullName);
        $email = strtolower(trim($email));
        $phone = trim($phone);

        // Kiểm tra dữ liệu đầu vào
        if ($fullName === '' || $email === '' ||
            $phone === '' || $password === '') {
            return [
                'success' => false,
                'message' => 'Vui lòng nhập đầy đủ thông tin.'
            ];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'field' => 'email',
                'message' => 'Email không hợp lệ.'
            ];
        }

        if (strlen($password) < 8 || strlen($password) > 72) {
            return [
                'success' => false,
                'field' => 'password',
                'message' => 'Mật khẩu phải dài từ 8 đến 72 byte.'
            ];
        }

        // Kiểm tra email hoặc số điện thoại đã tồn tại
        $sql = "SELECT email FROM users
                WHERE email = :email OR phone = :phone
                LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'email' => $email,
            'phone' => $phone
        ]);

        if ($existing = $stmt->fetch()) {
            $field = strcasecmp($existing['email'], $email) === 0 ? 'email' : 'phone';
            return [
                'success' => false,
                'field' => $field,
                'message' => $field === 'email' ? 'Email đã được sử dụng.' : 'Số điện thoại đã được sử dụng.'
            ];
        }

        // Băm mật khẩu
        $passwordHash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        // Thêm tài khoản vào database
        try {
            $this->db->beginTransaction();
            $sql = "INSERT INTO users
                    (full_name, email, phone, password_hash, role)
                    VALUES
                    (:full_name, :email, :phone, :password_hash, 'Member')";

            $stmt = $this->db->prepare($sql);

            $stmt->execute([
                'full_name' => $fullName,
                'email' => $email,
                'phone' => $phone,
                'password_hash' => $passwordHash
            ]);

            $memberId = (int) $this->db->lastInsertId();
            $profile = $this->db->prepare('INSERT INTO member_profiles (user_id) VALUES (?)');
            $profile->execute([$memberId]);
            if ($actorId !== null) {
                $this->db->prepare(
                    "INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, new_value)
                     VALUES (?, 'MEMBER_CREATED', 'User', ?, ?)"
                )->execute([$actorId, $memberId, json_encode(['email' => $email, 'role' => 'Member'])]);
            }
            if ($actorId !== null && $planId !== null) {
                require_once __DIR__ . '/MembershipService.php';
                (new MembershipService($this->db))->registerMembership($memberId, $planId);
            }
            $this->db->commit();

            if ($actorId === null) {
                NotificationService::notifyAdmins(
                    $this->db,
                    'System',
                    'Hội viên mới đăng ký',
                    'Hội viên ' . $fullName . ' (' . $email . ') vừa tạo tài khoản mới.',
                    $memberId
                );
            }

            return [
                'success' => true,
                'message' => 'Đăng ký thành công!',
                'member_id' => $memberId
            ];

        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e->getCode() === '23000') {
                return [
                    'success' => false,
                    'message' => 'Email hoặc số điện thoại đã được sử dụng.'
                ];
            }

            error_log($e->getMessage());

            return [
                'success' => false,
                'message' => 'Có lỗi hệ thống, vui lòng thử lại.'
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function login(
        string $email,
        string $password
    ): array {
        $email = strtolower(trim($email));
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

        if ($email === '' || $password === '') {
            return [
                'success' => false,
                'message' => 'Vui lòng nhập email và mật khẩu.'
            ];
        }

        // Không lưu email hoặc IP thô trong bảng theo dõi.
        $attemptKey = hash('sha256', $email . '|' . $ip);

        try {
            $limit = $this->db->prepare(
                'SELECT locked_until
                 FROM auth_login_attempts
                 WHERE attempt_key = ?
                   AND locked_until > UTC_TIMESTAMP()
                 LIMIT 1'
            );
            $limit->execute([$attemptKey]);

            if ($limit->fetch(PDO::FETCH_ASSOC)) {
                return [
                    'success' => false,
                    'message' => 'Bạn đã thử đăng nhập quá nhiều lần. Vui lòng thử lại sau 15 phút.'
                ];
            }

            $stmt = $this->db->prepare(
                'SELECT id, full_name, email, password_hash, role, status
                 FROM users
                 WHERE email = ?
                 LIMIT 1'
            );
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$user ||
                $user['status'] !== 'Active' ||
                !password_verify($password, $user['password_hash'])
            ) {
                $record = $this->db->prepare(
                    "INSERT INTO auth_login_attempts
                        (attempt_key, attempts, first_attempt_at,
                         last_attempt_at, locked_until)
                     VALUES (?, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP(), NULL)
                     ON DUPLICATE KEY UPDATE
                        attempts = IF(
                            last_attempt_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),
                            1,
                            attempts + 1
                        ),
                        locked_until = IF(
                            last_attempt_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),
                            NULL,
                            IF(
                                attempts >= 5,
                                DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),
                                locked_until
                            )
                        ),
                        first_attempt_at = IF(
                            last_attempt_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),
                            UTC_TIMESTAMP(),
                            first_attempt_at
                        ),
                        last_attempt_at = UTC_TIMESTAMP()"
                );
                $record->execute([$attemptKey]);

                return [
                    'success' => false,
                    'message' => 'Email hoặc mật khẩu không chính xác.'
                ];
            }

            // Đăng nhập thành công: xóa bộ đếm.
            $clear = $this->db->prepare(
                'DELETE FROM auth_login_attempts WHERE attempt_key = ?'
            );
            $clear->execute([$attemptKey]);

            return [
                'success' => true,
                'message' => 'Đăng nhập thành công!',
                'user' => [
                    'member_id' => (int) $user['id'],
                    'full_name' => $user['full_name'],
                    'email' => $user['email'],
                    'role' => $user['role'] === 'PT'
                        ? 'trainer'
                        : strtolower($user['role'])
                ]
            ];

        } catch (Throwable $e) {
            error_log('Login service error: ' . get_class($e));

            return [
                'success' => false,
                'message' => 'Có lỗi hệ thống, vui lòng thử lại.'
            ];
        }
    }

    /**
     * AUTH-05: Đổi mật khẩu cho người dùng đã đăng nhập.
     */
    public function changePassword(
        int $userId,
        string $currentPassword,
        string $newPassword,
        string $confirmPassword
    ): array {

        if ($userId <= 0) {
            return [
                'success' => false,
                'message' => 'Người dùng không hợp lệ.'
            ];
        }

        if (
            $currentPassword === '' ||
            $newPassword === '' ||
            $confirmPassword === ''
        ) {
            return [
                'success' => false,
                'message' => 'Vui lòng nhập đầy đủ thông tin.'
            ];
        }

        if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
            return [
                'success' => false,
                'message' => 'Mật khẩu mới phải dài từ 8 đến 72 byte.'
            ];
        }

        if ($newPassword !== $confirmPassword) {
            return [
                'success' => false,
                'message' => 'Xác nhận mật khẩu mới không khớp.'
            ];
        }

        if ($currentPassword === $newPassword) {
            return [
                'success' => false,
                'message' => 'Mật khẩu mới phải khác mật khẩu hiện tại.'
            ];
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT password_hash
                 FROM users
                 WHERE id = ? AND status = 'Active'
                 LIMIT 1"
            );

            $stmt->execute([$userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                return [
                    'success' => false,
                    'message' => 'Tài khoản không tồn tại hoặc không hoạt động.'
                ];
            }

            if (!password_verify(
                $currentPassword,
                $user['password_hash']
            )) {
                return [
                    'success' => false,
                    'message' => 'Mật khẩu hiện tại không chính xác.'
                ];
            }

            $newHash = password_hash(
                $newPassword,
                PASSWORD_DEFAULT
            );

            // Chỉ cập nhật nếu mật khẩu trong DB chưa bị thay đổi.
            $update = $this->db->prepare(
                "UPDATE users
                 SET password_hash = ?, must_change_password = FALSE
                 WHERE id = ?
                   AND status = 'Active'
                   AND password_hash = ?"
            );

            $update->execute([
                $newHash,
                $userId,
                $user['password_hash']
            ]);

            if ($update->rowCount() !== 1) {
                return [
                    'success' => false,
                    'message' => 'Mật khẩu đã thay đổi trong phiên khác. Vui lòng thử lại.'
                ];
            }

            // Vô hiệu hóa các token đặt lại mật khẩu chưa dùng và các phiên ghi nhớ khác.
            $this->db->prepare(
                'UPDATE password_reset_tokens
                 SET used_at = UTC_TIMESTAMP()
                 WHERE user_id = ? AND used_at IS NULL'
            )->execute([$userId]);

            if (function_exists('revokeUserAuthSessions')) {
                $currentRememberHash = $_SESSION['remember_token_hash'] ?? null;
                revokeUserAuthSessions($userId, is_string($currentRememberHash) ? $currentRememberHash : null);
            }

            return [
                'success' => true,
                'message' => 'Đổi mật khẩu thành công!'
            ];

        } catch (PDOException $e) {
            error_log('Change password failed: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Có lỗi hệ thống, vui lòng thử lại.'
            ];
        }
    }

    /**
     * AUTH-06: Yêu cầu đặt lại mật khẩu qua email.
     */
    public function requestPasswordReset(string $email): array
    {
        $email = strtolower(trim($email));

        $genericResponse = [
            'success' => true,
            'message' => 'Nếu email đã đăng ký và tài khoản đang hoạt động, chúng tôi sẽ gửi hướng dẫn đặt lại mật khẩu.'
        ];

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'Email không hợp lệ.'
            ];
        }

        try {
            $this->db->beginTransaction();

            // Khóa dòng tài khoản để tuần tự hóa các yêu cầu
            // đặt lại mật khẩu cho cùng một người dùng.
            $stmt = $this->db->prepare(
                "SELECT id
                 FROM users
                 WHERE email = ?
                   AND status = 'Active'
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                $this->db->commit();
                return $genericResponse;
            }

            $userId = (int) $user['id'];

            // Chống gửi yêu cầu liên tục trong vòng 60 giây.
            $rateLimit = $this->db->prepare(
                "SELECT id
                 FROM password_reset_tokens
                 WHERE user_id = ?
                   AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND)
                 LIMIT 1"
            );

            $rateLimit->execute([$userId]);

            if ($rateLimit->fetch()) {
                $this->db->commit();
                return $genericResponse;
            }

            // Token gốc chỉ dùng để gửi qua email.
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);

            // Vô hiệu hóa các token cũ chưa sử dụng.
            $invalidate = $this->db->prepare(
                "UPDATE password_reset_tokens
                 SET used_at = NOW()
                 WHERE user_id = ?
                   AND used_at IS NULL"
            );

            $invalidate->execute([$userId]);

            // Chỉ lưu hash, token hết hạn sau 15 phút.
            $insert = $this->db->prepare(
                "INSERT INTO password_reset_tokens
                    (user_id, token_hash, expires_at)
                 VALUES
                    (?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))"
            );

            $insert->execute([
                $userId,
                $tokenHash
            ]);

            $tokenId = (int) $this->db->lastInsertId();

            $this->db->commit();

            // Chỉ gửi email sau khi lưu token thành công.
            require_once __DIR__ . '/MailService.php';

            $mailService = new MailService();

            if (!$mailService->sendPasswordResetEmail($email, $token)) {
                // Token chưa gửi được thì vô hiệu hóa.
                $disable = $this->db->prepare(
                    "UPDATE password_reset_tokens
                     SET used_at = UTC_TIMESTAMP()
                     WHERE id = ?
                       AND used_at IS NULL"
                );

                $disable->execute([$tokenId]);

                error_log('Password reset email could not be delivered.');

                return [
                    'success' => false,
                    'message' => 'Không thể gửi email đặt lại mật khẩu lúc này. Vui lòng kiểm tra cấu hình SMTP hoặc thử lại sau.'
                ];
            }

            return $genericResponse;

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            // Không ghi token hoặc URL khôi phục vào log.
            error_log('Password reset request failed: ' . get_class($e));

            return [
                'success' => false,
                'message' => 'Có lỗi hệ thống, vui lòng thử lại sau.'
            ];
        }
    }

    /**
     * Kiểm tra trạng thái token đặt lại mật khẩu (hợp lệ, đã dùng hay đã hết hạn).
     */
    public function validatePasswordResetToken(string $token): array
    {
        $token = trim($token);

        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return [
                'valid' => false,
                'reason' => 'invalid',
                'errorCode' => 'TOKEN_INVALID',
                'message' => 'Liên kết đặt lại mật khẩu không hợp lệ.'
            ];
        }

        try {
            $stmt = $this->db->prepare(
                'SELECT prt.id, prt.user_id, prt.used_at,
                        (prt.expires_at <= UTC_TIMESTAMP()) AS is_expired,
                        u.status AS user_status
                 FROM password_reset_tokens prt
                 INNER JOIN users u ON u.id = prt.user_id
                 WHERE prt.token_hash = ?
                 LIMIT 1'
            );
            $stmt->execute([hash('sha256', $token)]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                return [
                    'valid' => false,
                    'reason' => 'invalid',
                    'errorCode' => 'TOKEN_INVALID',
                    'message' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc không tồn tại.'
                ];
            }

            if ($row['used_at'] !== null) {
                return [
                    'valid' => false,
                    'reason' => 'used',
                    'errorCode' => 'TOKEN_USED',
                    'message' => 'Liên kết đặt lại mật khẩu này đã được sử dụng hoặc đã bị thay thế. Vui lòng gửi yêu cầu mới nếu cần.'
                ];
            }

            if ((int) $row['is_expired'] === 1) {
                return [
                    'valid' => false,
                    'reason' => 'expired',
                    'errorCode' => 'TOKEN_EXPIRED',
                    'message' => 'Liên kết đặt lại mật khẩu đã hết hạn (hiệu lực 15 phút). Vui lòng gửi lại yêu cầu quên mật khẩu.'
                ];
            }

            if ($row['user_status'] !== 'Active') {
                return [
                    'valid' => false,
                    'reason' => 'inactive',
                    'errorCode' => 'ACCOUNT_INACTIVE',
                    'message' => 'Tài khoản liên kết không còn hoạt động.'
                ];
            }

            return [
                'valid' => true,
                'reason' => 'ok',
                'errorCode' => null,
                'message' => '',
                'user_id' => (int) $row['user_id']
            ];
        } catch (Throwable $e) {
            error_log('Validate reset token failed: ' . get_class($e));
            return [
                'valid' => false,
                'reason' => 'error',
                'errorCode' => 'INTERNAL_ERROR',
                'message' => 'Không thể xác minh liên kết lúc này. Vui lòng thử lại sau.'
            ];
        }
    }

    /**
     * AUTH-07: Đặt lại mật khẩu bằng token gửi qua email.
     */
    public function resetPassword(
        string $token,
        string $newPassword,
        string $confirmPassword
    ): array {
        $token = trim($token);

        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return [
                'success' => false,
                'errorCode' => 'TOKEN_INVALID',
                'message' => 'Liên kết đặt lại mật khẩu không hợp lệ.'
            ];
        }

        if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
            return [
                'success' => false,
                'message' => 'Mật khẩu mới phải dài từ 8 đến 72 byte.'
            ];
        }

        if ($newPassword !== $confirmPassword) {
            return [
                'success' => false,
                'message' => 'Xác nhận mật khẩu không khớp.'
            ];
        }

        try {
            $this->db->beginTransaction();

            // Khóa bản ghi token để ngăn sử dụng đồng thời và phân biệt rõ lý do lỗi.
            $stmt = $this->db->prepare(
                "SELECT id, user_id, used_at, (expires_at <= UTC_TIMESTAMP()) AS is_expired
                 FROM password_reset_tokens
                 WHERE token_hash = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->execute([hash('sha256', $token)]);
            $resetRecord = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$resetRecord) {
                $this->db->rollBack();

                return [
                    'success' => false,
                    'errorCode' => 'TOKEN_INVALID',
                    'message' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc không tồn tại.'
                ];
            }

            if ($resetRecord['used_at'] !== null) {
                $this->db->rollBack();

                return [
                    'success' => false,
                    'errorCode' => 'TOKEN_USED',
                    'message' => 'Liên kết đặt lại mật khẩu này đã được sử dụng hoặc đã bị thay thế. Vui lòng gửi yêu cầu mới.'
                ];
            }

            if ((int) $resetRecord['is_expired'] === 1) {
                $this->db->rollBack();

                return [
                    'success' => false,
                    'errorCode' => 'TOKEN_EXPIRED',
                    'message' => 'Liên kết đặt lại mật khẩu đã hết hạn (hiệu lực 15 phút). Vui lòng gửi lại yêu cầu quên mật khẩu.'
                ];
            }

            $userId = (int) $resetRecord['user_id'];

            // Chỉ cho phép đặt lại mật khẩu cho tài khoản đang hoạt động.
            $userStmt = $this->db->prepare(
                "SELECT id
                 FROM users
                 WHERE id = ?
                   AND status = 'Active'
                 LIMIT 1
                 FOR UPDATE"
            );

            $userStmt->execute([$userId]);

            if (!$userStmt->fetch(PDO::FETCH_ASSOC)) {
                $this->db->rollBack();

                return [
                    'success' => false,
                    'errorCode' => 'ACCOUNT_INACTIVE',
                    'message' => 'Tài khoản liên kết không còn hoạt động.'
                ];
            }

            $newHash = password_hash(
                $newPassword,
                PASSWORD_DEFAULT
            );

            // Cập nhật mật khẩu.
            $update = $this->db->prepare(
                "UPDATE users
                 SET password_hash = ?, must_change_password = FALSE
                 WHERE id = ?
                   AND status = 'Active'"
            );

            $update->execute([$newHash, $userId]);

            // Vô hiệu hóa tất cả token đặt lại mật khẩu của tài khoản.
            $invalidate = $this->db->prepare(
                "UPDATE password_reset_tokens
                 SET used_at = UTC_TIMESTAMP()
                 WHERE user_id = ?
                   AND used_at IS NULL"
            );

            $invalidate->execute([$userId]);

            // Thu hồi toàn bộ phiên ghi nhớ đăng nhập khi mật khẩu được đặt lại.
            $this->db->prepare(
                "UPDATE auth_sessions
                 SET revoked_at = UTC_TIMESTAMP()
                 WHERE user_id = ?
                   AND revoked_at IS NULL"
            )->execute([$userId]);

            $this->db->commit();

            return [
                'success' => true,
                'message' => 'Đặt lại mật khẩu thành công! Bạn có thể đăng nhập bằng mật khẩu mới.'
            ];

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log(
                'Reset password failed: ' . get_class($e)
            );

            return [
                'success' => false,
                'message' => 'Có lỗi hệ thống, vui lòng thử lại sau.'
            ];
        }
    }

}
