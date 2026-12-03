<?php

require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../helpers/auth.php';

class AuthController
{
    private AuthService $authService;

    public function __construct()
    {
        $this->authService = new AuthService();
    }

    // Xử lý đăng ký tài khoản
    public function register(): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return [
                'success' => false,
                'message' => 'Phương thức yêu cầu không hợp lệ.'
            ];
        }

        foreach (['full_name', 'email', 'phone', 'password', 'confirm_password'] as $field) {
            if (!isset($_POST[$field]) || !is_string($_POST[$field])) {
                return [
                    'success' => false,
                    'message' => 'Thông tin đăng ký không hợp lệ.'
                ];
            }
        }

        if (($_POST['agree'] ?? '') !== 'on') {
            return [
                'success' => false,
                'message' => 'Bạn cần đồng ý với điều khoản sử dụng.'
            ];
        }

        if ($_POST['password'] !== $_POST['confirm_password']) {
            return [
                'success' => false,
                'message' => 'Mật khẩu xác nhận không khớp.'
            ];
        }

        return $this->authService->register(
            $_POST['full_name'],
            $_POST['email'],
            $_POST['phone'],
            $_POST['password']
        );
    }

    // Xử lý đăng nhập
    public function login(): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return [
                'success' => false,
                'message' => 'Phương thức yêu cầu không hợp lệ.'
            ];
        }

        $email = $_POST['email'] ?? null;
        $password = $_POST['password'] ?? null;

        if (!is_string($email) || !is_string($password)) {
            return [
                'success' => false,
                'message' => 'Thông tin đăng nhập không hợp lệ.'
            ];
        }

        $result = $this->authService->login($email, $password);

        if ($result['success']) {
            $rememberRaw = $_POST['remember'] ?? null;
            $remember = $rememberRaw === true
                || (is_string($rememberRaw) && in_array(strtolower(trim($rememberRaw)), ['on', '1', 'true', 'yes'], true));
            loginUser($result['user'], $remember);
        }

        return $result;
    }

    // Xử lý đăng xuất
    public function logout(): array
    {
        if (!isLoggedIn()) {
            return [
                'success' => false,
                'message' => 'Bạn chưa đăng nhập.'
            ];
        }

        logoutUser();

        return [
            'success' => true,
            'message' => 'Đăng xuất thành công!'
        ];
    }
}
