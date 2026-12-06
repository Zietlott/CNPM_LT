# 6.4.1. Tổng hợp kết quả kiểm thử FitZone

**32 hạng mục rà soát tĩnh và 135 ca kiểm thử động riêng biệt.** Cả 135 ca động có kết quả Pass ở lượt tổng hợp theo từng nhóm. Các kết quả Fail trước sửa được giữ làm hồ sơ truy vết. Docker PHP 8.3.37 và MariaDB 11.4.13 đã chạy bộ phi chức năng. Các suite trước đó dùng môi trường ghi trong bảng. [Kết quả hồi quy](integration/regression-results.csv) · [Kết quả Unit](unit/unit-summary.csv) · [Kết quả phi chức năng](nonfunctional/nonfunctional-summary.md)

## Bảng 6.15 — Tổng hợp kết quả kiểm thử

Chèn ngay sau đoạn **“Kết quả kiểm thử được tổng hợp theo từng nhóm…”** ở mục **6.4.1**. Dòng rà soát tĩnh dùng trạng thái chuyên biệt ghi dưới bảng.

| Nhóm kiểm thử | Số ca thiết kế / hạng mục | Pass | Fail | Blocked | Not Run | Môi trường |
| --- | ---: | ---: | ---: | ---: | ---: | --- |
| Kiểm thử tĩnh | 32 | — | — | — | — | Repository, đặc tả có sẵn và schema SQL |
| Kiểm thử đơn vị và hồi quy logic | 73 | 73 | 0 | 0 | 0 | PHP 8.2.12 và 8.5.10, Node.js 24.21.0 |
| Kiểm thử hộp đen và hệ thống | 32 | 32 | 0 | 0 | 0 | PHP 8.2.12, MariaDB 10.4.32, HTTP/API và Chrome headless 159 |
| Kiểm thử tích hợp | 13 | 13 | 0 | 0 | 0 | PHP 8.2.12, MariaDB 10.4.32, HTTP/API, worker và Chrome ở ca liên quan |
| Kiểm thử phi chức năng | 17 | 17 | 0 | 0 | 0 | Docker PHP 8.3.37 / MariaDB 11.4.13 và XAMPP PHP 8.2.12 / MariaDB 10.4.32 |
| **Tổng ca động** | **135** | **135** | **0** | **0** | **0** | |

Rà soát tĩnh giữ nguyên 32 mục và trạng thái ở thời điểm lập biên bản. Phân bố gồm **12 phù hợp tĩnh**, **5 đã truy vết code**, **6 lệch tài liệu đã xác nhận**, **4 thiếu nguồn đối chiếu**, **2 đề xuất cải thiện** và **3 nguy cơ**. Tình trạng sửa và hồi quy của ba nguy cơ được trình bày riêng bên dưới. [CSV rà soát tĩnh gốc](static/static-review.csv)

## Cách đếm và phạm vi

- **73 ca kiểm thử đơn vị/hồi quy logic** gồm 33 tình huống Booking trong 5 test method, 28 tổ hợp quyền/thao tác và 12 tình huống báo giá JavaScript của mã giao diện. Bộ Booking có 120 assertions mỗi bản PHP. Bộ quyền có 28 kiểm tra kết hợp và bộ JS có 24 assertions. Ba nhóm SQL bổ trợ về số tiền và giữ chỗ có 19 assertions mỗi bản PHP. Kết quả SQL được dùng làm đối chứng cho các ca phí, hết hạn giữ chỗ và Payment của danh mục hiện có. [Chi tiết Unit và SQL](unit/unit-summary.csv)
- **45 ca PCL/System/Integration** gồm 15 PCL, 17 System và 13 Integration, với tổng 190 assertions. Trong 17 System có 8 HTTP/API và 9 Chrome. Từ 41 ca ban đầu, 3 ca Integration Fail. Sau sửa, **41/41 ca cũ đạt** và 4 ca mới `RF-064-05`, `RF-064-UI`, `RF-065-03`, `RF-065-05` đều đạt. [Log trước sửa](integration/execution-log.txt) · [CSV hồi quy](integration/regression-results.csv)
- Con số **151/151** trong biên bản trước là số lần thực thi gồm 45 ca PCL/System/Integration, 33 ca Booking trên mỗi bản PHP, 28 lượt kiểm tra quyền và 12 ca JS. Chương 6 ghi **118 ca động trước NFR**, rồi thêm **17 ca NFR độc lập**. Các mẫu hiệu năng, đợt đồng thời, lần chạy thứ hai trên môi trường khác và dùng lại minh chứng INT-06 cho đánh giá toàn vẹn là minh chứng bổ trợ.
- PHP 8.3.37 trong Docker đã xác minh cho NF-01 đến NF-05. Suite Unit, PCL, System và Integration của các biên bản trước giữ nguyên runtime đã ghi. HTTPS, độ bền lịch backup tự lặp và 22 script nghiệp vụ cũ ngoài bộ ca ở bảng trên có trạng thái **Not Run** trong lượt NFR này, được ghi là giới hạn phạm vi. [Bằng chứng Docker](nonfunctional/docker/run-observations.json) · [Biên bản Unit trước đó](unit/unit-summary.md)

## Lỗi đã phát hiện và hồi quy

| Mã lỗi | Phát hiện ban đầu | Nguyên nhân | Hướng xử lý đã triển khai | Kết quả hồi quy | Minh chứng |
| --- | --- | --- | --- | --- | --- |
| ST-05.2 | Staff có quyền Plan gặp từ chối sai trong luồng quản trị Plan. | Controller kiểm tra thêm `MEMBERSHIP_MANAGE`, vốn áp dụng cho gói của hội viên. | Dùng `PLAN_VIEW` cho đọc và `PLAN_MANAGE` cho ghi trong phạm vi Plan, giữ quy tắc Member/Admin. | 28/28 tổ hợp quyền/thao tác. NF-04 kiểm tra thêm HTTP đọc/ghi và DB hậu kiểm. | [Hồi quy quyền](integration/regression-log.txt#L398) · [Ma trận NF-04](nonfunctional/NF-04-security-report.md) |
| UT-03 | Với đơn giá 123456,78 và 45 phút, PHP 8.5.10 cho 92592,58 thay vì 92592,59. | Phép nhân/chia float đưa giá trị nhị phân sang phía thấp của điểm giữa trước khi làm tròn. | Tính ở đơn vị tiền nhỏ nhất bằng số nguyên, làm tròn half-up rồi dùng cùng giá trị cho snapshot và Payment. | Booking 33/33 trên mỗi PHP 8.2.12 và 8.5.10. SQL đối chiếu phí lưu trong MariaDB. NF-02 Docker còn ghi nhận snapshot và Payment cùng 92592,59. | [Log Unit Fail ban đầu](unit/unit-results.txt) · [Log Unit sau sửa](unit/unit-results-after-ut03.txt) |
| ST-06.3 | Ba lỗi 1213 trong chín thao tác đồng thời. | Các luồng lấy khóa hội viên, PT và Booking theo thứ tự khác nhau, tạo vòng chờ. | Thống nhất lấy khóa hội viên → PT → Booking/lịch trong các luồng bị ảnh hưởng. | Trước đó chạy 12 đợt hỗn hợp, 36 thành công và 12 từ chối hợp lệ, 0 deadlock/timeout. NF-02 bổ sung 3 đợt cạnh tranh một slot trên mỗi runtime. | [Đồ thị khóa trước sửa](integration/deadlock-before.txt) · [Hồi quy ST-06.3](integration/defect-fixes.md) |
| ST-06.4 | API lịch trống trả HTTP 200 cả khi hội viên thiếu Membership hợp lệ. | Nhánh lịch trống thiếu kiểm tra Membership. Quy tắc ở giao diện và API lệch nhau. | Gác riêng API lịch trống theo gói hiệu lực. Lịch sử chỉ truy vấn Booking thuộc tài khoản trong phiên, kể cả sau khi gói hết hạn. | Thiếu gói nhận 403 `MEMBERSHIP_NOT_ACTIVE`. Lịch sử của mình vẫn nhận 200 sau hết hạn. NF-04 kiểm tra lại trên Docker và XAMPP. | [Hồi quy ST-06.4](integration/defect-fixes.md) · [Hai ca NF-04](nonfunctional/NF-04-security-report.md) |
| ST-06.5 | Duyệt đổi lịch sang kỳ mới còn giữ `membership_id` cũ, worker hủy nhầm lịch. | Đã tìm kỳ hợp lệ của ngày đích nhưng thao tác cập nhật Booking bỏ qua ID kỳ mới. | Cập nhật kỳ gói cùng lịch và giờ trong một transaction, giữ phí và Payment. | Kiểm tra đổi cùng kỳ, sang kỳ khác, kỳ đích sai, rollback và worker giữ Booking `Confirmed` sau khi kỳ cũ hết hạn hoặc bị hủy. | [Hồi quy ST-06.5](integration/defect-fixes.md) · [Log hồi quy](integration/regression-log.txt#L247) |

## Đưa minh chứng vào Word

Dùng ma trận NF-01 đến NF-05 cho **Bảng 6.14** ở **6.3.4.c**, rồi chèn **Hình 6.6**, **Hình 6.7**, **Hình 6.8** theo các vị trí đã chú thích. Bảng ở đầu tài liệu này dùng cho **Bảng 6.15** tại **6.4.1**. Có thể giữ bảng lỗi ngay sau Bảng 6.15 để giải thích lịch sử trước/sau. [Lệnh và các vùng cần chụp](nonfunctional/nonfunctional-summary.md#ảnh-minh-chứng-và-vị-trí-trong-word)
