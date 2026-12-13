# THIẾT KẾ CƠ SỞ DỮ LIỆU FASTFOOD (38 BẢNG)

Hệ thống cơ sở dữ liệu MySQL/MariaDB chuẩn hóa trên Engine `InnoDB`, bộ mã `utf8mb4_unicode_ci`. File mã nguồn sơ đồ ERD chuẩn DBML được lưu tại `database/fastfood_erd.dbml`.

## 1. Danh sách 38 bảng theo phân hệ nghiệp vụ

### A. Người dùng, Phân quyền & Bảo mật (4 bảng)
1. **`roles`** (`id` PK): Quản lý vai trò hệ thống (`admin`, `customer`, `restaurant_owner`, `shipper`).
2. **`users`** (`id` PK, `role_id` FK): Tài khoản người dùng, đăng nhập truyền thống & OAuth 2.0 (Zalo/Google), hạng thành viên (`member_tier`) và số dư điểm thưởng (`points_balance`).
3. **`addresses`** (`id` PK, `user_id` FK): Sổ địa chỉ nhận hàng của khách hàng (kèm tọa độ GPS `latitude`, `longitude`).
4. **`password_resets`** (`id` PK, `user_id` FK): Mã OTP và token khôi phục mật khẩu có thời hạn.

### B. Cửa hàng, Nhân sự & Thực đơn (6 bảng)
5. **`restaurants`** (`id` PK, `owner_id` FK): Thông tin cửa hàng/chi nhánh, tọa độ GPS tính phí giao hàng, giờ mở cửa và điểm đánh giá.
6. **`staff_assignments`** (`id` PK, `restaurant_id` FK, `user_id` FK): Phân công nhân sự làm việc tại quán (`manager`, `chef`, `staff`).
7. **`categories`** (`id` PK, `restaurant_id` FK): Danh mục món ăn chung toàn hệ thống hoặc riêng của quán.
8. **`products`** (`id` PK, `restaurant_id` FK, `category_id` FK): Món ăn/đồ uống, giá gốc, giá khuyến mãi, trạng thái còn món (`status`) và cấu hình biến thể JSON (`options`: Size, Topping, Khẩu vị).
9. **`product_images`** (`id` PK, `product_id` FK): Thư viện ảnh chi tiết của từng món ăn.
10. **`website_content`** (`collection_name` PK): Lưu cấu hình nội dung CMS động (banner, Flash Sale, popup quảng cáo) dạng JSON.

### C. Giỏ hàng & Đơn hàng (4 bảng)
11. **`carts`** (`id` PK, `user_id` FK, `restaurant_id` FK): Giỏ hàng đồng bộ theo tài khoản người dùng và cửa hàng.
12. **`cart_items`** (`id` PK, `cart_id` FK, `product_id` FK): Chi tiết món ăn, số lượng, đơn giá và ghi chú trong giỏ hàng.
13. **`orders`** (`id` PK, `customer_id` FK, `restaurant_id` FK, `shipper_id` FK, `coupon_id` FK): Đơn đặt hàng, snapshot địa chỉ & tọa độ giao hàng, quãng đường, thu nhập tài xế, giảm giá voucher/điểm thưởng, phương thức và trạng thái đơn.
14. **`order_items`** (`id` PK, `order_id` FK, `product_id` FK): Chi tiết từng món đã đặt trong đơn hàng (lưu cứng tên món, biến thể và đơn giá tại thời điểm mua).

### D. Thanh toán, SePay Webhook & Đồng bộ Realtime (4 bảng)
15. **`payments`** (`id` PK, `order_id` FK): Giao dịch thanh toán gắn với đơn hàng (`cod`, `banking`, `momo`, `vnpay`).
16. **`realtime_orders`** (`id` PK, `user_id` FK): Bảng đồng bộ trạng thái và payload JSON đơn hàng theo thời gian thực giữa Khách hàng, Admin và Shipper.
17. **`realtime_payments`** (`order_code` PK/FK): Phiên thanh toán QR trực tuyến, URL mã QR SePay và thời hạn thanh toán (15 phút).
18. **`sepay_transactions`** (`id` PK, `sepay_id` UNIQUE): Lưu nhật ký Webhook từ SePay, đối soát số tiền/nội dung mã đơn `FFxxxx` và chống trùng lặp giao dịch (deduplication).

### E. Hệ sinh thái Voucher, Freeship & Tích điểm VIP (11 bảng)
19. **`coupons`** (`id` PK, `user_id` FK, `restaurant_id` FK): Mã khuyến mãi toàn sàn hoặc theo cửa hàng/cá nhân.
20. **`vouchers`** (`id` PK, `created_by` FK): Kho Voucher & mã Freeship nâng cao (lọc theo hạng thành viên, giới hạn lượt dùng, voucher sinh nhật).
21. **`voucher_conditions`** (`id` PK, `voucher_id` FK): Điều kiện áp dụng chi tiết theo phạm vi món ăn/danh mục của từng voucher.
22. **`voucher_usages`** (`id` PK, `voucher_id` FK, `user_id` FK, `order_id` FK): Lịch sử áp dụng voucher vào đơn hàng và số tiền được giảm thực tế.
23. **`user_vouchers`** (`id` PK, `user_id` FK, `voucher_id` FK, `order_id` FK): Ví voucher cá nhân của khách hàng (sưu tầm, đổi điểm, sinh nhật, admin tặng).
24. **`user_saved_vouchers`** (`id` PK, `user_id` FK, `coupon_id` FK): Danh sách mã `coupons` khách hàng đã lưu vào ví.
25. **`customer_voucher_claims`** (`id` PK, `user_id` FK, `coupon_id` FK): Lịch sử xác nhận nhận mã ưu đãi chào mừng/sự kiện của khách hàng.
26. **`birthday_voucher_logs`** (`id` PK, `user_id` FK, `voucher_id` FK): Nhật ký tặng voucher sinh nhật tự động hằng năm theo hạng thành viên.
27. **`membership_tiers`** (`id` PK, `tier_code` UNIQUE): Cấu hình các hạng thành viên (`BRONZE`, `SILVER`, `GOLD`, `DIAMOND`), mốc chi tiêu và hệ số nhân điểm.
28. **`point_transactions`** (`id` PK, `user_id` FK, `order_id` FK): Sổ cái lịch sử biến động điểm thưởng (tích điểm, trừ điểm khi đặt hàng, đổi voucher, hoàn điểm khi hủy đơn).
29. **`loyalty_settings`** (`setting_key` PK): Cấu hình tham số quy đổi điểm thưởng động toàn hệ thống.

### F. Đánh giá đa chiều & Thông báo (5 bảng)
30. **`reviews`** (`id` PK, `order_id` FK, `user_id` FK, `restaurant_id` FK): Đánh giá chất lượng đơn hàng/quán ăn và phản hồi từ cửa hàng.
31. **`product_reviews`** (`id` PK, `product_id` FK, `user_id` FK, `order_id` FK): Đánh giá sao & nhận xét chi tiết từng món ăn kèm xác thực đã mua.
32. **`product_review_helpful`** (`id` PK, `review_id` FK): Ghi nhận lượt bình chọn "Hữu ích" cho đánh giá sản phẩm.
33. **`shipper_reviews`** (`id` PK, `order_id` FK, `user_id` FK, `shipper_id` FK): Đánh giá sao & nhận xét dành riêng cho tài xế giao hàng sau mỗi đơn hoàn tất.
34. **`notifications`** (`id` PK, `user_id` FK): Thông báo hệ thống, cập nhật tiến độ đơn hàng và ưu đãi theo thời gian thực.

### G. AI Chatbot 24/7 & Hỗ trợ Trực tuyến (4 bảng)
35. **`ai_chat_sessions`** (`id` PK, `session_id` UNIQUE, `user_id` FK): Phiên hội thoại tư vấn thực đơn với Trợ lý AI Chatbot.
36. **`ai_chat_messages`** (`id` PK, `session_id` FK, `user_id` FK): Lịch sử tin nhắn, gợi ý thẻ món ăn (`product_card`) trong khung chat AI.
37. **`chat_messages`** (`id` PK, `customer_id` FK, `sender_id` FK): Tin nhắn hỗ trợ trực tiếp (Live Chat) giữa khách hàng và quản trị viên.
38. **`chat_automation`** (`customer_id` PK/FK): Trạng thái tạm dừng phản hồi tự động khi nhân viên đang trực tiếp hỗ trợ khách.

## 2. Chiến lược Indexing & Toàn vẹn dữ liệu
- Khóa chính tự tăng `BIGINT UNSIGNED` hoặc `INT UNSIGNED`.
- Toàn bộ trường định danh (`slug`, `email`, `phone`, `order_code`, `code`, `sepay_id`, `session_id`) được đánh `UNIQUE INDEX`.
- Ràng buộc khóa ngoại `FOREIGN KEY` (`ON UPDATE CASCADE`, `ON DELETE CASCADE` / `SET NULL`) đảm bảo toàn vẹn tham chiếu 3NF, kết hợp Single & Composite Index trên các cột truy vấn thường xuyên (`order_status`, `payment_status`, `customer_id`, `restaurant_id`, `is_active`).
