# FASTFOOD — Nền Tảng Đặt Đồ Ăn Trực Tuyến (PHP & MySQL)

> Hệ thống website thương mại điện tử đặt đồ ăn trực tuyến được xây dựng hoàn toàn bằng **PHP 8+ (PDO)**, **MySQL 8+**, **HTML5 / CSS3 / Vanilla JavaScript**, hỗ trợ thanh toán **COD** và **SePay / VietQR** tự động — sẵn sàng chạy trên Laragon/XAMPP hoặc triển khai trực tiếp lên PHP Shared Hosting / VPS.

---

## 1. Công Nghệ Sử Dụng

- **Backend & Server**: PHP 8+ (thuần, không phụ thuộc Composer hay Node.js), Apache (`mod_rewrite` qua `.htaccess`).
- **Cơ sở dữ liệu**: MySQL 8+ / MariaDB (`PDO` với `utf8mb4_unicode_ci`).
- **Frontend**: HTML5, Modular CSS, Vanilla JS (BroadcastChannel + HTTP Polling đồng bộ realtime).
- **Thanh toán Online**:
  - Tạo mã QR động theo chuẩn **SePay VietQR** (`qr.sepay.vn`, có dự phòng `img.vietqr.io`).
  - Hỗ trợ nhận Webhook tự động chuẩn **SePay** (`api/sepay-webhook.php`, chống trùng lặp qua bảng `sepay_transactions`).
- **Cấu hình môi trường**: Nạp biến môi trường từ file `.env` qua [config/env.php](config/env.php).

---

## 2. Tính Năng Chính

### Phía Khách Hàng
- **Khám phá & Tìm kiếm món ăn**: Trang chủ (`index.php`), lọc theo danh mục/từ khóa (`foods.php`), chi tiết món kèm tùy chọn kích cỡ & topping (`food-detail.php`), đánh giá sản phẩm, món yêu thích (`favorites.php`).
- **Giỏ hàng & Thanh toán**: Thêm/sửa/xóa món trong giỏ (`cart.php`), áp dụng mã giảm giá & quy đổi điểm thưởng (`checkout.php`), hỗ trợ **COD** hoặc **SePay / VietQR** (`payment.php`).
- **Theo dõi đơn hàng & Lịch sử**: Theo dõi tiến độ đơn hàng (`order-tracking.php`), lịch sử đơn hàng & đặt lại nhanh (`order-history.php`).
- **Khách hàng thân thiết & Voucher**: Săn voucher công khai, ví voucher cá nhân (`vouchers.php`), tích điểm theo hạng thành viên (`rewards.php`, `profile.php`), voucher sinh nhật tự động (`cron/birthday_vouchers.php`).
- **Tài khoản & Hỗ trợ**: Đăng nhập/Đăng ký (`login.php`, `register.php`), quên mật khẩu với OTP (`forgot-password.php`), Chatbot AI & chat trực tiếp với cửa hàng (`includes/chatbot.php`).

### Phía Quản Trị (`admin/`)
- Quản lý đơn hàng & cập nhật trạng thái đơn realtime.
- Quản lý món ăn, danh mục, biến thể (size/topping), đánh giá khách hàng.
- Quản lý mã giảm giá / Voucher Shop, hạng thành viên, popup quảng cáo và nội dung trang chủ.
- Trò chuyện hỗ trợ khách hàng trực tiếp.

---

## 3. Cấu Trúc Thư Mục Dự Án

```text
phat-trien-website-voi-ai-qthh/
├── admin/                  # Giao diện và API trang quản trị
├── api/                    # Các endpoint PHP (giỏ hàng, voucher, chat, payment-status, sepay-webhook...)
├── assets/                 # Hình ảnh món ăn, logo, icon SVG
├── backend/                # REST API v1 (/api/v1/*) viết bằng PHP OOP + script bảo trì
├── config/                 # env.php (đọc .env), config.php (BASE_URL, SePay), database.php (PDO)
├── cron/                   # Tác vụ định kỳ (tặng voucher sinh nhật)
├── css/                    # Hệ thống CSS module hóa
├── database/               # Dump SQL đầy đủ (fastfood_db.sql) và tool setup_db.php / import_db.bat
├── docs/                   # Tài liệu thiết kế DB, kiến trúc và API
├── helpers/                # Các hàm tiện ích (auth, sepay, voucher, loyalty, shipping...)
├── includes/               # Header, Footer, Chatbot, Modals dùng chung
├── js/                     # JavaScript xử lý giao diện phía trình duyệt
├── logs/                   # Lưu log webhook (tự tạo khi chạy, không commit)
├── socket.io/              # Bridge realtime phía frontend (BroadcastChannel + HTTP Poller)
├── uploads/                # File tải lên (ảnh chat...)
├── .env.example            # Mẫu file cấu hình môi trường
├── .htaccess               # Rewrite /api/v1, giữ Authorization header và trang 404 tùy chỉnh
├── 404.php                 # Trang báo lỗi 404
├── index.php               # Trang chủ
├── foods.php               # Danh sách món ăn
├── food-detail.php         # Chi tiết món ăn
├── cart.php                # Giỏ hàng
├── checkout.php            # Đặt hàng & chọn phương thức thanh toán
├── payment.php             # Trang quét mã SePay / VietQR thanh toán
├── order-tracking.php      # Theo dõi trạng thái đơn hàng
├── order-history.php       # Lịch sử đơn hàng
├── vouchers.php            # Săn & quản lý voucher
├── rewards.php             # Đổi điểm thưởng
├── profile.php             # Hồ sơ & hạng thành viên
├── login.php / register.php / forgot-password.php
├── router.php              # Router cho PHP built-in server (start-server.bat)
└── start-server.bat        # Khởi chạy nhanh trên Windows tại http://127.0.0.1:5000
```

---

## 4. Hướng Dẫn Cài Đặt & Triển Khai

### A. Cấu hình file `.env`
Sao chép file `.env.example` thành `.env` tại thư mục gốc và chỉnh lại thông số phù hợp với môi trường của bạn:

```ini
# Database (MySQL)
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=fastfood_db
DB_USER=root
DB_PASS=

# SePay / VietQR Payment & Webhook Token
SEPAY_BANK_CODE=BIDV
SEPAY_ACCOUNT_NUMBER=SO_TAI_KHOAN_HOAC_VA_SEPAY
SEPAY_ACCOUNT_NAME="TEN CHU TAI KHOAN"
SEPAY_API_KEY=your_sepay_api_key_here
SEPAY_WEBHOOK_AUTH=false
```

---

### B. Chạy Local trên Windows (Laragon / XAMPP)

1. Đặt source code vào thư mục web (ví dụ `D:\laragon\www\phat-trien-website-voi-ai-qthh`).
2. Bật **Apache** và **MySQL** trong Laragon/XAMPP.
3. Khởi tạo Database:
   - Chạy file `database/import_db.bat` hoặc dòng lệnh PHP CLI:
     ```bash
     php database/setup_db.php
     ```
   - Lệnh này import dump đầy đủ nếu database chưa có bảng `products`; với database đã tồn tại, lệnh không import lại dump và chỉ chạy một số bước chuẩn hóa. Lệnh này không áp dụng migration để bổ sung bảng/cột còn thiếu, nên chỉ dùng chế độ này khi database đã có schema hiện hành.
   - Để cài mới hoàn toàn, chọn `2` trong `import_db.bat` hoặc chạy `php database/setup_db.php --fresh`. **Lệnh này xóa database hiện tại trước khi import.**
4. Truy cập website:
   - Qua Apache: `http://localhost/phat-trien-website-voi-ai-qthh/`
   - Hoặc chạy `start-server.bat` rồi mở `http://127.0.0.1:5000`.

---

### C. Đẩy Lên Hosting PHP (cPanel / DirectAdmin / VPS)

1. **Upload mã nguồn** lên thư mục `public_html` (hoặc thư mục gốc của domain/subdomain), **không đẩy file `.env` local** nếu thông số DB khác nhau; hãy tạo lại `.env` mới trên hosting từ `.env.example`.
2. **Tạo Database MySQL** trên hosting và cấu hình `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` vào `.env`.
3. **Import Database** qua **phpMyAdmin** (hoặc SSH): import file `database/fastfood_db.sql` vào database trống; file gồm schema và dữ liệu seed, đồng thời có thể ghi đè các bảng cùng tên.
   - Nếu cần tạo lại database bằng CLI, chạy `php database/setup_db.php --fresh`; lệnh này sẽ xóa database trước khi import, vì vậy hãy sao lưu dữ liệu trước.
4. **Cấp quyền ghi** (`755` hoặc `775`) cho thư mục `uploads/` và `logs/`.
5. Đảm bảo Apache trên hosting bật **`mod_rewrite`** để file `.htaccess` hoạt động đúng cho `/api/v1/*`, header `Authorization` và trang `404.php`.

---

## 5. Tích Hợp Thanh Toán SePay

- **Tạo QR động**: Hệ thống dùng `buildSepayQrUrl()` trong `helpers/sepay.php` để sinh ảnh QR từ `https://qr.sepay.vn/img` (tự động fallback sang `img.vietqr.io` nếu cần).
- **Webhook tự động (SePay)**:
  - URL nhận biến động giao dịch: `POST https://ten-mien-cua-ban/api/sepay-webhook.php` (hoặc `/api/sepay/webhook`).
  - Hỗ trợ chế độ Không chứng thực (`SEPAY_WEBHOOK_AUTH=false`) hoặc chứng thực API Key (`SEPAY_WEBHOOK_AUTH=true`, header `Authorization: Apikey <SEPAY_API_KEY>`), tự động chống trùng lặp giao dịch qua bảng `sepay_transactions`.

---

## 6. Tài Khoản Mẫu (Seed Data)

Mật khẩu mặc định của các tài khoản mẫu được lưu trong `database/fastfood_db.sql`: **`Admin@123456`** *(hãy đổi mật khẩu hoặc xóa tài khoản mẫu trước khi đưa vào vận hành thật)*.

| Vai trò | Email |
|---|---|
| Quản trị viên (Admin) | `admin@fastfood.vn` |
| Chủ quán ăn | `owner@fastfood.vn` |
| Khách hàng | `customer@fastfood.vn` |
| Tài xế giao hàng | `shipper@fastfood.vn` |
