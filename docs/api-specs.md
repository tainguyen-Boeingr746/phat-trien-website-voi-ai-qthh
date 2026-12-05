# ĐẶC TẢ RESTFUL API (FASTFOOD API SPECIFICATIONS)

## 1. Chuẩn phản hồi JSON (Standard Response Format)
Tất cả các API đều trả về cấu trúc chuẩn:

### Thành công:
```json
{
  "success": true,
  "message": "Thông điệp thành công",
  "data": { ... },
  "timestamp": "2026-11-05T16:00:00.000Z"
}
```

### Thất bại:
```json
{
  "success": false,
  "message": "Thông điệp mô tả lỗi",
  "errors": { ... },
  "timestamp": "2026-11-05T16:00:00.000Z"
}
```

## 2. Các Endpoint hiện tại
- `GET /api/v1` - Thông tin nền tảng API.
- `GET /api/v1/health` - Kiểm tra sức khỏe toàn diện (Server Uptime, CPU, RAM, MySQL).
- `GET /api/v1/health/db` - Kiểm tra riêng kết nối MySQL.
- `POST /api/v1/auth/login` - Đăng nhập bằng email/mật khẩu, trả về JWT và thông tin người dùng.
- `POST /api/v1/auth/register` - Tạo tài khoản khách hàng và trả về JWT để đăng nhập ngay.
- `GET /api/v1/realtime/content` - Lấy danh mục và sản phẩm mới nhất do admin đồng bộ.
- `POST /api/v1/realtime/uploads/product-image` - Tải ảnh món ăn (JPG, PNG hoặc WebP, tối đa 5 MB); yêu cầu JWT admin và gửi nội dung ảnh trực tiếp với `Content-Type` tương ứng.
- `GET /api/v1/realtime/orders` - Lấy đơn hàng của khách đã đăng nhập; admin xem danh sách đơn.
- `POST /api/v1/realtime/orders` - Tạo đơn hàng realtime; chỉ khách hàng đã đăng nhập.
- `GET /api/v1/realtime/chat/:customerId` - Lấy lịch sử chat; khách chỉ được xem chat của mình, admin được xem mọi khách.
- `GET /api/v1/realtime/chat/conversations` - Lấy danh sách hội thoại của khách hàng; chỉ admin.
- `POST /api/v1/realtime/orders/:orderCode/reviews/:target` - Lưu đánh giá sao và nhận xét của tài xế (`driver`) hoặc quán (`restaurant`) cho đơn đã giao; chỉ chủ đơn.
- `GET /api/v1/realtime/orders/reviews` - Lấy đánh giá của khách hàng sau khi hoàn thành đơn; chỉ admin. Khi lưu từng đánh giá, server phát `review:new` và `notification:new` ngay sau khi giao dịch thành công.
- `POST /api/v1/payment/vietqr` - Tạo mã VietQR cho đơn của khách; chỉ xác nhận thanh toán khi nhận callback hợp lệ.
- `POST /api/v1/payments/:orderCode/switch-to-cod` - Đổi đơn online chưa thanh toán sang COD trong thời gian cho phép.
- `GET /api/v1/payment/:orderCode/status` - Lấy trạng thái thanh toán của đơn thuộc khách đăng nhập.
- `POST /api/vietqr-token.php` - Cấp Bearer access token cho VietQR.vn Callback (`Authorization: Basic ...`).
- `POST /api/vietqr-webhook.php` - Transaction Sync Callback của VietQR.vn (`Authorization: Bearer ...`), chống trùng lặp theo `transactionId`.
- `POST /api/v1/payment/vietqr/webhook` - Webhook VietQR qua REST API v1.
- `GET /api/v1/auth/me` - Lấy thông tin tài khoản hiện tại; yêu cầu `Authorization: Bearer <token>`.

### Cổng tài xế trên website PHP
- Đăng nhập bằng tài khoản có `role_id = 4` sẽ chuyển tới `/shipper/index.php`.
- `GET /shipper/api.php?action=orders` - Lấy các đơn được phân công cho tài xế đang đăng nhập; tài khoản phải còn hoạt động.
- `POST /shipper/api.php?action=update_status` - Gửi JSON `{ "csrfToken": "...", "orderCode": "...", "status": "delivering|completed" }`; chỉ cho phép bắt đầu giao từ `confirmed`/`preparing` và hoàn tất từ `delivering`.
- `POST /admin/api.php` với `{ "action": "assign_shipper", "orderCode": "...", "shipperId": 4 }` - Admin/nhân viên phân công hoặc bỏ phân công tài xế; chỉ nhận tài khoản tài xế đang hoạt động.

Socket.IO bridge phía client dùng BroadcastChannel + HTTP Polling. Các sự kiện cập nhật được phát đến tài khoản liên quan, không phát thông tin đơn hàng cho khách không liên quan.

Trước khi chạy phiên bản mới, cập nhật cơ sở dữ liệu bằng `php database/setup_db.php` (hoặc `database/import_db.bat` trên Windows). Mỗi lượt thanh toán QR có hiệu lực 15 phút; sau khi hết hạn, khách có thể đổi sang COD.

### Cấu hình thanh toán
Đặt các biến VietQR trong `.env` tại thư mục gốc theo mẫu `.env.example` (`VIETQR_BANK_CODE`, `VIETQR_ACCOUNT_NUMBER`, `VIETQR_ACCOUNT_NAME`, `VIETQR_BASIC_USER`, `VIETQR_BASIC_PASS`, `VIETQR_TOKEN_SECRET`). Không đưa khóa bí mật vào frontend hoặc Git. Production cần URL HTTPS công khai để VietQR gửi callback:
- Token endpoint (`token_generate`): `${PAYMENT_PUBLIC_URL}/api/vietqr-token.php`
- Callback endpoint (`transaction-sync`): `${PAYMENT_PUBLIC_URL}/api/vietqr-webhook.php`

Checkout mới chỉ cung cấp COD, VietQR và MoMo. VietQR dùng nội dung chuyển khoản là mã đơn. Không xác nhận thanh toán dựa trên thao tác của trình duyệt; chỉ webhook khớp API key, tài khoản nhận, mã đơn và số tiền mới cập nhật thành công.
Với đơn thanh toán trực tuyến, máy chủ tính lại giá sản phẩm, topping và mã giảm giá từ dữ liệu tin cậy; nếu giỏ hàng cũ hoặc danh mục chưa có giá/topping tương ứng, khách cần tải lại giỏ hàng trước khi thanh toán.

### Đăng nhập
Request body:
```json
{ "email": "admin@fastfood.vn", "password": "••••••••" }
```

Khi thành công, `data` chứa `token` và thông tin an toàn của tài khoản (`id`, `fullName`, `email`, `phone`, `role`). Mật khẩu không được trả về.

### Tải ảnh món ăn
Gửi byte ảnh trực tiếp đến endpoint với `Authorization: Bearer <token>` và `Content-Type: image/jpeg`, `image/png` hoặc `image/webp`. Phản hồi thành công chứa đường dẫn công khai trong `data.url`; ảnh được lưu dưới `/assets/uploads/`.

### Đăng ký khách hàng
Request body:
```json
{
  "fullName": "Nguyễn Văn A",
  "email": "a@example.com",
  "phone": "0901234567",
  "password": "••••••••"
}
```

Mật khẩu cần tối thiểu 6 ký tự. Email và số điện thoại phải chưa được sử dụng. Khi đăng ký thành công, API trả về JWT và thông tin tài khoản như đăng nhập.

## 3. Lộ trình Endpoints tiếp theo
- `GET /api/v1/restaurants`
- `GET /api/v1/products`
- `POST /api/v1/orders`
