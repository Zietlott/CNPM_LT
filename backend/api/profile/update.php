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
    profileResponse(400, false, 'Họ tên và số điện thoại phải là chuỗi.');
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

try {
    $user = currentUser();
    $pdo = getDBConnection();

    if ($birthDate === '') $birthDate = null;
    if ($gender === '') $gender = null;
    if ($birthDate !== null) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate);
        if (!$date || $date->format('Y-m-d') !== $birthDate || $date > new DateTimeImmutable('today')) {
            profileResponse(422, false, 'Ngày sinh không hợp lệ.');
        }
    }
    $stmt = $pdo->prepare(
        'UPDATE users
         SET full_name = ?, phone = ?
         WHERE id = ? AND status = ?'
    );

    $stmt->execute([
        $fullName,
        $phone,
        $user['member_id'],
        'Active'
    ]);

    $profile = $pdo->prepare(
        'INSERT INTO member_profiles (user_id, date_of_birth, gender, address, emergency_contact)
         SELECT id, ?, ?, ?, ? FROM users WHERE id = ? AND role = \'Member\'
         ON DUPLICATE KEY UPDATE date_of_birth = VALUES(date_of_birth), gender = VALUES(gender),
             address = VALUES(address), emergency_contact = VALUES(emergency_contact)'
    );
    $profile->execute([$birthDate, $gender, trim((string)$address) ?: null,
        trim((string)$emergencyContact) ?: null, $user['member_id']]);

    // Đồng bộ thông tin session sau khi cập nhật.
    $_SESSION['full_name'] = $fullName;

    profileResponse(200, true, 'Cập nhật thông tin cá nhân thành công.');

} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        profileResponse(409, false, 'Số điện thoại đã được sử dụng.');
    }

    error_log('Profile update error: ' . $e->getMessage());
    profileResponse(500, false, 'Lỗi hệ thống.');

} catch (Throwable $e) {
    error_log('Profile update error: ' . $e->getMessage());
    profileResponse(500, false, 'Lỗi hệ thống.');
}
