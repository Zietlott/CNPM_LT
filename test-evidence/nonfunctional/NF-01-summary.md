# NF-01 — Thời gian phản hồi HTTP

**Pass trong phạm vi đo.** Báo cáo Word *Fitness Center Membership & PT Booking App*, mục 2.4, quy định **NFR-P01 ≤ 2 giây** cho đăng nhập, xem Membership và xem PT. **NFR-P02 ≤ 3 giây** cho Booking. Đối chiếu cả **giá trị lớn nhất** của các lượt đo hợp lệ vì đặc tả nêu thời gian tối đa. P95 dùng để mô tả phân bố độ trễ.

## Bộ số liệu chính dùng cho Hình 6.7

Docker ngày 06/12/2026, PHP **8.3.37**, MariaDB **11.4.13**, Docker Engine **29.2.1**, Compose CLI **v5.1.0**, máy **Intel Core i5-13420H**. Ứng dụng PHP chạy trên 10 tiến trình máy chủ HTTP trong container tạm. Máy khách cURL dùng PHP XAMPP 8.2.12 trên Windows. Phép đo gửi từng yêu cầu tuần tự tới một tiến trình, qua cổng loopback. Điều kiện đo là local, HTTP, tải nhẹ, sử dụng PHP built-in server của image. [Dữ liệu thô Docker](docker/NF-01-raw.csv) · [Thông số phiên chạy Docker](docker/run-observations.json)

| Thao tác | Lượt đo hợp lệ | Trung bình (ms) | P95 (ms) | Min (ms) | Max (ms) | Ngưỡng (ms) | Kết quả |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| Đăng nhập | 20 | 85,422 | 123,264 | 60,106 | 124,958 | 2.000 | Pass |
| Danh sách gói hội viên | 20 | 23,365 | 52,622 | 8,999 | 128,648 | 2.000 | Pass |
| Danh sách PT | 20 | 19,547 | 35,965 | 11,525 | 44,960 | 2.000 | Pass |
| Tạo Booking PT | 20 | 27,441 | 44,842 | 14,939 | 50,441 | 3.000 | Pass |

## Endpoint và cách đo

| Thao tác | Endpoint, dữ liệu và xác thực | Phản hồi tính vào mẫu |
| --- | --- | --- |
| Đăng nhập | `POST /frontend/pages/auth/login.php`. Form URL-encoded gồm `email`, `password`, `csrf_token`. Phiên lấy từ lượt GET form cùng client. | HTTP 302 chuyển đến dashboard Member. |
| Danh sách gói | `GET /backend/api/membership/plans.php`. GET công khai, không có body. | HTTP 200, JSON thành công, đủ 3 Plan fixture. |
| Danh sách PT | `GET /backend/api/trainer/trainers.php`. GET công khai, không có body. | HTTP 200, JSON thành công, đủ 2 PT fixture. |
| Tạo Booking | `POST /backend/api/booking/create.php`. Cookie Member, header `X-CSRF-Token`; JSON gồm `schedule_id`, `startAt`, `endAt`, `note`. Mỗi lượt dùng Member và slot riêng có Membership hiệu lực. | HTTP 201, mã Booking hợp lệ, `awaitingpayment`. |

- Trước lúc đo mỗi môi trường có 33 tài khoản, 3 Plan, 30 Membership, 2 hồ sơ PT, 29 Schedule, 0 Booking và 0 Payment. Nạp schema thật và thêm fixture dành riêng cho lượt thử.
- Mỗi thao tác có 3 lượt làm nóng tách riêng và 20 lượt đo hợp lệ. Mỗi runtime ghi 92 request gồm 12 warm-up và 80 phép đo, toàn bộ đúng tiêu chí nghiệp vụ.
- Thời gian tính bằng `CURLINFO_TOTAL_TIME_T` của từng yêu cầu, đơn vị ms. Lượt GET lấy CSRF và lượt đăng nhập chuẩn bị cho phép đo Booking nằm ngoài mẫu. P95 là mẫu thứ `ceil(0,95 × n)` theo thứ tự tăng dần. Với 20 mẫu, đó là mẫu thứ 19.
- Kết luận theo tiêu chí thời gian của bốn thao tác trong kịch bản này. Tải kéo dài, Apache/HTTPS và quy mô dữ liệu vận hành nằm ngoài lượt đo.

## Lượt đối chiếu XAMPP

PHP **8.2.12** và MariaDB **10.4.32**, cũng dùng MariaDB test riêng. Kết quả của cả bốn thao tác đều thấp hơn ngưỡng tương ứng. [Dữ liệu thô XAMPP](NF-01-raw.csv) · [Thông số phiên chạy XAMPP](run-observations.json)

| Thao tác | Lượt đo hợp lệ | Trung bình (ms) | P95 (ms) | Min (ms) | Max (ms) |
| --- | ---: | ---: | ---: | ---: | ---: |
| Đăng nhập | 20 | 138,314 | 211,566 | 85,421 | 230,686 |
| Danh sách gói hội viên | 20 | 34,416 | 53,455 | 17,259 | 60,101 |
| Danh sách PT | 20 | 32,751 | 47,975 | 17,317 | 51,890 |
| Tạo Booking PT | 20 | 46,944 | 85,660 | 19,608 | 88,831 |
