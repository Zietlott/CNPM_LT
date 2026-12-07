# Bảng 6.12 — Kiểm thử tích hợp

Sáu ca INT-01 đến INT-06. Bảy ca Integration bổ sung được giữ trong CSV gốc.

| Mã | Thành phần tích hợp | Expected | Actual | Trạng thái | Minh chứng |
| --- | --- | --- | --- | --- | --- |
| INT-01 | membership/current.php + memberships/payments/history · Đối chiếu gói kích hoạt qua luồng SYS-02 và lịch sử trạng thái | Gói Active; một Failed, một Success; lịch sử kích hoạt | API gói hiện tại đồng nhất với Membership, hai Payment và lịch sử trạng thái. | Pass | [Log dòng 154](../blackbox-system/run/regression-log.txt#L154) |
| INT-02 | booking/create.php + booking/pay-demo.php + schedules · Giữ chỗ trên cùng ca PT, một lượt trùng bị chặn và một lượt liền kề được phép | 201 / 409 / 201; ca vẫn Open, Payment thành công khớp Booking | Booking trùng bị chặn, hai buổi không chồng lấn cùng Schedule; Payment khớp snapshot. | Pass | [Log dòng 161](../blackbox-system/run/regression-log.txt#L161) |
| INT-03 | backend/jobs/expire-booking-holds.php · Worker xử lý hold hết hạn và cho dùng lại khung giờ | AwaitingPayment/Pending → Expired/Failed; chạy lại giữ đúng trạng thái | Worker CLI thật chuyển Expired/Failed, lần chạy lại ổn định; tạo giữ chỗ mới được. | Pass | [Log dòng 169](../blackbox-system/run/regression-log.txt#L169) |
| INT-04 | booking/change-requests.php + booking/change-request-action.php · Đổi lịch cùng kỳ, kiểm tra cặp giờ và liên kết gói sau khi duyệt | Pending giữ lịch cũ; Approved đổi sang khung mới trong cùng kỳ, giữ nguyên phí | Duyệt đổi lịch cùng kỳ giữ nguyên membership_id, phí và Payment. Giờ cũ được giải phóng, giờ mới được giữ. | Pass | [Log dòng 178](../blackbox-system/run/regression-log.txt#L178) |
| INT-05 | booking/trainer-action.php + pt_earnings · Gửi lại thao tác hoàn thành buổi đã ghi Earnings | 409 BOOKING_STATE_INVALID; vẫn đúng một Earnings khớp fee_snapshot | Hoàn thành lặp bị từ chối; còn một Earnings bằng phí snapshot. | Pass | [Log dòng 187](../blackbox-system/run/regression-log.txt#L187) |
| INT-06 | booking/create.php + trigger lỗi kiểm soát · Gây lỗi khi tạo Payment sau INSERT Booking, hậu kiểm tồn dư | HTTP 500; Booking/Payment/Audit đều 0; thử lại thành công sau gỡ lỗi thử | HTTP 500 khi Payment bị chặn; SQL không còn Booking, Payment hay Audit dở dang; thử lại 201. | Pass | [Log dòng 192](../blackbox-system/run/regression-log.txt#L192) |

[CSV gốc](../blackbox-system/run/regression-results.csv) · [Minh chứng INT-06](rollback-evidence.md).
