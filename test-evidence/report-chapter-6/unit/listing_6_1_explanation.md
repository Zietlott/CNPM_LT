# Listing 6.1 — Arrange, Act, Assert trong UT-02

- **Arrange** cố định thời gian còn lại 86.399, 86.400 hoặc 86.401 giây rồi thiết lập kỳ vọng cho PDO giả.
- **Act** gọi `BookingService::createBooking` qua `attempt` để thu ID hoặc lỗi.
- **Assert** so sánh mã lỗi, ID, transaction, số câu lệnh ghi và kỳ vọng SQL còn lại.

Mốc 86.399 giây bị từ chối với `BOOKING_SLOT_UNAVAILABLE` (409). Mốc 86.400 và 86.401 giây được chấp nhận. Đoạn trích dùng để trình bày. Chạy file gốc để thực thi phương thức cùng các helper.

[Listing](listing_6_1_aaa.php) · [Phương thức gốc, dòng 168–189](../../../tests/test_booking_unit.php#L168-L189).
