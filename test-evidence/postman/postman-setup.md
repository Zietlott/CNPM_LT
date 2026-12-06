# Kiểm thử FitZone bằng Postman

[OpenAPI 3.0.3](fitzone-openapi.yaml) có **49 endpoint JSON và 4 đường dẫn form xác thực**, gồm **72 cặp HTTP method + URL**. Hai file `common.php` là helper được include. Bảng [ánh xạ ca kiểm thử](postman-test-mapping.csv) ghi kỳ vọng và điều kiện chuẩn bị. Các mã `AUTH-01`–`AUTH-03` và `AUTHZ-01`–`AUTHZ-06` chưa có định nghĩa gốc trong nguồn đã đối chiếu, nên các hàng đó là đề xuất. Nếu Postman AI đã định nghĩa ca, đối chiếu tên và mục tiêu từng mã trước khi dùng. Sáu mã BK/PM lấy từ bộ PCL của repository. [Danh mục PCL](../pcl/test-cases.csv) · [Kịch bản hệ thống](../system/system-test-results.csv)

## 1. Import và chọn địa chỉ

1. Mở Postman Desktop, chọn **Import**, rồi chọn `fitzone-openapi.yaml`.
2. Chọn **Postman Collection** hoặc **OpenAPI 3.0 Specification with a Postman Collection** nếu muốn giữ cả đặc tả. Nếu đã import vào **Spec Hub**, chọn **Generate collection**.
3. Dùng collection vừa sinh. Để giữ collection **FitZone API Testing** do Postman AI đã tạo, đặt tên bản import là **FitZone API Testing — OpenAPI** rồi sao chép các folder cần dùng sang collection cũ.
4. Chọn Environment **FitZone Local Test**, thêm biến `base_url` và dùng URL dạng `{{base_url}}/backend/api/...` hoặc `{{base_url}}/frontend/pages/...`. Nếu Postman sinh URL dùng `{{baseUrl}}`, đặt biến môi trường cùng tên bằng giá trị của `base_url` hoặc đổi URL sang dùng `{{base_url}}`. Giữ URL không có dấu `/` ở cuối. [Import OpenAPI trong Postman](https://learning.postman.com/docs/design-apis/specifications/import-a-specification)

| Máy chủ | base_url | Điều kiện |
| --- | --- | --- |
| Docker Compose mặc định | `http://localhost:8080` | Dùng cổng thật của project nếu `FITZONE_PORT` thay đổi. |
| XAMPP | `http://localhost/CNPM_LT` | Apache cổng 80 và dự án ở `C:\xampp\htdocs\CNPM_LT`. Điều chỉnh nếu Apache dùng cổng hoặc VirtualHost khác. |
| Docker test độc lập | `http://localhost:<cổng-test>` | Dùng cho thao tác ghi, ca đăng nhập và GET có thể dọn dữ liệu hết hạn. Xác minh theo mục 2. |

## 2. Xác minh database trước khi gửi

PHP lấy `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` và `DB_PASS` từ môi trường của PHP đang phục vụ web. Mặc định ngoài Docker là `127.0.0.1:3306/fitness_center`. Docker Compose dùng `db:3306/fitness_center` trong network của project. Tên `fitness_center` có thể giống ở hai instance. Đối chiếu **project, cổng web, hostname SQL và volume/datadir**. [Kết nối PDO](../../backend/config/database.php) · [Docker Compose](../../compose.yaml)

Với Docker, chọn tên project test riêng. Dùng `docker compose ls -a` và `docker volume ls` để kiểm tra tên và volume hiện có. Nếu chưa có project test, có thể dựng project mới từ repo trong một cửa sổ PowerShell riêng. Chọn hai cổng còn trống. Ví dụ:

```powershell
$fitzonePostmanProject = 'fitzone-postman-test'
$env:FITZONE_PORT = '8082'
$env:FITZONE_MAILPIT_PORT = '8027'
$env:APP_URL = 'http://localhost:8082'
$env:SMTP_HOST = 'mailpit'
$env:SMTP_PORT = '1025'
$env:SMTP_SECURE = ''
$env:SMTP_USERNAME = ''
$env:SMTP_PASSWORD = ''
$env:SMTP_FROM_EMAIL = 'no-reply@fitzone.local'
docker compose --env-file .env.example -p $fitzonePostmanProject up -d --build db mailpit web
```

Lệnh trên dành cho **project test mới**. Compose nạp [schema](../../database/schema.sql) và [seed](../../database/seed.sql) khi volume DB trống. SMTP trỏ vào Mailpit của project test. Muốn kiểm tra worker hết hạn hoặc hoàn tiền tự động, chạy service `booking-worker` của cùng project sau khi xác minh database.

Các lệnh dưới chỉ đọc. Câu SQL chạy qua chính cấu hình PDO của service web:

```powershell
docker compose -p $fitzonePostmanProject port web 80
$dbContainer = docker compose -p $fitzonePostmanProject ps -q db
docker inspect --format '{{.Config.Hostname}} {{range .Mounts}}{{.Name}} {{.Destination}};{{end}}' $dbContainer

@'
<?php
require '/var/www/html/backend/config/database.php';
$sql = 'SELECT DATABASE() AS db_name, @@hostname AS db_host, @@port AS db_port, @@datadir AS data_dir';
echo json_encode(getDBConnection()->query($sql)->fetch(), JSON_UNESCAPED_SLASHES), PHP_EOL;
'@ | docker compose -p $fitzonePostmanProject exec -T web php
```

Chỉ chạy bộ test ghi khi URL Postman trỏ đúng **cổng web vừa xem**, `db_host` khớp hostname của container DB test và mount `/var/lib/mysql` là volume riêng của project test. Chuỗi `data_dir` có thể giống nhau ở hai container. Với XAMPP, xác minh biến môi trường của **Apache/PHP đang chạy**, rồi đối chiếu `SELECT DATABASE(), @@hostname, @@port, @@datadir;` với instance MariaDB test. PHP CLI có thể dùng bộ biến khác Apache. Khi chưa xác minh được, dùng các GET công khai ở mục 6.

## 3. Đăng nhập, cookie và CSRF

FitZone dùng cookie session `fitzone_fitness_center`, `HttpOnly`, `Path=/`, `SameSite=Lax` và `Secure` khi chạy HTTPS. `fitzone_remember` dùng khi bật ghi nhớ. Tắt **Ghi nhớ đăng nhập** trong các ca phân quyền. Để dùng cookie jar, đặt **Authorization → No Auth** và bỏ header `Cookie` do import tạo nếu có. Kiểm tra **Cookies** theo host để thấy cookie được cấp. [Helper xác thực](../../backend/helpers/auth.php) · [Cookie manager của Postman](https://learning.postman.com/docs/use/send-requests/response-data/cookies/)

1. Gửi **GET** `{{base_url}}/frontend/pages/auth/login.php` với phiên khách. Trong response HTML, tìm giá trị input `name="csrf_token"`. Lưu làm biến cục bộ `csrf_token`. Postman giữ cookie từ `Set-Cookie`.
2. Gửi **POST** cùng URL, cùng cookie jar. Trong **Body → x-www-form-urlencoded**, đặt `email={{login_email}}`, `password={{login_password}}`, `csrf_token={{csrf_token}}`. Bỏ `remember`. Tắt **Settings → Automatically follow redirects** ở request này để thấy status **302** và `Location`. Sai thông tin có thể trả **200 HTML** kèm thông báo từ chối. Xác nhận phiên bằng **GET** `{{base_url}}/backend/api/profile/me.php`.
3. PHP đổi session ID và xóa token cũ khi đăng nhập thành công. Gửi **GET** đến trang tương ứng bên dưới với cookie mới. Lấy input `csrf_token` trong form đăng xuất ở sidebar và cập nhật biến. Phiên buộc đổi mật khẩu tạm đọc `data-csrf` trên form đổi mật khẩu rồi dùng `POST /backend/api/profile/change-password.php`. Sau đó lấy token lại từ trang nghiệp vụ.
4. Với API ghi JSON cần CSRF, đặt **Header** `X-CSRF-Token: {{csrf_token}}` và chọn **Body → raw → JSON**. Các form login/register/logout gửi `csrf_token` trong body form. Hai API quên/đặt lại mật khẩu nhận JSON công khai; API đặt lại dùng token từ email test. [Form login](../../frontend/pages/auth/login.php) · [Form đổi mật khẩu tạm](../../frontend/pages/auth/change-password.php) · [Sidebar](../../frontend/layouts/sidebar.php) · [Client JSON](../../frontend/assets/js/api-client.js)

| Vai trò | GET lấy token sau login |
| --- | --- |
| Member | `/frontend/pages/member/dashboard.php` |
| PT | `/frontend/pages/trainer/pt-bookings.php` |
| Staff, Admin | `/frontend/pages/admin/bookings.php` |
| Tài khoản buộc đổi mật khẩu tạm | `/frontend/pages/auth/change-password.php`, lấy `data-csrf` |

Mẫu **Scripts → Post-response** cho request GET trang có input CSRF. Khi đọc form đổi mật khẩu tạm, thay biểu thức lấy input bằng `/data-csrf\s*=\s*["']([a-f0-9]{64})["']/i`.

```javascript
const html = pm.response.text();
const match = html.match(/name=["']csrf_token["']\s+value=["']([a-f0-9]{64})["']/i);
pm.environment.unset("csrf_token");
pm.test("Có CSRF của đúng trang và phiên", function () {
    pm.response.to.have.status(200);
    pm.expect(match, "Không tìm thấy input csrf_token").to.not.be.null;
});
if (match) pm.environment.set("csrf_token", match[1]);
```

Lưu giá trị mật khẩu, cookie và CSRF ở biến **local** của môi trường test. Che các giá trị đó khi chụp hoặc xuất minh chứng. Chỉ dùng thông tin đăng nhập fixture do nhóm giữ riêng.

## 4. Giữ phiên Member, PT, Staff và Admin riêng

Cookie jar dùng theo **host**, khác tên Environment hoặc cổng có thể vẫn dùng chung cookie. Cách dễ đối chiếu là chạy từng vai trò. Khi chuyển vai trò, đăng xuất hoặc xóa `fitzone_fitness_center` và `fitzone_remember` của host test, xóa biến `csrf_token`, rồi GET và POST login lại. Xác nhận `data.role` và `data.member_id` từ `GET profile/me.php` trước khi chạy folder kế tiếp.

Nếu cần giữ sẵn nhiều phiên trên cùng host, tạo từng phiên bằng cookie jar, xác nhận tài khoản, rồi lưu cặp **cookie session và CSRF sau đăng nhập** vào các biến local riêng. Giữa các lần tạo phiên, xóa cookie trong jar để GET login nhận session mới; thao tác **logout** sẽ hủy phiên cần giữ. Với request dùng lại phiên, bật **Settings → Disable cookie jar** và thêm thủ công `Cookie: fitzone_fitness_center={{member_session}}` cùng `X-CSRF-Token: {{member_csrf}}` cho thao tác ghi. Thay biến bằng cặp cùng vai trò hoặc cùng Member A/B. Gửi thử `GET profile/me.php` để xác nhận đúng phiên trước khi chạy ca. Ca khách bỏ hẳn header Cookie thủ công. [Cookie manager của Postman](https://learning.postman.com/docs/use/send-requests/response-data/cookies/)

## 5. Chạy ca bằng Collection Runner

1. Chia folder theo vai trò hoặc kịch bản. Chọn Environment **FitZone Local Test** và kiểm tra URL đã xác minh. Chạy bằng **Run → Functional → Local**, ban đầu **1 iteration**. Nếu dùng jar, cho Runner dùng cookie đã lưu và giữ các request xác thực ở đầu folder. Bật lưu cookie sau lượt chạy nếu muốn tiếp tục bằng **Send**. [Collection Runner của Postman](https://learning.postman.com/docs/tests-and-scripts/running-collections/intro-to-collection-runs/configure-collection-run)
2. Chạy chuỗi **BK-N01 hoặc BK-B03 → PM-N01 → PM-A02** với cùng Booking. Lấy `data.booking_id` từ response 201, điền vào biến `booking_id`, rồi gửi `succeed=true` dưới dạng boolean JSON. Với **BK-A02**, giữ chỗ bằng Member A, chuyển sang đúng phiên Member B và gửi cùng ca, ngày và giờ khi hold của A còn hạn.
3. Kiểm tra HTTP, `success` và `errorCode` khi trường này có mặt. Ví dụ **PM-A02** cần 409 với `success=false` và `errorCode=BOOKING_PAYMENT_UNAVAILABLE`. Đối chiếu Booking/Payment trong DB test theo đúng `booking_id` của lượt thử để kiểm tra ghi lặp hoặc ghi dở dang.
4. **BK-B02** trong repo dùng đồng hồ Service cố định ở **86.399 giây**. Trong Postman, chọn một slot hợp lệ còn rõ ràng dưới 24 giờ và kiểm tra thông báo phải đặt trước ít nhất 24 giờ cùng `BOOKING_SLOT_UNAVAILABLE`. Ghi đây là biến thể HTTP. Minh chứng chính xác mốc **86.399 giây** lấy từ bài test Service. [Script kiểm thử gốc](../../tests/test_pcl_system_integration.php)
5. Ghi kết quả thật từ Runner và SQL vào báo cáo sau khi chạy. OpenAPI và CSV này ghi contract và kết quả mong đợi.

## 6. Tài khoản, dữ liệu và phạm vi chỉ đọc

Repository có dữ liệu mẫu cho **Member, PT, Staff, Admin** trong [database/seed.sql](../../database/seed.sql). Chuẩn bị trên DB test: một tài khoản Locked cho AUTH-03 nếu chốt kịch bản đề xuất, Staff thiếu `BOOKING_VIEW`/`BOOKING_MANAGE` và Staff chỉ có `BOOKING_VIEW`. Staff phải đổi mật khẩu tạm nếu được yêu cầu trước khi chạy ca quyền. Booking cần hai Member có gói Active, các ca PT Open cho 30 và 45 phút, một ca còn dưới 24 giờ và một Booking AwaitingPayment có Payment Pending còn hạn cho PM-N01. [Hướng dẫn dữ liệu demo trong README](../../README.md)

| Có thể thử chỉ đọc | Phải dùng database test riêng |
| --- | --- |
| GET công khai tới `membership/plans.php`, `trainer/trainers.php` không query và `trainer/trainer-detail.php?id=...`. GET `profile/me.php` với phiên khách. | AUTH-01 đến AUTH-03, vì POST login có thể ghi hoặc xóa bộ đếm đăng nhập; ghi nhớ có thể ghi phiên. |
| Với **phiên đã xác minh** và không có remember cookie, các GET trong AUTHZ-01 đến AUTHZ-06 theo bảng CSV. GET `notification/list.php` và `payment/history.php` cũng truy vấn theo tài khoản. | BK-N01, BK-B02, BK-B03, BK-A02, PM-N01, PM-A02. Cả các POST kỳ vọng bị từ chối đều dùng fixture tách riêng vì endpoint có thể ghi hoặc dọn hết hạn. |
| GET `booking/availability.php` **không query**, lấy danh sách PT có lịch mở cho Member đăng nhập. | GET `booking/availability.php` **có query**, `booking/calendar.php`, `booking/mine.php`, `membership/current.php` và `membership/history.php` có nhánh cập nhật dữ liệu hết hạn. Dùng DB test cho ca cấp/thu hồi quyền, khóa tài khoản và luồng email. |

Tạo phiên dùng cho các GET có xác thực trên **DB test**. Khi thấy `403 PASSWORD_CHANGE_REQUIRED`, xử lý đổi mật khẩu tạm trước khi dùng response làm minh chứng phân quyền.

## 7. Phạm vi đã xác minh

Đã validate OpenAPI bằng Swagger Parser, kiểm tra đủ 49 đường dẫn API PHP khớp source, và chuyển thử tài liệu thành collection 72 request bằng trình chuyển đổi OpenAPI của Postman. Các nhánh role, CSRF, query, body và response dựa trên route, Controller, Service và caller frontend. Việc validate và chuyển đổi chạy cục bộ, không gửi request tới FitZone.
