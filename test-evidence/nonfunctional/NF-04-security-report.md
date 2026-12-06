# NF-04 — Xác thực, phân quyền và CSRF của API

**10/10 Pass trên Docker và 10/10 Pass trên XAMPP.** Tách kiểm tra CSRF thiếu và CSRF sai thành hai đầu vào riêng. So sánh mã HTTP, trường JSON `errorCode` khi endpoint cung cấp, và trạng thái DB trước/sau. [Dữ liệu Docker](docker/NF-04-security-results.csv) · [Dữ liệu XAMPP](NF-04-security-results.csv)

| Ca | Kịch bản | HTTP mong đợi | HTTP thực tế | Mã mong đợi | Mã thực tế | Kiểm tra DB và dữ liệu trả về | Kết quả |
| --- | --- | ---: | ---: | --- | --- | --- | --- |
| NF04-01 | Phiên chưa đăng nhập tạo Booking | 401 | 401 | Vắng mặt | Vắng mặt | Giữ nguyên | Pass |
| NF04-02 | Member gọi danh sách Plan quản trị | 403 | 403 | Vắng mặt | Vắng mặt | Giữ nguyên | Pass |
| NF04-03 | Staff thiếu quyền đọc Plan | 403 | 403 | Vắng mặt | Vắng mặt | Giữ nguyên | Pass |
| NF04-04 | Staff chỉ có `PLAN_VIEW` tạo Plan | 403 | 403 | Vắng mặt | Vắng mặt | Giữ nguyên | Pass |
| NF04-05 | Staff có `PLAN_MANAGE` tạo Plan | 201 | 201 | Vắng mặt | Vắng mặt | Thêm đúng một Plan, xác minh giá, thời hạn và trạng thái | Pass |
| NF04-06 | Member A yêu cầu hủy Booking của Member B | 404 | 404 | `BOOKING_NOT_FOUND` | `BOOKING_NOT_FOUND` | Booking của B và các bảng theo dõi giữ nguyên | Pass |
| NF04-07a | POST thiếu CSRF | 403 | 403 | Vắng mặt | Vắng mặt | Giữ nguyên | Pass |
| NF04-07b | POST gửi CSRF sai | 403 | 403 | Vắng mặt | Vắng mặt | Giữ nguyên | Pass |
| NF04-08 | Member chưa có gói xem lịch trống | 403 | 403 | `MEMBERSHIP_NOT_ACTIVE` | `MEMBERSHIP_NOT_ACTIVE` | Giữ nguyên | Pass |
| NF04-09 | Member hết gói xem lịch sử của mình | 200 | 200 | Vắng mặt | Vắng mặt | Giữ nguyên. Phản hồi chỉ chứa Booking #29 thuộc phiên hiện tại | Pass |

Ở ca Member A gọi hủy Booking của B, HTTP 404 được đối chiếu với `BOOKING_NOT_FOUND` và dữ liệu của fixture. Ở ca Member hết hạn, so sánh chính xác danh sách ID với Booking của tài khoản trong phiên. Các ca từ chối và đọc hợp lệ kiểm tra fingerprint của `bookings`, `payments`, `memberships`, `membership_plans`, `staff_permissions` và `audit_logs`. Ca `PLAN_MANAGE` phải thêm đúng Plan fixture với giá, thời hạn và trạng thái đúng. Không có cookie, token phiên hay mật khẩu trong CSV.

Ma trận xác nhận các tình huống đã liệt kê trên HTTP loopback. **NFR-S02 (HTTPS)**, tất cả endpoint PT và đánh giá bảo mật toàn hệ thống chưa được kiểm thử trong NF-04.
