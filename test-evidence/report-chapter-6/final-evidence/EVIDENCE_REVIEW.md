# Kiểm chứng minh chứng Chương 6 FitZone

## Phạm vi và môi trường

Đối chiếu ngày **08/12/2026** theo UTC+07, trên mã nguồn tại commit `46682cd8869f4643aa48f48c92dd40a43c6ad1f4`. [Chỉ mục minh chứng](../summary/test-evidence-index.md) nêu phạm vi kiểm thử và vị trí các log gốc. Bảng bên dưới xác định các script tạo kết quả cho từng nhóm ảnh.

| Thành phần | Xác minh |
| --- | --- |
| PHP CLI trong XAMPP | `C:\xampp\php\php.exe` trả phiên bản **8.2.12**, có `curl` và `pdo_mysql`. |
| PHP CLI trên PATH | `php.exe` trả phiên bản **8.5.10**. Đường dẫn thực thi đầy đủ và lệnh chính xác nằm ở đầu các log CLI mới. |
| MariaDB | **10.4.32-MariaDB**, xác minh từ executable XAMPP và từ chính instance mới trong `run-observations.json`. |
| HTTP | Runner khởi động 10 tiến trình PHP built-in server trên các cổng loopback riêng. Apache XAMPP 2.4.58 có cài đặt. HTTP của lượt thử đi qua PHP built-in server. |
| Docker | Docker Compose v5.1.0. CLI không kết nối được Docker Engine lúc kiểm tra. Lượt này thực hiện bằng XAMPP. |

Hai bộ test CLI chạy với PDO giả. Lượt NF mới chạy trên bản sao tạm của `backend`, `frontend`, `database` và `tests`. Runner khởi tạo MariaDB mới với thư mục dữ liệu và mật khẩu riêng, kiểm tra `@@datadir` và schema trống trước khi nạp schema/fixture. Instance nguồn `fitness_center@127.0.0.1:52359` và đích `fitness_center@127.0.0.1:54119` dùng hai thư mục dữ liệu tạm độc lập. Các server do runner tạo đã được dừng và thư mục dữ liệu đã được dọn sau khi chạy. Database demo không được dùng.

## Lượt chạy ngày 08/12 và nguồn log

Các mốc dưới đây là thời điểm từ log, theo UTC+07. Lệnh NFR được chạy trong bản sao tạm sau khi áp dụng riêng phần `tests/test_nonfunctional.php` của [diff quan sát đã lưu](../summary/observation-only.diff). Phần bổ sung gọi cùng phép thử `conflicts()` với hai hội viên và lưu kết quả hậu kiểm, giữ nguyên assertion nghiệp vụ.

| Ca | Script và lệnh thực thi | Bắt đầu và thời lượng | Kết quả lần chạy mới | Log gốc |
| --- | --- | --- | --- | --- |
| ST-05.2, hồi quy quyền danh mục gói | `php tests/test_membership_plan_permissions.php` trên PHP 8.5.10 | 09:01:33, 1.076 ms | 28 dòng `PASS`, mỗi dòng là một tổ hợp quyền và thao tác. Exit 0. Đây là kiểm thử hồi quy sau rà soát tĩnh. | [Log CLI](permission-regression.txt) |
| UT-01–UT-05, PHP 8.2.12 | `& 'C:\xampp\php\php.exe' tests/test_booking_unit.php` | 09:01:34, 390 ms | 5 phương thức, 33 ca, 120 assertions, 33 Pass, 0 Fail, exit 0. | [Log CLI PHP 8.2.12](booking-unit-php-8.2.12.txt) |
| UT-01–UT-05, PHP 8.5.10 | `php tests/test_booking_unit.php` | 09:01:35, 147 ms | 5 phương thức, 33 ca, 120 assertions, 33 Pass, 0 Fail, exit 0. Cùng 33 ca như PHP 8.2.12. | [Log CLI PHP 8.5.10](booking-unit-php-8.5.10.txt) |
| NF-01, NF-02 và NF-05 | `powershell.exe -NoProfile -ExecutionPolicy Bypass -File tests/run_pcl_system_integration.ps1 -Nonfunctional -SkipBrowser` gọi `tests/test_nonfunctional.php` bằng PHP 8.2.12 | 09:01:33, toàn lượt 32.017 ms | Runner exit 0. Cả bốn nhóm hiệu năng đủ 20 mẫu hợp lệ. Ba đợt NF-02 với 10 Member và phép thử bổ sung hai Member đạt. NF-05 báo `Pass`. | [Lệnh và stdout](nonfunctional-run/runner-output.txt) · [Kết quả có cấu trúc](nonfunctional-run/run-observations.json) |

### NF-02, tranh cùng khung giờ

[Script kiểm thử](../../../tests/test_nonfunctional.php) đăng nhập các Member qua các phiên riêng. `burst()` thêm các request vào cùng một nhóm PHP cURL multi rồi chạy đồng thời. Phép thử bổ sung tạo hai Member khác nhau và dùng chính một đối tượng slot cho cả hai request. Log có hai PID HTTP khác nhau và mốc bắt đầu từ từng worker. [Runner Windows](../../../tests/run_pcl_system_integration.ps1) · [Bổ sung gọi NF-02-PAIR trong bản sao](../summary/observation-only.diff)

| Lượt | Member, PT và slot | Kết quả HTTP và khóa | Hậu kiểm |
| --- | --- | --- | --- |
| 07/12 15:50:43, nguồn cho hình chính | Member `65` và `66`, PT `1`, Schedule `35`, `2027-01-12 02:00–02:45 UTC`. Hai worker, chênh lệch mốc bắt đầu khoảng 0,104 ms. | Một HTTP 201, một HTTP 409 `BOOKING_SLOT_UNAVAILABLE`. HTTP 5xx, cURL timeout, deadlock và lock timeout đều bằng 0 trong lượt này. | Một Booking `28` ở `AwaitingPayment` và một Payment `28` ở `Pending`, có `booking_id=28`. `fee_snapshot` và `amount` cùng `92592.59`. [JSON gốc](../nonfunctional/run/NF-02-two-members.json) |
| 08/12 09:01:42, lần chạy lại | Member `65` và `66`, PT `1`, Schedule `35`, `2027-01-13 02:00–02:45 UTC`. Hai worker, chênh lệch mốc bắt đầu khoảng 0,026 ms. | Một HTTP 201, một HTTP 409 `BOOKING_SLOT_UNAVAILABLE`. HTTP 5xx, cURL timeout, deadlock và lock timeout đều bằng 0 trong lượt này. | Một Booking `28` ở `AwaitingPayment` và một Payment `28` ở `Pending`, có `booking_id=28`; phí và số tiền đều `92592.59`. [JSON chạy lại](nonfunctional-run/NF-02-two-members.json) |

Phần hiển thị dữ liệu lấy từ JSON hậu kiểm do runner ghi sau các truy vấn `SELECT`. Đây là ảnh terminal đọc kết quả hậu kiểm của script. Ba đợt 10 Member được ghi riêng trong [CSV chạy lại](nonfunctional-run/NF-02-concurrency.csv). Các số đếm khóa mô tả lượt thử cụ thể.

### NF-01, hiệu năng phản hồi

Mỗi nhóm có 3 lượt làm nóng và 20 mẫu hợp lệ dùng tính thống kê, tổng cộng 80 mẫu đo trong mỗi lượt. Script đo thời gian HTTP bằng cURL theo ms, tính P95 theo nearest rank và đánh giá ngưỡng theo **Max**. Login đo request đăng nhập. Create Booking đo request tạo lịch sau khi phiên đã được thiết lập. Bảng dưới chép P95 và Max từ hai lượt riêng biệt.

| Thao tác | P95 / Max ngày 07/12 (ms) | P95 / Max ngày 08/12 (ms) | Ngưỡng Max (ms) |
| --- | ---: | ---: | ---: |
| Đăng nhập | 182.270 / 230.709 | 151.044 / 152.594 | 2.000 |
| Danh sách gói | 135.831 / 141.502 | 61.948 / 62.481 | 2.000 |
| Danh sách PT | 66.354 / 70.405 | 64.952 / 65.270 | 2.000 |
| Tạo Booking | 183.936 / 187.162 | 55.010 / 55.536 | 3.000 |

Các giá trị Max đều dưới ngưỡng ở cả hai lượt. Hình chính dùng số liệu 07/12 để khớp báo cáo. Nếu đưa hình 08/12 vào Word, ghi rõ đây là lần chạy lại hoặc cập nhật đồng bộ số liệu và ngày trong phần tương ứng. [Mẫu thô 07/12](../nonfunctional/run/NF-01-raw.csv) · [Mẫu thô 08/12](nonfunctional-run/NF-01-raw.csv) · [Output 07/12](../nonfunctional/run/runner-output.txt) · [Output 08/12](nonfunctional-run/runner-output.txt)

### NF-05, sao lưu và khôi phục

Trong `backup()` của runner PHP, nguồn được dump bằng `mysqldump --single-transaction --quick --skip-lock-tables --no-tablespaces`. Đích được xác minh là instance tạm riêng và không có schema trước khi import bằng `mysql.exe`. Cả hai lượt ghi `DUMP exit=0` và `RESTORE exit=0`. Đối chiếu khớp 28 bảng/view, 232 cột, 93 chỉ mục, 85 ràng buộc, 15 check constraints và 33 khóa ngoại. Số dòng và fingerprint SHA-256 của từng bảng/view khớp, số bản ghi mồ côi bằng 0 ở cả hai phía. **NFR-R06, sao lưu tự động lặp mỗi 24 giờ, chưa được kiểm thử.** [Log 07/12](../nonfunctional/run/NF-05-backup-restore.log) · [Log 08/12](nonfunctional-run/NF-05-backup-restore.log)

## INT-06, rollback khi tạo Payment thất bại

Ca INT-06 nằm trong [script hồi quy PCL/System/Integration](../../../tests/test_pcl_system_integration.php#L659). Lượt ngày **07/12/2026** dùng PHP 8.2.12, MariaDB 10.4.32 thử nghiệm, và `run_pcl_system_integration.ps1 -Regression -EvidenceDirectory '<thư mục mới>'` trên bản sao tạm. Phần bổ sung quan sát trong [diff đã lưu](../summary/observation-only.diff) ghi số đếm SQL tại ba mốc cho cùng Member fixture `30` và Schedule `26`.

| Mốc trong `CH6-ROLLBACK-TRACE` | HTTP | Booking / Payment / Audit |
| --- | --- | --- |
| `before`, trước khi cài trigger thử | Chưa gửi yêu cầu | 0 / 0 / 0 |
| `after_failure`, sau khi rollback | 500 | 0 / 0 / 0 |
| `after_retry`, sau khi gỡ trigger và thử lại | 201 | 1 / 1 / 1 |

Log ghi `PASS INT-06 assertions=3` và khớp `expected`/`actual` cho HTTP 500, số đếm sau lỗi và HTTP 201 với trạng thái `awaitingpayment`. Log hồi quy bắt đầu lúc **15:49:57 UTC+07**; hai phản hồi thuộc ca INT-06 đều có timestamp **15:50:04 UTC+07** theo log HTTP. Log này không ghi thời lượng riêng của ca. Minh chứng dùng lại lượt đã lưu. [Log hồi quy](../blackbox-system/run/regression-log.txt) · [Log HTTP](../blackbox-system/run/int-06-http-excerpt.txt) · [Bản trích đọc trong terminal](int-06-rollback-evidence.txt)

## Ảnh chụp và sử dụng trong Word

Ảnh chụp từ terminal Windows hoặc cửa sổ mở log đã lưu. Kết quả kiểm thử được lấy từ output thực thi. Với NF-02, lệnh đọc trình bày các trường gốc dưới dạng cột để thấy rõ hai request và liên kết Booking–Payment. Ảnh chụp thuộc các lượt được ghi rõ bên dưới. Những hình chính NF-01, NF-02 và NF-05 dùng cùng lượt ngày 07/12 để khớp số liệu và bối cảnh đã có trong bản Word.

| Ảnh | Lượt đã ghi trên ảnh | Tình trạng để chèn |
| --- | --- | --- |
| [hinh_6_1_permission_regression.png](hinh_6_1_permission_regression.png) | Hồi quy ST-05.2, 08/12, PHP 8.5.10 | Ảnh console thật, dùng trực tiếp. Đổi chú thích thành **Kết quả kiểm thử hồi quy phân quyền danh mục gói**, ghi ngày 08/12. |
| [hinh_6_2_php_8_2_12.png](hinh_6_2_php_8_2_12.png) và [hinh_6_2_php_8_5_10.png](hinh_6_2_php_8_5_10.png) | Hai lượt CLI độc lập, 08/12 | Hai ảnh console thật, đặt làm Hình 6.2a và 6.2b. Ghi phiên bản trên từng ảnh và ngày 08/12. |
| [hinh_6_3_booking_boundaries.png](hinh_6_3_booking_boundaries.png) | BK-B01–BK-B04, 07/12 | Ảnh log trích nguyên từ bản Word ngày 08/12. Đối chiếu với [log hồi quy](../blackbox-system/run/regression-log.txt#L11-L30). |
| [hinh_6_4_booking_flow.png](hinh_6_4_booking_flow.png) | SYS-03 và SYS-04, 07/12 | Ảnh log trích nguyên từ bản Word ngày 08/12. Đối chiếu các dòng Booking #16 trong [log hồi quy](../blackbox-system/run/regression-log.txt#L114-L126). |
| [hinh_6_5_int06_rollback.png](hinh_6_5_int06_rollback.png) | INT-06, 07/12 | Ảnh console thật đọc lại log đã lưu. Chú thích **Hình 6.5. Kết quả kiểm thử INT-06 về transaction rollback khi tạo Payment thất bại.** |
| [hinh_6_6_nf02_http.png](hinh_6_6_nf02_http.png) và [hinh_6_6_nf02_database.png](hinh_6_6_nf02_database.png) | NF-02-PAIR, 07/12 | Hai ảnh console thật, dùng trực tiếp. Chú thích phần thứ hai là **Dữ liệu hậu kiểm do script xuất**, ghi rõ hai hội viên. |
| [hinh_6_7_nf01_performance.png](hinh_6_7_nf01_performance.png) | NF-01, 07/12 | Ảnh console thật, dùng trực tiếp với số liệu hiện có. [Ảnh lần chạy lại 08/12](hinh_6_7_nf01_performance_rerun_20261208.png) dùng làm minh chứng bổ sung và ghi ngày riêng. |
| [hinh_6_8_nf05_backup_restore.png](hinh_6_8_nf05_backup_restore.png) và [hinh_6_8_nf05_data_verification.png](hinh_6_8_nf05_data_verification.png) | NF-05, 07/12 | Hai ảnh console thật, có thể đặt thành Hình 6.8a cho dump/restore và Hình 6.8b cho đối chiếu dữ liệu. |

Ghi nguồn và ngày chạy dưới chú thích hình. Với ảnh có nhiều dòng như Hình 6.1 hoặc Hình 6.8b, đặt ảnh đủ rộng và kiểm tra chữ sau khi xuất PDF. Hai ảnh Hình 6.2 có thể đặt dọc để giữ dòng tổng kết dễ đọc. Đã dò log mới theo các dấu hiệu cookie, CSRF, Authorization và biến mật khẩu thường gặp, đồng thời đối chiếu nội dung hiển thị trong ảnh. Log lịch sử giữ nguyên. Các thao tác trong lượt này chỉ bổ sung thư mục minh chứng, không sửa Word, PowerPoint, schema hoặc mã nghiệp vụ.
