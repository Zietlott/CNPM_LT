# 6.3.4. Kết quả kiểm thử phi chức năng FitZone

Dùng bảng dưới cho **Bảng 6.14**, tại mục **6.3.4.c**, sau đoạn thiết kế và trước Hình 6.6. Dùng số liệu của **Docker PHP 8.3.37, MariaDB 11.4.13** ngày 06/12/2026. Lượt XAMPP PHP 8.2.12 và MariaDB 10.4.32 có cùng trạng thái ở 17 ca. Hai lượt dùng schema và fixture độc lập với hệ thống chính, cơ sở dữ liệu đích restore luôn là một instance mới. [Môi trường và dữ liệu gốc Docker](docker/run-observations.json) · [Dữ liệu gốc XAMPP](run-observations.json)

| Mã | Tiêu chí | Kết quả thực tế trên Docker | Số ca | Pass | Fail | Blocked | Not Run | Minh chứng |
| --- | --- | --- | ---: | ---: | ---: | ---: | ---: | --- |
| NF-01 | Đo 20 lượt hợp lệ mỗi thao tác. NFR-P01 tối đa 2.000 ms, NFR-P02 tối đa 3.000 ms. | P95 đăng nhập **123,264 ms**, danh sách gói **52,622 ms**, danh sách PT **35,965 ms**, tạo Booking **44,842 ms**. Tất cả giá trị lớn nhất đều thấp hơn ngưỡng tương ứng. | 4 | 4 | 0 | 0 | 0 | [Bảng đo và dữ liệu thô](NF-01-summary.md) |
| NF-02 | 10 Member cùng PT và một khung giờ, tối đa một Booking giữ chỗ hợp lệ mỗi đợt. | Cả **3/3 đợt** đều 1 HTTP 201, 9 HTTP 409, SQL có 1 Booking và 1 Payment. Không phát hiện 1213, 1205, HTTP 5xx hoặc timeout. | 1 | 1 | 0 | 0 | 0 | [HTTP và SQL hậu kiểm](NF-02-database-check.md) |
| NF-03 | Một Member đặt với hai PT trong cùng khoảng giờ, tối đa một Booking còn hiệu lực. | 1 HTTP 201, 1 HTTP 409. SQL có 1 Booking giữ chỗ và 1 Payment đúng tiền, cùng Booking ID. | 1 | 1 | 0 | 0 | 0 | [Kết quả hai runtime](NF-03-results.md) |
| NF-04 | Xác thực, quyền, chủ sở hữu, CSRF và phạm vi Membership. | **10/10** đúng mã HTTP, mã lỗi nếu có và kết quả hậu kiểm DB. Tách CSRF thiếu và CSRF sai thành hai ca. | 10 | 10 | 0 | 0 | 0 | [Ma trận bảo mật đối chiếu DB](NF-04-security-report.md) |
| NF-05 | Tạo bản dump bằng job, nạp vào MariaDB trống và đối chiếu cấu trúc/dữ liệu. | Job và restore exit 0. Khớp **20 bảng, 8 view**, fingerprint toàn bộ dữ liệu và **33 FK**. Hai DB có 0 dòng mồ côi. | 1 | 1 | 0 | 0 | 0 | [Log job và kiểm tra tính toàn vẹn](NF-05-backup-restore.md) |
| **Tổng** | | | **17** | **17** | **0** | **0** | **0** | |

NF-02 có 3 lượt lặp lại mỗi runtime, vẫn là một ca được thiết kế. NF-01 có 80 mẫu đo hợp lệ mỗi runtime, vẫn là bốn ca. Mức tải lớn hơn, HTTPS, Apache và lịch chạy tự động 24 giờ của backup nằm ngoài bộ 17 ca. NF-05 đã chạy job thực ở chế độ `--once`, xác nhận NFR-R07 về khôi phục. Chu kỳ sao lưu định kỳ của NFR-R06 đã đọc từ cấu hình và chưa chạy kiểm chứng trong lượt này. Kết quả 0 deadlock chỉ áp dụng các đợt đã chạy. [Nguồn cấu hình job](../../backend/jobs/backup-database.sh)

## Ảnh minh chứng và vị trí trong Word

Mở PowerShell tại `C:\xampp\htdocs\CNPM_LT`. Mỗi hình lấy từ kết quả đã lưu. Khi phần cần chụp hiện rõ, nhấn **Win + Shift + S**, chọn vùng chữ và lưu PNG. Dùng các vị trí `[CHÈN HÌNH ...]` đang có ở mục **6.3.4.c**, ngay sau Bảng 6.14. Mỗi hình giữ chú thích Word ngay dưới ảnh.

### Hình 6.6 — Đặt lịch đồng thời và SQL hậu kiểm

```powershell
Get-Content .\test-evidence\nonfunctional\NF-02-responses.log -TotalCount 12
```

Chụp từ dòng tiêu đề xuống hết ba dòng `SQL postcheck` của các đợt, có cả cột **HTTP 201**, **HTTP 409**, **Booking** và **Payment**. Lưu `Hinh_6_6_DongThoi_SQL.png`. Giữ chú thích **Hình 6.6. Kết quả kiểm thử xử lý đồng thời và chống Double Booking.**

### Hình 6.7 — Thời gian phản hồi của bốn thao tác

Mở [NF-01-summary.md](NF-01-summary.md) trong VS Code, nhấn **Ctrl + Shift + V** để xem Markdown. Chụp tiêu đề **Bộ số liệu chính dùng cho Hình 6.7**, dòng môi trường Docker và toàn bộ bảng 4 dòng có P95, Max và ngưỡng. Lưu `Hinh_6_7_ThoiGianPhanHoi.png`. Chú thích **Hình 6.7. Kết quả đo thời gian phản hồi các thao tác trọng tâm.**

### Hình 6.8 — Sao lưu và khôi phục MariaDB

```powershell
Get-Content .\test-evidence\nonfunctional\docker\NF-05-backup-restore.log |
  Select-String '^(SOURCE|DESTINATION|BACKUP JOB|DUMP exit|RESTORE exit|STRUCTURE objects|STRUCTURE foreign_keys |DATA (users|memberships|bookings|payments) )'
```

Chụp vùng có dòng **Backup saved**, **RESTORE exit=0**, **objects source=28 restored=28**, **foreign_keys source=33 restored=33** và một vài dòng số bản ghi khớp. Lưu `Hinh_6_8_BackupRestore.png`. Giữ chú thích **Hình 6.8. Minh chứng kiểm tra sao lưu và khôi phục MariaDB thử nghiệm.** [Log đầy đủ](docker/NF-05-backup-restore.log)

Mục 2.4 của Word nêu NFR-P01/P02 theo thời gian tối đa. Phụ lục B hiện có số đo lịch sử tại **TC-Q01**. Nếu sử dụng số liệu Docker mới cho TC-Q01, điền các P95 theo Bảng 6.14, ghi ngày kiểm thử và dẫn Hình 6.7 cùng [CSV gốc](docker/NF-01-raw.csv).
