# NF-02 — 10 hội viên cạnh tranh một khung giờ PT

**Pass cả 3 đợt trên Docker và cả 3 đợt trên XAMPP.** Mỗi đợt có 10 tài khoản Membership Active, 10 phiên riêng và một ca PT mới. Các yêu cầu thật được gửi từ cURL multi tới 10 tiến trình PHP đã xác minh qua PID. Độ lệch bắt đầu là hiệu thời điểm sớm nhất và muộn nhất mà PHP ghi cho các yêu cầu trong cùng đợt. [CSV Docker](docker/NF-02-concurrency.csv) · [CSV XAMPP](NF-02-concurrency.csv)

## Kết quả Docker

| Đợt | Request | Tiến trình | Lệch bắt đầu (ms) | HTTP 201 | HTTP 409 | HTTP 5xx | Deadlock | Timeout | Kết quả |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| 1 | 10 | 10 | 2.052 | 1 | 9 | 0 | 0 | 0 | Pass |
| 2 | 10 | 10 | 0.296 | 1 | 9 | 0 | 0 | 0 | Pass |
| 3 | 10 | 10 | 2.504 | 1 | 9 | 0 | 0 | 0 | Pass |

HTTP 409 đều có mã `BOOKING_SLOT_UNAVAILABLE`. Kiểm tra log PHP cho mã MariaDB 1213 và 1205, đồng thời đọc `SHOW ENGINE INNODB STATUS`. Trong các đợt này ghi nhận 0 deadlock, 0 timeout, 0 lỗi khác và 0 đợt có dữ liệu sai.

## SQL hậu kiểm

| Đợt | Member fixture | PT | Schedule | Ngày tập VN | Booking còn lại | Payment liên kết |
| --- | --- | ---: | ---: | --- | --- | --- |
| 1 | 34–43 | 1 | 30 | 07/01/2027 | #24 · AwaitingPayment | #24 · Pending · `92592.59` |
| 2 | 44–53 | 1 | 31 | 08/01/2027 | #25 · AwaitingPayment | #25 · Pending · `92592.59` |
| 3 | 54–63 | 1 | 32 | 09/01/2027 | #26 · AwaitingPayment | #26 · Pending · `92592.59` |

Mỗi hàng là **toàn bộ kết quả SQL** trong phạm vi fixture của đợt. Khung giờ là 09:00–09:45 theo giờ Việt Nam, tương ứng 02:00–02:45 UTC trong DB. Số tiền Payment bằng `fee_snapshot`. Không còn Booking hoặc Payment dở dang của 9 request bị từ chối ở bất kỳ đợt nào.

```sql
SELECT id, member_id, pt_id, schedule_id, status, fee_snapshot, start_at, end_at
FROM bookings
WHERE member_id IN (<các ID fixture của đợt>) OR schedule_id = <ID ca của đợt>
ORDER BY id;

SELECT id, member_id, booking_id, status, amount
FROM payments
WHERE member_id IN (<các ID fixture của đợt>)
ORDER BY id;
```

Ở XAMPP, độ lệch bắt đầu ba đợt là 7.688, 17.140, 23.904 ms. Kết quả mỗi đợt cũng là 1 HTTP 201, 9 HTTP 409, 1 Booking và 1 Payment. Các instance thử nghiệm đã được dọn. File log dạng văn bản giữ lại kết quả thực để chụp hình. [Log HTTP và SQL đã lược thông tin xác thực](NF-02-responses.log) · [Đối chiếu JSON Docker](docker/run-observations.json) · [Đối chiếu JSON XAMPP](run-observations.json)
