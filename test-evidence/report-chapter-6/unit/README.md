# Minh chứng Unit Test

Chạy ngày 07/12/2026 trên Windows, từ thư mục gốc repository.

- `& 'C:\xampp\php\php.exe' tests/test_booking_unit.php`
- `php tests/test_booking_unit.php`
- `node --test tests/test_booking_quote.js`

PHP 8.2.12 và 8.5.10 đều có **33 Pass, 120 assertions và exit 0**. Hai phiên bản PHP chạy cùng 33 ca. Kiểm tra báo giá JavaScript đạt **12/12**, exit 0 trên Node.js 24.21.0. Hai ảnh Hình 6.2 chụp kết quả lần chạy lại trên từng phiên bản PHP ngày 08/12. Cả hai listing giữ nguyên phương thức nguồn, thêm khai báo lớp bao quanh để là đoạn PHP hợp lệ về cú pháp.

[Hình 6.2 PHP 8.2.12](../final-evidence/hinh_6_2_php_8_2_12.png) · [Hình 6.2 PHP 8.5.10](../final-evidence/hinh_6_2_php_8_5_10.png) · [Log PHP 8.2 ngày 07/12](php_8_2_result.txt) · [Log PHP 8.5 ngày 07/12](php_8_5_result.txt) · [Log JavaScript](js_quote_result.txt).
