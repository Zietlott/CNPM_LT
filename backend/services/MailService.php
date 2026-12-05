<?php

require_once __DIR__ . '/../../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class MailService
{
    private function env(string $key, string $default = ''): string
    {
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return (string) $val;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string) $_ENV[$key];
        }
        return $default;
    }

    private function resolveAppUrl(): string
    {
        $configured = rtrim($this->env('APP_URL', ''), '/');
        if ($configured !== '') {
            return $configured;
        }

        if (!empty($_SERVER['HTTP_HOST'])) {
            $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off';
            return ($isHttps ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];
        }

        return 'http://localhost:8080';
    }

    /**
     * Gửi email chứa liên kết đặt lại mật khẩu.
     */
    public function sendPasswordResetEmail(
        string $email,
        string $resetToken
    ): bool {
        $mail = new PHPMailer(true);

        try {
            $smtpHost = $this->env('SMTP_HOST', 'smtp.gmail.com');
            $smtpPort = (int) $this->env('SMTP_PORT', '587');
            $smtpUser = trim($this->env('SMTP_USERNAME', ''));
            // Mật khẩu ứng dụng Google hiển thị dạng "abcd efgh ijkl mnop": bỏ khoảng trắng.
            $smtpPassword = preg_replace('/\s+/', '', $this->env('SMTP_PASSWORD', ''));
            $smtpSecure = strtolower(trim($this->env('SMTP_SECURE', '')));
            $fromEmail = trim($this->env('SMTP_FROM_EMAIL', ''));
            $fromName = $this->env('SMTP_FROM_NAME', 'FitZone');
            $appUrl = $this->resolveAppUrl();

            $resetUrl = $appUrl
                . '/frontend/pages/auth/reset-password.php?token='
                . urlencode($resetToken);

            $mail->isSMTP();
            $mail->Host = $smtpHost;
            $mail->Port = $smtpPort;
            $mail->Timeout = 15;
            $mail->CharSet = 'UTF-8';

            // Mã hóa kết nối: ssl/smtps (cổng 465), tls/starttls (cổng 587), none (Mailpit).
            if ($smtpSecure === '') {
                $smtpSecure = $smtpPort === 465 ? 'ssl' : ($smtpPort === 587 ? 'tls' : 'none');
            }
            if ($smtpSecure === 'ssl' || $smtpSecure === 'smtps') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($smtpSecure === 'none') {
                $mail->SMTPSecure = '';
                $mail->SMTPAutoTLS = false;
            } else {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }

            if ($smtpUser !== '' && $smtpPassword !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = $smtpUser;
                $mail->Password = $smtpPassword;
            } else {
                $mail->SMTPAuth = false;
                if ($smtpSecure === 'none') {
                    $mail->SMTPAutoTLS = false;
                }
                if ($smtpHost !== 'mailpit' && $smtpHost !== 'localhost' && $smtpHost !== '127.0.0.1') {
                    error_log('SMTP chưa cấu hình SMTP_USERNAME/SMTP_PASSWORD cho máy chủ ' . $smtpHost . '. Hãy tạo file .env từ .env.example.');
                }
            }

            // Gmail và đa số nhà cung cấp yêu cầu địa chỉ gửi trùng tài khoản đăng nhập.
            if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
                $fromEmail = filter_var($smtpUser, FILTER_VALIDATE_EMAIL)
                    ? $smtpUser
                    : 'no-reply@fitzone.local';
            }

            $mail->setFrom($fromEmail, $fromName);
            $mail->addAddress($email);

            $mail->isHTML(true);
            $mail->Subject = 'FitZone - Đặt lại mật khẩu';

            $safeUrl = htmlspecialchars(
                $resetUrl,
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            );

            $mail->Body = '
                <div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px;">
                    <h2 style="color:#0f172a;margin-top:0;">Khôi phục mật khẩu FitZone</h2>
                    <p style="color:#334155;">Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản FitZone của bạn.</p>
                    <p style="margin:24px 0;">
                        <a href="' . $safeUrl . '" style="display:inline-block;padding:12px 22px;background:#16a34a;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:700;">
                            Nhấn vào đây để đặt lại mật khẩu
                        </a>
                    </p>
                    <p style="color:#475569;font-size:13px;">Liên kết chỉ sử dụng được một lần và có hiệu lực trong <strong>15 phút</strong>.</p>
                    <p style="color:#64748b;font-size:13px;">Nếu bạn không thực hiện yêu cầu này, hãy bỏ qua email này.</p>
                </div>
            ';

            $mail->AltBody =
                "Khôi phục mật khẩu FitZone\n\n"
                . "Mở liên kết sau để đặt lại mật khẩu (chỉ dùng 1 lần, hiệu lực 15 phút):\n"
                . $resetUrl
                . "\n\nNếu bạn không yêu cầu, hãy bỏ qua email này.";

            $mail->send();

            return true;

        } catch (Exception $e) {
            // Không ghi token hoặc URL chứa token vào log.
            error_log('Password reset email delivery failed: ' . $mail->ErrorInfo);

            return false;
        }
    }
}
