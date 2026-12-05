<?php
declare(strict_types=1);

const FITZONE_REMEMBER_COOKIE = 'fitzone_remember';
const FITZONE_REMEMBER_TTL    = 2592000; // 30 ngày

function fitzoneIsHttps(): bool
{
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    return getenv('FITZONE_TRUST_PROXY') === '1'
        && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function fitzoneSetRememberCookie(string $rawToken, int $expiresTimestamp): void
{
    if (headers_sent()) {
        return;
    }

    setcookie(FITZONE_REMEMBER_COOKIE, $rawToken, [
        'expires' => $expiresTimestamp,
        'path' => '/',
        'secure' => fitzoneIsHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function fitzoneClearRememberCookie(): void
{
    unset($_COOKIE[FITZONE_REMEMBER_COOKIE]);
    if (headers_sent()) {
        return;
    }

    setcookie(FITZONE_REMEMBER_COOKIE, '', [
        'expires' => time() - 42000,
        'path' => '/',
        'secure' => fitzoneIsHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function fitzoneRevokeRememberToken(?string $tokenHash): void
{
    if (!is_string($tokenHash) || !preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
        return;
    }

    try {
        require_once __DIR__ . '/../config/database.php';
        $pdo = getDBConnection();
        $stmt = $pdo->prepare(
            'UPDATE auth_sessions
             SET revoked_at = UTC_TIMESTAMP()
             WHERE token_hash = ? AND revoked_at IS NULL'
        );
        $stmt->execute([$tokenHash]);
    } catch (Throwable $e) {
        error_log('Revoke remember token error: ' . get_class($e));
    }
}

function revokeUserAuthSessions(int $userId, ?string $exceptTokenHash = null): void
{
    if ($userId <= 0) {
        return;
    }

    try {
        require_once __DIR__ . '/../config/database.php';
        $pdo = getDBConnection();
        if (is_string($exceptTokenHash) && preg_match('/^[a-f0-9]{64}$/', $exceptTokenHash)) {
            $stmt = $pdo->prepare(
                'UPDATE auth_sessions
                 SET revoked_at = UTC_TIMESTAMP()
                 WHERE user_id = ? AND revoked_at IS NULL AND token_hash <> ?'
            );
            $stmt->execute([$userId, $exceptTokenHash]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE auth_sessions
                 SET revoked_at = UTC_TIMESTAMP()
                 WHERE user_id = ? AND revoked_at IS NULL'
            );
            $stmt->execute([$userId]);
        }
    } catch (Throwable $e) {
        error_log('Revoke user auth sessions error: ' . get_class($e));
    }
}

function fitzoneNormalizeRole(string $dbRole): string
{
    return $dbRole === 'PT' ? 'trainer' : strtolower($dbRole);
}

// Cấu hình Session trước khi khởi tạo.
if (session_status() === PHP_SESSION_NONE) {
    session_name('fitzone_fitness_center');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    $isHttps = fitzoneIsHttps();

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function loginUser(array $user, bool $remember = false): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Session chưa được khởi tạo.');
    }

    session_regenerate_id(true);

    // Không tái sử dụng CSRF token trước khi đăng nhập.
    unset($_SESSION['csrf_token']);

    // Thu hồi remember token cũ nếu có trên trình duyệt trước đó.
    $oldCookie = $_COOKIE[FITZONE_REMEMBER_COOKIE] ?? null;
    if (is_string($oldCookie) && preg_match('/^[a-f0-9]{64}$/', $oldCookie)) {
        fitzoneRevokeRememberToken(hash('sha256', $oldCookie));
    }
    unset($_SESSION['remember_token_hash']);

    $_SESSION['member_id'] = (int) $user['member_id'];
    $_SESSION['full_name'] = (string) $user['full_name'];
    $_SESSION['email'] = (string) $user['email'];
    $_SESSION['role'] = (string) $user['role'];

    if ($remember) {
        try {
            require_once __DIR__ . '/../config/database.php';
            $pdo = getDBConnection();
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            $stmt = $pdo->prepare(
                'INSERT INTO auth_sessions (user_id, token_hash, expires_at)
                 VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY))'
            );
            $stmt->execute([(int) $user['member_id'], $tokenHash]);
            $_SESSION['remember_token_hash'] = $tokenHash;
            fitzoneSetRememberCookie($rawToken, time() + FITZONE_REMEMBER_TTL);
        } catch (Throwable $e) {
            error_log('Remember login persistence failed: ' . get_class($e));
        }
    } else {
        fitzoneClearRememberCookie();
    }

    getCsrfToken();
}

function restoreRememberedSession(): bool
{
    $rawToken = $_COOKIE[FITZONE_REMEMBER_COOKIE] ?? null;
    if (!is_string($rawToken) || !preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
        return false;
    }

    $tokenHash = hash('sha256', $rawToken);

    try {
        require_once __DIR__ . '/../config/database.php';
        $pdo = getDBConnection();

        $stmt = $pdo->prepare(
            "SELECT u.id, u.full_name, u.email, u.role, u.status, u.must_change_password
             FROM auth_sessions s
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.token_hash = ?
               AND s.revoked_at IS NULL
               AND s.expires_at > UTC_TIMESTAMP()
               AND u.status = 'Active'
             LIMIT 1"
        );
        $stmt->execute([$tokenHash]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            fitzoneClearRememberCookie();
            return false;
        }

        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }

        $_SESSION['member_id'] = (int) $user['id'];
        $_SESSION['full_name'] = (string) $user['full_name'];
        $_SESSION['email'] = (string) ($user['email'] ?? '');
        $_SESSION['role'] = fitzoneNormalizeRole((string) $user['role']);
        $_SESSION['remember_token_hash'] = $tokenHash;
        getCsrfToken();

        fitzoneEnforcePasswordChange((bool) $user['must_change_password']);
        return true;
    } catch (Throwable $e) {
        error_log('Remember session restore error: ' . get_class($e));
        return false;
    }
}

function isLoggedIn(): bool
{
    if (!isset($_SESSION['member_id'])) {
        return restoreRememberedSession();
    }

    $memberId = filter_var(
        $_SESSION['member_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($memberId === false) {
        logoutUser();
        return false;
    }

    try {
        require_once __DIR__ . '/../config/database.php';
        $pdo = getDBConnection();

        $stmt = $pdo->prepare(
            'SELECT full_name, email, role, status, must_change_password FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$memberId]);
        $member = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$member || $member['status'] !== 'Active') {
            logoutUser();
            return false;
        }

        $_SESSION['full_name'] = (string) $member['full_name'];
        $_SESSION['email'] = (string) ($member['email'] ?? '');
        $_SESSION['role'] = fitzoneNormalizeRole((string) $member['role']);

        fitzoneEnforcePasswordChange((bool) $member['must_change_password']);
        return true;
    } catch (Throwable $e) {
        error_log('Auth session validation error: ' . get_class($e));
        return false;
    }
}

function fitzoneEnforcePasswordChange(bool $required): void
{
    $_SESSION['must_change_password'] = $required;
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (!$required || PHP_SAPI === 'cli' || !preg_match('~^(.*?)/(backend|frontend)/(.+)$~', $script, $parts)) {
        return;
    }
    if (in_array($parts[2] . '/' . $parts[3], [
        'frontend/pages/auth/change-password.php',
        'frontend/pages/auth/logout.php',
        'backend/api/profile/change-password.php',
    ], true)) {
        return;
    }
    if ($parts[2] === 'backend') {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode([
            'success' => false,
            'errorCode' => 'PASSWORD_CHANGE_REQUIRED',
            'message' => 'Bạn cần đổi mật khẩu tạm trước khi tiếp tục.',
        ], JSON_UNESCAPED_UNICODE);
    } else {
        header('Location: ' . $parts[1] . '/frontend/pages/auth/change-password.php');
    }
    exit;
}

function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }

    return [
        'member_id' => (int) $_SESSION['member_id'],
        'full_name' => (string) ($_SESSION['full_name'] ?? ''),
        'email' => (string) ($_SESSION['email'] ?? ''),
        'role' => (string) $_SESSION['role'],
    ];
}

function logoutUser(): void
{
    $sessionHash = $_SESSION['remember_token_hash'] ?? null;
    if (is_string($sessionHash)) {
        fitzoneRevokeRememberToken($sessionHash);
    }

    $rawCookie = $_COOKIE[FITZONE_REMEMBER_COOKIE] ?? null;
    if (is_string($rawCookie) && preg_match('/^[a-f0-9]{64}$/', $rawCookie)) {
        fitzoneRevokeRememberToken(hash('sha256', $rawCookie));
    }

    fitzoneClearRememberCookie();

    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies') && !headers_sent()) {
        $params = session_get_cookie_params();

        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?: '/',
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    session_destroy();
}

function hasRole(string $role): bool
{
    return isLoggedIn()
        && isset($_SESSION['role'])
        && $_SESSION['role'] === $role;
}

function isAdmin(): bool { return hasRole('admin'); }
function isMember(): bool { return hasRole('member'); }
function isTrainer(): bool { return hasRole('trainer'); }
function isStaff(): bool { return hasRole('staff'); }

function getCsrfToken(): string
{
    if (
        !isset($_SESSION['csrf_token'])
        || !is_string($_SESSION['csrf_token'])
        || strlen($_SESSION['csrf_token']) !== 64
    ) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool
{
    return is_string($token)
        && $token !== ''
        && hash_equals(getCsrfToken(), $token);
}
