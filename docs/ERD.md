# ERD – Fitness Center Membership & PT Booking App

Sơ đồ Mermaid (xem trực tiếp trên GitHub/GitLab hoặc dán vào https://mermaid.live để xuất PNG).

## Khởi tạo database cho dự án

Import [schema.sql](../database/schema.sql) vào MariaDB để tạo database `fitness_center` trống, rồi import [seed.sql](../database/seed.sql) để thêm tài khoản và dữ liệu mẫu. Với Docker, Compose nạp hai tệp này khi khởi tạo volume database mới. [Cấu hình Compose](../compose.yaml#L50-L65)

- **Trong Docker**, `web` và `booking-worker` kết nối `DB_HOST=db`, `DB_PORT=3306` qua mạng Compose. Cổng `3306` là cổng nội bộ của MariaDB. Dịch vụ `db` trong cấu hình hiện tại không có ánh xạ `ports` ra host. Cổng thường dùng để mở ứng dụng trên host là `8080` (`FITZONE_PORT`, ánh xạ tới cổng `80` của web). [Cấu hình Compose](../compose.yaml#L3-L65)
- **Ngoài Docker**, cấu hình PDO mặc định dùng `DB_HOST=127.0.0.1` và `DB_PORT=3306` khi các biến này chưa được đặt. Nếu MariaDB trên máy chạy ở cổng khác, đặt `DB_PORT` theo cổng thực tế. Có thể cấu hình `DB_NAME`, `DB_USER` và `DB_PASS` theo môi trường. [Cấu hình kết nối PDO](../backend/config/database.php#L16-L37)

Các view trong `schema.sql` cung cấp tên trường mà code PHP hiện dùng. Sơ đồ thể hiện các bảng vật lý, khóa và trường nghiệp vụ chính. Bội số ở mỗi đầu quan hệ phản ánh khả năng nhận `NULL` và tính duy nhất của khóa ngoại trong DDL.

```mermaid
erDiagram
    users ||--o| member_profiles : "1-1 (Member)"
    users ||--o| pt_profiles : "1-1 (PT)"
    users ||--o| staff_profiles : "user_id"
    users ||--o{ staff_permissions : "staff_id"
    users ||--o{ staff_permissions : "granted_by"
    users ||--o{ auth_sessions : has
    users ||--o{ password_reset_tokens : has
    users ||--o{ notifications : receives
    users |o--o{ audit_logs : "actor_id"

    membership_plans ||--o{ memberships : "plan_id"
    users ||--o{ memberships : "member_id"
    memberships ||--o{ membership_status_history : logs
    users |o--o{ membership_status_history : "changed_by"
    memberships |o--o{ memberships : "renewed_from_id"

    users ||--o{ schedules : "pt_id"
    users ||--o{ trainer_leaves : "pt_id"
    users ||--o{ bookings : "member_id"
    users ||--o{ bookings : "pt_id"
    users |o--o{ bookings : "cancelled_by"
    schedules ||--o{ bookings : "schedule_id"
    memberships ||--o{ bookings : "membership_id"

    users ||--o{ payments : "member_id"
    bookings |o--o{ payments : "booking_id (nullable)"
    memberships |o--o{ payments : "membership_id (nullable)"
    payments ||--o| refunds : "payment_id (UNIQUE)"
    bookings ||--o{ refunds : "booking_id"

    bookings ||--o{ booking_change_requests : has
    users ||--o{ booking_change_requests : "requested_by"
    users |o--o{ booking_change_requests : "reviewed_by"
    schedules ||--o{ booking_change_requests : "old_schedule_id"
    schedules ||--o{ booking_change_requests : "new_schedule_id"

    bookings ||--o| pt_earnings : "booking_id (UNIQUE)"
    users ||--o{ pt_earnings : "pt_id"

    users {
        bigint id PK
        varchar email UK "Có thể NULL với PT"
        varchar username UK
        varchar phone UK
        varchar password_hash
        varchar full_name
        enum role "Member|PT|Staff|Admin"
        enum status "Active|Locked|Disabled"
    }
    member_profiles {
        bigint user_id PK,FK
        date date_of_birth
        varchar emergency_contact
    }
    pt_profiles {
        bigint user_id PK,FK
        varchar specialty
        decimal hourly_rate
        enum approval_status
        tinyint accepting_bookings
    }
    staff_profiles {
        bigint user_id PK,FK
        date date_of_birth
        enum gender
    }
    staff_permissions {
        bigint id PK
        bigint staff_id FK
        varchar permission "UK(staff_id,permission)"
        bigint granted_by FK
    }
    auth_sessions {
        bigint id PK
        bigint user_id FK
        char token_hash UK
        datetime expires_at
        datetime revoked_at
    }
    auth_login_attempts {
        char attempt_key PK
        tinyint attempts
        datetime first_attempt_at
        datetime last_attempt_at
        datetime locked_until
    }
    password_reset_tokens {
        bigint id PK
        bigint user_id FK
        char token_hash UK
        datetime expires_at
        datetime used_at
    }
    membership_plans {
        bigint id PK
        varchar name UK
        decimal price
        int duration_days
        enum status "Active|Discontinued"
    }
    memberships {
        bigint id PK
        bigint member_id FK
        bigint plan_id FK
        bigint renewed_from_id FK "Nullable"
        varchar plan_name_snapshot
        decimal price_snapshot
        int duration_days_snapshot
        date start_date
        date end_date
        enum status "PendingPayment|Active|Expired|Cancelled"
    }
    membership_status_history {
        bigint id PK
        bigint membership_id FK
        bigint changed_by FK "Nullable"
        varchar old_status
        varchar new_status
        datetime changed_at
    }
    schedules {
        bigint id PK
        bigint pt_id FK
        datetime start_at "UK(pt_id,start_at)"
        datetime end_at
        enum status "Open|Closed"
    }
    trainer_leaves {
        bigint id PK
        bigint pt_id FK
        date leave_date
        time start_time "NULL = cả ngày"
        time end_time
        varchar reason
    }
    bookings {
        bigint id PK
        bigint member_id FK
        bigint pt_id FK
        bigint schedule_id FK
        bigint membership_id FK "Kỳ gói dùng cho ngày tập"
        datetime start_at
        datetime end_at
        int duration_minutes
        decimal fee_snapshot
        varchar note
        enum status "AwaitingPayment|Pending|Confirmed|Completed|Expired|Cancelled|Rejected"
        datetime hold_expires_at
        bigint cancelled_by FK "Nullable"
    }
    payments {
        bigint id PK
        bigint member_id FK
        bigint booking_id FK "NULL nếu là Membership"
        bigint membership_id FK "NULL nếu là Booking"
        decimal amount
        enum status "Pending|Success|Failed"
        varchar transaction_code UK
    }
    refunds {
        bigint id PK
        bigint payment_id FK,UK
        bigint booking_id FK
        decimal amount
        enum status "Pending|Success|Failed"
    }
    booking_change_requests {
        bigint id PK
        bigint booking_id FK
        bigint requested_by FK
        bigint old_schedule_id FK
        bigint new_schedule_id FK
        datetime new_start_at
        datetime new_end_at
        bigint reviewed_by FK "Nullable"
        varchar reason
        enum status "Pending|Approved|Rejected|Withdrawn"
    }
    pt_earnings {
        bigint id PK
        bigint pt_id FK
        bigint booking_id FK,UK
        decimal amount
        enum payment_status "Paid|Pending"
    }
    notifications {
        bigint id PK
        bigint user_id FK
        tinyint is_read
    }
    audit_logs {
        bigint id PK
        bigint actor_id FK "Nullable"
        varchar action
        json old_value
        json new_value
    }
```

## Ràng buộc quan trọng ở tầng SQL và Service

| Quy tắc nghiệp vụ | SQL | Service |
|---|---|---|
| Schedule chứa các buổi tập của PT | Mỗi Booking bắt buộc tham chiếu đúng một Schedule qua FK `bookings.schedule_id`. Chỉ mục `idx_bookings_schedule_time` tra cứu theo khung và thời gian. Quan hệ Schedule → Booking là 1–N, với 0 hoặc nhiều Booking trên mỗi Schedule. | Một Schedule là khung làm việc có thể chứa nhiều Booking không chồng lấn. Buổi tập phải nằm trong khung, kéo dài 30–180 phút và theo bước 15 phút. |
| Chống trùng giờ Booking của PT hoặc Member | `CHECK` thời điểm bắt đầu nhỏ hơn thời điểm kết thúc. | Trong transaction, khóa dữ liệu và kiểm tra giao nhau theo `start_at` và `end_at`. Tính các Booking `Pending`, `Confirmed` hoặc `AwaitingPayment` còn hạn giữ chỗ. [Luồng tạo Booking](../backend/services/BookingService.php#L483-L645) · [Kiểm tra thời lượng](../backend/services/BookingService.php#L2115-L2134) · [Kiểm tra chồng lấn](../backend/services/BookingService.php#L2198-L2230) |
| Không có hai Payment cùng trạng thái `Pending` hoặc cùng trạng thái `Success` cho một đối tượng | Các cột sinh `pending_booking_id`, `pending_membership_id`, `success_booking_id`, `success_membership_id` có `UNIQUE` riêng. | Lấy lại Payment `Pending` hoặc tạo lần thử mới khi đủ điều kiện theo từng luồng. |
| Payment thuộc đúng một Membership **hoặc** một Booking | `CHECK ck_payments_one_target`. Mỗi FK đích có thể `NULL` riêng lẻ. | Kiểm tra giao dịch thuộc đúng đối tượng và hội viên khi xử lý thanh toán. |
| Chống hoàn tiền trùng | `refunds.payment_id` có `UNIQUE`. | Luồng hủy hoặc từ chối tạo yêu cầu hoàn tiền dựa trên Payment hợp lệ. |
| Mỗi Booking có tối đa một bản ghi thu nhập PT | `pt_earnings.booking_id` là FK có `UNIQUE`. Quan hệ Booking → PT Earnings là 1 → 0..1. | Ghi thu nhập khi hoàn thành Booking đủ điều kiện. |
| Mỗi Member có tối đa một Membership `Active` | `memberships.active_member_id` là cột sinh có `UNIQUE`. | Kiểm tra ngày hiệu lực khi sử dụng gói. |
| Booking liên kết kỳ Membership bao phủ ngày tập | `bookings.membership_id` bắt buộc tham chiếu một bản ghi `memberships.id`. Một kỳ Membership có thể được nhiều Booking tham chiếu. [FK và cột lưu](../database/schema.sql#L190-L221) | Khi tạo Booking và khi duyệt đổi lịch, kiểm tra kỳ `Active` thuộc hội viên và bao phủ toàn bộ buổi tập theo ngày tại Việt Nam, tính cả `start_date` và `end_date`. Khi duyệt sang kỳ khác, cập nhật `membership_id`, `schedule_id`, `start_at` và `end_at` trong cùng transaction. Nếu đổi lịch không hợp lệ hoặc transaction thất bại, Booking giữ dữ liệu trước đó. Phí `fee_snapshot` và Payment đã lưu giữ nguyên khi đổi lịch. [Tạo Booking](../backend/services/BookingService.php#L561-L612) · [Xác thực hai mốc giờ](../backend/services/BookingService.php#L869-L893) · [Duyệt đổi lịch và rollback](../backend/services/BookingService.php#L1516-L1597) |
| Mỗi Booking có tối đa một yêu cầu đổi lịch `Pending` | `booking_change_requests.pending_booking_id` là cột sinh có `UNIQUE`. Cặp `new_start_at`, `new_end_at` lưu thời gian đề nghị và có `CHECK` đúng thứ tự. | Giữ lịch gốc khi gửi yêu cầu. Kiểm tra lại khung và điều kiện trước khi duyệt. |
| Token đặt lại mật khẩu dùng một lần | Lưu `used_at` và đặt `UNIQUE` cho `token_hash`. | Kiểm tra token chưa dùng và còn hạn trước khi xác nhận. |
| Khung giờ làm việc hợp lệ | `CHECK` thời điểm bắt đầu nhỏ hơn thời điểm kết thúc và `UNIQUE(pt_id, start_at)` trên `schedules`. | Kiểm tra khung giờ chồng lấn và ngày nghỉ PT. |
| Giữ lịch sử khi thay đổi giá | `memberships` lưu tên, giá và thời lượng trong các trường `*_snapshot`. `bookings` lưu phí trong `fee_snapshot`. | Lấy giá tại thời điểm tạo yêu cầu gói hoặc giữ chỗ. |

## Quy ước thiết kế đang áp dụng

1. Thời điểm của lịch tập được lưu theo UTC. Hệ thống chuyển sang giờ Việt Nam (UTC+7) để hiển thị và đối chiếu ngày tập.
2. Gia hạn tạo một Membership mới liên kết kỳ cũ qua `renewed_from_id`. Kỳ mới được kích hoạt khi Payment chuyển `Success`.
3. Các cột sinh kết hợp `UNIQUE` áp dụng tính duy nhất có điều kiện theo trạng thái.
4. Quyền Staff được lưu bằng mã chuỗi trong `staff_permissions.permission`. Bộ mã được kiểm tra theo từng thao tác ở backend. [Kiểm tra quyền](../backend/helpers/permissions.php) · [Đối chiếu quyền nghiệp vụ](REPORT_ALIGNMENT.md)
5. Worker đối chiếu điều kiện hủy gói theo kỳ hiện được lưu trong `bookings.membership_id`. Sau khi Booking đã chuyển hợp lệ sang kỳ mới, việc hủy kỳ cũ không kích hoạt điều kiện hủy Booking theo gói. [Worker đối chiếu kỳ liên kết](../backend/services/BookingService.php#L659-L679)
