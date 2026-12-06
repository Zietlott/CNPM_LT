# 6.1.3. Môi trường và công cụ kiểm thử FitZone

- Ngày khảo sát: 06/12/2026, giờ Việt Nam. Phiên bản mã nguồn: Git `45ec3e1` và nội dung thư mục làm việc tại thời điểm khảo sát. `CODING_CONVENTION.md` đã có sẵn ở trạng thái chưa được Git theo dõi.
- Phạm vi xác minh: đọc repository, chạy lệnh xem phiên bản công cụ và truy vấn trạng thái Docker. Các số liệu lịch sử trong `docs/REPORT_ALIGNMENT.md` không dùng làm kết quả của lượt khảo sát này.
- Quy ước: **Cấu hình** là phiên bản khai báo trong mã hoặc khóa phụ thuộc. **Xác minh trên máy** là phiên bản trả về từ công cụ hoặc tệp thực thi cục bộ. **Chưa xác minh** áp dụng khi chưa thể đọc phiên bản của dịch vụ đang chạy hoặc chưa mở ứng dụng để quan sát.

## Cấu trúc repository

| Thành phần | Đường dẫn | Vai trò trong kiểm thử |
| --- | --- | --- |
| Frontend | `frontend/pages/`, `frontend/layouts/`, `frontend/assets/` | Trang PHP theo vai trò, bố cục và CSS/JavaScript dùng chung. Sử dụng khi kiểm thử giao diện và luồng người dùng. |
| Backend | `backend/api/`, `backend/controllers/`, `backend/services/`, `backend/helpers/`, `backend/middleware/`, `backend/config/` | Endpoint PHP, nghiệp vụ, xác thực/phân quyền và truy cập MariaDB qua PDO. |
| Database | `database/schema.sql`, `database/seed.sql` | Tạo bảng, view và ràng buộc, sau đó nạp dữ liệu mẫu khi khởi tạo volume mới. |
| Worker và sao lưu | `backend/jobs/expire-booking-holds.php`, `backend/jobs/backup-database.sh` | Xử lý giữ chỗ, yêu cầu hết hạn và hoàn tiền demo. Sao lưu database định kỳ bằng `mariadb-dump`. |
| Docker | `Dockerfile`, `compose.yaml`, `compose.https.yaml`, `docker/apache-fitzone.conf` | Dựng môi trường gồm web, database, worker, backup và Mailpit. HTTPS có cấu hình riêng. |
| Tài liệu và kiểm thử | `docs/`, `tests/`, `README.md`, `CODING_CONVENTION.md` | Tài liệu ERD, đối chiếu nghiệp vụ, hướng dẫn chạy và 22 script kiểm thử PHP. |

## Phiên bản và nguồn xác minh

| Thành phần | Công cụ | Phiên bản | Mục đích | Nguồn xác minh |
| --- | --- | --- | --- | --- |
| Web trong Docker | PHP và Apache | Cấu hình: `php:8.3-apache`. Phiên bản PHP patch và Apache đang chạy: **Chưa xác minh**. | Chạy frontend PHP, endpoint và service. | `Dockerfile:14–21`, `compose.yaml:3–31`. Docker Engine không kết nối được. |
| PHP trên máy khảo sát | PHP CLI | Xác minh: **8.5.10**. Kết quả PDO của CLI này là danh sách driver rỗng. | Chạy lệnh PHP và các script phù hợp với môi trường CLI. Cần PDO MySQL để chạy test tích hợp MariaDB. | `php --version`, `PDO::getAvailableDrivers()`, `backend/config/database.php:26–46`. |
| PHP của XAMPP | Tệp thực thi PHP | Xác minh tệp cài đặt: **8.2.12**. Phiên bản PHP mà Apache đang phục vụ: **Chưa xác minh**. | Môi trường PHP local ngoài Docker. | Metadata `C:/xampp/php/php.exe`. Công cụ `php` trên PATH là CLI 8.5.10 đã nêu ở trên. |
| Kết nối SQL | PDO MySQL | Cấu hình Docker: cài `pdo_mysql`. Driver bên trong container đang chạy: **Chưa xác minh**. | Kết nối và truy vấn MariaDB, hỗ trợ transaction và khóa dữ liệu. | `Dockerfile:17`, `backend/config/database.php:26–46`. |
| Database trong Docker | MariaDB | Cấu hình: **11.4**. Phiên bản server patch đang chạy: **Chưa xác minh**. | Lưu dữ liệu và kiểm tra các ràng buộc SQL. | `compose.yaml:50–65`, `database/schema.sql`, `database/seed.sql`. Docker Engine không kết nối được. |
| MariaDB local | Client và tệp server của XAMPP | Xác minh client: **10.4.32-MariaDB**. Metadata tệp server cài đặt: **10.4.32.0**. Phiên bản server qua kết nối SQL: **Chưa xác minh**. | Môi trường local ngoài Docker. | `C:/xampp/mysql/bin/mysql.exe --version` và metadata `mysqld.exe`. Quan sát cổng `3306` đang có tiến trình `mysqld` lắng nghe. |
| Container | Docker CLI và Engine | CLI xác minh: **29.2.1**, build `a5c7197`. Engine đang chạy: **Chưa xác minh**. | Dựng image và chạy các dịch vụ. | `docker --version`, `docker version --format '{{.Server.Version}}'`. Docker CLI báo không tìm thấy pipe của Docker Desktop Linux Engine. |
| Điều phối dịch vụ | Docker Compose | CLI xác minh: **v5.1.0**. Trạng thái dịch vụ: **Chưa xác minh**. | Khai báo cổng, khởi tạo database và chạy các service cùng nhau. | `docker compose version`, `compose.yaml:2–94`, `docker ps`. Không khởi động lại Docker trong lượt khảo sát. |
| Worker nghiệp vụ | PHP CLI trong Docker | Cấu hình dùng cùng image với web, gọi job theo vòng lặp với thời gian nghỉ **30 giây** sau lượt chạy thành công. Runtime: **Chưa xác minh**. | Giải phóng giữ chỗ hết hạn, hủy booking không còn hợp lệ, hết hạn yêu cầu thanh toán gói và xử lý hoàn tiền demo. | `compose.yaml:33–48`, `backend/jobs/expire-booking-holds.php:1–17`. |
| Sao lưu | Shell, `mariadb-dump` | Cấu hình image **MariaDB 11.4**, chu kỳ mặc định **86.400 giây**. Phiên bản lệnh dump và lượt sao lưu đang chạy: **Chưa xác minh**. | Tạo bản sao SQL và hỗ trợ kiểm thử khôi phục. | `compose.yaml:68–84`, `backend/jobs/backup-database.sh:5–27`. |
| Quản lý phụ thuộc PHP | Composer | Cấu hình build: `composer:2`. CLI cục bộ xác minh: **2.11.1**. Phiên bản Composer trong stage build: **Chưa xác minh**. | Cài thư viện PHP từ lockfile khi dựng image. | `composer --version`, `Dockerfile:1–11`, `composer.json`, `composer.lock`. |
| Gửi email | PHPMailer | Khai báo: `^6.9`. Lockfile: **v6.12.0**. Thư viện thực tế trong container: **Chưa xác minh**. | Gửi email SMTP cho luồng khôi phục mật khẩu. | `composer.json:2–4`, `composer.lock:10–11`, `backend/services/MailService.php:3–6,44–57`. |
| Hộp thư thử | Mailpit | Cấu hình: `axllent/mailpit:latest`. Phiên bản thực tế: **Chưa xác minh**. | Quan sát email khôi phục mật khẩu trên local. | `compose.yaml:87–90`, `README.md:15`. |
| Giao diện | PHP templates, HTML/CSS, JavaScript, Bootstrap | Bootstrap **5.3.3** được chỉ định trong URL CDN. Tải trên trình duyệt: **Chưa xác minh**. | Kiểm thử form, bảng, modal và luồng tương tác. | `frontend/layouts/head.php:40`, `frontend/pages/auth/login.php:173`. |
| Biểu đồ | Chart.js và JavaScript nội bộ | Chart.js không ghim phiên bản trong URL. Phiên bản thực tế: **Chưa xác minh**. | Hiển thị và kiểm tra biểu đồ thu nhập. | `frontend/pages/trainer/earnings.php:201`, `frontend/assets/js/income-chart.js:1`, `frontend/pages/admin/membership-revenue.php:72`. |
| Công cụ cho kiểm thử frontend | Node.js và Chrome | Node CLI xác minh: **v24.21.0**. Metadata Chrome cài đặt: **159.0.8154.59**. Phiên trình duyệt demo: **Chưa xác minh**. | Hỗ trợ kiểm tra cú pháp JS và kiểm thử giao diện khi được thực hiện. | `node --version` và metadata `chrome.exe`. Repository không khai báo `package.json`. |
| Kiểm thử tự động hiện có | Script PHP trong `tests/` | **22 script PHP**. Không thấy PHPUnit/Pest được khai báo, file cấu hình `phpunit.xml*` hoặc bộ kiểm thử trình duyệt/collection HTTP trong repository. Trạng thái chạy: **Chưa xác minh**. | Kiểm thử auth, hội viên, membership, booking, phân quyền và đồng thời. | `composer.json:1–5`, `composer.lock`, `tests/test_booking_service.php:11–30`, `tests/test_booking_workflows.php:15–43`, `tests/test_booking_concurrency.php:11–58`. |

## Điều kiện cần xác nhận trước khi chạy

1. Chốt môi trường chạy chính của Chương 6. Nếu chọn Docker, xác nhận dịch vụ chạy rồi lấy phiên bản từ container và server. Nếu chọn XAMPP, xác nhận PHP của Apache, phiên bản trả về từ kết nối MariaDB và extension PDO MySQL.
2. Chỉ định database thử có dữ liệu tách riêng. Có script hiện hữu tạo, sửa và dọn dữ liệu, chẳng hạn `tests/test_booking_concurrency.php:5–10,59–67` và `tests/test_booking_workflows.php:282–307`.
3. Nếu cần số liệu HTTP, trình duyệt hoặc hiệu năng, xác nhận kịch bản và công cụ thu bằng chứng. Script đồng thời hiện hữu gọi service trực tiếp từ hai tiến trình PHP, vì vậy kết quả của script đó có phạm vi khác với bài kiểm thử 10 yêu cầu HTTP.
