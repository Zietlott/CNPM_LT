# Hình 6.8 — Sao lưu và khôi phục NF-05

Ngày 07/12/2026, runner xác minh hai instance MariaDB tạm có datadir riêng. Nguồn ở loopback 57182. Đích ở loopback 61747 và chưa có schema trước khi nạp. Nguồn được dump bằng `mysqldump --single-transaction --quick --skip-lock-tables --no-tablespaces`. Đích được nạp bằng client `mysql`. Cả hai chương trình trả exit 0.

| Mục | Kết quả |
| --- | --- |
| Bản dump | 83.149 byte, SHA-256 có trong log runner |
| Cấu trúc | 28 đối tượng gồm 20 bảng và 8 view. Định nghĩa cột, chỉ mục, ràng buộc và quy tắc của 33 FK khớp |
| Dữ liệu | Số bản ghi và fingerprint SHA-256 của từng bảng/view khớp |
| Hậu kiểm FK | 0 bản ghi mồ côi ở cả nguồn lẫn đích |

**NFR-R07 Pass trong lượt thử.** Lượt Docker lịch sử còn xác minh job backup với `--once`. **NFR-R06 Not Run** đối với việc tự lặp qua chu kỳ 24 giờ. File dump chứa fixture được tạo và dọn trong thư mục tạm. Bộ minh chứng giữ log và fingerprint.

[Hình 6.8a](../final-evidence/hinh_6_8_nf05_backup_restore.png) · [Hình 6.8b](../final-evidence/hinh_6_8_nf05_data_verification.png) · [Log dump, restore và đối chiếu số dòng](run/NF-05-backup-restore.log) · [Kết quả có cấu trúc](run/run-observations.json) · [Log Docker lịch sử](../../nonfunctional/docker/NF-05-backup-restore.log).
