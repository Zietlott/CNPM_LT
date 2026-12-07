# Bảng 6.14 — Kiểm thử phi chức năng

Lượt XAMPP ngày 07/12/2026. 17 ca gồm 4 phép đo theo nhóm thao tác, 1 NF-02, 1 NF-03, 10 NF-04 và 1 NF-05. Phép thử hai Member chỉ bổ sung minh chứng cho NF-02.

| Mã | NFR liên quan | Expected | Actual | Trạng thái | Minh chứng |
| --- | --- | --- | --- | --- | --- |
| NF-01 | NFR-P01, NFR-P02 | Mỗi thao tác có 20 mẫu đo hợp lệ. Max ≤ 2.000 ms cho thao tác thường và ≤ 3.000 ms cho tạo Booking. | 4/4 thao tác đạt theo Max. Xem P95 và Max từng thao tác trong bảng số đo. | Pass | [Số đo](performance-results.csv) · [Mẫu thô](run/NF-01-raw.csv) |
| NF-02 | Toàn vẹn khi đặt cùng PT/khung giờ | Mỗi đợt chỉ một HTTP 201, các lượt còn lại HTTP 409 và SQL còn một hold hợp lệ. | 3/3 đợt mười Member đạt. Phép diễn giải bổ sung hai Member: 1 HTTP 201, 1 HTTP 409 và 1 hold. | Pass | [Các đợt](run/NF-02-concurrency.csv) · [Hai Member và SQL](run/NF-02-two-members.json) |
| NF-03 | Toàn vẹn khi một Member đặt với hai PT | Cùng thời gian chỉ một Booking hợp lệ. | 1 HTTP 201, 1 HTTP 409. SQL còn 1 Booking. | Pass | [Kết quả và SQL, mục cross](run/run-observations.json) |
| NF-04 | Xác thực, quyền, CSRF, phạm vi và sở hữu | Khớp mã HTTP, mã lỗi nếu có và SQL hậu kiểm của từng ca. | 10/10 ca đạt trên HTTP loopback. HTTPS là tiêu chí ngoài lượt này. | Pass | [Ma trận](run/NF-04-security-results.csv) |
| NF-05 | NFR-R07, khôi phục | Dump và nạp vào MariaDB độc lập, đối chiếu cấu trúc và số dòng/fingerprint. | DUMP exit=0, RESTORE exit=0. Khớp 28 bảng/view, 33 FK. NFR-R06 tự lặp chưa chạy. | Pass | [Log dump/restore](run/NF-05-backup-restore.log) |

[Kết quả nguyên bản](run/run-observations.json) · [Lượt Docker lịch sử](../../nonfunctional/docker/run-observations.json).
