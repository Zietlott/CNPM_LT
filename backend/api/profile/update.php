<?php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../config/database.php';

function profileResponse(int $status, bool $success, string $message): void
{
    http_response_code($status);
    echo json_encode([
        'success' => $success,
        'message' => $message
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    profileResponse(405, false, 'Phương thức không được hỗ trợ.');
}

if (!isLoggedIn()) {
    profileResponse(401, false, 'Vui lòng đăng nhập.');
}

$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

if (!verifyCsrfToken($csrfToken)) {
    profileResponse(403, false, 'CSRF token không hợp lệ.');
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    profileResponse(400, false, 'Dữ liệu JSON không hợp lệ.');
}

$fullName = $input['full_name'] ?? null;
$phone = $input['phone'] ?? null;
$birthDate = $input['date_of_birth'] ?? null;
$gender = $input['gender'] ?? null;
$address = $input['address'] ?? null;
$emergencyContact = $input['emergency_contact'] ?? null;

if (!is_string($fullName) || !is_string($phone)
    || ($birthDate !== null && $birthDate !== '' && !is_string($birthDate))
    || ($gender !== null && $gender !== '' && !in_array($gender, ['Male','Female','Other'], true))
    || ($address !== null && !is_string($address))
    || ($emergencyContact !== null && !is_string($emergencyContact))) {
    profileResponse(400, false, 'Thông tin cá nhân không hợp lệ.');
}

$fullName = trim($fullName);
$phone = trim($phone);

if ($fullName === '' || $phone === '') {
    profileResponse(400, false, 'Vui lòng nhập đầy đủ thông tin.');
}

if (mb_strlen($fullName, 'UTF-8') > 100) {
    profileResponse(400, false, 'Họ tên không được quá 100 ký tự.');
}

if (!preg_match('/^[0-9]{10}$/D', $phone)) {
    profileResponse(400, false, 'Số điện thoại phải có đúng 10 chữ số.');
}

$pdo = null;
try {
    $user = currentUser();
    $pdo = getDBConnection();

    if ($birthDate === '') $birthDate = null;
    if ($gender === '') $gender = null;
    if ($birthDate !== null) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate);
        $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
        if (!$date || $date->format('Y-m-d') !== $birthDate || $birthDate > $today) {
            profileResponse(422, false, 'Ngày sinh không hợp lệ.');
        }
    }
    $pdo->beginTransaction();
    $account = $pdo->prepare("SELECT role FROM users WHERE id = ? AND status = 'Active' FOR UPDATE");
    $account->execute([$user['member_id']]);
    $role = $account->fetchColumn();
    if ($role === false) {
        $pdo->rollBack();
        profileResponse(404, false, 'Không tìm thấy tài khoản.');
    }
    $stmt = $pdo->prepare(
        'UPDATE users
         SET full_name = ?, phone = ?
         WHERE id = ?'
    );

    $stmt->execute([
        $fullName,
        $phone,
        $user['member_id']
    ]);

    if ($role === 'Member') {
        $profile = $pdo->prepare(
            'INSERT INTO member_profiles (user_id, date_of_birth, gender, address, emergency_contact)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE date_of_birth = VALUES(date_of_birth), gender = VALUES(gender),
                 address = VALUES(address), emergency_contact = VALUES(emergency_contact)'
        );
        $profile->execute([$user['member_id'], $birthDate, $gender, trim((string)$address) ?: null,
            trim((string)$emergencyContact) ?: null]);
    } elseif ($role === 'Admin' || $role === 'Staff') {
        $profile = $pdo->prepare(
            'INSERT INTO staff_profiles (user_id, date_of_birth, gender) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE date_of_birth = VALUES(date_of_birth), gender = VALUES(gender)'
        );
        $profile->execute([$user['member_id'], $birthDate, $gender]);
    }
    $pdo->commit();

    // Đồng bộ thông tin session sau khi cập nhật.
    $_SESSION['full_name'] = $fullName;

    profileResponse(200, true, 'Cập nhật thông tin cá nhân thành công.');

} catch (Throwable $e) {
    if ($pdo?->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e instanceof PDOException && $e->getCode() === '23000') {
        profileResponse(409, false, 'Số điện thoại đã được sử dụng.');
    }

    error_log('Profile update error: ' . $e->getMessage());
    profileResponse(500, false, 'Lỗi hệ thống.');

}
