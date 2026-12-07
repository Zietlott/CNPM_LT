# Minh chứng Unit Test

Chạy ngày 07/12/2026 trên Windows, từ thư mục gốc repository.

- `& 'C:\xampp\php\php.exe' tests/test_booking_unit.php`
- `php tests/test_booking_unit.php`
- `node --test tests/test_booking_quote.js`

PHP 8.2.12 và 8.5.10 đều có **33 Pass, 120 assertions và exit 0**. Hai lượt PHP chạy lại cùng 33 ca. Kiểm tra báo giá JavaScript đạt **12/12**, exit 0 trên Node.js 24.21.0. Hình 6.2 là bảng tổng hợp từ log thật. Cả hai listing giữ nguyên phương thức nguồn, thêm khai báo lớp bao quanh để là đoạn PHP hợp lệ về cú pháp.

[Hình 6.2](hinh_6_2.png) · [PHP 8.2](php_8_2_result.txt) · [PHP 8.5](php_8_5_result.txt) · [Log JavaScript](js_quote_result.txt).
