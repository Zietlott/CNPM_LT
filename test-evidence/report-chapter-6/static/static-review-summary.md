# Hình 6.1 — Rà soát tĩnh ST-05.2

Hình 6.1 là bảng tổng hợp từ biên bản rà soát, mã nguồn hiện tại và log hồi quy quyền. Log hồi quy cung cấp thêm bằng chứng thực thi cho phát hiện tĩnh.

| Mã | Phát hiện khi rà soát | Tình trạng hiện tại |
| --- | --- | --- |
| ST-04.3 | Tài liệu cũ giới hạn Booking trên một Schedule theo thiết kế cũ | ERD hiện ghi quan hệ 1–N. Service kiểm tra khoảng thời gian giao nhau |
| ST-04.4 | ERD cũ ghi cổng MariaDB mặc định 3307 | ERD hiện phân biệt `db:3306` trong mạng Docker và `DB_PORT` của môi trường local |
| ST-05.2 | Tài liệu cũ và Controller từng dùng `MEMBERSHIP_MANAGE` trong luồng danh mục gói | API và Controller dùng `PLAN_VIEW` hoặc `PLAN_MANAGE` để đọc. Tạo, sửa và ngừng bán yêu cầu `PLAN_MANAGE`. Admin được phép qua helper. Hồi quy 28/28 |
| ST-06.3 | Thứ tự lấy khóa khác nhau có khả năng gây deadlock | Đã chỉnh thứ tự lấy khóa. Bộ Regression hiện có ca chạy đồng thời |
| ST-06.4 | Điều kiện gói lệch giữa API lịch trống và giao diện | Lịch trống yêu cầu gói còn hiệu lực. Hội viên hết gói vẫn được xem lịch sử của chính mình |
| ST-06.5 | Duyệt đổi lịch sang kỳ mới từng giữ `membership_id` cũ | Kỳ gói và lịch được cập nhật trong cùng transaction, phí và Payment giữ nguyên |

Checklist CSV chứa **32 hạng mục** thuộc ST-01 đến ST-06. Biên bản gốc có 12 mục phù hợp tĩnh, 5 mục đã truy vết code, 6 sai lệch tài liệu, 4 mục thiếu nguồn đối chiếu, 2 đề xuất và 3 nguy cơ. Các tài liệu nguồn cũ đã rời workspace được truy vết qua biên bản lịch sử.

[Checklist](../../static/static-review.csv) · [Biên bản](../../static/static-review.md) · [Đối chiếu trước/sau](../../../docs/REPORT_ALIGNMENT.md) · [API](../../../backend/api/membership/manage-plans.php#L17-L34) · [Controller](../../../backend/controllers/MembershipController.php#L119-L171) · [Log quyền](plan-permission-results.txt).
