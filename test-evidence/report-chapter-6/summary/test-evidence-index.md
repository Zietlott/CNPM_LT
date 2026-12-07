# Chỉ mục và cách đếm Chương 6

| Nhóm | Số lượng xác minh | Cách đếm | Nguồn thực thi |
| --- | ---: | --- | --- |
| Tĩnh | 32 | 32 mã riêng của checklist ST-01–ST-06, phân trạng thái theo biên bản | [Checklist](../../static/static-review.csv) · [Hình minh chứng](../static/static-review-summary.md) |
| Booking Unit | 33 | 5 phương thức, 33 tình huống. Hai bản PHP chạy cùng ca | [PHP 8.2](../unit/php_8_2_result.txt) · [PHP 8.5](../unit/php_8_5_result.txt) |
| Quyền danh mục gói | 28 | 7 nhóm tài khoản × 4 thao tác | [ST-05.2](../static/plan-permission-results.txt) |
| Báo giá JavaScript | 12 | 12 dữ liệu đầu vào của cùng bộ test | [Node.js](../unit/js_quote_result.txt) |
| PCL, System, Integration | 45 | 15 PCL, 17 System, 13 Integration, 190 assertions. CSV mới có 45 mã duy nhất, trùng bộ mã baseline | [CSV mới](../blackbox-system/run/regression-results.csv) · [CSV lịch sử](../../integration/regression-results.csv) |
| Phi chức năng | 17 | 4 thao tác NF-01, 1 NF-02, 1 NF-03, 10 NF-04, 1 NF-05 | [Bảng 6.14](../nonfunctional/bang_6_14.md) · [Dữ liệu thật](../nonfunctional/run/run-observations.json) |

**Tổng động: 33 + 28 + 12 + 45 + 17 = 135 ca đã xác minh, 135 Pass trong phạm vi bộ này.** Mẫu hiệu năng, đợt lặp đồng thời, lần chạy trên PHP khác, phép thử hai Member và các assertion SQL bổ trợ không tăng số ca. Các lớp PCL, Integration và NF có thể cùng kiểm tra một quy tắc nghiệp vụ nhưng đếm theo tình huống được thiết kế riêng, ví dụ xung đột tuần tự và tranh chấp đồng thời.

## Baseline, lỗi lịch sử và dữ liệu còn thiếu

- Hồ sơ trước sửa có UT-03 Fail trên PHP 8.5.10 và ba ca Integration ST-06.3/4/5 Fail. Các tệp đó được giữ để đối chiếu. Lượt sandbox có 35 Pass, 4 Fail, 5 Not Run và 1 Blocked, tách khỏi hai lượt ngoài sandbox đạt 45/45. [Unit trước sửa](../../unit/unit-results.txt) · [Integration trước sửa](../../integration/execution-log.txt) · [CSV lượt sandbox](../blackbox-system/prior-sandbox-results.csv) · [Phân tích môi trường](../blackbox-system/test-run-details.md).
- Trong 135 ca có nguồn chạy thật cho từng nhóm. Bốn hạng mục **tĩnh** thiếu tài liệu đối chiếu được giữ nguyên trong checklist. Test UI có dòng kết quả từ Chrome. Hình công bố dùng bản tổng hợp HTTP/SQL theo đúng fixture, nên không ghép ảnh Chrome từ ca khác.
- HTTPS (NFR-S02), lịch tự lặp 24 giờ (NFR-R06), tải kéo dài và quy mô thực tế còn thiếu bằng chứng trong lượt này. Docker hiện tại và Booking Unit trên PHP Docker chưa chạy lại. Lượt Docker trước vẫn có log riêng, kể cả job backup chạy một lần. Bộ 22 script nghiệp vụ cũ nằm ngoài 135 ca và không được chạy lại cho gói minh chứng này. [Hồ sơ Docker](../../nonfunctional/docker/run-observations.json) · [Backup](../nonfunctional/backup-restore-evidence.md).

## Truy vết lần chạy

Các hình đều là bản tổng hợp từ nguồn nêu trên. Đoạn diff dưới chỉ ghi các bổ sung quan sát đã dùng trên bản sao tạm, gồm đọc Booking sau ba bước, đếm SQL sau lỗi rollback và lặp phép kiểm tra cạnh tranh với hai Member. Các assertion và mã ứng dụng trong workspace giữ nguyên.

[Diff quan sát trên bản sao](observation-only.diff) · [Lệnh Regression](../blackbox-system/test-run-details.md) · [Lệnh NFR](../nonfunctional/README.md).

## Danh mục tệp đã bàn giao

### blackbox-system

- [bang_6_10.csv](../blackbox-system/bang_6_10.csv)
- [bang_6_10.md](../blackbox-system/bang_6_10.md)
- [boundary-results.md](../blackbox-system/boundary-results.md)
- [hinh_6_3.png](../blackbox-system/hinh_6_3.png)
- [hinh_6_4.png](../blackbox-system/hinh_6_4.png)
- [prior-sandbox-results.csv](../blackbox-system/prior-sandbox-results.csv)
- [README.md](../blackbox-system/README.md)
- [run/int-06-http-excerpt.txt](../blackbox-system/run/int-06-http-excerpt.txt)
- [run/mariadb.log](../blackbox-system/run/mariadb.log)
- [run/mariadb-status.txt](../blackbox-system/run/mariadb-status.txt)
- [run/regression-log.txt](../blackbox-system/run/regression-log.txt)
- [run/regression-results.csv](../blackbox-system/run/regression-results.csv)
- [run/runner-exit.txt](../blackbox-system/run/runner-exit.txt)
- [system-flow.md](../blackbox-system/system-flow.md)
- [test-run-details.md](../blackbox-system/test-run-details.md)

### integration

- [bang_6_12.csv](../integration/bang_6_12.csv)
- [bang_6_12.md](../integration/bang_6_12.md)
- [hinh_6_5.png](../integration/hinh_6_5.png)
- [README.md](../integration/README.md)
- [rollback-evidence.md](../integration/rollback-evidence.md)

### nonfunctional

- [backup-restore-evidence.md](../nonfunctional/backup-restore-evidence.md)
- [bang_6_14.csv](../nonfunctional/bang_6_14.csv)
- [bang_6_14.md](../nonfunctional/bang_6_14.md)
- [hinh_6_6.png](../nonfunctional/hinh_6_6.png)
- [hinh_6_7.png](../nonfunctional/hinh_6_7.png)
- [hinh_6_8.png](../nonfunctional/hinh_6_8.png)
- [performance-results.csv](../nonfunctional/performance-results.csv)
- [README.md](../nonfunctional/README.md)
- [run/NF-01-raw.csv](../nonfunctional/run/NF-01-raw.csv)
- [run/NF-02-concurrency.csv](../nonfunctional/run/NF-02-concurrency.csv)
- [run/NF-02-two-members.json](../nonfunctional/run/NF-02-two-members.json)
- [run/NF-04-security-results.csv](../nonfunctional/run/NF-04-security-results.csv)
- [run/NF-05-backup-restore.log](../nonfunctional/run/NF-05-backup-restore.log)
- [run/runner-output.txt](../nonfunctional/run/runner-output.txt)
- [run/run-observations.json](../nonfunctional/run/run-observations.json)

### static

- [hinh_6_1.png](../static/hinh_6_1.png)
- [plan-permission-results.txt](../static/plan-permission-results.txt)
- [README.md](../static/README.md)
- [static-review-summary.md](../static/static-review-summary.md)

### summary

- [bang_6_16.csv](bang_6_16.csv)
- [bang_6_16.md](bang_6_16.md)
- [observation-only.diff](observation-only.diff)
- [README.md](README.md)
- [test-evidence-index.md](test-evidence-index.md)

### unit

- [hinh_6_2.png](../unit/hinh_6_2.png)
- [js_quote_result.txt](../unit/js_quote_result.txt)
- [listing_6_1_aaa.php](../unit/listing_6_1_aaa.php)
- [listing_6_1_explanation.md](../unit/listing_6_1_explanation.md)
- [listing_6_2_explanation.md](../unit/listing_6_2_explanation.md)
- [listing_6_2_mocking.php](../unit/listing_6_2_mocking.php)
- [php_8_2_result.txt](../unit/php_8_2_result.txt)
- [php_8_5_result.txt](../unit/php_8_5_result.txt)
- [README.md](../unit/README.md)
