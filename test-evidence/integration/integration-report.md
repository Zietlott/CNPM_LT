# FitZone — Kiểm thử hộp đen, hệ thống và tích hợp

## Môi trường tách biệt

- Lượt thử dùng PHP XAMPP **8.2.12**, MariaDB **10.4.32**, PHP web server cục bộ và Chrome headless khi trình duyệt khởi tạo được. Docker Engine chưa kết nối được nên PHP 8.3 trên Docker có trạng thái **Not Run**. Phiên bản, ngày chạy và cổng thực tế nằm ở đầu [execution-log.txt](execution-log.txt).
- MariaDB thử nghiệm dùng `fitness_center` trên `127.0.0.1` với cổng riêng và datadir mới dưới `%TEMP%`. Runner xác minh `@@datadir`, yêu cầu chưa có schema, nạp `database/schema.sql` rồi tạo fixture. PHP HTTP dùng cổng và thư mục session riêng, được xác minh bằng header định danh và gói thử từ MariaDB vừa nạp. Các tiến trình và datadir tạm được dọn khi kết thúc. [Launcher](../../tests/run_pcl_system_integration.ps1) · [Kiểm tra kết nối](../../tests/test_pcl_system_integration.php)
- Log ghi mã HTTP, trạng thái và số liệu đối chiếu trên các bản ghi fixture. Mật khẩu, cookie phiên và CSRF nằm trong bộ nhớ hoặc thư mục tạm của lượt chạy. Kết quả ca PHP Service ghi kết quả trả về hoặc mã nghiệp vụ từ exception, không gán mã HTTP cho lượt chạy Service.

## Tổng hợp lượt chạy hoàn chỉnh

| Nhóm | Thiết kế | Đã thực thi | Pass | Fail | Blocked | Not Run |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| PCL (11 HTTP, 4 Service + MariaDB) | 15 | 15 | 15 | 0 | 0 | 0 |
| System qua HTTP/API | 8 | 8 | 8 | 0 | 0 | 0 |
| System qua Chrome UI | 8 | 8 | 8 | 0 | 0 | 0 |
| Integration và kiểm chứng ST-06 | 10 | 10 | 7 | 3 | 0 | 0 |
| **Tổng** | **41** | **41** | **38** | **3** | **0** | **0** |

Lượt hoàn chỉnh ngày 06/12/2026 lúc 16:04 UTC+07 ghi **142 assertions**, gồm 43 PCL, 54 System và 45 Integration. Ba Fail thuộc `ST-06.3`, `ST-06.4`, `ST-06.5`. Ca tiền `FEE-INT-01` đã đọc `92.592,59 ₫` từ trình duyệt thật và đối chiếu `92592.59` ở cả `fee_snapshot` lẫn Payment. Sau khi đổi đơn giá PT thử nghiệm sang `150000`, hai giá trị đã lưu vẫn là `92592.59`. PHP 8.3 Docker là kết quả xác minh **môi trường**, được ghi riêng ngoài 41 ca. [Kết quả chi tiết](execution-log.txt)

## PCL theo Normal, Boundary và Abnormal

Các ca tạo Booking qua HTTP gửi `schedule_id`, `startAt`, `endAt` và `note` đến `POST booking/create.php`. Các ca thanh toán gửi `booking_id` và `succeed` đến `POST booking/pay-demo.php`. Danh mục ca ghi rõ cả ranh giới 24 giờ, thời lượng 30/180 phút, giới hạn ba Booking và các nhánh lỗi. Các ca `BK-B01`, `BK-B02` điều khiển đồng hồ PHP của `BookingService`. `PM-B01`, `PM-B02` điều khiển thời gian session MariaDB và chạy tại −1, 0, +1 giây so với `hold_expires_at`. Sau từng thao tác, test đọc Booking/Payment hoặc số hàng tại đúng slot fixture. [Danh mục](../pcl/test-cases.csv) · [Kết quả](../pcl/test-results.csv) · [API đặt lịch](../../backend/api/booking/create.php) · [API thanh toán](../../backend/api/booking/pay-demo.php)

## Kiểm thử hệ thống và tích hợp

Mỗi kịch bản `SYS-01` đến `SYS-08` có kết quả HTTP riêng. Các dòng `SYS-xx-UI` độc lập và chỉ Pass khi thao tác đã thực hiện trên trình duyệt. Dùng [system-test-results.csv](../system/system-test-results.csv) để đối chiếu hai mức và [checklist UI](../system/manual-ui-checklist.md) cho các ca cần làm thủ công.

| Ca | Phạm vi hậu kiểm |
| --- | --- |
| INT-01 | Tạo gói chờ và Payment Pending, mô phỏng thất bại rồi thử lại, đọc gói Active từ API và đối chiếu Payment với lịch sử trạng thái. |
| INT-02 | Hai buổi không chồng lấn sử dụng chung Schedule, từ chối buổi trùng, ca làm việc vẫn Open và Payment khớp phí Booking. |
| INT-03 | Worker CLI thật chuyển Booking hết hold và Payment sang Expired/Failed, chạy lại giữ đúng trạng thái, giờ được đặt lại. |
| INT-04 | Giữ lịch cũ khi yêu cầu còn Pending. Duyệt hợp lệ chuyển sang lịch mới, giải phóng giờ cũ và giữ nguyên số tiền. |
| INT-05 | Từ chối thao tác hoàn thành lặp. Duy trì một khoản Earnings bằng `fee_snapshot`. |
| INT-06 | Trigger lỗi kiểm soát trên MariaDB riêng làm INSERT Payment thất bại. Hậu kiểm không còn Booking, Payment hay Audit dở dang và thử lại tạo được Booking. |
| FEE-INT-01 | Đối chiếu giá thấy trên UI với `fee_snapshot` và `payments.amount` của đúng Booking, sau đó cập nhật đơn giá PT và đọc lại giao dịch đã tạo. |

Chi tiết trạng thái và bằng chứng từng ca nằm trong [integration-results.csv](integration-results.csv). Khi ca hoàn thành buổi tập cần một giờ đã qua, test chỉ thiết lập giờ kết thúc của bản ghi fixture. Thao tác hoàn thành và ghi Earnings vẫn chạy qua chức năng ứng dụng.

## Phát hiện từ ST-06

### ST-06.3 — Deadlock khi chạy các luồng đồng thời

Đã quan sát MariaDB `1213` khi chạy chồng thời gian các luồng tạo Booking, Admin xác nhận và gửi yêu cầu đổi lịch cho cùng PT. Trong lượt cuối có **3 lỗi trên 9 thao tác**, gồm hai lần gửi đổi lịch và một lần Admin xác nhận. Mỗi đợt dùng ba tiến trình PHP thật với kết nối riêng. Mã đọc cho thấy thứ tự lấy khóa khác nhau giữa các luồng. Lượt thử chưa thu đồ thị khóa để khẳng định cặp câu lệnh thiết lập chu trình. Đề xuất thu thông tin deadlock trên môi trường test rồi thống nhất thứ tự khóa và kiểm tra retry có giới hạn ở ranh giới transaction nếu nhóm áp dụng. [Lượt cuối](execution-log.txt#L195) · [Lượt quan sát ban đầu](initial-concurrency-observation.txt) · [Tạo Booking](../../backend/services/BookingService.php#L483) · [Gửi đổi lịch](../../backend/services/BookingService.php#L1246) · [Admin xác nhận](../../backend/services/BookingService.php#L1642)

### ST-06.4 — Điều kiện gói khác nhau giữa trang và API đọc lịch

Member chưa có gói, gói chờ và gói hết hạn đều vẫn lấy được danh sách PT. Trang lịch PT và trang lịch cá nhân trả thẻ yêu cầu mua gói, còn tạo Booking trả `409 MEMBERSHIP_NOT_ACTIVE`. API lịch trống theo ngày và theo tháng vẫn trả HTTP 200. API lịch của tôi cũng trả HTTP 200, trong đó fixture gói hết hạn nhận một dòng lịch sử của chính mình. Đây là sai lệch so với điều kiện truy cập đã chốt cho lịch đặt và lịch tập cá nhân. Đề xuất dùng cùng điều kiện Membership ở các đường đọc lịch bị giới hạn, đồng thời giữ truy cập danh sách PT. [Log](execution-log.txt) · [Cổng kiểm tra gói](../../frontend/layouts/membership-gate.php) · [Lịch trống](../../backend/api/booking/availability.php) · [Lịch tháng](../../backend/api/booking/calendar.php) · [Lịch cá nhân](../../backend/api/booking/mine.php)

### ST-06.5 — Booking giữ liên kết kỳ cũ sau duyệt lịch mới

Từ fixture có hai kỳ gói được sắp xếp có chủ đích, PT duyệt lịch sang ngày được kỳ mới bao phủ và `schedule_id` đã đổi. `bookings.membership_id` vẫn trỏ kỳ cũ. Khi fixture được chuyển kỳ cũ sang `Cancelled`, worker chạy thật đã hủy Booking. Kết quả tái hiện hậu quả trên dữ liệu thử có hai kỳ. Nhóm cần chốt đổi lịch qua kỳ có được phép. Nếu cho phép, lưu ID kỳ dùng để kiểm tra ngày mới trong cùng transaction duyệt. Nếu chỉ cho đổi trong cùng kỳ, kiểm tra và từ chối ở bước gửi và duyệt theo cùng quy tắc. [Log](execution-log.txt) · [Luồng duyệt](../../backend/services/BookingService.php#L1548) · [Worker đối chiếu kỳ liên kết](../../backend/services/BookingService.php#L674)

## Minh chứng trong báo cáo

- **Bảng 6.10** lấy lớp ca và kỳ vọng từ `test-cases.csv`, điền kết quả từ `test-results.csv`. Giữ nhãn Service + MariaDB cho các lượt kiểm tra biên bằng đồng hồ cố định.
- **Bảng 6.12** lấy kết quả từ `integration-results.csv`. Ghi riêng các ca 1213, phân quyền đọc theo gói và liên kết kỳ gói. `INT-06` cần ghi ba số đếm hậu kiểm bằng 0 và lượt thử lại thành công.
- **Hình 6.3–6.5** dùng ảnh trình duyệt thật của báo giá, Booking đã xác nhận và lịch mới sau duyệt nếu các ca đó đã chạy. Nếu chụp thủ công, dùng các bước đã ghi trong [checklist UI](../system/manual-ui-checklist.md#vị-trí-minh-chứng-chương-6). Hình lấy từ log cần chú thích là bằng chứng thực thi kỹ thuật.
