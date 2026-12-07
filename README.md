# FitZone

## Chạy local bằng Docker

Mở Docker Desktop ở chế độ Linux containers. Từ thư mục dự án, chạy:

```sh
docker compose up -d --build
```

Mở [trang đăng nhập FitZone](http://localhost:8080/). Docker tạo cấu trúc database `fitness_center` từ `database/schema.sql` và nạp toàn bộ dữ liệu demo từ `database/seed.sql` khi volume còn trống.

Tài khoản demo gồm `member1@fitness.local`, `pt1@fitness.local`, `staff1@fitness.local` và `admin@fitness.local`. Mật khẩu chung là `Fitness@123`.

Để kiểm tra quên mật khẩu, gửi yêu cầu từ trang đăng nhập bằng email của một tài khoản thử nghiệm. Mở [hộp thư Mailpit](http://localhost:8025/), chọn thư đặt lại mật khẩu của tài khoản đó và mở liên kết trong vòng 15 phút. Nếu chạy thêm một project Compose, có thể đặt `FITZONE_MAILPIT_PORT` để mở hộp thư ở cổng riêng.

### Gửi email đặt lại mật khẩu qua SMTP thật

Sao chép `.env.example` thành `.env` ở thư mục dự án. Nếu dùng Gmail, bật xác minh hai bước, tạo [mật khẩu ứng dụng Google](https://support.google.com/mail/answer/185833), rồi bỏ dấu `#` ở các dòng SMTP mẫu. Điền Gmail gửi thư vào `SMTP_USERNAME` và `SMTP_FROM_EMAIL`, điền mật khẩu ứng dụng vào `SMTP_PASSWORD`. Với nhà cung cấp khác, dùng thông số SMTP và địa chỉ gửi do nhà cung cấp cấp. Giữ `.env` trên máy chạy ứng dụng.

```sh
docker compose up -d web
```

Chọn **Quên mật khẩu** và nhập email thật đã đăng ký tài khoản FitZone để kiểm tra thư. Nếu người nhận mở link từ máy khác, đặt `APP_URL` là địa chỉ FitZone mà máy đó truy cập được. Nếu đang chạy bằng tên project Compose riêng, dùng lại cùng tùy chọn `-p`.

Sau khi sửa PHP hoặc CSS, chạy lại `docker compose up -d --build`. Nếu cổng `8080` đang bận, đặt biến môi trường `FITZONE_PORT` rồi chạy lại lệnh. Để kiểm tra trạng thái hoặc log, dùng `docker compose ps` và `docker compose logs web db`.

Dùng `docker compose down` để dừng. Dữ liệu được giữ trong volume `db_data`. Chỉnh file SQL chỉ ảnh hưởng đến lần khởi tạo volume mới.

Service `booking-worker` kiểm tra lượt giữ chỗ hết hạn và lịch không còn hợp lệ do vô hiệu hóa tài khoản, lưu trữ hồ sơ PT hoặc hủy Membership mỗi 30 giây. Khi chạy PHP ngoài Docker, có thể lên lịch chạy `php backend/jobs/expire-booking-holds.php` với cùng biến môi trường kết nối DB của ứng dụng.

### Cập nhật database Docker đã có dữ liệu

Chạy từ thư mục dự án sau khi pull bản mới. Lệnh nâng cấp cập nhật cấu trúc trên volume MariaDB hiện có, gồm các trường hồ sơ Admin và Staff, và có thể chạy lại.

```sh
docker compose up -d --build
docker compose exec -T web php backend/jobs/upgrade-local-database.php
```

Lệnh nâng cấp giữ dữ liệu hiện tại và bổ sung các cấu trúc còn thiếu, gồm hồ sơ PT, cờ đổi mật khẩu tạm và bảng theo dõi đăng nhập sai. Nếu dùng MariaDB local ngoài Docker, chạy `php backend/jobs/upgrade-local-database.php` với `APP_ENV=local` và các biến kết nối `DB_*` của ứng dụng.

### Sao lưu tự động

Docker Compose sao lưu MariaDB khi khởi động dịch vụ `backup`, sau đó chạy mỗi 24 giờ. File SQL nằm trong volume riêng `db_backups` và các bản cũ được dọn theo thời hạn lưu mặc định 14 ngày. Có thể thay đổi lịch bằng `FITZONE_BACKUP_INTERVAL_SECONDS` và `FITZONE_BACKUP_RETENTION_DAYS` trong `.env`.

```powershell
docker compose logs backup
docker compose run --rm backup --once
docker compose exec -T backup ls -l /backups
```

Để lấy một bản sao ra máy, dùng `docker compose cp backup:/backups/<tên-file>.sql .`. Để thử khôi phục, tạo database MariaDB trống rồi nhập file bằng client MariaDB và kiểm tra các bảng cùng số bản ghi. Sao chép bản cần giữ ra khỏi volume trước khi xóa một project Docker.

### Chạy HTTPS

Chuẩn bị chứng chỉ cho tên miền sử dụng và lưu chứng chỉ tại `.fitzone-tls/cert.pem`, khóa riêng tại `.fitzone-tls/key.pem`. Có thể đặt thư mục khác qua `FITZONE_TLS_DIR`. Khi kiểm thử trên máy cá nhân, dùng chứng chỉ localhost từ một CA thử nghiệm mà máy đã tin cậy.

```powershell
docker compose -f compose.yaml -f compose.https.yaml up -d --build
```

Mở `https://localhost:8443/`. Cấu hình này công bố cổng HTTPS cho web và đặt URL trong thư đặt lại mật khẩu tương ứng. Dùng `FITZONE_HTTPS_PORT` để đổi cổng hoặc `FITZONE_HTTPS_APP_URL` khi địa chỉ người dùng truy cập khác với địa chỉ localhost.

Tài liệu [đối chiếu nghiệp vụ FitZone](docs/REPORT_ALIGNMENT.md) ghi các quy tắc đã xác minh trong mã nguồn và kết quả hồi quy.

Xem [đặc tả OpenAPI của FitZone](docs/fitzone-openapi.yaml) để tra cứu endpoint, dữ liệu yêu cầu và phản hồi, quyền truy cập, session và CSRF.

Xem [chỉ mục minh chứng kiểm thử](test-evidence/report-chapter-6/summary/test-evidence-index.md) để tra cứu ca kiểm thử và dữ liệu gốc.

## Dữ liệu demo FitZone 2026 (01/06–31/12)

`database/seed.sql` nạp tài khoản, gói hội viên, lịch làm việc và dữ liệu đặt lịch demo từ 01/06 đến 31/12/2026. Các buổi đã qua có lịch sử thanh toán, hoàn tiền hoặc thu nhập PT theo trạng thái. Các buổi tương lai ở trạng thái chờ xác nhận hoặc đã xác nhận. Có thể dùng `member.mai@fitness.local` để xem lịch qua các tháng. Tất cả tài khoản mẫu dùng mật khẩu `Fitness@123`.

Với volume dev đã có tài khoản và gói mẫu, chạy lệnh nâng cấp ở trên rồi nạp lại `seed.sql` khi cần bổ sung dữ liệu demo 2026. Script chỉ chạy phần khởi tạo tài khoản và gói nền trên database trống. Dữ liệu 2026 được đối chiếu với bản ghi hiện có để tránh tạo trùng.

```sh
docker compose exec -T db sh -c 'MYSQL_PWD=$MARIADB_PASSWORD mariadb --default-character-set=utf8mb4 --user=$MARIADB_USER $MARIADB_DATABASE < /docker-entrypoint-initdb.d/02-seed.sql'
```
