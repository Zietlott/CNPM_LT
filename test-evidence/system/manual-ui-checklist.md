# Checklist giao diện FitZone — mục 6.3.2

Các dòng `SYS-01` đến `SYS-08` ghi kết quả HTTP/API. Các dòng `SYS-01-UI` đến `SYS-08-UI` ghi thao tác Chrome. Lượt hoàn chỉnh đạt **8/8 ca UI**. Các bước dưới đây dùng để tái hiện các ca. [Kết quả theo từng mức](system-test-results.csv)

## Mở website thử nghiệm trên Windows

1. Mở PowerShell ở thư mục repository FitZone. Cần `C:\xampp\php\php.exe`, các binary MariaDB trong `C:\xampp\mysql\bin` và cổng loopback còn trống.
2. Chạy lệnh dưới đây. Runner tạo MariaDB trống riêng và khởi động PHP web server với phiên đăng nhập riêng. Thư mục chứa MariaDB đang được nhóm sử dụng nằm ngoài phạm vi runner.

   ```powershell
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File tests/run_pcl_system_integration.ps1 -SkipBrowser -ManualReview
   ```

3. Sau khi bộ ca HTTP chạy xong, giữ cửa sổ PowerShell ở dòng **Press Enter**. Mở URL loopback chính xác được in ở đó. Dòng `Manual fixtures` cho biết email Member, PT, Admin và Staff cùng hai lịch trống. Mật khẩu chỉ dành cho fixture ở hằng `FitZoneChecks::PASSWORD`. [Nguồn fixture](../../tests/test_pcl_system_integration.php)
4. Dùng các hồ sơ trình duyệt khác nhau cho Member, PT, Staff và Admin. Các tab trong cùng hồ sơ có thể dùng chung phiên đăng nhập.
5. Nhấn Enter ở PowerShell khi hoàn tất kiểm tra. Runner dọn các tiến trình và dữ liệu tạm. Chế độ `-ManualReview` lưu kết quả tự động vào thư mục tạm. Runner trả mã thoát 1 khi có ca nghiệp vụ Fail.

## Thao tác và đối chiếu

| Ca UI | Cách làm | Kết quả cần quan sát |
| --- | --- | --- |
| SYS-01-UI | Đăng xuất, mở **Đăng ký**, điền tên, email `.example.test` và số điện thoại fixture mới. Đồng ý điều khoản. Sau khi form báo thành công, đăng nhập đúng tài khoản vừa tạo. | Chuyển tới trang đăng nhập, sau đó mở **Trang chủ hội viên**. |
| SYS-02-UI | Vào **Gói hội viên → Chọn gói tập**, chọn **PCL Demo Plan**. Ở thanh toán, chọn **Quét QR demo** rồi **Mô phỏng thành công**. Mở **Gói của tôi**. | Thấy gói đang hoạt động, ngày bắt đầu và ngày hết hạn. Nếu cần đối chiếu thêm, mở **Lịch sử giao dịch**. |
| SYS-03-UI | Vào **Huấn luyện viên**, chọn PT fixture. Chọn ngày thứ nhất được runner in, thời lượng **45 phút** và khung trống. Kiểm tra màn **Thông tin buổi tập** rồi bấm **Giữ chỗ 15 phút**. | Thấy tổng phí **92.592,59 ₫** khi đơn giá PT là `123456.78`. Booking xuất hiện ở **Lịch tập của tôi** với **Chờ thanh toán**. Ghi mã Booking để đối chiếu những ca sau. |
| SYS-04-UI | Hội viên bấm thanh toán demo. Ở hồ sơ PT, lọc **Chờ xác nhận**, tìm đúng hội viên và giờ, bấm **Xác nhận → Xác nhận lịch**. Tải lại màn hội viên. | Cùng Booking chuyển **Chờ xác nhận**, sau đó **Đã xác nhận**. |
| SYS-05-UI | Tại Booking đã xác nhận, Member chọn **Đổi lịch**, chọn ngày thứ hai runner in và điền lý do. PT lọc **Có yêu cầu đổi lịch** rồi bấm **Duyệt đổi lịch → Đồng ý chuyển lịch**. | Khi còn yêu cầu chờ, lịch cũ vẫn hiện. Sau khi duyệt, đúng Booking hiển thị ngày và giờ mới. |
| SYS-06-UI | Dùng một buổi đã thanh toán, đã xác nhận và qua giờ kết thúc. Vào **Booking & Lịch tập → Chờ xác nhận hoàn thành**, bấm **Đánh dấu hoàn thành → Hoàn tất buổi tập**. Mở **Thu nhập của tôi**. | Buổi tập sang lịch sử hoàn thành. Thu nhập có đúng một dòng cho buổi đó. Nếu lượt manual thiếu fixture đã kết thúc, dùng minh chứng tự động hoặc hẹn chạy sau khi giờ kết thúc đã qua. |
| SYS-07-UI | Admin vào **Tài khoản nội bộ → Chỉnh sửa** Staff fixture. Lưu với quyền **Xem lịch**. Trong cùng phiên Staff, tải lại **Quản lý booking**. Admin mở lại modal, bỏ quyền, lưu, rồi tương tự tải lại trang Staff. | Staff xem được Booking sau cấp. Sau thu hồi, màn hình báo không có quyền xem. |
| SYS-08-UI | Admin vào **Quản lý thông báo → Soạn thông báo**, nhắm đúng email fixture đang hoạt động, chọn loại **Hệ thống**, nhập tiêu đề riêng và gửi. | Bảng có thông báo mới đúng người nhận và loại. Audit Log cần hậu kiểm bằng dữ liệu SQL của `SYS-08`, hoặc `SYS-08-UI` khi lượt tự động có hậu kiểm. |

Nếu modal Admin không mở, kiểm tra trình duyệt có tải được Bootstrap mà trang hiện dùng hay không. Ghi `Blocked` nếu phụ thuộc thiết yếu không tải được. Giữ `Not Run` khi ca chưa được thực hiện và chỉ ghi `Fail` khi quan sát hành vi lệch kỳ vọng.

## Ảnh từ lượt kiểm thử Chrome

- `SYS-03-UI` ghi thời lượng 45 phút và tổng phí `92.592,59 ₫`. [Thông tin buổi tập](fig-6-3-booking-quote.png)
- `SYS-04-UI` ghi trạng thái **Đã xác nhận** sau thao tác của PT. [Lịch tập của tôi](fig-6-4-booking-confirmed.png)
- `SYS-05-UI` ghi thời gian mới của cùng Booking sau khi đổi lịch. [Lịch sau duyệt](fig-6-5-reschedule-approved.png)
