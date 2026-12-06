# NF-05 — Sao lưu và khôi phục MariaDB

**Pass cho khôi phục (NFR-R07)** trên Docker và XAMPP. Instance nguồn và đích riêng, chỉ công bố cổng ngẫu nhiên qua loopback. Kiểm tra `@@datadir` ở mỗi instance và xác nhận đích chưa có schema `fitness_center` trước restore.

## Docker

Job nguyên bản chạy với `backend/jobs/backup-database.sh --once`, dùng `mariadb-dump` và các tùy chọn `--single-transaction --quick --skip-lock-tables --no-tablespaces`. Log có `Backup saved:`, dump và import đều trả **exit 0**. Bản dump **82487 byte**. [Log thật của job, import và truy vấn đối chiếu](docker/NF-05-backup-restore.log)

| Đối tượng | Nguồn | Đích | SHA-256 tập dòng |
| --- | ---: | ---: | --- |
| `users` | 71 | 71 | Khớp |
| `membership_plans` | 4 | 4 | Khớp |
| `memberships` | 64 | 64 | Khớp |
| `pt_profiles` | 2 | 2 | Khớp |
| `schedules` | 37 | 37 | Khớp |
| `bookings` | 29 | 29 | Khớp |
| `payments` | 29 | 29 | Khớp |
| `audit_logs` | 29 | 29 | Khớp |

Đối chiếu toàn bộ **20 bảng và 8 view**, 232 định nghĩa cột, 93 dòng metadata chỉ mục, 85 ràng buộc trong `TABLE_CONSTRAINTS`, 15 biểu thức CHECK và 33 khóa ngoại cùng quy tắc cập nhật/xóa. Số dòng và fingerprint SHA-256 của tất cả bảng và view đều khớp. Truy vấn LEFT JOIN phát hiện **0 bản ghi mồ côi** ở 33 FK trên cả nguồn và đích. Lượt restore có cảnh báo từ MariaDB client về kiểm tra chứng thư trên kết nối loopback. Tiêu chí kiểm tra ở đây là khôi phục cấu trúc và dữ liệu. [Fingerprint và kết quả truy vấn](docker/run-observations.json)

## XAMPP và chu kỳ định kỳ

XAMPP dùng `mysqldump.exe` với cùng tùy chọn dump và `mysql.exe` để nạp vào MariaDB tạm khác. Kết quả độc lập cũng khớp 28 bảng/view và 33 khóa ngoại, 0 bản ghi mồ côi. [Log XAMPP](NF-05-backup-restore.log)

Mã nguồn job cấu hình chu kỳ mặc định **86.400 giây** và giữ bản sao **14 ngày**. Lượt này chạy job một lần và đối chiếu restore. Kiểm chứng job tự lặp theo lịch thực tế (NFR-R06) là **Not Run** trong bộ NFR này. [Job sao lưu](../../backend/jobs/backup-database.sh) · [Cấu hình Compose](../../compose.yaml)
