<?php
declare(strict_types=1);

// Cấu hình Session trước khi khởi tạo.
if (session_status() === PHP_SESSION_NONE) {
    session_name('fitzone_fitness_center');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    $isHttps = isset($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== ''
        && strtolower((string) $_SERVER['HTTPS']) !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function loginUser(array $user): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Session chưa được khởi tạo.');
    }

    session_regenerate_id(true);

    // Không tái sử dụng CSRF token trước khi đăng nhập.
    unset($_SESSION['csrf_token']);

    $_SESSION['member_id'] = (int) $user['member_id'];
    $_SESSION['full_name'] = (string) $user['full_name'];
    $_SESSION['email'] = (string) $user['email'];
    $_SESSION['role'] = (string) $user['role'];

    getCsrfToken();
}

function isLoggedIn(): bool
{
    if (!isset($_SESSION['member_id'])) {
        return false;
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
            'SELECT role, status FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$memberId]);
        $member = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$member || $member['status'] !== 'Active') {
            logoutUser();
            return false;
        }

        $_SESSION['role'] = $member['role'] === 'PT'
            ? 'trainer'
            : strtolower($member['role']);

        return true;
    } catch (Throwable $e) {
        error_log('Auth session validation error: ' . get_class($e));
        return false;
    }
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
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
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
