# Hình 6.4 — Luồng SYS-03 và SYS-04

Cả ba dòng ghi nhận **cùng Booking fixture #16** trong lượt 07/12/2026.

| Bước | HTTP | Booking | Payment |
| --- | ---: | --- | --- |
| SYS-03, hội viên giữ chỗ | 201 | AwaitingPayment | Pending |
| SYS-04, hội viên thanh toán demo | 200 | Pending | Success |
| SYS-04, PT xác nhận | 200 | Confirmed | Success |

Đọc trạng thái bằng SQL sau mỗi thao tác. Hình 6.4 thể hiện luồng API và SQL. Bộ Chrome `SYS-04-UI` cũng Pass trong lượt chạy nhưng dùng Booking fixture riêng, do đó không ghép ảnh UI vào luồng #16.

[Hình](../final-evidence/hinh_6_4_booking_flow.png) · [Các dòng CH6-SYS-TRACE](run/regression-log.txt#L114-L126) · [Mã ca](../../../tests/test_pcl_system_integration.php#L463-L492).
