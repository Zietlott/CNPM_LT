# Đối chiếu code với báo cáo FitZone

| Mục báo cáo | Chốt nghiệp vụ và nội dung cần cập nhật |
| --- | --- |
| FR-A02, NFR-S, mục 4.4 | Áp dụng yêu cầu bảo mật trong báo cáo. Mật khẩu tạm của nhân viên buộc đổi trước khi vào nghiệp vụ. Apache ghi đường dẫn gốc của yêu cầu và mã phản hồi. URL có tham số và địa chỉ giới thiệu bị loại khỏi access log để bảo vệ token. |
| BR12, BR28–BR29 | Giữ luồng ghi thu nhập ngay trong giao dịch hoàn thành buổi tập. Chỉ booking đã thanh toán hợp lệ và không có bản ghi hoàn tiền được tính vào báo cáo thu nhập. Cập nhật sơ đồ/API theo luồng này. |
| FR-M08, BR1, mục 2.5.3 | Giữ kỳ hạn theo số ngày của từng gói và tính cả ngày hết hạn theo giờ Việt Nam. Đây là cách các gói 30, 90, 180 và 365 ngày đã được bán và lưu trong DB. Member gia hạn sau khi hết hạn, kỳ mới bắt đầu ngày thanh toán thành công. Thiết kế này dùng một gói có hiệu lực tại một thời điểm và tránh sửa hồi tố ngày cuối của dữ liệu hiện có. Sửa đặc tả `[start_date, end_date)`, công thức cộng tháng, kỳ gia hạn nối trước khi hết hạn và các ca kiểm thử tương ứng. |
| FR-M07/M09, mục 2.5.2 | Theo báo cáo về thẻ thử nghiệm và tạo Payment Pending cùng Membership. Hạn thanh toán là 24 giờ từ lúc đăng ký hoặc gia hạn, dùng chung cho các lần thử lại của yêu cầu. Sau hạn, yêu cầu chuyển Cancelled và Payment Pending chuyển Failed. |
| FR-A13, mục 2.2.2 và 2.5.2 | Giữ thao tác Admin đã được yêu cầu trên FitZone. Admin được xử lý giao dịch **PT demo** đang Pending khi lượt giữ chỗ còn hạn. Hệ thống kiểm tra lại giao dịch, chuyển trạng thái booking theo kết quả và ghi audit log. Staff có PAYMENT_VIEW chỉ tra cứu. Giao dịch Membership đi qua luồng thẻ thử nghiệm của hội viên. Sửa các câu cấm Admin xác nhận mọi loại Payment cho đúng phạm vi này. |
| FR-A03–A07, FR-A10, FR-A16–A17 | Ghi quyền MEMBER_MANAGE, ACCOUNT_LOCK, MEMBERSHIP_VIEW và MEMBERSHIP_MANAGE theo thao tác. Code dùng tên PT_MANAGE cho quyền quản lý PT. Xóa cứng hội viên dành cho Admin và còn phụ thuộc ràng buộc dữ liệu. Trang Tổng quan nghiệp vụ dành cho Admin. Staff có REPORT_VIEW được xem Doanh thu gói hội viên và Thu nhập PT, còn PAYMENT_VIEW dùng cho Lịch sử thanh toán. |
| NFR-S02, NFR-R06–R07 | Ghi cấu hình HTTPS và dịch vụ sao lưu định kỳ theo hướng dẫn chạy. Đính kèm kết quả kiểm thử local với phiên bản và cỡ dữ liệu. Giữ kết quả tải dài hạn và triển khai công khai ở trạng thái chưa xác minh cho đến khi có bằng chứng. |

Trong Chương 5, 6 và Phụ lục B, dùng ảnh giao diện và kết quả chạy thực tế để thay các chỗ giữ chỗ từ bản thiết kế.

## Kết quả kiểm thử sau khi sửa

- Kiểm thử trên Chrome bằng Docker riêng với PHP 8.3 và MariaDB 11.4. Đã chạy luồng đổi mật khẩu tạm, quyền Staff, bảng tổng quan, hai kết quả thẻ thử nghiệm và mở link từ Mailpit. Access log ghi đường dẫn yêu cầu đặt lại mật khẩu với tham số bị lược bỏ.
- Gói chờ 26 giờ chuyển Cancelled, Payment chuyển Failed và chạy lại tác vụ không tạo lịch sử trùng. Đã ép lỗi ghi giữa giao dịch để kiểm tra rollback. Bộ test Booking theo quy trình, ranh giới ngày hết hạn và đặt lịch đồng thời đều chạy qua.
- Chứng chỉ localhost đã được xác minh khi kết nối qua HTTPS. Cookie phiên có Secure và HttpOnly. Bản sao định kỳ tạo được nhiều file và khôi phục được vào MariaDB trống.
- Bài đo ngắn qua HTTPS dùng 18 tài khoản, 331 booking và 347 giao dịch. Đăng nhập P95 123 ms, xem gói 7 ms, danh sách PT 7 ms, lịch PT 39 ms. Một đợt 20 lượt mở bảng booking khi kết nối còn lạnh có lượt lên 5,18 giây. Sau khi làm nóng, lượt chậm nhất trong một đợt là 116 ms. Kết quả này chưa đủ để kết luận về tải kéo dài hoặc môi trường triển khai công khai.
