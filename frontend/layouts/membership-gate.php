<?php
/**
 * SHARED MEMBERSHIP GATE COMPONENT
 * Kiểm tra gói hội viên hiệu lực của Member trước khi truy cập Chọn PT (calendar/session) hoặc Lịch tập của tôi.
 */

require_once __DIR__ . '/../../backend/services/MembershipService.php';

$memberId = (int) ($_SESSION['member_id'] ?? 0);
$hasActiveMembership = false;

if ($memberId > 0) {
    try {
        $membershipService = new MembershipService();
        $hasActiveMembership = $membershipService->getCurrentMembership($memberId) !== null;
    } catch (Throwable $e) {
        $hasActiveMembership = false;
    }
}

if (!function_exists('renderMembershipGateCard')) {
    function renderMembershipGateCard(string $contextTitle = 'Tính năng yêu cầu gói hội viên'): void
    {
        ?>
        <section class="fz-card" style="padding:2.5rem 1.75rem; text-align:center; max-width:640px; margin:1.5rem auto; border-radius:16px; border:1px solid #e2e8f0; background:#ffffff;" aria-labelledby="membershipGateTitle">
            <div style="width:64px; height:64px; margin:0 auto 1rem; border-radius:16px; background:#dcfce7; color:#16a34a; display:flex; align-items:center; justify-content:center; font-size:1.85rem;" aria-hidden="true">
                🎟️
            </div>
            <span style="display:inline-block; padding:4px 12px; border-radius:999px; background:#fef3c7; color:#92400e; font-size:0.78rem; font-weight:700; margin-bottom:0.75rem;">
                CHƯA CÓ GÓI HỘI VIÊN HIỆU LỰC
            </span>
            <h2 id="membershipGateTitle" style="font-size:1.45rem; font-weight:800; color:#0f172a; margin:0 0 0.65rem;">
                <?= htmlspecialchars($contextTitle, ENT_QUOTES, 'UTF-8') ?>
            </h2>
            <p style="color:#475569; font-size:0.95rem; line-height:1.6; max-width:500px; margin:0 auto 1.5rem;">
                Tài khoản của bạn hiện chưa có gói hội viên FitZone đang hoạt động. Vui lòng chọn và kích hoạt một gói tập phù hợp để mở khóa chức năng đặt lịch với Huấn luyện viên cá nhân (PT) và theo dõi lịch tập của bạn.
            </p>
            <div style="display:flex; justify-content:center; gap:0.75rem; flex-wrap:wrap;">
                <a href="../member/membership.php" class="fz-btn fz-btn--primary">
                    Chọn gói tập <span aria-hidden="true">→</span>
                </a>
                <a href="../member/my-membership.php" class="fz-btn fz-btn--secondary">
                    Gói của tôi
                </a>
                <a href="../trainer/trainer.php" class="fz-btn fz-btn--secondary">
                    Xem danh sách PT
                </a>
            </div>
        </section>
        <?php
    }
}
