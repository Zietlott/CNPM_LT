# Kết quả kiểm thử đơn vị và hộp trắng — mục 6.3.1

Ngày chạy **06/12/2026** trên Windows. Bản ghi nguyên văn của các lượt chạy và mã thoát nằm trong [unit-results.txt](unit-results.txt).

## Xác nhận sửa UT-03

Hai bản PHP nhận cùng giá trị binary64 `92592.5849999999918509…` sau khi ép đơn giá `123456.78` sang `float`, nhân `45` rồi chia `60`. Mốc chính xác theo thập phân là `92592.585`. PHP 8.2.12 trả `92592.59`. PHP 8.5.10 trả `92592.58`, kể cả khi chỉ định tường minh `PHP_ROUND_HALF_UP`. PHP 8.4 đã thay cơ chế làm tròn trung gian và so sánh giá trị gần mốc. MariaDB với đầu vào `DECIMAL` trả `92592.59`. Phép tính cũ trên giao diện cũng có sai lệch, ví dụ `0.18` VND/giờ trong `45` phút cho `0.13` thay vì `0.14`. [Phép đo thực tế](unit-results-after-ut03.txt) · [PHP 8.4 UPGRADING](https://github.com/php/php-src/blob/PHP-8.4/UPGRADING#L3387-L3420)

FitZone hiển thị VND và lưu `hourly_rate`, `fee_snapshot`, `payments.amount` theo `DECIMAL(12,2)`. Phần tài liệu trong repository ghi độ chính xác hai chữ số nhưng chưa ghi riêng cách xử lý điểm giữa. Báo cáo Word đang bị tiến trình khác khóa đọc. Quy tắc dùng để sửa là half-up hai chữ số, theo kỳ vọng UT-03 và kết quả thực tế của câu SQL ghi phí. [Schema](../../database/schema.sql#L190-L233) · [Quy ước dự án](../../docs/CODING_CONVENTION.md#L30)

Phần báo giá PHP và màn hình thông tin buổi tập đọc đơn giá theo đơn vị `0,01 VND`. Số đơn vị phí là phần nguyên của `(đơn giá × số phút + 30) / 60`. Cộng `30` thực hiện half-up cho số tiền không âm. Chỉ đổi về đơn vị VND sau khi đã làm tròn. Với cùng đơn giá, các khoản thông thường giữ kết quả theo công thức tỷ lệ thời lượng. Bộ hồi quy bao phủ các giá trị sát điểm giữa, giá không khai báo và mức `9.999.999.999,99 VND`, giới hạn dương của `DECIMAL(12,2)`. [Báo giá PHP](../../backend/services/BookingService.php#L151-L164) · [Báo giá giao diện](../../frontend/assets/js/member-calendar.js#L24-L29) · [Dữ liệu các ca](../../tests/fixtures/booking_fees.json)

MariaDB vẫn ghi `fee_snapshot` bằng biểu thức `DECIMAL` hiện có. Payment lấy đúng snapshot trong cùng giao dịch tạo Booking. Các số tiền đã lưu giữ nguyên. Test SQL nạp schema vào hai instance tạm riêng và kiểm tra cả trường hợp thay đơn giá sau khi tạo snapshot. [Ghi phí](../../backend/services/BookingService.php#L603-L626) · [Tạo Payment](../../backend/services/BookingService.php#L854-L861) · [Test SQL](../../tests/test_booking_sql.php#L72-L127)

| Bộ test | Trước sửa | Sau sửa |
| --- | --- | --- |
| Booking PHP 8.5.10 | 23 Pass, 1 Fail, 101 assertions | **33/33 Pass, 120 assertions, 5 phương thức** |
| Booking PHP XAMPP 8.2.12 | 24/24 Pass, 102 assertions | **33/33 Pass, 120 assertions, 5 phương thức** |
| UT-03 trên từng bản PHP | 4 ca gồm báo giá và kiểm tra câu lệnh lưu phí | **13/13 Pass, 30 assertions** trên mỗi bản PHP |
| SQL PHP 8.2.12 + MariaDB 10.4.32 | 7/7 assertions Pass | **19/19 assertions Pass**, gồm 12 ca đối chiếu phí mới |
| SQL PHP 8.5.10 + MariaDB 10.4.32 | Not Run | **19/19 assertions Pass** khi nạp `pdo_mysql` riêng cho tiến trình test |
| Báo giá từ JavaScript | Tái hiện `0.18 × 45 / 60` bằng biểu thức cũ | **12/12 Pass, 24 assertions** trên Node.js 24.21.0 với DOM/API giả lập |
| ST-05.2 trên PHP 8.5.10 | 28/28 Pass | **28/28 Pass, 28 kiểm tra tổng hợp** |
| PHP 8.3 Docker | Not Run | **Not Run**, Docker Engine chưa kết nối được |

**Minh chứng Chương 6.** Giữ ảnh Fail từ [log gốc](unit-results.txt#L79) cạnh ảnh Pass của ca `123456.78 × 45 / 60` trong [log sau sửa](unit-results-after-ut03.txt). Dùng kết quả trước–sau ở trên để bổ sung Bảng 6.6. Đoạn SQL-03 có cùng một hàng hiển thị phí dự kiến, `fee_snapshot` và Payment `92592.59`, phù hợp làm minh chứng đối chiếu tích hợp. Kết quả đủ để tiếp tục PCL và kiểm thử tích hợp trên môi trường tách biệt, với PHP 8.3 Docker vẫn ghi Not Run. [Tổng hợp CSV](unit-summary.csv)

## Kết quả ban đầu trước khi sửa UT-03

## Môi trường và phạm vi

| Môi trường | Xác minh thực tế | Phạm vi |
| --- | --- | --- |
| PHP CLI 8.5.10 | Có `PDO` và `mbstring`. `PDO::getAvailableDrivers()` trả về mảng rỗng. | Chạy 5 phương thức test Booking và 28 ca hồi quy phân quyền bằng PDO giả. |
| PHP CLI XAMPP 8.2.12 | Có `pdo_mysql`. | Chạy lại 5 phương thức test Booking và chạy kiểm thử tích hợp SQL. |
| MariaDB 10.4.32 | Instance tạm có thư mục dữ liệu riêng, cổng loopback riêng và schema nạp từ `database/schema.sql`. | Chạy SQL của `BookingService` với fixture tối thiểu. Đã dừng instance và dọn thư mục tạm. |
| Docker Engine | Không kết nối được qua named pipe `dockerDesktopLinuxEngine`. | Runtime Docker chưa xác minh. Các lượt chạy trong bảng dùng PHP CLI hoặc MariaDB XAMPP tách biệt. |
| Composer 2.11.1 | `composer.json` chỉ khai báo PHPMailer. Chưa có PHPUnit của dự án. | Dùng script PHP CLI theo cấu trúc hiện có. [Composer](../../composer.json) |

Chạy `php -l` trên 25 script trong `tests/` và `BookingService.php`, tổng cộng **26/26 file qua kiểm tra cú pháp**. Kết quả này độc lập với kết quả kiểm thử nghiệp vụ bên dưới.

## Bảng 6.6 — Kết quả thực thi

| Mã | Nội dung | PHP 8.5.10 | PHP XAMPP 8.2.12 |
| --- | --- | --- | --- |
| UT-01 | Thời lượng 29, 30, 180, 181 phút, sai bước và giờ bắt đầu lệch mốc | 6/6 Pass, 30 assertions | 6/6 Pass, 30 assertions |
| UT-02 | Trước giờ tập 86.399, 86.400 và 86.401 giây | 3/3 Pass, 15 assertions | 3/3 Pass, 15 assertions |
| UT-03 | Phí dự kiến và câu SQL lưu `fee_snapshot`/Payment | 3/4 Pass, 1 Fail, 11 assertions | 4/4 Pass, 12 assertions |
| UT-04 | Cấu hình 15 phút trong SQL, điều kiện hết hạn và từ chối thanh toán khi giữ chỗ không còn hiệu lực | 2/2 Pass, 9 assertions | 2/2 Pass, 9 assertions |
| UT-05 | Cho phép hoặc từ chối hủy theo trạng thái và theo biên 24 giờ | 9/9 Pass, 36 assertions | 9/9 Pass, 36 assertions |
| **Tổng Booking** | **5 test methods, 24 ca mỗi lượt** | **23 Pass, 1 Fail, 101 assertions** | **24 Pass, 0 Fail, 102 assertions** |
| ST-05.2 | Bảy nhóm tài khoản × bốn thao tác danh mục gói | **28/28 Pass, 28 kiểm tra tổng hợp** | Not Run trên runtime này |
| SQL-01 | MariaDB ghi đúng phí và Payment, giữ snapshot khi đổi đơn giá PT | Not Run trên runtime này | **3/3 assertions Pass** trên MariaDB tách biệt |
| SQL-02 | MariaDB hết hạn chính xác ở 900 giây và từ chối thanh toán sau hạn | Not Run trên runtime này | **4/4 assertions Pass** trên MariaDB tách biệt |

Mỗi kiểm tra tổng hợp ST-05.2 đối chiếu quyết định cho phép và thao tác thực tế ghi nhận ở PDO giả. Hai nhóm SQL-01 và SQL-02 là kiểm thử tích hợp, được tính lượt riêng. Với UT-03 trên PHP 8.5.10, một assertion thất bại làm dừng ca hiện tại, nên tổng còn 101 assertions đã thực thi. [Test Booking](../../tests/test_booking_unit.php) · [Hồi quy phân quyền](../../tests/test_membership_plan_permissions.php) · [Kiểm thử SQL](../../tests/test_booking_sql.php)

## Phát hiện khi chạy

UT-03 xác nhận khác biệt phí dự kiến với đơn giá `123456.78` và thời lượng `45 phút`. Giá trị trước khi làm tròn là `92592.585`. `getAvailableSlots()` trên PHP 8.5.10 trả `92592.58`. Cùng test trên PHP 8.2.12 trả `92592.59`, và MariaDB lưu `fee_snapshot` cùng số tiền Payment là `92592.59`. Giữ kỳ vọng và kết quả Fail trong log. Đã bổ sung đồng hồ tiêm được vào `BookingService` để cố định thời điểm kiểm thử. Khi ứng dụng khởi tạo service bình thường, đồng hồ vẫn gọi `time()`. [Phí dự kiến](../../backend/services/BookingService.php#L159) · [Câu SQL lưu phí](../../backend/services/BookingService.php#L607) · [Khởi tạo đồng hồ](../../backend/services/BookingService.php#L31)

## Kiểm tra 22 script cũ

Các script sau đều đã qua `php -l`. Trạng thái chạy nghiệp vụ của cả 22 script là **Not Run** trong đợt kiểm thử đơn vị này. Chúng cần dữ liệu MariaDB phù hợp, kể cả `test_roles.php` vì `isLoggedIn()` xác minh tài khoản từ bảng `users`. Những script gọi constructor Service/Controller mà không truyền PDO cũng lấy kết nối từ cấu hình ứng dụng. [Xác minh session](../../backend/helpers/auth.php#L219) · [Kết nối ứng dụng](../../backend/config/database.php)

| Nhóm | Script | Phụ thuộc khi thực thi |
| --- | --- | --- |
| Auth và phiên đăng nhập (5) | `test_auth_controller.php`, `test_login.php`, `test_register.php`, `test_roles.php`, `test_session.php` | Tài khoản, đăng nhập, đăng ký hoặc xác minh phiên qua truy vấn. |
| Admin và hội viên (8) | `test_admin_controller.php`, `test_admin_member_detail.php`, `test_admin_member_status.php`, `test_admin_members.php`, `test_admin_update_member.php`, `test_member_detail.php`, `test_member_status.php`, `test_update_member.php` | Danh sách, bản ghi hội viên, cập nhật và ràng buộc nghiệp vụ. |
| Membership (6) | `test_current_membership.php`, `test_membership_controller.php`, `test_membership_controller_register.php`, `test_membership_history.php`, `test_membership_plans.php`, `test_register_membership.php` | Gói mẫu, tài khoản, dữ liệu hiệu lực và giao dịch. |
| Booking (3) | `test_booking_concurrency.php`, `test_booking_service.php`, `test_booking_workflows.php` | Khung giờ, gói, Booking và Payment. Ca đồng thời còn tạo tiến trình PHP con. |

## Đưa minh chứng vào báo cáo

| Mục | Chèn ở đâu | Nội dung |
| --- | --- | --- |
| Listing 6.1 | Sau phần mô tả Arrange–Act–Assert trong mục 6.3.1 | Chép đoạn UT-02 trong [unit-aaa-example.md](unit-aaa-example.md). |
| Listing 6.2 | Sau phần mô tả cách cô lập PDO | Chép ca UT-01 từ chối 29 phút trong [unit-mocking-example.md](unit-mocking-example.md). |
| Hình 6.2 | Sau hai listing và trước bảng kết quả, theo số hình của đề cương hiện tại | Chụp cửa sổ chạy thực tế, ưu tiên thấy phiên bản PHP, dòng Fail của UT-03 và tổng kết Booking. Có thể hiển thị thêm kết quả XAMPP ở khung liền kề. |
| Bảng 6.6 | Ngay dưới hình kết quả | Dùng bảng trên hoặc [unit-summary.csv](unit-summary.csv). Giữ hai cột runtime và ghi riêng số asserts tích hợp SQL. |

### Chụp lại kết quả trên Windows

Trong PowerShell mở tại thư mục gốc FitZone, chạy lần lượt hai script sau. Dòng kết quả phụ thuộc phiên bản PHP hiện hành, nên chụp kèm `php -v`.

```powershell
php -v
php tests/test_membership_plan_permissions.php
php tests/test_booking_unit.php
```

Nếu có XAMPP tại đường dẫn đã kiểm thử, mở một khung PowerShell khác để đối chiếu.

```powershell
& 'C:\xampp\php\php.exe' -v
& 'C:\xampp\php\php.exe' tests/test_booking_unit.php
```

Nhấn **Win + Shift + S**. Nếu một ảnh không chứa được cả dòng UT-03 và tổng kết, mở [unit-results.txt](unit-results.txt) bằng VS Code, tìm `FAIL UT-03` và chia cửa sổ để khung còn lại hiển thị `Booking unit summary`. Chú thích đề xuất **Hình 6.2. Kết quả chạy kiểm thử đơn vị Booking trên PHP CLI.** Nếu tài liệu đang dùng số này cho hình khác, cập nhật số qua chức năng Caption của Word.

### Chạy lại phần SQL nếu cần

Dùng PHP XAMPP có `pdo_mysql` và MariaDB tạm hoàn toàn mới. Script SQL đòi file `connection.json` chứa `Port` và `Password` trong thư mục `%TEMP%\fitzone-unit-<32 ký tự hex>`. Nó đối chiếu `@@datadir` với thư mục con `data`, yêu cầu chưa có schema `fitness_center` và dùng cổng cao trên loopback. Lệnh tạo instance tạm dưới đây dùng thư mục mới, mật khẩu ngẫu nhiên và bỏ qua các file cấu hình MariaDB đang dùng.

```powershell
$fitzoneTemp = Join-Path ([IO.Path]::GetTempPath()) ('fitzone-unit-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $fitzoneTemp | Out-Null
$fitzonePort = Get-Random -Minimum 49152 -Maximum 65000
$fitzonePassword = [guid]::NewGuid().ToString('N')
$fitzoneData = Join-Path $fitzoneTemp 'data'
$fitzoneDescriptor = Join-Path $fitzoneTemp 'connection.json'
& 'C:\xampp\mysql\bin\mysql_install_db.exe' "--datadir=$fitzoneData" "--port=$fitzonePort" "--password=$fitzonePassword"
if ($LASTEXITCODE -ne 0) { throw 'Không khởi tạo được database test.' }
$fitzoneServer = Start-Process -FilePath 'C:\xampp\mysql\bin\mysqld.exe' -ArgumentList @(
    '--no-defaults', '--basedir=C:\xampp\mysql', ('--datadir="' + $fitzoneData + '"'),
    '--bind-address=127.0.0.1', "--port=$fitzonePort",
    '--innodb-use-native-aio=0', '--innodb-buffer-pool-load-at-startup=0'
) -WindowStyle Hidden -PassThru
@{ Port = $fitzonePort; Password = $fitzonePassword } | ConvertTo-Json |
    Set-Content -LiteralPath $fitzoneDescriptor -Encoding ASCII
```

Khi tiến trình test đã chạy, thực thi kiểm thử và dừng đúng instance bằng cổng cùng mật khẩu vừa tạo.

```powershell
& 'C:\xampp\php\php.exe' tests/test_booking_sql.php $fitzoneDescriptor
$fitzoneSqlExit = $LASTEXITCODE
$env:MYSQL_PWD = $fitzonePassword
try {
    & 'C:\xampp\mysql\bin\mysqladmin.exe' --no-defaults --protocol=TCP --host=127.0.0.1 "--port=$fitzonePort" --user=root shutdown
} finally {
    Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
}
"SQL test exit: $fitzoneSqlExit"
```

Sau khi tiến trình `$fitzoneServer` dừng, có thể xóa chính thư mục tạm `$fitzoneTemp` đã tạo cho lượt thử. Lượt tiếp theo dùng thư mục mới vì test chỉ nạp schema vào MariaDB trống.

Để lặp lại lượt SQL trên PHP CLI 8.5.10, khởi tạo một instance mới và nạp driver chỉ cho lệnh test. Thư mục `ext` phải có `php_pdo_mysql.dll` cùng bản PHP.

```powershell
$fitzoneCli = (Get-Command php).Source
$fitzoneExtensions = Join-Path (Split-Path -Parent $fitzoneCli) 'ext'
& $fitzoneCli -d "extension_dir=$fitzoneExtensions" -d extension=pdo_mysql tests/test_booking_sql.php $fitzoneDescriptor
```
