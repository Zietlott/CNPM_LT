# Bảng 6.16 — Tổng hợp kiểm thử FitZone

Lượt xác minh ngày 07/12/2026. Bộ Regression ghi 190 assertions. Trạng thái hạng mục tĩnh theo biên bản, độc lập với Pass/Fail của ca động.

| Nhóm | Số ca/hạng mục | Pass | Fail | Blocked | Not Run | Baseline/lượt lịch sử | Lượt mới và minh chứng |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Rà soát tĩnh | 32 | — | — | — | — | 32 hạng mục rà soát | [Checklist](../../static/static-review.csv) · [Tóm tắt](../static/static-review-summary.md) |
| Unit và hồi quy logic | 73 | 73 | 0 | 0 | 0 | 73 ca sau sửa UT-03, mỗi thiết kế đếm một lần | [Unit](../unit/README.md) · [Quyền](../static/plan-permission-results.txt) |
| PCL và System | 32 | 32 | 0 | 0 | 0 | 32/32 trong baseline 45 ca | [Bảng 6.10](../blackbox-system/bang_6_10.md) |
| Integration | 13 | 13 | 0 | 0 | 0 | 13/13 trong baseline 45 ca | [Bảng 6.12](../integration/bang_6_12.md) · [CSV đủ 13](../blackbox-system/run/regression-results.csv) |
| Phi chức năng | 17 | 17 | 0 | 0 | 0 | 17/17 trong Docker và XAMPP lịch sử | [Bảng 6.14](../nonfunctional/bang_6_14.md) · [Kết quả XAMPP mới](../nonfunctional/run/run-observations.json) |
| Tổng ca động | 135 | 135 | 0 | 0 | 0 | 135 ca trong hồ sơ tổng hợp lịch sử | [Chỉ mục minh chứng và cách đếm](test-evidence-index.md) |

[Cách đếm và phạm vi chưa kiểm chứng](test-evidence-index.md) · [Baseline Regression](../../integration/regression-results.csv).
