# NF-03 — Một hội viên đặt hai PT trùng giờ

**Pass trên Docker và XAMPP.** Dùng hai phiên đăng nhập độc lập của Member fixture #64 để hai luồng không phải chờ cùng một khóa phiên PHP. Hai request đi tới hai tiến trình HTTP thật, đặt hai PT #1 và #2 từ **09:00 đến 09:45 ngày 10/01/2027 giờ Việt Nam**. Hai tiến trình Docker bắt đầu cách nhau **0.183 ms**. [Phản hồi và truy vấn Docker](docker/run-observations.json)

| Runtime | Schedule #33, PT #1 | Schedule #34, PT #2 | SQL hậu kiểm |
| --- | --- | --- | --- |
| Docker PHP 8.3.37 | 409 `BOOKING_SLOT_UNAVAILABLE` | 201 · Booking #27 giữ chỗ | Booking #27 `AwaitingPayment` ở ca #34. Payment #27 `Pending`, số tiền `92592.59`. |
| XAMPP PHP 8.2.12 | 201 · Booking #27 giữ chỗ | 409 `BOOKING_SLOT_UNAVAILABLE` | Booking #27 `AwaitingPayment` ở ca #33. Payment #27 `Pending`, số tiền `92592.59`. |

SQL lọc theo Member #64 và hai Schedule #33/#34: đúng một Booking và đúng một Payment liên kết, cùng số tiền với snapshot. Kết quả cả hai runtime có 0 HTTP 5xx, 0 deadlock và 0 timeout. [Phản hồi và truy vấn XAMPP](run-observations.json)
