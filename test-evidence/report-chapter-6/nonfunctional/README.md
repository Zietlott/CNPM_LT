# Minh chứng kiểm thử phi chức năng

Ngày 07/12/2026, Windows với PHP 8.2.12, MariaDB 10.4.32 và 10 tiến trình PHP HTTP loopback. Lệnh chạy trên bản sao tạm là `powershell.exe -NoProfile -ExecutionPolicy Bypass -File tests/run_pcl_system_integration.ps1 -Nonfunctional`. MariaDB nguồn và đích dùng datadir và cổng công bố qua loopback riêng. Kết quả **17/17 ca** theo tiêu chí trong [Bảng 6.14](bang_6_14.md).

- **NF-01.** Mỗi thao tác có 3 lượt làm nóng và 20 lượt đo hợp lệ, tổng cộng 80 mẫu tính kết quả. Dùng cURL ghi thời gian yêu cầu HTTP tính bằng ms. P95 là phần tử thứ `ceil(0,95 × n)` của dãy tăng dần. Đánh giá theo Max, ngưỡng 2.000 ms cho đăng nhập và hai danh sách, 3.000 ms cho tạo Booking. [Số đo](performance-results.csv) · [Mẫu thô](run/NF-01-raw.csv)
- **NF-02.** Runner giữ đủ ba đợt mười Member và gọi thêm cùng phép kiểm tra với **hai Member**, một PT và một Schedule trong bản sao tạm. Hai request có hai worker, HTTP 201 và 409. SQL còn một Booking giữ chỗ và một Payment Pending cùng Booking ID. [Hai Member](run/NF-02-two-members.json) · [Ba đợt gốc](run/NF-02-concurrency.csv)
- **NF-03–NF-05.** Có SQL hậu kiểm chống đặt trùng, ma trận bảo mật HTTP và log backup/restore. Lượt XAMPP dùng client dump/import. Lượt Docker lịch sử chạy job backup một lần. [Kết quả nguyên bản](run/run-observations.json) · [Log runner](run/runner-output.txt) · [Log Docker lịch sử](../../nonfunctional/docker/NF-05-backup-restore.log)

Docker không chạy lại vì CLI không kết nối được Docker Engine. HTTPS (NFR-S02), lịch sao lưu tự lặp (NFR-R06), Apache và tải kéo dài/quy mô vận hành không được xác minh trong lượt này. Phép thử hai Member là minh chứng bổ sung của NF-02.

[Hình 6.6 HTTP](../final-evidence/hinh_6_6_nf02_http.png) · [Hình 6.6 hậu kiểm](../final-evidence/hinh_6_6_nf02_database.png) · [Hình 6.7](../final-evidence/hinh_6_7_nf01_performance.png) · [Hình 6.8a](../final-evidence/hinh_6_8_nf05_backup_restore.png) · [Hình 6.8b](../final-evidence/hinh_6_8_nf05_data_verification.png) · [Quan sát bổ sung trên bản sao](../summary/observation-only.diff).
