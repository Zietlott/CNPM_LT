# Listing 6.2 — Test double PDO trong UT-01

Dòng `29 minutes` đưa 09:00–09:29 vào `BookingService::createBooking`. `arrangeBooking(false)` tạo `BookingUnitPdo`. Đây là test double viết tay, vừa trả dữ liệu cho truy vấn vừa kiểm tra tương tác SQL, tham số và transaction.

Ca 29 phút yêu cầu `INVALID_BOOKING_DURATION` (422), không có Booking ID, `begin → rollback`, không còn kỳ vọng SQL chưa dùng và 0 thao tác ghi nghiệp vụ trong `$db->writes`. Bộ đếm này theo dõi `INSERT/UPDATE/DELETE` qua `prepare/execute`. Tác vụ bảo trì hold đi qua `exec` của PDO giả và được theo dõi riêng.

[Listing](listing_6_2_mocking.php) · [Phương thức gốc](../../../tests/test_booking_unit.php#L139-L166) · [BookingUnitPdo](../../../tests/test_booking_unit.php#L40-L115) · [Arrange](../../../tests/test_booking_unit.php#L311-L332).
