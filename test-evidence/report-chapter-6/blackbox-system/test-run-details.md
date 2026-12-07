# Phân biệt baseline, lượt lỗi và lượt mới

| Lượt | Phạm vi và kết quả | Nguồn |
| --- | --- | --- |
| Baseline lịch sử 06/12/2026 | 45/45 Pass. CSV lịch sử có thêm 4 dòng tổng hợp Unit, chỉ đếm 45 mã Regression | [CSV lịch sử](../../integration/regression-results.csv) · [Log lịch sử](../../integration/regression-log.txt) |
| Lượt chạy trong sandbox 07/12/2026 | 35 Pass, 4 Fail, 5 Not Run, 1 Blocked. Bốn ca UI timeout trước assertion đầu. Lượt thử lại dừng ở MariaDB 2006 | [Chẩn đoán Chrome trong sandbox](../../regression-runs/20261207-host/chrome-renderer-sandbox.log) |
| Lượt ngoài sandbox đã lưu trước đó | 45/45 Pass. Cùng Chrome và lệnh CDP, renderer trên trang trống trả về 42 ngoài sandbox | [Chẩn đoán ngoài sandbox](../../regression-runs/20261207-host/chrome-renderer-host.log) · [Log thực thi](../../regression-runs/20261207-host/regression-log.txt) |
| Lượt tạo minh chứng 07/12/2026 | 45/45 Pass trên 45 mã duy nhất, 190 assertions. Chrome thực hiện 9 ca UI, MariaDB chạy trên thư mục tạm riêng | [CSV](run/regression-results.csv) · [Log](run/regression-log.txt) · [Mã thoát](run/runner-exit.txt) |

Các ca timeout trước đó là SYS-01-UI, SYS-06-UI, SYS-07-UI và RF-064-UI. SYS-02/03/04/05/08-UI phụ thuộc luồng UI chưa hoàn thành. FEE-INT-01 bị chặn vì SYS-03-UI chưa tạo Booking và xác nhận giá. Phép thử trên `about:blank` tái hiện timeout trước khi tải FitZone. MariaDB 2006 là mất kết nối ở lượt trước và log cũ thiếu dữ liệu máy chủ để truy nguyên. Lượt mới không gặp lại lỗi này. [Kết nối và datadir mới](run/mariadb-status.txt).

## Cách chạy

Runner chuẩn chạy từ PowerShell ngoài sandbox của phiên kiểm thử.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File tests/run_pcl_system_integration.ps1 -Regression -EvidenceDirectory '<thư mục mới>'
```

Để thu số đếm SQL cho hình, lượt này chạy đúng runner trên bản sao tạm của `backend/`, `frontend/`, `database/` và `tests/`. Trong bản sao, thêm các truy vấn chỉ đọc và dòng log `CH6-SYS-TRACE`, `CH6-ROLLBACK-TRACE`. Các assertion và kỳ vọng giữ nguyên. PHP script và nguồn schema của ứng dụng trong repository giữ nguyên. Lệnh dùng một MariaDB test và một PHP built-in server trên hai cổng loopback riêng. [Điểm bổ sung quan sát](../summary/observation-only.diff) · [Runner](../../../tests/run_pcl_system_integration.ps1).
