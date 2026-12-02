# FitZone

## Chạy local bằng Docker

Mở Docker Desktop ở chế độ Linux containers. Từ thư mục dự án, chạy:

```sh
docker compose up -d --build
```

Mở [trang đăng nhập FitZone](http://localhost:8080/). Docker tự tạo database `fitness_center` và chạy `database/schema.sql` rồi `database/seed.sql` lần đầu khi volume còn trống.

Tài khoản demo gồm `member1@fitness.local`, `pt1@fitness.local`, `staff1@fitness.local` và `admin@fitness.local`. Mật khẩu chung là `Fitness@123`.

Để kiểm tra quên mật khẩu, gửi yêu cầu từ trang đăng nhập bằng email của một tài khoản thử nghiệm. Mở [hộp thư Mailpit](http://localhost:8025/), chọn thư đặt lại mật khẩu của tài khoản đó và mở liên kết trong vòng 15 phút. Nếu chạy thêm một project Compose, có thể đặt `FITZONE_MAILPIT_PORT` để mở hộp thư ở cổng riêng.

Sau khi sửa PHP hoặc CSS, chạy lại `docker compose up -d --build`. Nếu cổng `8080` đang bận, đặt biến môi trường `FITZONE_PORT` rồi chạy lại lệnh. Để kiểm tra trạng thái hoặc log, dùng `docker compose ps` và `docker compose logs web db`.

Dùng `docker compose down` để dừng. Dữ liệu được giữ trong volume `db_data`. Chỉnh file SQL chỉ ảnh hưởng đến lần khởi tạo volume mới.

Service `booking-worker` kiểm tra lượt giữ chỗ hết hạn và lịch không còn hợp lệ do vô hiệu hóa tài khoản, lưu trữ hồ sơ PT hoặc hủy Membership mỗi 30 giây. Khi chạy PHP ngoài Docker, có thể lên lịch chạy `php backend/jobs/expire-booking-holds.php` với cùng biến môi trường kết nối DB của ứng dụng.

### Cập nhật database Docker đã có dữ liệu

Chạy từ thư mục dự án sau khi pull bản mới. Lệnh nâng cấp cập nhật cấu trúc trên volume MariaDB hiện có và có thể chạy lại.

```sh
docker compose up -d --build
docker compose exec -T web php backend/jobs/upgrade-local-database.php
```


## Dữ liệu demo FitZone 2026 (01/06–31/12)

Sau khi tạo database bằng `database/schema.sql` và nạp `database/seed.sql`, chạy thêm `database/seed_2026.sql` để tạo ba PT bổ sung, các Member mẫu ở trạng thái có gói/chờ thanh toán/hết hạn/chưa có gói, lịch PT phủ bảy tháng và lịch sử buổi tập tập trung trong tháng 07–08/2026. Tất cả tài khoản mẫu dùng mật khẩu `Fitness@123`.

Nếu database đã được tạo trước khi bổ sung trường hồ sơ PT, chạy một lần `database/migrations/2026_12_pt_profile_fields.sql` trước khi cập nhật hồ sơ PT. Quy ước trường hồ sơ được ghi tại `docs/PROFILE_FIELDS.md`.
