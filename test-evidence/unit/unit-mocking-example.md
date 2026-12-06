# Listing 6.2 — Kiểm tra các thao tác ghi khi thời lượng bị từ chối

| Thành phần | Nội dung |
| --- | --- |
| Đối tượng được mock | `BookingUnitPdo` và `BookingUnitStatement` thay thế kết nối và câu lệnh PDO. Chúng trả dữ liệu đã sắp xếp sẵn và ghi lại lệnh được thực thi. |
| Phụ thuộc được cô lập | MariaDB và thời gian hệ thống. Service nhận PDO giả cùng một đồng hồ cố định. |
| Điều kiện thiết lập | Hội viên và PT hoạt động, khung làm việc rộng hơn khoảng đặt, giờ bắt đầu hợp lệ và thời lượng 29 phút. |
| Assertion | Mã `INVALID_BOOKING_DURATION`, HTTP 422 trong `BookingException`, không trả mã Booking, rollback, không có lệnh ghi của lượt đặt và đã tiêu thụ đủ câu lệnh dự kiến. |
| Phạm vi đơn vị | `BookingService::createBooking()` và `validateDuration()` là mã ứng dụng thực thi thật. PDO giả chỉ điều khiển dữ liệu đầu vào và quan sát tương tác với tầng lưu trữ. |

Đoạn sau triển khai trường hợp 29 phút trong UT-01. [Mã UT-01](../../tests/test_booking_unit.php) · [Nhánh kiểm tra thời lượng](../../backend/services/BookingService.php#L2132)

```php
// Arrange — tương ứng dòng fixture ['09:00', '09:29', false].
[$service, $db] = $this->arrangeBooking(false);

// Act
[$bookingId, $error] = $this->attempt(
    fn () => $service->createBooking(7, 9, '', self::DAY . 'T09:00', self::DAY . 'T09:29')
);

// Assert
$this->same(['INVALID_BOOKING_DURATION', 422], $error);
$this->same(null, $bookingId);
$this->same(['begin', 'rollback'], $db->transactions);
$this->same(0, count($db->writes));
$this->same([], $db->remainingStatements());
```

**Đoạn đặt dưới Listing 6.2.** Mock xác minh service từ chối yêu cầu đặt 29 phút trước khi phát sinh lệnh ghi Booking, Payment hoặc Audit Log cho lượt đặt. `createBooking()` vẫn gọi quét giữ chỗ hết hạn trước khi xác thực dữ liệu. Mock ghi lệnh bảo trì `expireHolds()` vào danh sách riêng, nên assertion số lệnh ghi bằng 0 áp dụng cho thao tác trong giao dịch đặt lịch. Ca 29 phút đạt cả 5 assertions trên hai phiên bản PHP. [Log](unit-results.txt)
