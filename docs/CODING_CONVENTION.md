# Quy ước lập trình FitZone

Tài liệu này hướng dẫn cách tổ chức, viết và kiểm tra mã nguồn FitZone khi thêm chức năng hoặc sửa lỗi.

## 1. Tổ chức mã nguồn

| Đường dẫn | Trách nhiệm |
| --- | --- |
| `backend/api/` | Tiếp nhận yêu cầu HTTP và trả phản hồi theo hợp đồng của từng endpoint. |
| `backend/controllers/`, `backend/services/` | Controller tiếp nhận yêu cầu và gọi service. Service xử lý quy tắc nghiệp vụ, truy cập dữ liệu và điều phối transaction. |
| `backend/helpers/`, `backend/middleware/`, `backend/config/` | Phiên đăng nhập, phân quyền, CSRF, hàm dùng chung và cấu hình kết nối. |
| `backend/jobs/` | Xử lý giữ chỗ quá hạn, sao lưu và nâng cấp cấu trúc database local. |
| `frontend/pages/`, `frontend/layouts/`, `frontend/assets/` | Trang nghiệp vụ theo vai trò, thành phần giao diện dùng chung, CSS, JavaScript và hình ảnh. |
| `database/`, `tests/` | Cấu trúc và dữ liệu mẫu MariaDB, cùng các script kiểm thử. |

## 2. Đặt tên và định dạng

- Dùng UTF-8 và thụt lề bốn khoảng trắng cho mã PHP và JavaScript viết mới. Khi chỉnh sửa file có sẵn, giữ cách trình bày của đoạn đang sửa để diff dễ đọc.
- Dùng `PascalCase` cho lớp như `BookingService`, `camelCase` cho biến và hàm như `bookingId` và `createBooking()`, `UPPER_SNAKE_CASE` cho hằng và mã lỗi.
- Tên file trang, endpoint và asset thường dùng `kebab-case`, ví dụ `pay-demo.php`. Tên file lớp PHP theo tên lớp. Các script kiểm thử dùng tiền tố `test_`.
- Tên bảng và cột SQL dùng `snake_case`. Khi sửa API, dùng tên trường theo hợp đồng hiện có, ví dụ `schedule_id`, `startAt` và `endAt` của API tạo booking.
- Dùng tên mô tả ý nghĩa nghiệp vụ. Chú thích các lý do hoặc điều kiện khó thấy từ mã, chẳng hạn cách tính ngày hết hạn bao gồm ngày bắt đầu.

## 3. Backend và cơ sở dữ liệu

- Kiểm tra dữ liệu đầu vào, vai trò, quyền và quyền sở hữu bản ghi ở backend. Kiểm tra CSRF cho yêu cầu thay đổi dữ liệu từ phiên đăng nhập. Khi gọi API qua JavaScript, gửi token qua `X-CSRF-Token` bằng client dùng chung.
- Với API JSON, dùng `success` để thể hiện kết quả xử lý yêu cầu. Trả `data`, `message` hoặc `errorCode` theo hợp đồng của endpoint. Giữ nguyên kiểu và ý nghĩa của các trường mà giao diện đang dùng khi sửa nghiệp vụ.
- Dùng PDO prepared statements với tham số đầu vào. Dùng transaction cho các thao tác ghi liên quan, chẳng hạn tạo booking và giao dịch giữ chỗ. Với dữ liệu có thể thay đổi đồng thời, khóa và kiểm tra lại điều kiện trước khi ghi.
- Dùng đúng trạng thái của từng đối tượng. Gói chờ thanh toán là `PendingPayment`. Giao dịch chờ xử lý là `Pending`. Booking đang giữ chỗ chờ thanh toán là `AwaitingPayment`.
- Lưu thời điểm của buổi tập theo UTC và chuyển sang `Asia/Ho_Chi_Minh` khi hiển thị hoặc đối chiếu ngày tập. Tính ngày hiệu lực của gói theo múi giờ Việt Nam. Dùng `DECIMAL(12,2)` cho số tiền lưu trong MariaDB.
- Giữ `database/schema.sql` cho cấu trúc cài mới và `database/seed.sql` cho dữ liệu mẫu. Khi thay đổi cấu trúc trên database đã triển khai local, cập nhật thêm [script nâng cấp](../backend/jobs/upgrade-local-database.php). Chạy thử với volume cũ và volume trống để kiểm tra cả hai cách cài đặt.

## 4. Giao diện và biểu mẫu

- Tái sử dụng layout và thành phần trong `frontend/layouts/`. Dùng các kiểu giao diện chung của FitZone cho nút, bảng, tiêu đề trang và trạng thái.
- Dùng `FitzoneAPI` cho các lời gọi API từ giao diện khi phù hợp. Escape dữ liệu người dùng khi đưa vào HTML. Với văn bản thuần trong JavaScript, dùng `textContent`.
- Với form có xử lý lỗi riêng, dùng `novalidate` và hiển thị lỗi bằng `FormErrors` ngay dưới ô liên quan. Đánh dấu trường bắt buộc, dùng placeholder có ý nghĩa và kiểm tra lại dữ liệu ở backend.
- Dùng hộp thoại dùng chung khi cần xác nhận thao tác. Dùng `FitzoneToast` cho thông báo ngắn sau khi lưu hoặc cập nhật.

## 5. Cấu hình và kiểm tra trước khi bàn giao

- Đặt cấu hình máy cá nhân trong `.env`. Đưa tên biến và giá trị mẫu phù hợp vào `.env.example`. Giữ mật khẩu, token, cookie phiên và thông tin SMTP thật ngoài Git và log kiểm thử.
- Thanh toán demo chạy trong môi trường local khi có `APP_ENV=local` và `PAYMENT_DEMO_ENABLED=1`. Cấu hình [Docker Compose](../compose.yaml) đã đặt hai biến này cho môi trường demo.
- Chạy `php -l` với file PHP đã sửa và `node --check` với file JavaScript đã sửa khi có Node.js. Kiểm tra luồng qua trang giao diện thực tế và vai trò liên quan. Với thay đổi xử lý lỗi hoặc phân quyền, thử cả trường hợp được phép và bị từ chối.
- Thực hiện kiểm thử có ghi dữ liệu trên database demo hoặc database thử riêng. Ghi lại ca đã chạy và kết quả thực tế. Xem [README](../README.md) để chạy Docker, nâng cấp database và nạp seed.
- Rebase hoặc merge theo cách làm việc đã thống nhất của nhóm. Dùng commit mô tả một mục tiêu rõ, chẳng hạn `fix(booking): enforce pending booking limit` hoặc `docs: add FitZone coding conventions`. Kiểm tra diff và file staged trước khi commit.
