# Listing 6.1 — Kiểm thử biên 24 giờ theo AAA

Đoạn dưới trích ca tham số hóa UT-02. Mỗi lượt thử chạy `BookingService::createBooking()` thật với một thời điểm cố định, khung giờ hợp lệ và phản hồi PDO đã sắp xếp theo đúng trình tự truy vấn. [Mã UT-02](../../tests/test_booking_unit.php) · [Nhánh kiểm tra 24 giờ](../../backend/services/BookingService.php#L901)

```php
foreach ([86399, 86400, 86401] as $seconds) {
    $this->runCase('UT-02', "$seconds seconds before start", function () use ($seconds): void {
        // Arrange
        $allowed = $seconds >= 86400;
        [$service, $db] = $this->arrangeBooking($allowed, $seconds);

        // Act
        [$bookingId, $error] = $this->attempt(
            fn () => $service->createBooking(7, 9, '', self::START, self::DAY . 'T09:30')
        );

        // Assert
        $this->same($allowed ? null : ['BOOKING_SLOT_UNAVAILABLE', 409], $error);
        $this->same($allowed ? 41 : null, $bookingId);
        $this->same($allowed ? ['begin', 'commit'] : ['begin', 'rollback'], $db->transactions);
        $this->same($allowed ? 3 : 0, count($db->writes));
        $this->same([], $db->remainingStatements());
    });
}
```

**Đoạn đặt dưới Listing 6.1.** Ca UT-02 kiểm tra ba điểm quanh mốc 24 giờ. Ở 86.399 giây, service trả lỗi `BOOKING_SLOT_UNAVAILABLE` và rollback giao dịch. Ở đúng 86.400 và ở 86.401 giây, service chấp nhận khung giờ và commit giao dịch trên PDO giả. Cả ba ca thực thi thành công trên hai phiên bản PHP kiểm thử, với 15 assertions mỗi lượt. [Log](unit-results.txt)
