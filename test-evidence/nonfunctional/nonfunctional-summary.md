# 6.3.4. Kết quả kiểm thử phi chức năng FitZone

Bảng dưới ghi kết quả lịch sử của **Docker PHP 8.3.37 và MariaDB 11.4.13** ngày 06/12/2026. Lượt XAMPP PHP 8.2.12 và MariaDB 10.4.32 có cùng trạng thái ở 17 ca. Hai lượt dùng schema và fixture độc lập với hệ thống chính, cơ sở dữ liệu đích restore luôn là một instance mới. [Môi trường và dữ liệu gốc Docker](docker/run-observations.json) · [Dữ liệu gốc XAMPP](run-observations.json)

| Mã | Tiêu chí | Kết quả thực tế trên Docker | Số ca | Pass | Fail | Blocked | Not Run | Minh chứng |
| --- | --- | --- | ---: | ---: | ---: | ---: | ---: | --- |
| NF-01 | Đo 20 lượt hợp lệ mỗi thao tác. NFR-P01 tối đa 2.000 ms, NFR-P02 tối đa 3.000 ms. | P95 đăng nhập **123,264 ms**, danh sách gói **52,622 ms**, danh sách PT **35,965 ms**, tạo Booking **44,842 ms**. Tất cả giá trị lớn nhất đều thấp hơn ngưỡng tương ứng. | 4 | 4 | 0 | 0 | 0 | [Bảng đo và dữ liệu thô](NF-01-summary.md) |
| NF-02 | 10 Member cùng PT và một khung giờ, tối đa một Booking giữ chỗ hợp lệ mỗi đợt. | Cả **3/3 đợt** đều 1 HTTP 201, 9 HTTP 409, SQL có 1 Booking và 1 Payment. Không phát hiện 1213, 1205, HTTP 5xx hoặc timeout. | 1 | 1 | 0 | 0 | 0 | [HTTP và SQL hậu kiểm](NF-02-database-check.md) |
| NF-03 | Một Member đặt với hai PT trong cùng khoảng giờ, tối đa một Booking còn hiệu lực. | 1 HTTP 201, 1 HTTP 409. SQL có 1 Booking giữ chỗ và 1 Payment đúng tiền, cùng Booking ID. | 1 | 1 | 0 | 0 | 0 | [Kết quả hai runtime](NF-03-results.md) |
| NF-04 | Xác thực, quyền, chủ sở hữu, CSRF và phạm vi Membership. | **10/10** đúng mã HTTP, mã lỗi nếu có và kết quả hậu kiểm DB. Tách CSRF thiếu và CSRF sai thành hai ca. | 10 | 10 | 0 | 0 | 0 | [Ma trận bảo mật đối chiếu DB](NF-04-security-report.md) |
| NF-05 | Tạo bản dump bằng job, nạp vào MariaDB trống và đối chiếu cấu trúc/dữ liệu. | Job và restore exit 0. Khớp **20 bảng, 8 view**, fingerprint toàn bộ dữ liệu và **33 FK**. Hai DB có 0 dòng mồ côi. | 1 | 1 | 0 | 0 | 0 | [Log job và kiểm tra tính toàn vẹn](NF-05-backup-restore.md) |
| **Tổng** | | | **17** | **17** | **0** | **0** | **0** | |

NF-02 có 3 lượt lặp lại mỗi runtime, vẫn là một ca được thiết kế. NF-01 có 80 mẫu đo hợp lệ mỗi runtime, vẫn là bốn ca. Mức tải lớn hơn, HTTPS, Apache và lịch chạy tự động 24 giờ của backup nằm ngoài bộ 17 ca. NF-05 đã chạy job thực ở chế độ `--once`, xác nhận NFR-R07 về khôi phục. Chu kỳ sao lưu định kỳ của NFR-R06 đã đọc từ cấu hình và chưa chạy kiểm chứng trong lượt này. Kết quả 0 deadlock chỉ áp dụng các đợt đã chạy. [Nguồn cấu hình job](../../backend/jobs/backup-database.sh)
