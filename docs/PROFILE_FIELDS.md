# Quy ước hồ sơ Member và PT

## Member

| Trường | Bắt buộc | Ai được xem | Ai được sửa |
|---|---|---|---|
| Họ tên | Có | Member sở hữu, Admin/Staff có quyền quản trị | Member sở hữu; Admin theo nghiệp vụ quản trị |
| Email | Theo quy trình tạo tài khoản | Member sở hữu, Admin/Staff có quyền quản trị | Không sửa tại màn hình hồ sơ hiện tại |
| Số điện thoại | Có | Member sở hữu, Admin/Staff có quyền quản trị | Member sở hữu; Admin theo nghiệp vụ quản trị |
| Ngày sinh | Không | Member sở hữu; Admin/Staff có quyền quản trị | Member sở hữu |
| Giới tính | Không | Member sở hữu; Admin/Staff có quyền quản trị | Member sở hữu |
| Địa chỉ | Không | Member sở hữu; Admin/Staff có quyền quản trị | Member sở hữu |
| Người liên hệ khẩn cấp | Không | Member sở hữu; Admin/Staff có quyền quản trị | Member sở hữu |
| Ghi chú sức khỏe | Không | Trường đã có trong database; chưa hiển thị ở màn hình/API hồ sơ hiện tại để tránh lộ dữ liệu nhạy cảm | Chưa mở chỉnh sửa ở màn hình hiện tại; cần luồng riêng có phân quyền nếu triển khai |

## PT

| Trường | Bắt buộc | Ai được xem | Ai được sửa |
|---|---|---|---|
| Họ tên | Có | Công khai trong danh sách PT; chủ tài khoản và Admin | PT sở hữu; Admin/Staff có quyền PT_MANAGE |
| Chuyên môn | Có | Công khai | PT sở hữu; Admin/Staff có quyền PT_MANAGE |
| Số năm kinh nghiệm | Có (mặc định 0) | Công khai | PT sở hữu; Admin/Staff có quyền PT_MANAGE |
| Giới thiệu | Không | Công khai | PT sở hữu; Admin/Staff có quyền PT_MANAGE |
| Đơn giá theo giờ | Khi PT được mở nhận Booking | Công khai | Chỉ Admin/Staff có quyền PT_MANAGE |
| Ngày sinh, giới tính | Không | PT sở hữu và Admin/Staff có quyền quản trị; không công khai | PT sở hữu |
| Email, số điện thoại | Theo cấp tài khoản | PT sở hữu và Admin/Staff có quyền quản trị | Theo quy trình quản trị tài khoản |
| Trạng thái duyệt, nhận Booking | Có | Công khai trạng thái nhận lịch; chi tiết quản trị chỉ Admin/Staff | Chỉ Admin/Staff có quyền PT_MANAGE |

Ngày sinh và giới tính là dữ liệu tùy chọn, không dùng làm điều kiện chặn đăng ký/đặt lịch. Thông tin liên hệ, địa chỉ, liên hệ khẩn cấp và ghi chú sức khỏe của Member không xuất hiện trong API danh sách/chi tiết PT công khai. PT không thể tự thay đổi đơn giá, trạng thái duyệt hoặc quyền nhận Booking.
