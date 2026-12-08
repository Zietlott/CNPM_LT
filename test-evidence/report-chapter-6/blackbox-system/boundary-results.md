# Hình 6.3 — Kiểm thử giá trị biên

| Mã | Input thật | Expected | Actual | Trạng thái |
| --- | --- | --- | --- | --- |
| BK-B01 | 86.400 giây trước giờ tập, đúng 24:00:00 | Tạo Booking và Payment | Booking AwaitingPayment, Payment Pending | Pass |
| BK-B02 | 86.399 giây trước giờ tập, 23:59:59 | Từ chối, 0 Booking | BOOKING_SLOT_UNAVAILABLE, SQL đếm 0 Booking | Pass |
| BK-B03 | 30 phút | HTTP 201, thời lượng 30 phút | HTTP 201, SQL 30 phút, Booking AwaitingPayment và Payment Pending | Pass |
| BK-B04 | 180 phút | HTTP 201, thời lượng 180 phút | HTTP 201, SQL 180 phút, Booking AwaitingPayment và Payment Pending | Pass |

BK-B01/B02 dùng đồng hồ cố định tiêm vào BookingService chạy với MariaDB tạm. BK-B02 là **một giây dưới biên**, giá trị chính xác là 23 giờ 59 phút **59 giây**. BK-B03/B04 gửi API và đối chiếu SQL. Hình 6.3 chụp trực tiếp phần tương ứng của log thực thi.

[Hình](../final-evidence/hinh_6_3_booking_boundaries.png) · [Log các ca biên](run/regression-log.txt#L11-L30) · [Định nghĩa test](../../../tests/test_pcl_system_integration.php#L309-L339).
