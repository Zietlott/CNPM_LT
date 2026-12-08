# Hình 6.5 — Rollback khi không ghi được Payment

INT-06 tạo Member fixture **#30** và Schedule **#26** trên MariaDB mới. Runner đặt trigger thử `BEFORE INSERT ON payments` phát lỗi `SQLSTATE 45000` sau bước ghi Booking trong transaction. Thông báo lỗi do fixture là `controlled fixture fault`.

| Điểm quan sát | HTTP | Booking cùng Schedule | Payment cùng Member | Audit Booking của Member |
| --- | --- | ---: | ---: | ---: |
| Trước khi cài trigger | Chưa gửi | 0 | 0 | 0 |
| Ngay sau lượt lỗi | 500 | 0 | 0 | 0 |
| Gỡ trigger và thử lại | 201 | 1 | 1 | 1 |

Runner gỡ trigger trong `finally`. Minh chứng lấy số đếm sau lỗi trước khi thử lại. Không xóa Booking, Payment hoặc Audit để làm sạch số đếm. Đây là bằng chứng rollback và kiểm tra phục hồi sau một lỗi được kiểm soát.

[Hình 6.5](../final-evidence/hinh_6_5_int06_rollback.png) · [Dòng CH6-ROLLBACK-TRACE](../blackbox-system/run/regression-log.txt#L192-L199) · [Đoạn trích HTTP và lỗi phía server](../blackbox-system/run/int-06-http-excerpt.txt) · [Mã INT-06](../../../tests/test_pcl_system_integration.php#L659-L676).
