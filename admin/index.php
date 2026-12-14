<?php
/**
 * FASTFOOD - Admin Console Dashboard (PHP MVC Native)
 */
date_default_timezone_set('Asia/Ho_Chi_Minh');
require_once dirname(__DIR__) . '/config/config.php';
require_once ROOT_PATH . '/helpers/loyalty.php';
requireAdminOrStaff();

$currentUser = currentUser();
$isAdmin = isAdmin();
$isStaff = isStaff();
$db = getDB();

$unreadMessagesCount = 0;
if (isset($db) && $db instanceof \PDO) {
    try {
        $unreadMessagesCount = (int)($db->query("SELECT COUNT(*) FROM ai_chat_messages WHERE sender = 'user' AND is_read = 0")->fetchColumn() ?: 0);
    } catch (\Throwable $e) {
        $unreadMessagesCount = 0;
    }
}

// 1. Categories (chỉ lấy danh mục đang kích hoạt chuẩn 30..37 kèm số món thực tế)
$categoriesRaw = $db->query("
    SELECT c.id, c.name, c.slug, c.icon_url, c.display_order, c.is_active, c.created_at,
           COUNT(p.id) AS item_count
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id
    WHERE c.is_active = 1
    GROUP BY c.id, c.name, c.slug, c.icon_url, c.display_order, c.is_active, c.created_at
    ORDER BY c.display_order ASC, c.id ASC
")->fetchAll();
$categories = array_map(function($c) {
    $rawIcon = trim((string)($c['icon_url'] ?? ''));
    $resolvedIcon = $rawIcon !== '' ? getFoodImageUrl($rawIcon) : '🍔';
    $createdAt = $c['created_at'] ?? '';
    return [
        'id' => (string)$c['id'],
        'name' => $c['name'],
        'description' => 'Danh mục ' . $c['name'],
        'itemCount' => (int)($c['item_count'] ?? 0),
        'status' => $c['is_active'] ? 'Đang hoạt động' : 'Đã ẩn',
        'icon' => $resolvedIcon,
        'createdAt' => $createdAt,
        'createdAtFormatted' => $createdAt ? date('d/m/Y H:i', strtotime($createdAt)) : '—'
    ];
}, $categoriesRaw);

// 2. Products + Product Gallery Images
$productGalleryMap = [];
try {
    $piRows = $db->query("SELECT product_id, image_url FROM product_images ORDER BY is_primary DESC, display_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($piRows as $pi) {
        $pid = (int)$pi['product_id'];
        $u = trim((string)($pi['image_url'] ?? ''));
        if ($u === '') continue;
        $resolvedU = getFoodImageUrl($u);
        if (!isset($productGalleryMap[$pid])) {
            $productGalleryMap[$pid] = [];
        }
        if (!in_array($resolvedU, $productGalleryMap[$pid], true)) {
            $productGalleryMap[$pid][] = $resolvedU;
        }
    }
} catch (Throwable $e) {
    $productGalleryMap = [];
}

require_once ROOT_PATH . '/helpers/flash_sale.php';
$flashSaleAdminInit = getActiveFlashSaleData($db);
$flashSaleConfig = $flashSaleAdminInit['config'];
$flashSaleSelectedIds = normalizeFlashSaleIds($flashSaleConfig['product_ids'] ?? [], 5);

$productsRaw = $db->query("SELECT p.id, p.product_code, p.name, p.slug, p.description, p.base_price AS price, p.discount_price, p.is_available, p.is_featured, p.prep_time_minutes, p.image_url AS image, p.category_id, p.restaurant_id, p.options, p.created_at, c.name AS category, r.name AS restaurant, r.address 
                        FROM products p 
                        LEFT JOIN categories c ON p.category_id = c.id 
                        LEFT JOIN restaurants r ON p.restaurant_id = r.id 
                        ORDER BY p.id DESC")->fetchAll();
$products = array_map(function($p) use ($productGalleryMap) {
    $opts = !empty($p['options']) ? (is_array($p['options']) ? $p['options'] : json_decode($p['options'], true)) : [];
    $pid = (int)$p['id'];
    $primaryResolved = $p['image'] ? getFoodImageUrl($p['image']) : '';
    $gallery = $productGalleryMap[$pid] ?? [];
    if ($primaryResolved !== '' && !in_array($primaryResolved, $gallery, true)) {
        array_unshift($gallery, $primaryResolved);
    }
    $createdAt = $p['created_at'] ?? '';
    return [
        'id' => (string)$p['id'],
        'productCode' => $p['product_code'] ?: ('SP-' . $p['id']),
        'name' => $p['name'],
        'description' => $p['description'] ?? '',
        'category' => $p['category'] ?: 'Khác',
        'categoryId' => (int)$p['category_id'],
        'restaurant' => $p['restaurant'] ?: 'FASTFOOD Kitchen',
        'address' => $p['address'] ?: 'Buôn Ma Thuột',
        'image' => $primaryResolved,
        'gallery' => array_values($gallery),
        'price' => (int)$p['price'],
        'discountPrice' => (int)($p['discount_price'] ?? 0),
        'prepTime' => (int)($p['prep_time_minutes'] ?? 15),
        'isFeatured' => !empty($p['is_featured']),
        'status' => $p['is_available'] ? 'Đang bán' : 'Tạm hết',
        'createdAt' => $createdAt,
        'createdAtFormatted' => $createdAt ? date('d/m/Y H:i', strtotime($createdAt)) : '—',
        'options' => $opts,
        'sizes' => $opts['sizes'] ?? [],
        'toppings' => $opts['toppings'] ?? [],
        'attributes' => $opts['attributes'] ?? []
    ];
}, $productsRaw);

// Cấu hình Best Seller và Top bán chạy trong 30 ngày gần nhất
$bsRaw = $db->query("SELECT content FROM website_content WHERE collection_name = 'bestseller' LIMIT 1")->fetchColumn();
$bsConfig = $bsRaw ? json_decode($bsRaw, true) : [
    'title'         => 'Món Ăn Bán Chạy Nhất (Best Sellers)',
    'subtitle'      => 'Được khách hàng đặt nhiều nhất trong 30 ngày gần đây',
    'badge'         => 'GIỜ VÀNG BEST SELLER',
    'timer_enabled' => 1,
    'end_time'      => date('Y-m-d H:i:s', strtotime('+2 days 23:59:59')),
    'discount_text' => 'Ưu đãi có hạn',
    'product_ids'   => []
];
$monthlyBsAdmin = getMonthlyBestSellers($db, 5);
$monthlyTopIds = array_map(fn($p) => (int)$p['id'], $monthlyBsAdmin['products']);
$monthlySalesById = [];
foreach ($monthlyBsAdmin['products'] as $rank => $monthlyProduct) {
    $monthlySalesById[(int)$monthlyProduct['id']] = [
        'rank' => $rank + 1,
        'quantity' => (int)$monthlyProduct['monthly_sold_qty'],
    ];
}
$monthlyTopIdsJson = json_encode($monthlyTopIds);
$bsConfig['product_ids'] = $monthlyTopIds;
if (str_contains(mb_strtolower((string)($bsConfig['subtitle'] ?? '')), 'trong ngày')) {
    $bsConfig['subtitle'] = 'Được khách hàng đặt nhiều nhất trong 30 ngày gần đây';
}

$flashSaleConfig['product_ids'] = $flashSaleSelectedIds;

// Cấu hình Chân Trang (Footer Settings)
$footerRaw = $db->query("SELECT content FROM website_content WHERE collection_name = 'footer_settings' LIMIT 1")->fetchColumn();
$footerConfig = $footerRaw ? json_decode($footerRaw, true) : [
    'brand_desc'    => 'FASTFOOD Buôn Ma Thuột - Đặt món ngon địa phương, giao tận nơi nóng hổi và siêu tốc trong 20 phút.',
    'hotline'       => '1900 8888',
    'email'         => 'hotro@fastfood.vn',
    'map_url'       => 'https://www.google.com/maps/search/?api=1&query=Buon+Ma+Thuot%2C+Dak+Lak',
    'working_hours' => '06:00 - 23:30 hàng ngày',
    'address'       => '16 Hoàng Diệu, P. Thắng Lợi, TP. Buôn Ma Thuột',
    'copyright'     => '© ' . date('Y') . ' FASTFOOD Buôn Ma Thuột. Dự án phát triển Website đặt đồ ăn trực tuyến chuẩn PHP MVC.',
    'explore_links' => [
        ['label' => 'Trang chủ FASTFOOD', 'url' => 'index.php'],
        ['label' => 'Thực đơn hôm nay', 'url' => 'foods.php'],
        ['label' => 'Món ăn bán chạy', 'url' => 'foods.php?sort=popular'],
        ['label' => 'Khuyến mãi & Combo', 'url' => 'foods.php?sort=price-asc']
    ],
    'policy_links'  => [
        ['label' => 'Chính sách giao hàng', 'url' => 'policies.php'],
        ['label' => 'Quy định hủy đơn & phí ship', 'url' => 'policies.php#cancellation'],
        ['label' => 'Bảo mật thông tin khách hàng', 'url' => 'policies.php#privacy'],
        ['label' => 'Điều khoản dịch vụ', 'url' => 'policies.php#terms']
    ]
];

// 3. Orders
$ordersRaw = $db->query("SELECT o.order_code, o.total_amount, o.order_status, o.shipper_id,
                                o.subtotal, o.shipping_fee, o.discount_amount, o.points_discount,
                                o.delivery_distance_km, o.shipper_rate_per_km, o.shipper_earning,
                                shipper.full_name AS shipper_name, shipper.phone AS shipper_phone,
                                o.created_at, o.recipient_name, o.recipient_phone, o.delivery_address AS recipient_address,
                                ro.order_data, ro.status AS rt_status,
                                COALESCE(p.payment_method, o.payment_method) AS payment_method,
                                COALESCE(p.status, o.payment_status) AS payment_status
                         FROM orders o
                         LEFT JOIN realtime_orders ro ON ro.order_code = o.order_code
                         LEFT JOIN realtime_payments p ON p.order_code = o.order_code
                         LEFT JOIN users shipper ON shipper.id = o.shipper_id
                         ORDER BY o.id DESC LIMIT 200")->fetchAll();
$orders = [];
$statusMap = [
    'pending' => 'Chờ xác nhận',
    'awaiting_payment' => 'Chờ thanh toán',
    'confirmed' => 'Đã xác nhận',
    'preparing' => 'Đang chuẩn bị',
    'delivering' => 'Đang giao',
    'delivered' => 'Đã giao',
    'completed' => 'Đã giao',
    'cancelled' => 'Đã hủy'
];

foreach ($ordersRaw as $row) {
    $data = json_decode($row['order_data'] ?? '', true) ?: [];
    $rawSt = $row['order_status'] ?: ($row['rt_status'] ?: 'pending');
    $stVN = $statusMap[$rawSt] ?? 'Chờ xác nhận';
    
    $paymentMethod = $row['payment_method'] ?? $data['paymentMethod'] ?? 'cod';
    $paymentLabel = in_array($paymentMethod, ['banking', 'sepay', 'vietqr'], true) ? 'Chuyển khoản (SePay)' : 'Tiền mặt (COD)';

    $orders[] = [
        'id' => $row['order_code'],
        'orderNo' => $row['order_code'],
        'customer' => $row['recipient_name'] ?: ($data['customer'] ?? 'Khách hàng'),
        'phone' => $row['recipient_phone'] ?: ($data['phone'] ?? ''),
        'address' => $row['recipient_address'] ?: ($data['address'] ?? ''),
        'restaurant' => $data['restaurant'] ?? 'FASTFOOD Buôn Ma Thuột',
        'subtotal' => (int)($row['subtotal'] ?? $data['subtotal'] ?? 0),
        'shippingFee' => (int)($row['shipping_fee'] ?? $data['shippingFee'] ?? 0),
        'discount' => (int)($row['discount_amount'] ?? $data['discount'] ?? 0),
        'pointsDiscount' => (int)($row['points_discount'] ?? $data['pointsDiscount'] ?? 0),
        'notes' => $data['notes'] ?? '',
        'total' => (int)$row['total_amount'],
        'paymentLabel' => $paymentLabel,
        'paymentMethod' => $paymentMethod,
        'paymentStatus' => $row['payment_status'] ?? 'pending',
        'date' => date('d/m/Y H:i', strtotime($row['created_at'])),
        'createdAt' => $row['created_at'],
        'status' => $stVN,
        'shipperId' => $row['shipper_id'] ? (int)$row['shipper_id'] : null,
        'shipperName' => $row['shipper_name'] ?? '',
        'shipperPhone' => $row['shipper_phone'] ?? '',
        'deliveryDistanceKm' => $row['delivery_distance_km'] !== null ? (float)$row['delivery_distance_km'] : null,
        'shipperRatePerKm' => $row['shipper_rate_per_km'] !== null ? (int)$row['shipper_rate_per_km'] : null,
        'shipperEarning' => $row['shipper_earning'] !== null ? (float)$row['shipper_earning'] : null,
        'items' => $data['items'] ?? []
    ];
}

// 4. Users
$rawUsers = $db->query("SELECT id, full_name AS name, email, phone, role_id, status, created_at FROM users ORDER BY id ASC")->fetchAll();
$roleMap = [1 => 'Quản trị viên', 2 => 'Khách hàng', 3 => 'Chủ nhà hàng', 4 => 'Tài xế', 5 => 'Nhân viên hỗ trợ'];
$users = [];
foreach ($rawUsers as $u) {
    $createdAt = $u['created_at'] ?? '';
    $users[] = [
        'id' => (string)$u['id'],
        'name' => $u['name'],
        'email' => $u['email'],
        'phone' => $u['phone'] ?: 'Chưa cập nhật',
        'role' => $roleMap[$u['role_id']] ?? 'Khách hàng',
        'roleId' => (int)$u['role_id'],
        'status' => ($u['status'] === 'active' || $u['status'] === 'Đang hoạt động')
            ? 'Đang hoạt động'
            : (($u['status'] === 'inactive' || $u['status'] === 'Không hoạt động') ? 'Không hoạt động' : 'Đã khóa'),
        'createdAt' => $createdAt,
        'createdAtFormatted' => $createdAt ? date('d/m/Y H:i', strtotime($createdAt)) : '—'
    ];
}

// 5. Restaurants
$restaurantsRaw = $db->query("SELECT id, name, address, phone, rating_avg, is_active FROM restaurants ORDER BY id ASC")->fetchAll();
$restaurants = array_map(function($r) {
    return [
        'id' => (string)$r['id'],
        'name' => $r['name'],
        'address' => $r['address'] ?: 'Buôn Ma Thuột',
        'url' => '',
        'status' => $r['is_active'] ? 'Đang hoạt động' : 'Đã ẩn'
    ];
}, $restaurantsRaw);

// 6. Reviews (Order reviews + Product reviews)
require_once ROOT_PATH . '/helpers/reviews.php';
ensureProductReviewsSchema($db);
ensureOrderReviewModerationSchema($db);
$reviews = $db->query("SELECT r.*, o.order_code, res.name AS restaurant_name, u.full_name AS customer_name 
                       FROM reviews r 
                       LEFT JOIN orders o ON r.order_id = o.id
                       LEFT JOIN restaurants res ON r.restaurant_id = res.id
                       LEFT JOIN users u ON r.user_id = u.id 
                       ORDER BY r.id DESC LIMIT 100")->fetchAll();
$productReviews = $db->query("SELECT pr.*, p.name AS product_name, u.full_name AS customer_name 
                              FROM product_reviews pr 
                              LEFT JOIN products p ON pr.product_id = p.id 
                              LEFT JOIN users u ON pr.user_id = u.id 
                              ORDER BY pr.created_at DESC, pr.id DESC LIMIT 200")->fetchAll();
$lifetimeOrderStats = getLifetimeOrderStats($db);

$initialData = [
    'categories'     => $categories,
    'products'       => $products,
    'orders'         => $orders,
    'lifetimeOrderStats' => $lifetimeOrderStats,
    'users'          => $users,
    'restaurants'    => $restaurants,
    'reviews'        => $reviews,
    'productReviews' => $productReviews,
    'currentUser' => [
        'id'        => $currentUser['id'],
        'fullName'  => $currentUser['full_name'],
        'email'     => $currentUser['email'],
        'role'      => $isAdmin ? 'admin' : 'staff',
        'roleLabel' => $isAdmin ? 'Quản Trị Viên' : 'Nhân Viên Hỗ Trợ',
        'roleId'    => (int)$currentUser['role_id']
    ]
];

require_once dirname(__DIR__) . '/backend/src/config/JwtConfig.php';
$adminToken = \FastFood\Config\JwtConfig::encode([
    'id' => (int)$currentUser['id'],
    'email' => $currentUser['email'],
    'fullName' => $currentUser['full_name'],
    'role' => $isAdmin ? 'admin' : 'staff',
    'roleId' => (int)$currentUser['role_id']
]);
?>
<!DOCTYPE html>
<html lang="vi">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#fff7ed">
  <title>Admin Dashboard | FASTFOOD</title>
  <link rel="icon" type="image/svg+xml" href="/assets/images/logo.svg">
  <style>
    :root {
      color-scheme: light;
      --orange: #f97316;
      --orange-dark: #ea580c;
      --orange-soft: #fff7ed;
      --orange-pale: #ffedd5;
      --ink: #252525;
      --muted: #8b8b8b;
      --line: #efefef;
      --canvas: #fafafa;
      --white: #fff;
      --green: #15966a;
      --red: #dc5656;
      --shadow: 0 12px 35px rgba(34, 34, 34, .06);
      font-family: "Plus Jakarta Sans", "Be Vietnam Pro", Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    }

    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      background: var(--canvas);
      color: var(--ink);
      min-width: 320px;
    }

    button,
    input,
    select {
      font: inherit;
    }

    button {
      cursor: pointer;
    }

    .admin-layout {
      min-height: 100vh;
    }

    .sidebar {
      position: fixed;
      inset: 0 auto 0 0;
      z-index: 50;
      display: flex;
      flex-direction: column;
      width: 260px;
      padding: 24px 16px 20px;
      background: var(--white);
      border-right: 1px solid var(--line);
      overflow-y: auto;
      overflow-x: auto;
      scrollbar-width: thin;
      scrollbar-color: rgba(0, 0, 0, 0.18) transparent;
    }

    .sidebar::-webkit-scrollbar {
      width: 6px;
      height: 6px;
    }

    .sidebar::-webkit-scrollbar-thumb {
      background: rgba(0, 0, 0, 0.18);
      border-radius: 999px;
    }

    .sidebar::-webkit-scrollbar-track {
      background: transparent;
    }

    .sidebar-resizer {
      position: fixed;
      top: 0;
      bottom: 0;
      left: 260px;
      width: 10px;
      margin-left: -5px;
      cursor: col-resize;
      background: transparent;
      z-index: 60;
      user-select: none;
      touch-action: none;
      display: block;
      transition: background 0.15s ease;
    }

    .sidebar-resizer::after {
      content: "";
      position: absolute;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%);
      width: 3px;
      height: 32px;
      border-radius: 99px;
      background: #cbd5e1;
      opacity: 0.7;
      transition: all 0.2s ease;
    }

    .sidebar-resizer:hover::after,
    .sidebar-resizer.is-dragging::after {
      opacity: 1;
      height: 56px;
      background: var(--orange);
      box-shadow: 0 0 8px rgba(249, 115, 22, 0.5);
    }

    .sidebar-resizer:hover,
    .sidebar-resizer.is-dragging {
      background: rgba(249, 115, 22, 0.12);
    }

    body.is-resizing-sidebar,
    body.is-resizing-sidebar * {
      cursor: col-resize !important;
      user-select: none !important;
    }

    .sidebar-header-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      padding: 0 4px 20px;
    }

    .sidebar-header-row .brand {
      padding: 0;
    }

    .sidebar-close-btn {
      display: none;
      width: 34px;
      height: 34px;
      border-radius: 8px;
      border: 1px solid var(--line);
      background: #f8fafc;
      color: var(--ink);
      align-items: center;
      justify-content: center;
      cursor: pointer;
      transition: all 0.2s ease;
      padding: 0;
      flex-shrink: 0;
    }

    .sidebar-close-btn:hover {
      background: #fee2e2;
      color: #dc2626;
      border-color: #fca5a5;
    }

    .brand {
      display: flex;
      align-items: center;
      gap: 11px;
      padding: 0 9px 31px;
      color: var(--ink);
      text-decoration: none;
    }

    .brand-mark {
      display: grid;
      width: 40px;
      height: 40px;
      place-items: center;
      border-radius: 13px;
      color: #fff;
      background: var(--orange);
      font-size: 19px;
      font-weight: 900;
      box-shadow: 0 6px 14px rgba(249, 115, 22, .22);
    }

    .brand-name {
      font-size: 16px;
      font-weight: 800;
      letter-spacing: -.5px;
    }

    .brand-name small {
      display: block;
      margin-top: 2px;
      color: var(--muted);
      font-size: 10px;
      font-weight: 600;
      letter-spacing: 1.25px;
    }

    .nav-label {
      margin: 9px 10px 11px;
      color: #a4a4a4;
      font-size: 10px;
      font-weight: 800;
      letter-spacing: 1.35px;
      text-transform: uppercase;
    }

    .nav-list {
      display: grid;
      gap: 5px;
    }

    .nav-item {
      display: flex;
      align-items: center;
      gap: 13px;
      width: 100%;
      padding: 11px 12px;
      border: 0;
      border-radius: 10px;
      background: transparent;
      color: #777;
      text-align: left;
      font-size: 13px;
      font-weight: 650;
      transition: background .16s ease, color .16s ease;
    }

    .nav-item:hover {
      background: #fafafa;
      color: var(--ink);
    }

    .nav-item.active {
      background: var(--orange-pale);
      color: var(--orange-dark);
    }

    .nav-item svg {
      width: 18px;
      height: 18px;
      flex: 0 0 auto;
    }

    .sidebar-bottom {
      margin-top: auto;
    }

    .sidebar-link {
      display: flex;
      align-items: center;
      gap: 10px;
      margin: 13px 3px 0;
      padding: 9px;
      color: #777;
      text-decoration: none;
      font-size: 12px;
      font-weight: 650;
    }

    .sidebar-link:hover {
      color: var(--orange-dark);
    }

    .sidebar-link svg {
      width: 17px;
      height: 17px;
    }

    .main {
      min-height: 100vh;
      margin-left: 256px;
    }

    .topbar {
      position: sticky;
      top: 0;
      z-index: 10;
      display: flex;
      min-height: 76px;
      align-items: center;
      justify-content: space-between;
      gap: 20px;
      padding: 13px 38px;
      border-bottom: 1px solid var(--line);
      background: rgba(255, 255, 255, .94);
      backdrop-filter: blur(12px);
    }

    .topbar-left,
    .topbar-right,
    .admin-profile,
    .search-form {
      display: flex;
      align-items: center;
    }

    .topbar-left {
      gap: 13px;
    }

    .topbar-right {
      gap: 18px;
    }

    .mobile-menu {
      display: none;
      width: 38px;
      height: 38px;
      align-items: center;
      justify-content: center;
      border: 1px solid var(--line);
      border-radius: 10px;
      background: #fff;
      color: #555;
    }

    .mobile-menu svg {
      width: 18px;
      height: 18px;
    }

    .mobile-menu {
      transition: border-color .2s ease, color .2s ease, background .2s ease, transform .2s ease;
    }

    .mobile-menu:hover {
      border-color: #ffd1b0;
      background: #fff8f2;
      color: var(--orange-dark);
    }

    .crumb {
      color: #a0a0a0;
      font-size: 12px;
    }

    .crumb strong {
      color: #444;
      font-weight: 700;
    }

    .top-search {
      display: flex;
      width: min(390px, 36vw);
      height: 41px;
      overflow: hidden;
      border: 1px solid #eaeaea;
      border-radius: 9px;
      background: #fff;
    }

    .top-search:focus-within {
      border-color: #fdba74;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, .08);
    }

    .top-search input {
      width: 100%;
      min-width: 0;
      padding: 0 12px;
      outline: 0;
      border: 0;
      background: transparent;
      color: var(--ink);
      font-size: 12px;
    }

    .top-search input::placeholder {
      color: #aaa;
    }

    .search-button,
    .primary-button {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      border: 0;
      border-radius: 9px;
      background: var(--orange);
      color: white;
      font-size: 12px;
      font-weight: 750;
      transition: background .16s ease, transform .16s ease, box-shadow .16s ease;
    }

    .search-button {
      margin: 4px;
      padding: 0 13px;
      white-space: nowrap;
    }

    .search-button:hover,
    .primary-button:hover {
      background: var(--orange-dark);
      box-shadow: 0 5px 13px rgba(249, 115, 22, .2);
    }

    .search-button:active,
    .primary-button:active {
      transform: translateY(1px);
    }

    .search-button svg,
    .primary-button svg {
      width: 15px;
      height: 15px;
    }

    .profile-divider {
      width: 1px;
      height: 30px;
      background: var(--line);
    }

    .admin-profile {
      gap: 10px;
    }

    .avatar {
      display: grid;
      width: 37px;
      height: 37px;
      place-items: center;
      border-radius: 50%;
      background: #ffedd5;
      color: #c65a0a;
      font-size: 12px;
      font-weight: 800;
    }

    .profile-copy strong {
      display: block;
      font-size: 12px;
    }

    .profile-copy span {
      display: block;
      margin-top: 3px;
      color: var(--muted);
      font-size: 10px;
    }

    .logout-button {
      padding: 8px 10px;
      border: 1px solid var(--line);
      border-radius: 8px;
      background: #fff;
      color: #777;
      font-size: 10px;
      font-weight: 700;
    }

    .logout-button:hover {
      border-color: #ffd1b0;
      color: var(--orange-dark);
    }

    /* ===== ADMIN NOTIFICATIONS SYSTEM ===== */
    .notif-wrapper {
      position: relative;
      display: flex;
      align-items: center;
    }

    .notif-bell-btn {
      position: relative;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 40px;
      height: 40px;
      border: 1px solid var(--line);
      border-radius: 10px;
      background: #fff;
      color: #555;
      cursor: pointer;
      transition: all .2s ease;
    }

    .notif-bell-btn:hover,
    .notif-bell-btn[aria-expanded="true"] {
      border-color: #ffd1b0;
      background: var(--orange-pale);
      color: var(--orange-dark);
    }

    .notif-bell-btn svg {
      width: 19px;
      height: 19px;
    }

    .notif-bell-badge {
      position: absolute;
      top: -4px;
      right: -4px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 18px;
      height: 18px;
      padding: 0 4px;
      border: 2px solid #fff;
      border-radius: 999px;
      background: #e11d48;
      color: #fff;
      font-size: 10px;
      font-weight: 800;
      line-height: 1;
      animation: bell-bounce .4s ease-out;
    }

    @keyframes bell-bounce {
      0% {
        transform: scale(0.3);
      }

      70% {
        transform: scale(1.2);
      }

      100% {
        transform: scale(1);
      }
    }

    .notif-dropdown {
      position: absolute;
      top: calc(100% + 10px);
      right: 0;
      z-index: 1000;
      width: 360px;
      max-width: 90vw;
      border: 1px solid #fed7aa;
      border-radius: 16px;
      background: #fff;
      box-shadow: 0 12px 36px rgba(15, 23, 42, .14), 0 2px 8px rgba(15, 23, 42, .06);
      overflow: hidden;
      animation: notif-slide-down .2s ease-out;
    }

    .notif-dropdown[hidden] {
      display: none;
    }

    @keyframes notif-slide-down {
      from {
        opacity: 0;
        transform: translateY(-8px);
      }

      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    .notif-dropdown-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 13px 16px;
      border-bottom: 1px solid #f1f5f9;
      background: #fff7ed;
    }

    .notif-dropdown-title {
      margin: 0;
      color: #1e293b;
      font-size: 13.5px;
      font-weight: 750;
      display: inline-block;
      margin-right: 6px;
    }

    .notif-unread-tag {
      display: inline-block;
      padding: 2px 7px;
      border-radius: 10px;
      background: #ffedd5;
      color: var(--orange-dark);
      font-size: 11px;
      font-weight: 700;
    }

    .notif-mark-all-btn {
      padding: 4px 8px;
      border: 0;
      background: transparent;
      color: #64748b;
      font-size: 11px;
      font-weight: 600;
      cursor: pointer;
      text-decoration: underline;
      transition: color .15s ease;
    }

    .notif-mark-all-btn:hover {
      color: var(--orange-dark);
    }

    .notif-list {
      max-height: 380px;
      overflow-y: auto;
      overscroll-behavior: contain;
    }

    .notif-empty {
      padding: 36px 16px;
      text-align: center;
      color: #94a3b8;
      font-size: 12.5px;
    }

    .notif-item {
      display: flex;
      align-items: flex-start;
      gap: 12px;
      padding: 12px 16px;
      border-bottom: 1px solid #f8fafc;
      background: #fff;
      cursor: pointer;
      transition: background .15s ease;
      text-align: left;
      width: 100%;
      border-left: 3px solid transparent;
      box-sizing: border-box;
    }

    .notif-item:hover {
      background: #fafafa;
    }

    .notif-item.unread {
      background: #fffaf5;
      border-left-color: var(--orange);
    }

    .notif-icon {
      flex: 0 0 34px;
      height: 34px;
      border-radius: 9px;
      display: grid;
      place-items: center;
      background: #ffedd5;
      color: #c65a0a;
      font-size: 15px;
    }

    .notif-icon.order {
      background: #ffedd5;
      color: #ea580c;
    }

    .notif-icon.review {
      background: #fef08a;
      color: #a16207;
    }

    .notif-item-body {
      flex: 1;
      min-width: 0;
    }

    .notif-item-top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 6px;
      margin-bottom: 3px;
    }

    .notif-item-title {
      font-size: 12px;
      font-weight: 750;
      color: #0f172a;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .notif-item-time {
      font-size: 10.5px;
      color: #94a3b8;
      white-space: nowrap;
    }

    .notif-item-text {
      margin: 0;
      font-size: 11.5px;
      line-height: 1.4;
      color: #475569;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    .nav-badge-orders {
      background: #ef4444;
      color: #fff;
      font-weight: 800;
      animation: pulse-badge 2s infinite ease-in-out;
    }

    @keyframes pulse-badge {

      0%,
      100% {
        transform: scale(1);
        opacity: 1;
      }

      50% {
        transform: scale(1.08);
        opacity: 0.88;
      }
    }

    /* Order Toast Card */
    .order-toast-card {
      display: flex;
      align-items: flex-start;
      gap: 12px;
      width: 350px;
      max-width: calc(100vw - 32px);
      padding: 14px 16px;
      border: 1.5px solid #fb923c;
      border-radius: 14px;
      background: #ffffff;
      color: #1e293b;
      box-shadow: 0 10px 30px rgba(234, 88, 12, .22), 0 3px 10px rgba(0, 0, 0, .08);
      animation: toast-in .24s cubic-bezier(0.16, 1, 0.3, 1);
      position: relative;
    }

    .order-toast-card .order-toast-icon {
      flex: 0 0 36px;
      height: 36px;
      border-radius: 10px;
      display: grid;
      place-items: center;
      background: #ffedd5;
      color: #ea580c;
      font-size: 18px;
    }

    .order-toast-card .order-toast-body {
      flex: 1;
      min-width: 0;
    }

    .order-toast-card .order-toast-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 6px;
      margin-bottom: 3px;
    }

    .order-toast-card .order-toast-title {
      font-size: 13px;
      font-weight: 800;
      color: #ea580c;
    }

    .order-toast-card .order-toast-badge {
      padding: 1px 6px;
      border-radius: 6px;
      background: #fee2e2;
      color: #dc2626;
      font-size: 9.5px;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: .5px;
    }

    .order-toast-card .order-toast-detail {
      font-size: 12px;
      line-height: 1.4;
      color: #334155;
      margin-bottom: 8px;
    }

    .order-toast-card .order-toast-total {
      font-weight: 800;
      color: #ea580c;
    }

    .order-toast-card .order-toast-action {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 6px 12px;
      border: 0;
      border-radius: 7px;
      background: #ea580c;
      color: #fff;
      font-size: 11px;
      font-weight: 700;
      cursor: pointer;
      transition: background .15s ease;
    }

    .order-toast-card .order-toast-action:hover {
      background: #c65a0a;
    }

    .order-toast-card .order-toast-close {
      position: absolute;
      top: 10px;
      right: 10px;
      width: 20px;
      height: 20px;
      border: 0;
      background: transparent;
      color: #94a3b8;
      cursor: pointer;
      display: grid;
      place-items: center;
      font-size: 16px;
      border-radius: 4px;
      line-height: 1;
    }

    .order-toast-card .order-toast-close:hover {
      color: #0f172a;
      background: #f1f5f9;
    }

    .content {
      width: min(100%, 1450px);
      margin: 0 auto;
      padding: 34px 38px 48px;
    }

    .page-heading {
      display: flex;
      align-items: flex-end;
      justify-content: space-between;
      gap: 20px;
      margin-bottom: 25px;
    }

    .eyebrow {
      margin: 0 0 7px;
      color: var(--orange-dark);
      font-size: 10px;
      font-weight: 800;
      letter-spacing: 1.3px;
      text-transform: uppercase;
    }

    h1 {
      margin: 0;
      font-size: clamp(22px, 2.4vw, 29px);
      font-weight: 800;
      letter-spacing: -1px;
    }

    .page-description {
      margin: 7px 0 0;
      color: var(--muted);
      font-size: 12px;
    }

    .primary-button {
      min-height: 41px;
      padding: 0 15px;
      white-space: nowrap;
    }

    .date-label {
      margin-top: 9px;
      color: #aaa;
      font-size: 10px;
    }

    .stats-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 18px;
      margin-bottom: 28px;
    }

    .stat-card {
      min-width: 0;
      padding: 20px 22px;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      background: #ffffff;
      box-shadow: 0 4px 18px rgba(0, 0, 0, 0.03), 0 1px 3px rgba(0, 0, 0, 0.02);
      transition: all .2s ease;
      position: relative;
      overflow: hidden;
    }

    .stat-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 10px 25px rgba(249, 115, 22, 0.08);
      border-color: #fdba74;
    }

    .stat-top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
    }

    .stat-label {
      color: #64748b;
      font-size: 12px;
      font-weight: 700;
      letter-spacing: -0.1px;
    }

    .stat-icon {
      display: grid;
      width: 40px;
      height: 40px;
      place-items: center;
      border-radius: 12px;
      background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%);
      color: var(--orange);
      border: 1px solid #fed7aa;
    }

    .stat-icon svg {
      width: 20px;
      height: 20px;
    }

    .stat-value {
      display: block;
      margin-top: 14px;
      font-size: 26px;
      font-weight: 850;
      color: #0f172a;
      letter-spacing: -0.8px;
    }

    .stat-note {
      display: block;
      margin-top: 6px;
      color: #94a3b8;
      font-size: 11px;
      font-weight: 550;
    }

    .stat-note .positive {
      color: #16a34a;
      font-weight: 750;
    }

    .table-panel {
      overflow: hidden;
      border: 1px solid #e2e8f0;
      border-radius: 18px;
      background: #ffffff;
      box-shadow: 0 4px 18px rgba(0, 0, 0, 0.03), 0 1px 3px rgba(0, 0, 0, 0.02);
    }

    .panel-heading {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      padding: 20px 21px 16px;
    }

    .panel-title {
      margin: 0;
      font-size: 15px;
      font-weight: 800;
      letter-spacing: -.25px;
    }

    .panel-subtitle {
      margin: 5px 0 0;
      color: #a0a0a0;
      font-size: 10px;
    }

    .panel-filters {
      display: flex;
      align-items: center;
      gap: 9px;
    }

    .sr-only {
      position: absolute;
      width: 1px;
      height: 1px;
      padding: 0;
      margin: -1px;
      overflow: hidden;
      clip: rect(0, 0, 0, 0);
      white-space: nowrap;
      border: 0;
    }

    .filter-select {
      min-width: 144px;
      height: 36px;
      padding: 0 10px;
      border: 1px solid #eaeaea;
      border-radius: 8px;
      outline: 0;
      background: white;
      color: #686868;
      font-size: 11px;
    }

    .filter-select:focus {
      border-color: #fdba74;
    }

    .table-wrap {
      width: 100%;
      overflow-x: auto;
    }

    table {
      width: 100%;
      border-collapse: collapse;
      text-align: left;
    }

    thead {
      background: #fafafa;
    }

    th {
      padding: 11px 17px;
      color: #999;
      font-size: 9px;
      font-weight: 800;
      letter-spacing: .75px;
      text-transform: uppercase;
      white-space: nowrap;
    }

    td {
      padding: 13px 17px;
      border-top: 1px solid #f2f2f2;
      color: #666;
      font-size: 11px;
      white-space: nowrap;
    }

    tbody tr {
      transition: background .15s ease;
    }

    tbody tr:hover {
      background: #fffaf6;
    }

    td:first-child {
      color: #383838;
      font-weight: 700;
    }

    .cell-sub {
      display: block;
      margin-top: 4px;
      color: #aaa;
      font-size: 9px;
      font-weight: 500;
    }

    .status-badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 5px 9px;
      border-radius: 30px;
      font-size: 9px;
      font-weight: 750;
    }

    .status-badge::before {
      width: 5px;
      height: 5px;
      border-radius: 50%;
      background: currentColor;
      content: "";
    }

    .status-active,
    .status-delivered {
      background: #eaf8f1;
      color: #16835d;
    }

    .status-processing,
    .status-preparing {
      background: #fff4e7;
      color: #d97706;
    }

    .status-shipping {
      background: #eff6ff;
      color: #3974c6;
    }

    .status-inactive,
    .status-cancelled,
    .status-blocked,
    .status-unavailable {
      background: #f5f5f5;
      color: #888;
    }

    .row-actions {
      display: flex;
      justify-content: flex-end;
      gap: 6px;
    }

    .action-button {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 6px 8px;
      border: 0;
      border-radius: 7px;
      background: var(--orange-soft);
      color: var(--orange-dark);
      font-size: 10px;
      font-weight: 750;
    }

    .action-button:hover {
      background: var(--orange-pale);
    }

    .action-button.delete {
      background: #fff1f1;
      color: var(--red);
    }

    .action-button.delete:hover {
      background: #ffe4e4;
    }

    .action-button svg {
      width: 13px;
      height: 13px;
    }

    .empty-state {
      padding: 42px 18px;
      text-align: center;
      color: #999;
      font-size: 12px;
    }

    .table-footer {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 14px 19px;
      border-top: 1px solid #f1f1f1;
    }

    .result-count {
      color: #999;
      font-size: 10px;
    }

    .pagination {
      display: flex;
      align-items: center;
      gap: 5px;
    }

    .page-button {
      display: grid;
      min-width: 29px;
      height: 29px;
      place-items: center;
      padding: 0 7px;
      border: 1px solid transparent;
      border-radius: 7px;
      background: transparent;
      color: #777;
      font-size: 10px;
    }

    .page-button:hover:not(:disabled) {
      border-color: #eee;
    }

    .page-button.current {
      border-color: var(--orange);
      background: var(--orange);
      color: #fff;
      font-weight: 800;
    }

    .page-button:disabled {
      cursor: not-allowed;
      opacity: .4;
    }

    .pagination-ellipsis {
      padding: 0 2px;
      color: #aaa;
      font-size: 10px;
    }

    .mobile-backdrop {
      display: none;
    }

    dialog {
      width: min(460px, calc(100vw - 32px));
      max-height: min(90vh, 720px);
      padding: 0;
      overflow: auto;
      border: 0;
      border-radius: 16px;
      background: #fff;
      box-shadow: 0 25px 80px rgba(0, 0, 0, .2);
    }

    dialog::backdrop {
      background: rgba(25, 25, 25, .42);
      backdrop-filter: blur(3px);
    }

    .modal-head {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      padding: 21px 22px 15px;
      border-bottom: 1px solid #f0f0f0;
    }

    .modal-head h2 {
      margin: 0;
      font-size: 17px;
      letter-spacing: -.4px;
    }

    .modal-head p {
      margin: 5px 0 0;
      color: #999;
      font-size: 11px;
    }

    .modal-close {
      display: grid;
      width: 30px;
      height: 30px;
      place-items: center;
      border: 0;
      border-radius: 8px;
      background: #f7f7f7;
      color: #777;
      font-size: 18px;
    }

    .modal-form {
      padding: 17px 22px 21px;
    }

    .form-fields {
      display: grid;
      gap: 13px;
    }

    .field label {
      display: block;
      margin-bottom: 6px;
      color: #555;
      font-size: 11px;
      font-weight: 700;
    }

    .field input,
    .field select {
      width: 100%;
      height: 39px;
      padding: 0 11px;
      border: 1px solid #e7e7e7;
      border-radius: 8px;
      outline: 0;
      background: #fff;
      color: #444;
      font-size: 12px;
    }

    .field input:focus,
    .field select:focus {
      border-color: #fdba74;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, .08);
    }

    .toppings-editor-box {
      margin-top: 4px;
      padding: 15px 16px;
      border: 1.5px solid #fed7aa;
      border-radius: 14px;
      background: #fffaf5;
      transition: border-color 0.18s ease, box-shadow 0.18s ease;
    }

    .toppings-editor-box:hover {
      box-shadow: 0 6px 18px rgba(15, 23, 42, 0.04);
    }

    .toppings-editor-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 5px;
    }

    .toppings-editor-header strong {
      font-size: 13px;
      color: #9a3412;
      font-weight: 800;
    }

    .toppings-editor-sub {
      margin: 0 0 11px;
      font-size: 11.5px;
      color: #64748b;
      line-height: 1.45;
    }

    .btn-add-topping {
      padding: 5px 12px;
      border: 1px dashed #ea580c;
      border-radius: 8px;
      background: #fff;
      color: #ea580c;
      font-size: 11.5px;
      font-weight: 700;
      cursor: pointer;
      white-space: nowrap;
      transition: all .18s ease;
    }

    .btn-add-topping:hover {
      background: #ea580c;
      color: #fff !important;
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(234, 88, 12, 0.2);
    }

    .toppings-rows-list {
      display: grid;
      gap: 8px;
    }

    .size-form-row,
    .topping-form-row {
      display: grid !important;
      grid-template-columns: minmax(0, 1fr) 128px 34px !important;
      gap: 8px !important;
      align-items: center !important;
      width: 100%;
    }

    .attr-form-row {
      display: grid !important;
      grid-template-columns: minmax(110px, 150px) minmax(0, 1fr) 34px !important;
      gap: 8px !important;
      align-items: center !important;
      width: 100%;
    }

    .gallery-form-row {
      display: grid !important;
      grid-template-columns: 44px minmax(0, 1fr) auto 34px !important;
      gap: 8px !important;
      align-items: center !important;
      width: 100%;
    }

    .gallery-thumb-mini {
      width: 44px;
      height: 36px;
      border-radius: 7px;
      object-fit: cover;
      border: 1px solid #cbd5e1;
      background: #f8fafc;
      display: block;
    }

    .gallery-primary-btn {
      height: 32px;
      padding: 0 9px;
      border: 1px solid #cbd5e1;
      border-radius: 7px;
      background: #fff;
      color: #475569;
      font-size: 11px;
      font-weight: 700;
      cursor: pointer;
      white-space: nowrap;
      transition: all .15s ease;
    }

    .gallery-primary-btn:hover {
      border-color: #ea580c;
      color: #ea580c;
      background: #fff7ed;
    }

    .gallery-primary-btn:active {
      border-color: #c2410c;
      color: #ffffff;
      background: #ea580c;
      transform: scale(0.96);
    }

    .size-form-row input,
    .topping-form-row input,
    .attr-form-row input,
    .gallery-form-row input {
      width: 100% !important;
      min-width: 0 !important;
      box-sizing: border-box !important;
      height: 36px !important;
      padding: 0 11px !important;
      font-size: 12.5px !important;
      color: #1e293b !important;
      border: 1.5px solid #e2e8f0 !important;
      border-radius: 8px !important;
      background: #fff !important;
      outline: none !important;
      transition: border-color .16s ease, box-shadow .16s ease !important;
    }

    .size-form-row input:focus,
    .topping-form-row input:focus,
    .attr-form-row input:focus,
    .gallery-form-row input:focus {
      border-color: #f97316 !important;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.12) !important;
    }

    .topping-price-wrap {
      position: relative;
      display: flex;
      align-items: center;
      width: 100%;
      min-width: 0;
    }

    .topping-price-wrap input {
      width: 100% !important;
      min-width: 0 !important;
      padding-right: 26px !important;
      font-variant-numeric: tabular-nums;
    }

    .topping-price-wrap span {
      position: absolute;
      right: 9px;
      font-size: 11.5px;
      font-weight: 700;
      color: #94a3b8;
      pointer-events: none;
    }

    .topping-del-btn {
      width: 34px;
      height: 34px;
      border: 1px solid #fecdd3;
      border-radius: 8px;
      background: #fff;
      color: #e11d48;
      cursor: pointer;
      display: grid;
      place-items: center;
      font-size: 13px;
      font-weight: 700;
      flex-shrink: 0;
      transition: all .16s ease;
    }

    .topping-del-btn:hover {
      background: #ffe4e6;
      border-color: #fda4af;
      color: #be123c;
      transform: translateY(-1px);
    }

    .topping-del-btn:active {
      background: #e11d48;
      border-color: #be123c;
      color: #ffffff;
      transform: scale(0.92);
    }

    .btn-add-topping:hover {
      background: #fff7ed;
      border-color: #f97316;
      color: #c2410c;
    }

    .btn-add-topping:active {
      background: #ffedd5;
      border-color: #ea580c;
      color: #9a3412;
      transform: scale(0.98);
    }

    .modal-actions {
      display: flex;
      justify-content: flex-end;
      gap: 8px;
      margin-top: 21px;
    }

    .secondary-button {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      min-height: 38px;
      padding: 0 13px;
      border: 1px solid #e9e9e9;
      border-radius: 8px;
      background: #fff;
      color: #666;
      font-size: 11px;
      font-weight: 700;
      line-height: 1.2;
      white-space: nowrap;
    }

    .modal-actions .primary-button {
      min-height: 38px;
    }

    #toast-container {
      position: fixed;
      right: 20px;
      top: 20px;
      z-index: 100000;
      display: grid;
      gap: 8px;
    }

    .toast {
      padding: 12px 16px;
      border-radius: 9px;
      background: #252525;
      color: #fff;
      box-shadow: var(--shadow);
      font-size: 12px;
      animation: toast-in .2s ease-out;
    }

    .toast.error {
      background: #b83d3d;
    }

    @keyframes toast-in {
      from {
        opacity: 0;
        transform: translateY(8px);
      }

      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @media (max-width: 1023px) and (min-width: 821px) {
      .sidebar {
        width: 250px;
        transform: translateX(0);
        position: fixed;
        top: 0;
        bottom: 0;
        left: 0;
        z-index: 50;
        padding: 20px 14px;
        box-shadow: 4px 0 20px rgba(0,0,0,0.03);
      }

      .main {
        margin-left: 250px;
        width: calc(100% - 250px);
      }

      .mobile-menu {
        display: none !important;
      }

      .mobile-backdrop {
        display: none !important;
      }

      .sidebar-close-btn {
        display: none !important;
      }

      .nav-item {
        padding: 9px 10px;
        font-size: 13px;
        gap: 9px;
      }

      .content {
        padding-right: 20px;
        padding-left: 20px;
      }

      .topbar {
        padding-right: 20px;
        padding-left: 20px;
      }

      .stats-grid {
        gap: 10px;
      }

      .stat-card {
        padding: 15px;
      }
    }

    @media (max-width: 820px) {
      .sidebar-resizer {
        display: none !important;
      }

      .main {
        margin-left: 0 !important;
        width: 100% !important;
      }

      .mobile-menu {
        display: inline-flex !important;
      }

      .sidebar {
        width: 280px !important;
        max-width: 85vw !important;
        position: fixed !important;
        top: 0 !important;
        bottom: 0 !important;
        left: 0 !important;
        z-index: 1000 !important;
        transform: translateX(-100%) !important;
        transition: transform 0.28s cubic-bezier(0.16, 1, 0.3, 1) !important;
        box-shadow: 15px 0 35px rgba(0, 0, 0, .15) !important;
        background: var(--white) !important;
        overflow-y: auto !important;
        overflow-x: hidden !important;
      }

      .sidebar.open {
        transform: translateX(0) !important;
      }

      .mobile-backdrop {
        position: fixed !important;
        inset: 0 !important;
        z-index: 999 !important;
        background: rgba(15, 23, 42, 0.5) !important;
        backdrop-filter: blur(2px) !important;
        -webkit-backdrop-filter: blur(2px) !important;
        display: none !important;
      }

      .mobile-backdrop.open {
        display: block !important;
      }

      .sidebar-close-btn {
        display: inline-flex !important;
      }

      .topbar {
        min-height: 68px;
        padding: 11px 16px;
      }

      .top-search {
        width: min(350px, 45vw);
      }

      .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }

    @media (max-width: 560px) {
      .topbar {
        flex-wrap: wrap;
        gap: 10px;
        padding: 10px 14px;
      }

      .topbar-left {
        width: 100%;
      }

      .topbar-right {
        width: 100%;
        gap: 10px;
      }

      .top-search {
        width: 100%;
        flex: 1;
      }

      .profile-divider {
        display: none;
      }

      .admin-profile {
        margin-left: auto;
      }

      .profile-copy {
        display: none;
      }

      .content {
        padding: 25px 14px 35px;
      }

      .page-heading {
        align-items: flex-start;
      }

      .page-description {
        max-width: 250px;
        line-height: 1.55;
      }

      .page-heading>.primary-button {
        min-height: 38px;
        padding: 0 10px;
        font-size: 10px;
      }

      .stats-grid {
        gap: 9px;
      }

      .stat-card {
        padding: 13px;
      }

      .stat-value {
        font-size: 20px;
      }

      .stat-label {
        font-size: 10px;
      }

      .panel-heading {
        align-items: flex-start;
        padding: 17px 14px 13px;
      }

      .panel-filters {
        width: 130px;
      }

      .filter-select {
        width: 100%;
        min-width: 0;
      }

      th,
      td {
        padding-right: 12px;
        padding-left: 12px;
      }

      .table-footer {
        align-items: flex-start;
        flex-direction: column;
        padding: 12px 14px;
      }

      .pagination {
        align-self: flex-end;
      }
    }

    @media (prefers-reduced-motion: reduce) {

      *,
      *::before,
      *::after {
        scroll-behavior: auto !important;
        animation-duration: .01ms !important;
        transition-duration: .01ms !important;
      }
    }

    html {
      scroll-behavior: smooth;
    }

    body {
      background: radial-gradient(ellipse at 92% 3%, rgba(249, 115, 22, .055), transparent 30rem), var(--canvas);
    }

    button,
    a,
    input,
    select {
      -webkit-tap-highlight-color: transparent;
    }

    button:focus-visible,
    a:focus-visible,
    input:focus-visible,
    select:focus-visible {
      outline: 3px solid rgba(249, 115, 22, .28);
      outline-offset: 3px;
    }

    @media (min-width: 1024px) {
      .sidebar {
        width: 264px;
        padding: 29px 19px 22px;
        border-right-color: var(--line);
        box-shadow: 8px 0 32px rgba(65, 43, 26, .025);
      }
    }

    .brand {
      padding-bottom: 36px;
    }

    .brand-mark {
      border-radius: 14px;
      box-shadow: 0 8px 18px rgba(249, 115, 22, .25);
      transition: transform .25s ease, box-shadow .25s ease;
    }

    .brand:hover .brand-mark {
      transform: rotate(-6deg) scale(1.05);
      box-shadow: 0 10px 22px rgba(249, 115, 22, .3);
    }

    .nav-label {
      margin-bottom: 13px;
    }

    .nav-list {
      gap: 7px;
    }

    .nav-item {
      position: relative;
      overflow: hidden;
      min-height: 45px;
      padding: 10px 13px;
      border: 1px solid transparent;
      border-radius: 12px;
      cursor: pointer;
      transition:
        background .22s cubic-bezier(.22, 1, .36, 1),
        border-color .22s cubic-bezier(.22, 1, .36, 1),
        color .2s ease,
        transform .22s cubic-bezier(.22, 1, .36, 1),
        box-shadow .24s cubic-bezier(.22, 1, .36, 1);
    }

    .nav-item::before {
      position: absolute;
      top: 9px;
      bottom: 9px;
      left: 0;
      width: 3.5px;
      border-radius: 0 6px 6px 0;
      background: linear-gradient(180deg, #fb923c 0%, #ea580c 100%);
      opacity: 0;
      transform: scaleY(.35);
      transition: opacity .22s ease, transform .24s cubic-bezier(.22, 1, .36, 1), box-shadow .22s ease;
      content: "";
      z-index: 2;
    }

    .nav-item::after {
      position: absolute;
      inset: 0;
      background: linear-gradient(105deg, transparent 28%, rgba(255, 255, 255, .62) 50%, transparent 72%);
      transform: translateX(-120%);
      transition: transform .55s cubic-bezier(.22, 1, .36, 1);
      pointer-events: none;
      content: "";
      z-index: 1;
    }

    .nav-item:hover {
      transform: translateX(4px);
      background: linear-gradient(100deg, #fff5eb 0%, #fffaf5 100%);
      border-color: rgba(249, 115, 22, .24);
      color: var(--orange-dark);
      box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, .85),
        0 6px 16px rgba(234, 88, 12, .1);
    }

    .nav-item:hover::before {
      opacity: .75;
      transform: scaleY(.72);
    }

    .nav-item:hover::after {
      transform: translateX(120%);
    }

    .nav-item:focus-visible {
      outline: none;
      border-color: rgba(249, 115, 22, .5);
      box-shadow: 0 0 0 3px rgba(249, 115, 22, .2);
    }

    .nav-item:active {
      transform: translateX(2px) scale(.985);
      box-shadow: 0 2px 8px rgba(234, 88, 12, .08);
    }

    .nav-item.active {
      background: linear-gradient(100deg, #ffedd5 0%, #fff7ed 100%);
      border-color: rgba(234, 88, 12, .28);
      color: var(--orange-dark);
      font-weight: 750;
      box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, .85),
        0 8px 20px rgba(234, 88, 12, .13);
    }

    .nav-item.active:hover {
      transform: translateX(3px);
      box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, .9),
        0 10px 22px rgba(234, 88, 12, .16);
    }

    .nav-item.active::before {
      opacity: 1;
      transform: scaleY(1);
      box-shadow: 0 0 10px rgba(249, 115, 22, .45);
    }

    .nav-item svg {
      position: relative;
      z-index: 2;
      transition: transform .24s cubic-bezier(.34, 1.56, .64, 1), color .2s ease, filter .2s ease;
    }

    .nav-item > span {
      position: relative;
      z-index: 2;
    }

    .nav-item:hover svg {
      color: var(--orange);
      transform: scale(1.14) rotate(-4deg);
      filter: drop-shadow(0 2px 5px rgba(249, 115, 22, .28));
    }

    .nav-item.active svg {
      color: var(--orange-dark);
      transform: scale(1.1);
      filter: drop-shadow(0 2px 6px rgba(234, 88, 12, .25));
    }

    .nav-item .nav-badge {
      transition: transform .22s cubic-bezier(.34, 1.56, .64, 1), filter .2s ease, box-shadow .22s ease;
    }

    .nav-item:hover .nav-badge {
      transform: translateX(-2px) scale(1.08);
      filter: brightness(1.06);
      box-shadow: 0 4px 10px rgba(15, 23, 42, .16);
    }

    .sidebar-link {
      position: relative;
      overflow: hidden;
      border-radius: 12px;
      padding: 10px 13px;
      border: 1px solid transparent;
      transition:
        background .22s cubic-bezier(.22, 1, .36, 1),
        border-color .22s ease,
        color .2s ease,
        transform .22s cubic-bezier(.22, 1, .36, 1),
        box-shadow .22s ease;
    }

    .sidebar-link svg {
      width: 18px;
      height: 18px;
      flex: 0 0 auto;
      transition: transform .22s cubic-bezier(.34, 1.56, .64, 1), color .2s ease;
    }

    .sidebar-link:hover {
      background: linear-gradient(100deg, #fff5eb 0%, #fffaf5 100%);
      border-color: rgba(249, 115, 22, .24);
      color: var(--orange-dark);
      transform: translateX(4px);
      box-shadow: 0 6px 14px rgba(234, 88, 12, .08);
    }

    .sidebar-link:hover svg {
      color: var(--orange);
      transform: translateX(-2px) scale(1.1);
    }

    @media (prefers-reduced-motion: reduce) {
      .nav-item::after {
        display: none;
      }
      .nav-item, .nav-item svg, .nav-item .nav-badge, .sidebar-link {
        transition: background .15s ease, color .15s ease, border-color .15s ease;
      }
    }

    @media (min-width: 1024px) {
      .main {
        margin-left: 264px;
      }
    }

    .topbar {
      min-height: 78px;
      padding: 13px 40px;
      border-bottom-color: var(--line);
      background: rgba(255, 255, 255, .86);
      box-shadow: 0 5px 22px rgba(60, 42, 28, .025);
    }

    .crumb strong {
      color: var(--ink);
    }

    .top-search {
      height: 43px;
      border-color: #eaeaea;
      border-radius: 11px;
      background: #fff;
      transition: border-color .2s ease, box-shadow .2s ease, background .2s ease;
    }

    .top-search:focus-within {
      background: #fff;
    }

    .search-button,
    .primary-button {
      border-radius: 10px;
      box-shadow: 0 5px 12px rgba(249, 115, 22, .13);
    }

    .search-button:hover,
    .primary-button:hover {
      transform: translateY(-1px);
      box-shadow: 0 8px 18px rgba(249, 115, 22, .23);
    }

    .admin-profile {
      padding: 5px 10px 5px 5px;
      border-radius: 30px;
      transition: background .2s ease;
    }

    .admin-profile:hover {
      background: #fff7f0;
    }

    .avatar {
      box-shadow: inset 0 0 0 1px rgba(198, 90, 10, .08);
    }

    .logout-button {
      min-height: 35px;
      padding: 0 12px;
      border-color: #eaeaea;
      border-radius: 9px;
      transition: border-color .2s ease, color .2s ease, background .2s ease;
    }

    .logout-button:hover {
      background: #fff8f2;
    }

    .content {
      padding: 36px 40px 54px;
    }

    .page-heading {
      position: relative;
      min-height: 162px;
      align-items: center;
      margin-bottom: 23px;
      padding: 27px 30px;
      overflow: hidden;
      border: 1px solid #f5e8dc;
      border-radius: 20px;
      background:
        radial-gradient(circle at 90% 15%, rgba(249, 115, 22, .11), transparent 13rem),
        linear-gradient(110deg, #fff 0%, #fffaf5 100%);
      box-shadow: 0 10px 30px rgba(95, 62, 35, .035);
      animation: dashboard-enter .5s ease both;
    }

    .page-heading>* {
      position: relative;
      z-index: 1;
    }

    .page-heading::after {
      position: absolute;
      top: -56px;
      right: 13%;
      width: 180px;
      height: 180px;
      border: 1px solid rgba(249, 115, 22, .08);
      border-radius: 50%;
      box-shadow: 0 0 0 23px rgba(249, 115, 22, .025), 0 0 0 48px rgba(249, 115, 22, .018);
      content: "";
      pointer-events: none;
    }

    .eyebrow {
      letter-spacing: 1.45px;
    }

    h1 {
      font-size: clamp(25px, 2.7vw, 33px);
      letter-spacing: -1.2px;
    }

    .page-description {
      color: #777;
      font-size: 13px;
      line-height: 1.65;
    }

    .date-label {
      color: #aaa;
    }

    .page-heading>.primary-button {
      min-height: 44px;
      padding: 0 17px;
    }

    .stats-grid {
      gap: 16px;
      margin-bottom: 25px;
    }

    .stat-card {
      position: relative;
      min-height: 145px;
      padding: 19px 20px;
      overflow: hidden;
      border-color: #f0f0f0;
      border-radius: 16px;
      box-shadow: 0 8px 24px rgba(67, 45, 29, .035);
      animation: dashboard-enter .5s ease both;
      transition: transform .25s ease, border-color .25s ease, box-shadow .25s ease;
    }

    .stat-card::after {
      position: absolute;
      right: -25px;
      bottom: -34px;
      width: 92px;
      height: 92px;
      border-radius: 50%;
      background: rgba(249, 115, 22, .035);
      content: "";
      transition: transform .3s ease, background .3s ease;
    }

    .stat-card:nth-child(1) {
      animation-delay: .06s;
    }

    .stat-card:nth-child(2) {
      animation-delay: .12s;
    }

    .stat-card:nth-child(3) {
      animation-delay: .18s;
    }

    .stat-card:nth-child(4) {
      animation-delay: .24s;
    }

    .stat-card {
      animation-name: dashboard-fade;
    }

    .stat-card:hover {
      transform: translateY(-4px);
      border-color: #f4d8c2;
      box-shadow: 0 15px 32px rgba(67, 45, 29, .08);
    }

    .stat-card:hover::after {
      transform: scale(1.2);
      background: rgba(249, 115, 22, .06);
    }

    .stat-label {
      font-size: 12px;
    }

    .stat-icon {
      width: 39px;
      height: 39px;
      border-radius: 12px;
      transition: transform .25s ease, background .25s ease;
    }

    .stat-card:hover .stat-icon {
      transform: rotate(-5deg) scale(1.06);
      background: var(--orange-pale);
    }

    .stat-value {
      position: relative;
      z-index: 1;
      margin-top: 15px;
      font-size: 26px;
    }

    .stat-note {
      position: relative;
      z-index: 1;
      font-size: 10px;
    }

    .table-panel {
      border-color: #eee;
      border-radius: 17px;
      box-shadow: 0 12px 34px rgba(67, 45, 29, .045);
      animation: dashboard-enter .55s .12s ease both;
    }

    .panel-heading {
      padding: 22px 23px 17px;
    }

    .panel-title {
      font-size: 16px;
    }

    .panel-subtitle {
      font-size: 11px;
    }

    .filter-select {
      height: 39px;
      border-color: #eaeaea;
      border-radius: 10px;
      transition: border-color .2s ease, box-shadow .2s ease;
    }

    .filter-select:focus {
      box-shadow: 0 0 0 3px rgba(249, 115, 22, .08);
    }

    thead {
      background: #fafafa;
    }

    th {
      padding-top: 13px;
      padding-bottom: 13px;
      color: #999;
    }

    td {
      padding-top: 15px;
      padding-bottom: 15px;
      border-top-color: #f2f2f2;
    }

    tbody tr {
      transition: background .18s ease, box-shadow .18s ease;
    }

    tbody tr:hover {
      background: #fffaf6;
    }

    tbody tr:hover td:first-child {
      box-shadow: inset 3px 0 var(--orange);
    }

    .status-badge {
      padding: 6px 10px;
    }

    .action-button {
      min-height: 30px;
      padding: 0 9px;
      border-radius: 8px;
      transition: transform .18s ease, background .18s ease;
    }

    .action-button:hover {
      transform: translateY(-1px);
    }

    .table-footer {
      padding: 15px 21px;
      border-top-color: #f1f1f1;
    }

    .page-button {
      transition: color .18s ease, border-color .18s ease, background .18s ease, transform .18s ease;
    }

    .page-button:hover:not(:disabled) {
      transform: translateY(-1px);
      background: #fff8f2;
      border-color: #f5e5d7;
    }

    .page-button.current {
      box-shadow: 0 4px 10px rgba(249, 115, 22, .2);
    }

    dialog {
      border-radius: 19px;
    }

    dialog[open] {
      animation: modal-enter .22s ease both;
    }

    @keyframes rdModalPop {
      from { opacity: 0; transform: translateY(10px) scale(0.985); }
      to { opacity: 1; transform: translateY(0) scale(1); }
    }

    #record-dialog {
      width: min(740px, calc(100vw - 32px));
      max-height: min(90vh, 840px);
      border-radius: 22px;
      border: 1px solid rgba(251, 146, 60, 0.35);
      box-shadow: 0 28px 80px rgba(15, 23, 42, 0.28), 0 0 0 1px rgba(255, 255, 255, 0.65) inset;
      overflow: hidden;
      animation: rdModalPop 0.2s cubic-bezier(0.22, 1, 0.36, 1);
    }

    #record-dialog[open] {
      display: flex;
      flex-direction: column;
    }

    #record-dialog .modal-head {
      padding: 18px 24px 16px;
      background: linear-gradient(135deg, #fff7ed 0%, #fffaf5 55%, #ffffff 100%);
      border-bottom: 1px solid #ffedd5;
      flex-shrink: 0;
    }

    .rd-head-title-wrap {
      display: flex;
      align-items: center;
      gap: 13px;
      min-width: 0;
    }

    .rd-head-icon {
      width: 40px;
      height: 40px;
      border-radius: 12px;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #ffffff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 6px 16px rgba(234, 88, 12, 0.28);
      flex-shrink: 0;
    }

    #record-dialog .modal-head h2 {
      font-size: 18px;
      font-weight: 800;
      color: #0f172a;
      line-height: 1.25;
    }

    #record-dialog .modal-head p {
      font-size: 12.5px;
      color: #64748b;
      margin-top: 3px;
    }

    #record-dialog .modal-form {
      padding: 0;
      display: flex;
      flex-direction: column;
      flex: 1;
      min-height: 0;
    }

    #record-dialog .form-fields {
      padding: 20px 24px;
      overflow-y: auto;
      overflow-x: hidden;
      flex: 1;
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px 16px;
      align-content: start;
      background: #ffffff;
    }

    #record-dialog .form-fields::-webkit-scrollbar {
      width: 7px;
    }

    #record-dialog .form-fields::-webkit-scrollbar-track {
      background: #fffaf5;
    }

    #record-dialog .form-fields::-webkit-scrollbar-thumb {
      background: #fed7aa;
      border-radius: 999px;
    }

    #record-dialog .form-fields::-webkit-scrollbar-thumb:hover {
      background: #fb923c;
    }

    #record-dialog .field.field-span-full,
    #record-dialog .options-master-box {
      grid-column: 1 / -1;
    }

    #record-dialog .field label {
      display: block;
      font-size: 12px;
      font-weight: 700;
      color: #334155;
      margin-bottom: 6px;
    }

    #record-dialog .field input,
    #record-dialog .field select,
    #record-dialog .field textarea {
      width: 100%;
      border: 1.5px solid #e2e8f0;
      border-radius: 11px;
      background: #ffffff;
      font-size: 13px;
      color: #0f172a;
      transition: border-color .18s ease, background-color .18s ease, box-shadow .18s ease;
    }

    #record-dialog .field input:hover,
    #record-dialog .field select:hover,
    #record-dialog .field textarea:hover {
      border-color: #fdba74;
      background: #fffdfb;
    }

    #record-dialog .field input:focus,
    #record-dialog .field select:focus,
    #record-dialog .field textarea:focus {
      outline: none;
      border-color: #f97316;
      background: #ffffff;
      box-shadow: 0 0 0 3.5px rgba(249, 115, 22, 0.16);
    }

    #record-dialog .modal-actions {
      padding: 14px 24px;
      background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
      border-top: 1px solid #e2e8f0;
      margin-top: 0;
      flex-shrink: 0;
      gap: 10px;
    }

    .modal-actions .secondary-button,
    .modal-actions .primary-button {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      height: 41px;
      min-height: 41px;
      padding: 0 22px;
      border-radius: 11px;
      font-size: 13.5px;
      font-weight: 700;
      line-height: 1;
      cursor: pointer;
      user-select: none;
      white-space: nowrap;
      transition: background .16s ease, border-color .16s ease, color .16s ease, box-shadow .16s ease, transform .12s ease;
    }

    #record-dialog .modal-actions .secondary-button,
    #record-dialog .modal-actions .primary-button {
      height: 41px;
      padding: 0 22px;
      border-radius: 11px;
      font-size: 13.5px;
      font-weight: 700;
      cursor: pointer;
      user-select: none;
      transition: background .16s ease, border-color .16s ease, color .16s ease, box-shadow .16s ease, transform .12s ease;
    }

    #review-reply-dialog {
      width: min(540px, calc(100vw - 32px));
      border: 1px solid rgba(251, 146, 60, .35);
      overflow: hidden;
    }

    #review-reply-dialog .modal-head {
      background: linear-gradient(135deg, #fff7ed 0%, #fffaf5 55%, #fff 100%);
      border-bottom-color: #ffedd5;
    }

    #review-reply-form {
      padding: 20px 22px;
    }

    #review-reply-description {
      margin: 0 0 14px;
      color: #64748b;
      font-size: 13px;
    }

    #review-reply-form label {
      display: block;
      margin-bottom: 7px;
      color: #334155;
      font-size: 12px;
      font-weight: 700;
    }

    #review-reply-text {
      width: 100%;
      min-height: 132px;
      padding: 11px 12px;
      border: 1.5px solid #e2e8f0;
      border-radius: 11px;
      outline: 0;
      background: #fff;
      color: #0f172a;
      font: inherit;
      font-size: 13px;
      resize: vertical;
      transition: border-color .18s ease, box-shadow .18s ease;
    }

    #review-reply-text:focus {
      border-color: #f97316;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, .16);
    }

    #review-reply-form .modal-actions {
      margin-top: 16px;
    }

    #detail-dialog {
      width: min(720px, 94vw);
      max-width: 720px;
      max-height: 90vh;
      margin: auto;
      padding: 0;
      border: 1px solid #e2e8f0;
      border-radius: 20px;
      background: #ffffff;
      box-shadow: 0 28px 64px -15px rgba(15, 23, 42, 0.34);
      overflow: hidden;
    }

    #detail-dialog[open] {
      display: flex;
      flex-direction: column;
    }

    #detail-dialog::backdrop {
      background: rgba(15, 23, 42, 0.56);
      backdrop-filter: blur(4px);
    }

    #detail-dialog .modal-head {
      flex-shrink: 0;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      padding: 18px 24px;
      background: linear-gradient(180deg, #fffaf5 0%, #ffffff 100%);
      border-bottom: 1px solid #f1f5f9;
    }

    #detail-dialog-body {
      flex: 1 1 auto;
      min-height: 0;
      overflow-y: auto;
      scrollbar-width: thin;
      padding: 20px 24px;
      background: #ffffff;
    }

    #detail-dialog .modal-actions {
      flex-shrink: 0;
      margin-top: 0;
      padding: 14px 24px;
      background: #f8fafc;
      border-top: 1px solid #e2e8f0;
      display: flex;
      align-items: center;
      justify-content: flex-end;
      gap: 10px;
    }

    .dd-hero-card {
      display: grid;
      grid-template-columns: 132px minmax(0, 1fr);
      gap: 18px;
      align-items: start;
      padding: 16px;
      background: linear-gradient(135deg, #ffffff 0%, #fffbf7 100%);
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
      margin-bottom: 18px;
    }

    .dd-hero-thumb {
      width: 132px;
      height: 132px;
      border-radius: 14px;
      object-fit: cover;
      border: 1px solid #e2e8f0;
      box-shadow: 0 6px 16px rgba(15, 23, 42, 0.08);
      background: #fff;
      display: block;
    }

    .dd-hero-badges {
      display: flex;
      align-items: center;
      gap: 6px;
      flex-wrap: wrap;
      margin-bottom: 6px;
    }

    .dd-hero-title {
      font-size: 1.12rem;
      font-weight: 800;
      color: #0f172a;
      line-height: 1.3;
      margin: 0 0 8px;
    }

    .dd-price-row {
      display: flex;
      align-items: baseline;
      gap: 10px;
      flex-wrap: wrap;
      margin-bottom: 12px;
    }

    .dd-price-final {
      font-size: 1.32rem;
      font-weight: 850;
      color: #ea580c;
      letter-spacing: -0.02em;
    }

    .dd-price-old {
      font-size: 0.9rem;
      color: #94a3b8;
      text-decoration: line-through;
    }

    .dd-discount-tag {
      background: #fee2e2;
      color: #dc2626;
      font-size: 11px;
      font-weight: 800;
      padding: 2px 8px;
      border-radius: 999px;
    }

    .dd-meta-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 8px;
    }

    .dd-meta-item {
      padding: 7px 10px;
      border-radius: 10px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      font-size: 0.79rem;
      color: #334155;
      line-height: 1.35;
    }

    .dd-meta-item.is-full {
      grid-column: 1 / -1;
    }

    .dd-meta-item span {
      display: block;
      font-size: 0.7rem;
      font-weight: 700;
      color: #64748b;
      text-transform: uppercase;
      letter-spacing: 0.03em;
      margin-bottom: 2px;
    }

    .dd-web-link {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      margin-top: 12px;
      padding: 6px 12px;
      border-radius: 999px;
      background: #fff7ed;
      border: 1px solid #fed7aa;
      font-size: 0.8rem;
      font-weight: 750;
      color: #ea580c;
      text-decoration: none;
      transition: background .15s ease, border-color .15s ease, transform .15s ease;
    }

    .dd-web-link:hover {
      background: #ffedd5;
      border-color: #fb923c;
      transform: translateY(-1px);
    }

    .dd-section {
      margin-bottom: 16px;
    }

    .dd-section:last-child {
      margin-bottom: 0;
    }

    .dd-section-label {
      font-size: 0.82rem;
      font-weight: 800;
      color: #334155;
      margin-bottom: 8px;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }

    .dd-gallery-row {
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
    }

    .dd-gallery-thumb {
      width: 60px;
      height: 60px;
      border-radius: 10px;
      object-fit: cover;
      border: 2px solid #e2e8f0;
      cursor: pointer;
      transition: border-color .15s ease, transform .15s ease, box-shadow .15s ease;
    }

    .dd-gallery-thumb:hover,
    .dd-gallery-thumb.is-active {
      border-color: #f97316;
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(249, 115, 22, 0.18);
    }

    .dd-desc-box {
      padding: 12px 14px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-left: 3px solid #f97316;
      border-radius: 12px;
      font-size: 0.86rem;
      color: #334155;
      line-height: 1.58;
    }

    .dd-review-list {
      display: flex;
      flex-direction: column;
      gap: 8px;
      max-height: 210px;
      overflow-y: auto;
      scrollbar-width: thin;
    }

    .dd-review-card {
      padding: 10px 12px;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      background: #ffffff;
      font-size: 0.83rem;
      display: flex;
      gap: 10px;
      align-items: flex-start;
    }

    .dd-review-avatar {
      width: 30px;
      height: 30px;
      border-radius: 50%;
      background: #fff7ed;
      border: 1px solid #fed7aa;
      color: #ea580c;
      font-size: 0.78rem;
      font-weight: 800;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }

    @media (max-width: 560px) {
      .dd-hero-card {
        grid-template-columns: 1fr;
      }
      .dd-hero-thumb {
        width: 100%;
        height: 180px;
      }
      .dd-meta-grid {
        grid-template-columns: 1fr;
      }
    }

    #record-dialog .modal-actions .primary-button {
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      border: 1px solid #ea580c;
      color: #ffffff;
      box-shadow: 0 4px 12px rgba(234, 88, 12, 0.24);
    }

    #record-dialog .modal-actions .primary-button:hover:not(:disabled) {
      background: linear-gradient(135deg, #ea580c 0%, #c2410c 100%);
      border-color: #c2410c;
      transform: translateY(-1.5px);
      box-shadow: 0 8px 20px rgba(194, 65, 12, 0.34);
    }

    #record-dialog .modal-actions .primary-button:active:not(:disabled) {
      background: linear-gradient(135deg, #9a3412 0%, #7c2d12 100%);
      border-color: #7c2d12;
      transform: translateY(1px) scale(0.97);
      box-shadow: 0 2px 6px rgba(124, 45, 18, 0.35);
    }

    .modal-close,
    .secondary-button {
      cursor: pointer;
      transition: background .16s ease, border-color .16s ease, color .16s ease, box-shadow .16s ease, transform .14s ease;
    }

    .modal-close {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 34px;
      height: 34px;
      padding: 0;
      border: 1.5px solid #e2e8f0;
      border-radius: 10px;
      background: #ffffff;
      color: #64748b;
      font-size: 0;
      line-height: 1;
      flex-shrink: 0;
    }

    .modal-close svg {
      display: block;
      width: 16px;
      height: 16px;
      pointer-events: none;
    }

    .modal-close:hover {
      background: #fee2e2;
      border-color: #fca5a5;
      color: #dc2626;
      transform: rotate(90deg);
    }

    .modal-close:active {
      background: #fecaca;
      border-color: #f87171;
      color: #b91c1c;
      transform: rotate(90deg) scale(0.9);
    }

    .secondary-button {
      background: #ffffff;
      border: 1.5px solid #e2e8f0;
      color: #334155;
    }

    .secondary-button:hover {
      border-color: #fb923c;
      background: #fff7ed;
      color: #c2410c;
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(249, 115, 22, 0.14);
    }

    .secondary-button:active {
      border-color: #ea580c;
      background: #ffedd5;
      color: #9a3412;
      transform: translateY(1px) scale(0.97);
      box-shadow: none;
    }

    .rd-media-card {
      display: grid;
      grid-template-columns: minmax(0, 1fr) 210px;
      gap: 16px;
      align-items: stretch;
      padding: 14px;
      border-radius: 14px;
      border: 1.5px solid #fed7aa;
      background: linear-gradient(135deg, #fffaf5 0%, #ffffff 100%);
      transition: border-color .18s ease, box-shadow .18s ease;
    }

    .rd-media-card:hover {
      border-color: #fb923c;
      box-shadow: 0 8px 22px rgba(249, 115, 22, 0.08);
    }

    .rd-media-inputs {
      min-width: 0;
      display: flex;
      flex-direction: column;
      justify-content: center;
    }

    .rd-media-preview-wrap {
      border-radius: 12px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      overflow: hidden;
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 142px;
      max-height: 175px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.06);
    }

    .image-upload {
      margin-top: 10px;
    }

    .image-upload input[type="file"] {
      height: auto;
      padding: 8px 10px;
      background: #fffaf5;
      border: 1.5px dashed #fdba74;
      border-radius: 10px;
      font-size: 12px;
      color: #475569;
      cursor: pointer;
      transition: background .16s ease, border-color .16s ease;
    }

    .image-upload input[type="file"]:hover {
      background: #fff7ed;
      border-color: #f97316;
    }

    .image-upload input[type="file"]:active {
      background: #ffedd5;
      border-color: #ea580c;
    }

    .image-upload input[type="file"]::file-selector-button {
      margin-right: 10px;
      padding: 6px 13px;
      border: 1px solid #fdba74;
      border-radius: 8px;
      background: #ffffff;
      color: #ea580c;
      font-weight: 700;
      font-size: 12px;
      cursor: pointer;
      transition: background .16s ease, border-color .16s ease, color .16s ease, transform .12s ease;
    }

    .image-upload input[type="file"]::file-selector-button:hover {
      background: #ea580c;
      border-color: #ea580c;
      color: #ffffff;
    }

    .image-upload input[type="file"]::file-selector-button:active {
      background: #9a3412;
      border-color: #9a3412;
      color: #ffffff;
      transform: scale(0.96);
    }

    .image-upload-hint {
      display: block;
      margin-top: 6px;
      color: #64748b;
      font-size: 11px;
      line-height: 1.45;
    }

    .image-preview {
      display: block;
      width: 100%;
      height: 100%;
      min-height: 142px;
      max-height: 175px;
      margin-top: 0;
      border: 0;
      border-radius: 0;
      object-fit: cover;
      transition: transform .25s ease;
    }

    .rd-media-preview-wrap:hover .image-preview {
      transform: scale(1.03);
    }

    .image-preview[hidden] {
      display: none;
    }

    #image-preview:not([hidden]) + span {
      display: none;
    }

    @media (max-width: 620px) {
      #record-dialog .form-fields {
        grid-template-columns: 1fr;
        padding: 16px;
      }

      .rd-media-card {
        grid-template-columns: 1fr;
      }
    }

    .image-preview[hidden] {
      display: none;
    }

    #image-preview:not([hidden]) + span {
      display: none;
    }

    .image-preview-error {
      color: #b94a48;
    }

    .product-image-cell {
      display: flex;
      align-items: center;
      gap: 8px;
      min-width: 180px;
    }

    .product-image-cell img {
      width: 40px;
      height: 40px;
      flex: 0 0 auto;
      border-radius: 7px;
      background: #fff7ed;
      object-fit: cover;
    }

    .product-image-cell span {
      overflow: hidden;
      max-width: 170px;
      color: #777;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .toast {
      border-radius: 12px;
    }

    #chat-inbox[hidden] {
      display: none !important;
    }

    .chat-inbox {
      display: grid;
      grid-template-columns: minmax(320px, 360px) minmax(0, 1fr);
      gap: 18px;
      min-height: 620px;
      height: calc(100vh - 180px);
      max-height: 880px;
    }

    .chat-inbox-panel {
      min-width: 0;
      overflow: hidden;
      border: 1px solid #e2e8f0;
      border-radius: 20px;
      background: #fff;
      box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.04), 0 4px 6px -2px rgba(0, 0, 0, 0.02);
      display: flex;
      flex-direction: column;
    }

    /* Left Sidebar: Conversations & Mode Switcher */
    .chat-inbox-heading {
      padding: 16px 18px;
      border-bottom: 1px solid #f1f5f9;
      background: #ffffff;
      display: flex;
      flex-direction: column;
      gap: 12px;
      flex-shrink: 0;
    }

    .chat-heading-top-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
    }

    .chat-heading-brand {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .chat-badge-icon {
      width: 36px;
      height: 36px;
      border-radius: 10px;
      background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%);
      border: 1px solid #fed7aa;
      display: grid;
      place-items: center;
      font-size: 18px;
    }

    .chat-heading-brand h2 {
      margin: 0;
      font-size: 15px;
      font-weight: 800;
      color: #0f172a;
      letter-spacing: -0.2px;
    }

    .chat-heading-brand p {
      margin: 2px 0 0;
      color: #64748b;
      font-size: 11px;
    }

    .chat-refresh-icon-btn {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      color: #64748b;
      cursor: pointer;
      display: grid;
      place-items: center;
      transition: all .2s ease;
    }

    .chat-refresh-icon-btn:hover {
      background: #f1f5f9;
      color: #0f172a;
      border-color: #cbd5e1;
    }

    .chat-refresh-icon-btn.spinning svg {
      animation: spin 0.6s linear infinite;
    }

    @keyframes spin {
      from { transform: rotate(0deg); }
      to { transform: rotate(360deg); }
    }

    /* Modern Mode Switcher Card */
    .chat-mode-control-card {
      background: linear-gradient(135deg, #fffaf5 0%, #fff1e6 100%);
      border: 1px solid #fed7aa;
      border-radius: 14px;
      padding: 12px;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }

    .chat-mode-card-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }

    .chat-mode-label {
      font-size: 11px;
      font-weight: 750;
      color: #9a3412;
    }

    .chat-mode-status-tag {
      font-size: 10.5px;
      font-weight: 800;
      padding: 2px 8px;
      border-radius: 20px;
    }

    .chat-mode-status-tag.mode-auto {
      background: #f97316;
      color: #ffffff;
      box-shadow: 0 2px 6px rgba(249, 115, 22, 0.25);
    }

    .chat-mode-status-tag.mode-admin {
      background: #059669;
      color: #ffffff;
      box-shadow: 0 2px 6px rgba(5, 150, 105, 0.25);
    }

    .chat-mode-switch-group {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 6px;
      background: rgba(255, 255, 255, 0.6);
      padding: 4px;
      border-radius: 10px;
      border: 1px solid rgba(254, 215, 170, 0.8);
    }

    .btn-mode-pill {
      border: 0;
      background: transparent;
      padding: 7px 10px;
      border-radius: 8px;
      font-size: 11.5px;
      font-weight: 750;
      color: #64748b;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 5px;
      transition: all .2s ease;
    }

    .btn-mode-pill:hover:not(.active) {
      background: rgba(255, 255, 255, 0.9);
      color: #0f172a;
    }

    .btn-mode-pill.active {
      background: #ea580c;
      color: #ffffff;
      box-shadow: 0 3px 8px rgba(234, 88, 12, 0.3);
    }

    .btn-mode-pill[data-mode="admin"].active {
      background: #059669;
      box-shadow: 0 3px 8px rgba(5, 150, 105, 0.3);
    }

    .chat-mode-hint {
      margin: 0;
      font-size: 10.5px;
      line-height: 1.45;
      color: #9a3412;
    }

    /* Search Box */
    .chat-search-box {
      display: flex;
      align-items: center;
      gap: 8px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      padding: 0 10px;
      height: 36px;
      transition: all .15s ease;
    }

    .chat-search-box:focus-within {
      border-color: #f97316;
      background: #ffffff;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.1);
    }

    .chat-search-box svg {
      color: #94a3b8;
      flex-shrink: 0;
    }

    .chat-search-box input {
      border: 0;
      background: transparent;
      outline: 0;
      width: 100%;
      font-size: 12px;
      color: #0f172a;
    }

    .chat-search-box input::placeholder {
      color: #94a3b8;
    }

    /* Conversations List */
    .chat-conversation-list {
      flex: 1;
      min-height: 0;
      overflow-y: auto;
      padding: 6px;
      display: flex;
      flex-direction: column;
      gap: 4px;
    }

    .chat-conversation-item {
      display: flex;
      align-items: flex-start;
      gap: 12px;
      width: 100%;
      padding: 12px 14px;
      border: 1px solid transparent;
      border-radius: 12px;
      background: #ffffff;
      text-align: left;
      cursor: pointer;
      transition: all .15s ease;
    }

    .chat-conversation-item:hover {
      background: #f8fafc;
      border-color: #f1f5f9;
    }

    .chat-conversation-item.active {
      background: #fff7ed;
      border-color: #fed7aa;
      border-left: 4px solid #f97316;
      box-shadow: 0 2px 8px rgba(249, 115, 22, 0.08);
    }

    .conv-avatar {
      width: 38px;
      height: 38px;
      border-radius: 50%;
      background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
      color: #0369a1;
      font-weight: 800;
      font-size: 15px;
      display: grid;
      place-items: center;
      flex-shrink: 0;
    }

    .chat-conversation-item.active .conv-avatar {
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #ffffff;
    }

    .conv-info {
      flex: 1;
      min-width: 0;
      display: flex;
      flex-direction: column;
      gap: 3px;
    }

    .conv-top-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }

    .conv-name {
      font-size: 13px;
      font-weight: 750;
      color: #0f172a;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .conv-time {
      font-size: 11px;
      color: #94a3b8;
      white-space: nowrap;
      flex-shrink: 0;
    }

    .conv-bottom-row {
      display: flex;
      align-items: center;
    }

    .conv-preview {
      margin: 0;
      font-size: 12px;
      color: #64748b;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      line-height: 1.4;
    }

    .prefix-user {
      color: #0f172a;
      font-weight: 600;
    }

    .prefix-admin {
      color: #ea580c;
      font-weight: 700;
    }

    .prefix-ai {
      color: #8b5cf6;
      font-weight: 700;
    }

    .conv-meta-row {
      display: flex;
      align-items: center;
      margin-top: 2px;
    }

    .conv-tag {
      font-size: 10px;
      font-weight: 600;
      padding: 1px 6px;
      border-radius: 4px;
      background: #f1f5f9;
      color: #64748b;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .chat-empty-state {
      padding: 30px 16px;
      text-align: center;
      color: #94a3b8;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 8px;
    }

    .chat-empty-state .empty-icon {
      font-size: 28px;
    }

    .chat-empty-state p {
      margin: 0;
      font-size: 12px;
      line-height: 1.5;
    }

    /* Right Main Chat Thread */
    .chat-thread {
      display: flex;
      flex-direction: column;
      min-height: 0;
    }

    .chat-thread-heading {
      padding: 12px 18px;
      border-bottom: 1px solid #f1f5f9;
      background: #ffffff;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
      flex-shrink: 0;
      position: relative;
    }

    .chat-customer-profile {
      display: flex;
      align-items: center;
      gap: 12px;
      min-width: 0;
      flex: 1 1 auto;
    }

    .chat-customer-avatar {
      width: 44px;
      height: 44px;
      border-radius: 50%;
      background: linear-gradient(135deg, #fed7aa 0%, #f97316 100%);
      color: #ffffff;
      font-size: 18px;
      font-weight: 800;
      display: grid;
      place-items: center;
      flex-shrink: 0;
      box-shadow: 0 2px 8px rgba(249, 115, 22, 0.2);
    }

    .chat-customer-info {
      display: flex;
      flex-direction: column;
      gap: 3px;
      min-width: 0;
    }

    .chat-customer-name-row {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }

    .chat-customer-name-row h2 {
      margin: 0;
      font-size: 15px;
      font-weight: 800;
      color: #0f172a;
      letter-spacing: -0.2px;
      white-space: normal;
      word-break: break-word;
    }

    .chat-customer-type-badge {
      font-size: 10px;
      font-weight: 700;
      padding: 2px 8px;
      border-radius: 999px;
      background: #f1f5f9;
      color: #475569;
      white-space: nowrap;
      display: inline-flex;
      align-items: center;
    }

    .chat-customer-info p {
      margin: 0;
      font-size: 11.5px;
      color: #64748b;
      word-break: break-all;
      line-height: 1.4;
    }

    .chat-date-separator {
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 18px 0 10px;
      position: relative;
    }

    .chat-date-separator::before {
      content: '';
      position: absolute;
      left: 10%;
      right: 10%;
      top: 50%;
      height: 1px;
      background: #e2e8f0;
      z-index: 1;
    }

    .chat-date-separator span {
      position: relative;
      z-index: 2;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      color: #64748b;
      font-size: 10.5px;
      font-weight: 750;
      padding: 3px 12px;
      border-radius: 20px;
      letter-spacing: 0.3px;
    }

    .chat-thread-actions {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      flex-shrink: 0;
    }

    .chat-assistant-status-pill {
      font-size: 11px;
      font-weight: 700;
      padding: 5px 12px;
      border-radius: 20px;
      display: inline-flex;
      align-items: center;
      gap: 5px;
      white-space: nowrap;
    }

    .chat-assistant-status-pill.auto {
      background: #eff6ff;
      color: #1d4ed8;
      border: 1px solid #bfdbfe;
    }

    .chat-assistant-status-pill.direct {
      background: #ecfdf5;
      color: #047857;
      border: 1px solid #a7f3d0;
    }

    .chat-assistant-status-pill.paused {
      background: #fffbeb;
      color: #b45309;
      border: 1px solid #fde68a;
    }

    @media (max-width: 900px) {
      .chat-thread-heading {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
      }
      .chat-customer-profile {
        width: 100%;
      }
      .chat-thread-actions {
        width: 100%;
        justify-content: flex-start;
        padding-top: 8px;
        border-top: 1px dashed #f1f5f9;
      }
    }

    /* Message List */
    .admin-chat-messages {
      flex: 1;
      min-height: 0;
      overflow-y: auto;
      padding: 20px;
      background: #f8fafc;
      display: flex;
      flex-direction: column;
      gap: 12px;
    }

    .chat-thread-empty {
      margin: auto;
      text-align: center;
      color: #94a3b8;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 8px;
    }

    .chat-thread-empty span {
      font-size: 32px;
    }

    .chat-thread-empty p {
      margin: 0;
      font-size: 13px;
    }

    .admin-chat-message {
      width: fit-content;
      max-width: min(80%, 600px);
      padding: 12px 16px;
      border-radius: 16px 16px 16px 4px;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
      display: flex;
      flex-direction: column;
      gap: 6px;
      margin-bottom: 14px;
      transition: transform 0.15s ease, box-shadow 0.15s ease;
    }

    /* Outgoing Admin Message */
    .admin-chat-message.outgoing {
      align-self: flex-end;
      border-radius: 16px 16px 4px 16px;
      background: linear-gradient(135deg, #fffaf5 0%, #fff7ed 100%);
      border-color: #fed7aa;
      box-shadow: 0 2px 10px rgba(249, 115, 22, 0.08);
    }

    /* AI Assistant Message */
    .admin-chat-message.assistant {
      align-self: flex-start;
      border-radius: 16px 16px 16px 4px;
      background: linear-gradient(135deg, #faf5ff 0%, #f5f3ff 100%);
      border-color: #ddd6fe;
      box-shadow: 0 2px 10px rgba(139, 92, 246, 0.08);
    }

    /* Consecutive messages from same sender: compact spacing (4px) */
    .admin-chat-message.outgoing + .admin-chat-message.outgoing,
    .admin-chat-message:not(.outgoing):not(.assistant) + .admin-chat-message:not(.outgoing):not(.assistant),
    .admin-chat-message.assistant + .admin-chat-message.assistant,
    .admin-chat-message.same-sender-consecutive {
      margin-top: -10px;
    }

    .admin-msg-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 4px;
    }

    /* Distinct Sender Badges */
    .admin-msg-sender-badge {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      font-size: 11px;
      font-weight: 750;
      padding: 3px 9px;
      border-radius: 999px;
      line-height: 1.25;
      letter-spacing: 0.01em;
      white-space: nowrap;
    }

    .admin-msg-sender-badge.badge-customer {
      background: #eff6ff;
      border: 1px solid #bfdbfe;
      color: #1e40af;
    }

    .admin-msg-sender-badge.badge-admin {
      background: #fef3c7;
      border: 1px solid #fde68a;
      color: #92400e;
    }

    .admin-msg-sender-badge.badge-ai {
      background: #f3e8ff;
      border: 1px solid #d8b4fe;
      color: #6b21a8;
    }

    .admin-msg-time {
      font-size: 11px;
      font-weight: 500;
      color: #94a3b8;
      white-space: nowrap;
    }

    .admin-msg-text {
      font-size: 13.5px;
      line-height: 1.6;
      color: #1e293b;
      word-break: break-word;
    }

    .admin-chat-message.outgoing .admin-msg-text {
      color: #431407;
    }

    .admin-chat-message.assistant .admin-msg-text {
      color: #3b0764;
    }

    /* AI Copilot Bar */
    .admin-chat-ai-bar {
      padding: 10px 16px;
      background: linear-gradient(135deg, #fff7ed 0%, #fffaf5 100%);
      border-top: 1px solid #fed7aa;
      border-bottom: 1px solid #ffedd5;
      flex-shrink: 0;
    }

    .ai-bar-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 8px;
    }

    .ai-bar-title {
      display: flex;
      align-items: center;
      gap: 6px;
      font-size: 11.5px;
      font-weight: 750;
      color: #9a3412;
    }

    .ai-sparkle {
      font-size: 14px;
    }

    .ai-action-btn {
      padding: 6px 12px;
      font-size: 11.5px;
      font-weight: 750;
      border-radius: 8px;
      border: 1px solid #f97316;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #ffffff;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 5px;
      box-shadow: 0 2px 6px rgba(234, 88, 12, 0.2);
      transition: all .18s ease;
    }

    .ai-action-btn:hover {
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(234, 88, 12, 0.3);
    }

    .ai-action-btn.secondary {
      background: #ffffff;
      color: #c2410c;
      border-color: #fdba74;
      box-shadow: none;
    }

    .ai-action-btn.secondary:hover {
      background: #fff7ed;
      border-color: #ea580c;
    }

    .ai-action-btn.btn-sm {
      padding: 4px 10px;
      font-size: 11px;
    }

    .ai-quick-chips {
      display: flex;
      align-items: center;
      gap: 6px;
      overflow-x: auto;
      padding-bottom: 2px;
    }

    .quick-chip-label {
      font-size: 11px;
      font-weight: 700;
      color: #9a3412;
      white-space: nowrap;
    }

    .ai-chip {
      padding: 4px 10px;
      font-size: 11px;
      font-weight: 600;
      border-radius: 20px;
      border: 1px solid #fed7aa;
      background: #ffffff;
      color: #7c2d12;
      cursor: pointer;
      white-space: nowrap;
      transition: all .15s ease;
    }

    .ai-chip:hover {
      background: #f97316;
      color: #ffffff;
      border-color: #f97316;
      transform: translateY(-1px);
    }

    /* Chat Input Form */
    .admin-chat-form {
      padding: 12px 18px;
      background: #ffffff;
      border-top: 1px solid #f1f5f9;
      flex-shrink: 0;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    /* Tools Cluster: Product Picker + Attachment Button */
    .admin-chat-tools-cluster {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      flex-shrink: 0;
    }

    .btn-attach-trigger {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 38px;
      height: 38px;
      border-radius: 12px;
      border: 1px solid #fed7aa;
      background: #fff7ed;
      color: #ea580c;
      cursor: pointer;
      transition: all 0.2s ease;
      flex-shrink: 0;
    }

    .btn-attach-trigger:hover {
      background: #f97316;
      color: #ffffff;
      border-color: #f97316;
      box-shadow: 0 4px 12px rgba(249, 115, 22, 0.25);
      transform: translateY(-1px);
    }

    /* Upload Preview Strip */
    .admin-chat-upload-preview {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 10px 18px;
      background: linear-gradient(135deg, #fffaf5 0%, #fff7ed 100%);
      border-top: 1px solid #fed7aa;
      border-bottom: 1px solid #ffedd5;
      flex-shrink: 0;
      animation: fadeInPreview 0.2s ease;
    }

    @keyframes fadeInPreview {
      from { opacity: 0; transform: translateY(4px); }
      to { opacity: 1; transform: translateY(0); }
    }

    .admin-preview-thumb-wrap {
      position: relative;
      width: 44px;
      height: 44px;
      border-radius: 8px;
      border: 1px solid #fed7aa;
      background: #ffffff;
      flex-shrink: 0;
    }

    #admin-preview-thumb {
      width: 100%;
      height: 100%;
      object-fit: cover;
      border-radius: 7px;
      display: block;
    }

    .admin-btn-remove-preview {
      position: absolute;
      top: -7px;
      right: -7px;
      width: 20px;
      height: 20px;
      border-radius: 50%;
      background: #ef4444;
      color: #ffffff;
      border: 2px solid #ffffff;
      font-size: 13px;
      font-weight: bold;
      line-height: 1;
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
      transition: all 0.15s ease;
      padding: 0;
    }

    .admin-btn-remove-preview:hover {
      background: #dc2626;
      transform: scale(1.1);
    }

    .admin-preview-meta {
      display: flex;
      flex-direction: column;
      gap: 2px;
      min-width: 0;
      overflow: hidden;
    }

    .admin-preview-filename {
      font-size: 12px;
      font-weight: 600;
      color: #1e293b;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
      max-width: 260px;
    }

    .admin-preview-filesize {
      font-size: 11px;
      color: #64748b;
    }

    .admin-chat-input-wrapper {
      display: flex;
      align-items: center;
      gap: 10px;
      background: #f8fafc;
      border: 1px solid #cbd5e1;
      border-radius: 12px;
      padding: 4px 6px 4px 14px;
      transition: all .18s ease;
      flex: 1;
      min-width: 0;
    }

    .admin-chat-input-wrapper:focus-within {
      border-color: #f97316;
      background: #ffffff;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.12);
    }

    .admin-chat-input-wrapper input {
      flex: 1;
      min-width: 0;
      height: 38px;
      border: 0;
      background: transparent;
      outline: 0;
      font-size: 13.5px;
      color: #0f172a;
    }

    .admin-chat-input-wrapper input::placeholder {
      color: #94a3b8;
    }

    .admin-chat-input-wrapper button {
      height: 36px;
      padding: 0 16px;
      border: 0;
      border-radius: 9px;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #ffffff;
      font-size: 13px;
      font-weight: 750;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      box-shadow: 0 2px 6px rgba(249, 115, 22, 0.25);
      transition: all .18s ease;
    }

    .admin-chat-input-wrapper button:hover:not(:disabled) {
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(249, 115, 22, 0.35);
    }

    .admin-chat-input-wrapper button:disabled {
      cursor: wait;
      opacity: 0.6;
    }

    #admin-chat-feedback {
      min-height: 18px;
      margin: 0;
      padding: 0 18px 8px;
      color: #059669;
      font-size: 11px;
      font-weight: 600;
    }

    #admin-chat-feedback.error {
      color: #dc2626;
    }

    .ai-chip {
      padding: 3px 8px;
      font-size: 10px;
      border-radius: 12px;
      border: 1px solid #fed7aa;
      background: #fff;
      color: #7c2d12;
      cursor: pointer;
      white-space: nowrap;
      transition: all .15s ease;
    }

    .ai-chip:hover {
      background: #f97316;
      color: #fff;
      border-color: #f97316;
    }

    /* Kho Món Ăn FASTFOOD (Product Picker Drawer) */
    .chat-inbox-panel.chat-thread {
      position: relative;
      overflow: hidden;
    }

    .btn-picker-trigger {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 6px 12px;
      border-radius: 12px;
      border: 1px solid #fed7aa;
      background: #fff7ed;
      color: #ea580c;
      font-size: 12.5px;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.2s ease;
      flex-shrink: 0;
    }

    .btn-picker-trigger:hover {
      background: #f97316;
      color: #fff;
      border-color: #f97316;
      box-shadow: 0 4px 12px rgba(249, 115, 22, 0.25);
    }

    .admin-product-picker-drawer {
      position: absolute;
      top: 0;
      right: 0;
      bottom: 0;
      width: 440px;
      max-width: 100%;
      background: #ffffff;
      border-left: 1px solid #e2e8f0;
      box-shadow: -10px 0 30px rgba(0, 0, 0, 0.1);
      display: flex;
      flex-direction: column;
      z-index: 100;
      transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1);
      animation: drawerSlideIn 0.28s ease-out;
    }

    .admin-product-picker-drawer[hidden] {
      display: none !important;
    }

    @keyframes drawerSlideIn {
      from { transform: translateX(100%); }
      to { transform: translateX(0); }
    }

    .picker-drawer-header {
      padding: 14px 18px;
      border-bottom: 1px solid #f1f5f9;
      display: flex;
      align-items: center;
      justify-content: space-between;
      background: #f8fafc;
      flex-shrink: 0;
    }

    .picker-header-title {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .picker-header-icon {
      font-size: 24px;
    }

    .picker-header-title h3 {
      margin: 0;
      font-size: 15px;
      font-weight: 800;
      color: #0f172a;
    }

    .picker-header-title p {
      margin: 2px 0 0;
      font-size: 11.5px;
      color: #64748b;
    }

    .picker-header-actions {
      display: flex;
      align-items: center;
      gap: 6px;
    }

    .picker-icon-btn {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
      background: #fff;
      color: #64748b;
      display: grid;
      place-items: center;
      cursor: pointer;
      transition: all 0.15s ease;
    }

    .picker-icon-btn:hover {
      background: #f1f5f9;
      color: #0f172a;
    }

    .picker-close-btn {
      font-size: 16px;
      font-weight: 700;
    }

    .picker-close-btn:hover {
      background: #fee2e2;
      color: #dc2626;
      border-color: #fecaca;
    }

    .picker-drawer-controls {
      padding: 12px 16px;
      border-bottom: 1px solid #f1f5f9;
      display: flex;
      flex-direction: column;
      gap: 10px;
      background: #fff;
      flex-shrink: 0;
    }

    .picker-search-box {
      position: relative;
      display: flex;
      align-items: center;
    }

    .picker-search-box svg {
      position: absolute;
      left: 12px;
      color: #94a3b8;
    }

    .picker-search-box input {
      width: 100%;
      padding: 8px 32px 8px 34px;
      border-radius: 10px;
      border: 1px solid #e2e8f0;
      font-size: 13px;
      outline: none;
      transition: border-color 0.15s ease;
    }

    .picker-search-box input:focus {
      border-color: #f97316;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.15);
    }

    .picker-clear-btn {
      position: absolute;
      right: 8px;
      border: none;
      background: transparent;
      color: #94a3b8;
      font-size: 12px;
      cursor: pointer;
    }

    .picker-status-tabs {
      display: flex;
      gap: 6px;
      overflow-x: auto;
      scrollbar-width: none;
    }

    .picker-status-tabs::-webkit-scrollbar {
      display: none;
    }

    .picker-tab {
      padding: 6px 10px;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      color: #475569;
      font-size: 11.5px;
      font-weight: 650;
      white-space: nowrap;
      cursor: pointer;
      transition: all 0.15s ease;
    }

    .picker-tab:hover {
      background: #f1f5f9;
    }

    .picker-tab.active {
      background: #f97316;
      color: #fff;
      border-color: #f97316;
    }

    .picker-category-filter {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 12px;
      color: #64748b;
    }

    .picker-select {
      flex: 1;
      padding: 5px 10px;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
      font-size: 12px;
      outline: none;
    }

    .picker-product-list {
      flex: 1;
      overflow-y: auto;
      padding: 12px 16px;
      display: flex;
      flex-direction: column;
      gap: 10px;
    }

    /* Product Card Item in Picker */
    .picker-product-card {
      display: flex;
      gap: 12px;
      padding: 10px;
      border-radius: 12px;
      border: 1px solid #e2e8f0;
      background: #fff;
      transition: all 0.15s ease;
    }

    .picker-product-card:hover {
      border-color: #fed7aa;
      background: #fffdfa;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
    }

    .picker-card-thumb-wrap {
      position: relative;
      width: 72px;
      height: 72px;
      border-radius: 10px;
      overflow: hidden;
      background: #f8fafc;
      flex-shrink: 0;
      border: 1px solid #f1f5f9;
    }

    .picker-card-thumb {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .picker-card-body {
      flex: 1;
      min-width: 0;
      display: flex;
      flex-direction: column;
      gap: 3px;
    }

    .picker-card-title-row {
      display: flex;
      align-items: baseline;
      justify-content: space-between;
      gap: 8px;
    }

    .picker-card-name {
      margin: 0;
      font-size: 13px;
      font-weight: 750;
      color: #0f172a;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .picker-card-category {
      font-size: 10.5px;
      color: #94a3b8;
      flex-shrink: 0;
    }

    .picker-card-price-row {
      display: flex;
      align-items: baseline;
      gap: 6px;
    }

    .picker-price-current {
      font-size: 13.5px;
      font-weight: 800;
      color: #ea580c;
    }

    .picker-price-old {
      font-size: 11px;
      color: #94a3b8;
      text-decoration: line-through;
    }

    .picker-card-desc {
      margin: 0;
      font-size: 11px;
      color: #64748b;
      line-height: 1.35;
      display: -webkit-box;
      -webkit-line-clamp: 1;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    .picker-card-footer {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      margin-top: 4px;
    }

    .picker-status-tag {
      font-size: 10px;
      font-weight: 700;
      padding: 2px 6px;
      border-radius: 6px;
    }

    .picker-status-tag.in_stock {
      background: #dcfce7;
      color: #166534;
    }

    .picker-status-tag.out_of_stock {
      background: #ffedd5;
      color: #9a3412;
    }

    .picker-status-tag.unavailable_today {
      background: #fee2e2;
      color: #991b1b;
    }

    .btn-picker-send-chat {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 5px 10px;
      border-radius: 8px;
      border: none;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #fff;
      font-size: 11px;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.15s ease;
    }

    .btn-picker-send-chat:hover {
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(249, 115, 22, 0.35);
    }

    .picker-drawer-footer {
      padding: 10px 16px;
      border-top: 1px solid #f1f5f9;
      background: #f8fafc;
      display: flex;
      align-items: center;
      justify-content: space-between;
      font-size: 11px;
      color: #64748b;
      flex-shrink: 0;
    }

    .picker-guide-text {
      color: #f97316;
    }

    /* Message product card bubble in Admin Chat */
    .admin-msg-product-card {
      display: flex;
      gap: 10px;
      padding: 10px;
      border-radius: 12px;
      border: 1px solid #fed7aa;
      background: #ffffff;
      margin-top: 6px;
      max-width: 320px;
    }

    .admin-product-card-thumb {
      width: 60px;
      height: 60px;
      aspect-ratio: 1 / 1;
      border-radius: 8px;
      object-fit: cover;
      flex-shrink: 0;
    }

    .admin-product-card-info {
      flex: 1;
      min-width: 0;
      display: flex;
      flex-direction: column;
      gap: 2px;
    }

    .admin-product-card-tag {
      font-size: 9.5px;
      font-weight: 800;
      color: #ea580c;
      text-transform: uppercase;
    }

    .admin-product-card-title {
      margin: 0;
      font-size: 12.5px;
      font-weight: 750;
      color: #0f172a;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .admin-product-card-price-row {
      display: flex;
      align-items: baseline;
      gap: 6px;
    }

    .admin-product-card-price {
      font-size: 13px;
      font-weight: 800;
      color: #ea580c;
    }

    .admin-product-card-old-price {
      font-size: 10.5px;
      color: #94a3b8;
      text-decoration: line-through;
    }

    .admin-product-card-preview-note {
      font-size: 10px;
      color: #16a34a;
      font-weight: 600;
    }

    /* Message Image Bubble in Admin Chat */
    .admin-msg-image-bubble {
      max-width: 320px;
      width: 100%;
      border-radius: 12px;
      overflow: hidden;
      margin-top: 6px;
      cursor: zoom-in;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      box-shadow: 0 2px 8px rgba(0,0,0,0.06);
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .admin-msg-image-bubble:hover {
      transform: scale(1.02);
      box-shadow: 0 4px 14px rgba(0,0,0,0.12);
    }

    .admin-chat-image-thumb {
      display: block;
      width: 100%;
      max-height: 280px;
      height: auto;
      object-fit: contain;
      background: #f1f5f9;
    }

    /* Admin Lightbox Modal */
    .admin-chat-lightbox-modal {
      position: fixed;
      inset: 0;
      z-index: 999999;
      display: flex;
      align-items: center;
      justify-content: center;
      animation: ffFadeIn 0.2s ease;
    }

    .admin-chat-lightbox-modal[hidden] {
      display: none !important;
    }

    .admin-lightbox-backdrop {
      position: absolute;
      inset: 0;
      background: rgba(15, 23, 42, 0.85);
      backdrop-filter: blur(4px);
    }

    .admin-lightbox-container {
      position: relative;
      z-index: 1;
      max-width: 90vw;
      max-height: 85vh;
    }

    .admin-lightbox-img,
    .admin-lightbox-container img {
      max-width: 100%;
      max-height: 85vh;
      object-fit: contain;
      border-radius: 12px;
      box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
    }

    .admin-lightbox-close {
      position: absolute;
      top: -16px;
      right: -16px;
      width: 36px;
      height: 36px;
      border-radius: 50%;
      background: #ffffff;
      color: #0f172a;
      border: none;
      font-size: 18px;
      font-weight: 700;
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
      transition: all 0.15s ease;
    }

    .admin-lightbox-close:hover {
      background: #f97316;
      color: #ffffff;
      transform: scale(1.1);
    }

    .nav-badge-ai {
      background: linear-gradient(135deg, #8b5cf6, #ec4899);
      color: #fff;
      font-weight: 800;
    }

    .reviews-controls {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .reviews-filter-select {
      min-width: 140px;
      height: 36px;
    }

    .ai-send-icon {
      width: 16px;
      height: 16px;
    }

    /* --- Dedicated Admin AI Chatbot Panel --- */
    .ai-bot-panel {
      border: 1px solid #eee;
      border-radius: 17px;
      background: #fff;
      box-shadow: var(--shadow);
      overflow: hidden;
      display: flex;
      flex-direction: column;
      height: calc(100vh - 210px);
      min-height: 520px;
    }

    .ai-bot-panel[hidden] {
      display: none !important;
    }

    .ai-bot-container {
      display: flex;
      flex-direction: column;
      height: 100%;
    }

    .ai-bot-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 16px 20px;
      background: linear-gradient(135deg, #1e1b4b 0%, #312e81 100%);
      color: #fff;
    }

    .ai-bot-header-left {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .ai-avatar-wrap {
      position: relative;
      width: 42px;
      height: 42px;
      border-radius: 12px;
      background: linear-gradient(135deg, #8b5cf6 0%, #ec4899 100%);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 20px;
      box-shadow: 0 4px 12px rgba(139, 92, 246, 0.4);
    }

    .ai-status-indicator.online {
      position: absolute;
      bottom: -2px;
      right: -2px;
      width: 12px;
      height: 12px;
      border-radius: 50%;
      background: #22c55e;
      border: 2px solid #1e1b4b;
    }

    .ai-bot-header h2 {
      margin: 0;
      font-size: 16px;
      font-weight: 800;
      color: #fff;
      letter-spacing: .2px;
    }

    .ai-bot-header p {
      margin: 3px 0 0;
      font-size: 11px;
      color: #cbd5e1;
    }

    .ai-clear-btn {
      padding: 6px 12px;
      font-size: 11px;
      font-weight: 700;
      border-radius: 8px;
      border: 1px solid rgba(255, 255, 255, 0.2);
      background: rgba(255, 255, 255, 0.1);
      color: #fff;
      cursor: pointer;
      transition: all .2s ease;
    }

    .ai-clear-btn:hover {
      background: rgba(255, 255, 255, 0.25);
    }

    .ai-bot-chat-window {
      flex: 1;
      overflow-y: auto;
      padding: 20px;
      background: #f8fafc;
      display: flex;
      flex-direction: column;
      gap: 16px;
    }

    .ai-chat-bubble {
      width: fit-content;
      max-width: min(85%, 760px);
      padding: 14px 18px;
      border-radius: 16px;
      background: #fff;
      border: 1px solid #e2e8f0;
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
      animation: modal-enter .25s ease both;
    }

    .ai-chat-bubble.assistant {
      align-self: flex-start;
      border-left: 4px solid #8b5cf6;
      background: #ffffff;
    }

    .ai-chat-bubble.user {
      align-self: flex-end;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #fff;
      border: none;
      box-shadow: 0 4px 12px rgba(249, 115, 22, 0.25);
    }

    .ai-chat-bubble.user p {
      color: #fff !important;
    }

    .ai-chat-bubble.user strong {
      color: #fff !important;
    }

    .ai-chat-bubble.user .bubble-time {
      color: rgba(255, 255, 255, 0.8) !important;
    }

    .bubble-header {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 8px;
      font-size: 11px;
      color: #64748b;
    }

    .bubble-avatar {
      font-size: 14px;
    }

    .bubble-header strong {
      color: #1e293b;
      font-weight: 700;
    }

    .bubble-time {
      margin-left: auto;
      font-size: 10px;
      color: #94a3b8;
    }

    .bubble-body {
      font-size: 13px;
      line-height: 1.65;
      color: #334155;
    }

    .bubble-body p {
      margin: 0 0 8px;
    }

    .bubble-body p:last-child {
      margin-bottom: 0;
    }

    .bubble-body ul {
      margin: 6px 0 10px 18px;
      padding: 0;
    }

    .bubble-body li {
      margin-bottom: 4px;
    }

    .bubble-body blockquote {
      margin: 8px 0;
      padding: 8px 12px;
      background: #f1f5f9;
      border-left: 3px solid #f97316;
      border-radius: 0 8px 8px 0;
      font-style: italic;
    }

    .ai-prompt-suggestions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-top: 14px;
      padding-top: 12px;
      border-top: 1px dashed #e2e8f0;
    }

    .prompt-chip {
      padding: 6px 12px;
      font-size: 11px;
      font-weight: 600;
      border-radius: 20px;
      border: 1px solid #cbd5e1;
      background: #f8fafc;
      color: #334155;
      cursor: pointer;
      transition: all .15s ease;
    }

    .prompt-chip:hover {
      background: #8b5cf6;
      color: #fff;
      border-color: #8b5cf6;
      transform: translateY(-1px);
    }

    .ai-bot-input-form {
      display: flex;
      gap: 10px;
      padding: 14px 18px;
      background: #fff;
      border-top: 1px solid #e2e8f0;
    }

    .ai-bot-input-form input {
      flex: 1;
      height: 44px;
      padding: 0 16px;
      border: 1px solid #cbd5e1;
      border-radius: 12px;
      outline: none;
      font-size: 13px;
      transition: border-color .15s ease;
    }

    .ai-bot-input-form input:focus {
      border-color: #8b5cf6;
      box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.12);
    }

    .ai-bot-input-form button {
      padding: 0 20px;
      height: 44px;
      border: none;
      border-radius: 12px;
      background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
      color: #fff;
      font-size: 13px;
      font-weight: 700;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 6px;
      box-shadow: 0 4px 12px rgba(139, 92, 246, 0.3);
      transition: all .15s ease;
    }

    .ai-bot-input-form button:hover {
      background: linear-gradient(135deg, #7c3aed 0%, #6d28d9 100%);
      transform: translateY(-1px);
    }

    .ai-bot-input-form button:disabled {
      opacity: .6;
      cursor: wait;
    }

    .section-purpose {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 20px;
      margin-bottom: 20px;
      padding: 17px 20px;
      border: 1px solid #f1e7de;
      border-radius: 14px;
      background: linear-gradient(110deg, #fff, #fffaf5);
      animation: dashboard-enter .4s ease both;
    }

    .section-purpose-copy {
      min-width: 0;
    }

    .section-purpose-label {
      display: block;
      margin-bottom: 5px;
      color: var(--orange-dark);
      font-size: 10px;
      font-weight: 800;
      letter-spacing: .8px;
      text-transform: uppercase;
    }

    .section-purpose-text {
      margin: 0;
      color: #777;
      font-size: 12px;
      line-height: 1.65;
    }

    .section-purpose-metric {
      flex: 0 0 auto;
      padding-left: 18px;
      border-left: 1px solid #f0e5db;
      text-align: right;
    }

    .section-purpose-metric strong {
      display: block;
      color: var(--ink);
      font-size: 19px;
      font-weight: 800;
    }

    .section-purpose-metric span {
      display: block;
      margin-top: 3px;
      color: #999;
      font-size: 10px;
    }

    .analytics-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.5fr) minmax(260px, .85fr);
      gap: 16px;
      margin-bottom: 20px;
      animation: dashboard-enter .5s .08s ease both;
    }

    .analytics-grid[hidden] {
      display: none;
    }

    .stats-grid[hidden],
    .section-purpose[hidden] {
      display: none;
    }

    .analytics-card {
      min-width: 0;
      padding: 21px 22px;
      border: 1px solid #eee;
      border-radius: 16px;
      background: #fff;
      box-shadow: 0 10px 28px rgba(67, 45, 29, .04);
    }

    .analytics-heading {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 15px;
    }

    .analytics-title {
      margin: 0;
      font-size: 14px;
      font-weight: 800;
    }

    .analytics-caption {
      margin: 5px 0 0;
      color: #999;
      font-size: 10px;
      line-height: 1.5;
    }

    .analytics-heading-main {
      display: flex;
      flex: 1 1 auto;
      min-width: 0;
      align-items: flex-start;
      justify-content: space-between;
      gap: 16px;
    }

    .analytics-heading-controls {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      flex: 0 0 auto;
    }

    .revenue-time-select {
      height: 32px;
      padding: 0 12px;
      border-radius: 999px;
      border: 1px solid #e7ded5;
      background: #fff;
      color: #4b3e36;
      font-size: 11px;
      font-weight: 700;
      cursor: pointer;
      outline: none;
      transition: all .2s ease;
      box-shadow: 0 1px 3px rgba(0, 0, 0, .03);
    }

    .revenue-time-select:hover {
      border-color: #ea580c;
      color: #ea580c;
    }

    .revenue-time-select:focus {
      border-color: #ea580c;
      box-shadow: 0 0 0 3px rgba(234, 88, 12, .15);
    }

    .chart-summary {
      display: flex;
      gap: 9px;
    }

    .chart-summary-item {
      min-width: 90px;
      padding: 8px 11px;
      border: 1px solid #f3eee9;
      border-radius: 11px;
      background: #fffaf6;
    }

    .chart-summary-item span {
      display: block;
      color: #999;
      font-size: 9px;
    }

    .chart-summary-item strong {
      display: block;
      margin-top: 3px;
      color: #35302c;
      font-size: 12px;
    }

    .realtime-badge {
      display: inline-flex;
      flex: 0 0 auto;
      align-items: center;
      gap: 6px;
      padding: 6px 9px;
      border-radius: 20px;
      background: #fff7ed;
      color: #a75a20;
      font-size: 9px;
      font-weight: 750;
    }

    .realtime-badge::before {
      width: 7px;
      height: 7px;
      border-radius: 50%;
      background: #aaa;
      content: "";
    }

    .realtime-badge.connected {
      background: #eaf8f1;
      color: #16835d;
    }

    .realtime-badge.connected::before {
      background: #15966a;
      box-shadow: 0 0 0 3px rgba(21, 150, 106, .12);
    }

    .realtime-badge.disconnected {
      background: #fff1f1;
      color: #b94a48;
    }

    .realtime-badge.disconnected::before {
      background: #dc5656;
    }

    .revenue-chart {
      display: block;
      width: 100%;
      height: auto;
      overflow: visible;
    }

    .revenue-chart[hidden],
    .donut-chart[hidden],
    .donut-legend[hidden] {
      display: none;
    }

    .revenue-chart text {
      fill: #999;
      font-family: inherit;
      font-size: 10px;
    }

    .revenue-chart .chart-grid {
      stroke: #f0f0f0;
      stroke-width: 1;
      stroke-dasharray: 4 5;
    }

    .revenue-chart .chart-axis {
      stroke: #e8e4e0;
      stroke-width: 1;
    }

    .revenue-chart .chart-area {
      fill: url(#sales-area-gradient);
    }

    .revenue-chart .chart-line {
      fill: none;
      stroke: url(#sales-line-gradient);
      stroke-linecap: round;
      stroke-linejoin: round;
      stroke-width: 3.5;
    }

    .revenue-chart .chart-point-halo {
      fill: #fff2e8;
    }

    .revenue-chart .chart-point {
      fill: #fff;
      stroke: #f97316;
      stroke-width: 2.5;
      transition: r .15s ease;
    }

    .revenue-chart .chart-point-group:hover .chart-point {
      r: 6;
    }

    .revenue-chart .chart-guide {
      stroke: #fed7aa;
      stroke-width: 1;
      stroke-dasharray: 3 4;
    }

    .donut-content {
      display: flex;
      align-items: center;
      gap: 19px;
      min-height: 190px;
    }

    .donut-chart {
      position: relative;
      display: grid;
      flex: 0 0 auto;
      width: 148px;
      height: 148px;
      place-items: center;
      border-radius: 50%;
      background: #f2f2f2;
      transition: background .35s ease, transform .25s ease;
    }

    .donut-chart:hover {
      transform: scale(1.025);
    }

    .donut-chart::before {
      position: absolute;
      width: 94px;
      height: 94px;
      border-radius: 50%;
      background: #fff;
      content: "";
    }

    .donut-center {
      position: relative;
      z-index: 1;
      max-width: 80px;
      text-align: center;
    }

    .donut-center strong {
      display: block;
      overflow: hidden;
      color: var(--ink);
      font-size: 15px;
      font-weight: 800;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .donut-center span {
      display: block;
      margin-top: 4px;
      color: #999;
      font-size: 9px;
    }

    .donut-legend {
      display: grid;
      flex: 1;
      gap: 10px;
      min-width: 0;
      margin: 0;
      padding: 0;
      list-style: none;
    }

    .donut-legend li {
      display: grid;
      grid-template-columns: 9px minmax(0, 1fr) auto;
      align-items: center;
      gap: 7px;
      min-width: 0;
    }

    .legend-swatch {
      width: 8px;
      height: 8px;
      border-radius: 3px;
    }

    .legend-name {
      overflow: hidden;
      color: #777;
      font-size: 10px;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .legend-value {
      color: #555;
      font-size: 9px;
      font-weight: 750;
      white-space: nowrap;
    }

    .chart-empty {
      display: grid;
      min-height: 180px;
      place-items: center;
      color: #999;
      font-size: 11px;
      text-align: center;
    }

    .chart-empty[hidden] {
      display: none;
    }

    #reviews-section[hidden] {
      display: none;
    }

    .reviews-panel {
      overflow: hidden;
      border: 1px solid #eee;
      border-radius: 17px;
      background: #fff;
      box-shadow: var(--shadow);
    }

    .reviews-panel-heading {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 14px;
      padding: 21px 23px;
      border-bottom: 1px solid #f1f1f1;
    }

    .reviews-panel-heading h2 {
      margin: 0;
      font-size: 16px;
    }

    .reviews-panel-heading p {
      margin: 5px 0 0;
      color: #999;
      font-size: 11px;
    }

    .reviews-count {
      padding: 7px 10px;
      border-radius: 20px;
      background: #fff4e8;
      color: #c65a0a;
      font-size: 10px;
      font-weight: 750;
      white-space: nowrap;
    }

    .reviews-list {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 13px;
      padding: 16px;
    }

    .review-card {
      min-width: 0;
      padding: 17px;
      border: 1px solid #f0ece8;
      border-radius: 14px;
      background: linear-gradient(145deg, #fff, #fffaf6);
    }

    .review-card-top,
    .review-card-meta {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
    }

    .review-customer {
      min-width: 0;
    }

    .review-customer strong {
      display: block;
      overflow: hidden;
      font-size: 12px;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .review-customer span,
    .review-card-meta {
      color: #999;
      font-size: 10px;
    }

    .review-target {
      flex: 0 0 auto;
      padding: 5px 8px;
      border-radius: 20px;
      background: #eef7f2;
      color: #16835d;
      font-size: 9px;
      font-weight: 750;
    }

    .review-stars {
      margin-top: 12px;
      color: #f4a723;
      font-size: 16px;
      letter-spacing: 2px;
    }

    .review-comment {
      min-height: 38px;
      margin: 7px 0 12px;
      color: #4b4540;
      font-size: 12px;
      line-height: 1.6;
      overflow-wrap: anywhere;
      white-space: pre-wrap;
    }

    .review-card-meta {
      padding-top: 10px;
      border-top: 1px solid #f1ece7;
    }

    .reviews-empty {
      grid-column: 1 / -1;
      padding: 42px 18px;
      color: #999;
      font-size: 12px;
      text-align: center;
    }

    .chart-live-note {
      margin: 9px 0 0;
      color: #999;
      font-size: 9px;
      line-height: 1.5;
    }

    .nav-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      margin-left: auto;
      padding: 0 6px;
      min-width: 18px;
      height: 18px;
      border-radius: 999px;
      background: var(--orange);
      color: #fff;
      font-size: 11px;
      font-weight: 800;
      line-height: 18px;
      text-align: center;
      box-sizing: border-box;
      flex-shrink: 0;
      white-space: nowrap;
      animation: badge-pulse 1.8s infinite;
    }

    @keyframes badge-pulse {
      0%, 100% {
        transform: scale(1);
        box-shadow: 0 2px 6px rgba(239, 68, 68, 0.45);
      }
      50% {
        transform: scale(1.08);
        box-shadow: 0 4px 12px rgba(239, 68, 68, 0.7);
      }
    }

    .nav-badge-messages {
      background: linear-gradient(135deg, #ef4444, #dc2626);
      color: #fff;
      border-radius: 999px;
      font-size: 0.72rem;
      font-weight: 700;
      padding: 2px 7px;
      min-width: 18px;
      text-align: center;
      line-height: 1.2;
      box-shadow: 0 2px 6px rgba(239, 68, 68, 0.45);
      animation: badge-pulse 2s infinite ease-in-out;
    }

    .nav-item:hover .nav-badge {
      animation: none;
      transform: translateX(-2px) scale(1.09);
      filter: brightness(1.06);
      box-shadow: 0 4px 10px rgba(15, 23, 42, 0.16);
    }

    .nav-item > span:first-of-type {
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      flex: 1;
    }

    .conv-unread-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: linear-gradient(135deg, #ef4444, #dc2626);
      color: #fff;
      font-size: 0.72rem;
      font-weight: 700;
      min-width: 18px;
      height: 18px;
      line-height: 1;
      padding: 0 6px;
      border-radius: 999px;
      margin-left: 6px;
      box-shadow: 0 2px 6px rgba(239, 68, 68, 0.45);
    }

    .review-card.just-added {
      animation: review-pulse 3s ease-out;
      border-color: var(--orange);
    }

    @keyframes review-pulse {
      0% {
        transform: translateY(-4px) scale(1.01);
        box-shadow: 0 0 0 4px rgba(249, 115, 22, .25);
        border-color: var(--orange);
      }

      50% {
        box-shadow: 0 0 0 4px rgba(249, 115, 22, .15);
        border-color: var(--orange);
      }

      100% {
        transform: translateY(0) scale(1);
        box-shadow: none;
        border-color: #f0ece8;
      }
    }

    .new-tag {
      display: inline-block;
      margin-left: 6px;
      padding: 2px 6px;
      border-radius: 6px;
      background: var(--orange-pale);
      color: var(--orange-dark);
      font-size: 9px;
      font-weight: 800;
      vertical-align: middle;
    }

    @keyframes dashboard-enter {
      from {
        opacity: 0;
        transform: translateY(10px);
      }

      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @keyframes modal-enter {
      from {
        opacity: 0;
        transform: translateY(8px) scale(.985);
      }

      to {
        opacity: 1;
        transform: translateY(0) scale(1);
      }
    }

    @keyframes dashboard-fade {
      from {
        opacity: 0;
      }

      to {
        opacity: 1;
      }
    }

    @media (max-width: 1080px) {
      .content {
        padding-right: 25px;
        padding-left: 25px;
      }

      .topbar {
        padding-right: 25px;
        padding-left: 25px;
      }

      .stats-grid {
        gap: 11px;
      }

      .stat-card {
        padding-right: 15px;
        padding-left: 15px;
      }

      .analytics-grid {
        grid-template-columns: minmax(0, 1.3fr) minmax(240px, .9fr);
        gap: 12px;
      }

      .analytics-card {
        padding: 18px;
      }

      .donut-content {
        gap: 13px;
      }

      .donut-chart {
        width: 128px;
        height: 128px;
      }

      .donut-chart::before {
        width: 82px;
        height: 82px;
      }
    }

    @media (max-width: 767px) {
      .topbar {
        min-height: 70px;
        padding: 11px 16px;
      }

      .content {
        padding-top: 26px;
      }

      .page-heading {
        min-height: 120px;
      }

      .analytics-grid {
        grid-template-columns: 1fr;
      }

      .donut-content {
        justify-content: flex-start;
      }

      .chat-inbox {
        grid-template-columns: 1fr;
      }

      .reviews-list {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 560px) {
      .topbar {
        gap: 10px;
        padding: 10px 14px;
      }

      .topbar-right {
        gap: 8px;
      }

      .content {
        padding: 20px 14px 36px;
      }

      .page-heading {
        min-height: 0;
        align-items: flex-start;
        margin-bottom: 17px;
        padding: 21px 17px;
        border-radius: 16px;
      }

      .page-description {
        max-width: 250px;
        line-height: 1.55;
      }

      .page-heading>.primary-button {
        min-height: 38px;
        padding: 0 10px;
        font-size: 10px;
      }

      .stats-grid {
        gap: 9px;
        margin-bottom: 17px;
      }

      .stat-card {
        min-height: 132px;
        padding: 13px;
        border-radius: 13px;
      }

      .stat-value {
        font-size: 21px;
      }

      .stat-label {
        font-size: 10px;
      }

      .panel-heading {
        align-items: flex-start;
        padding: 17px 14px 13px;
      }

      .panel-filters {
        width: 130px;
      }

      .filter-select {
        width: 100%;
        min-width: 0;
      }

      th,
      td {
        padding-right: 12px;
        padding-left: 12px;
      }

      .table-footer {
        align-items: flex-start;
        flex-direction: column;
        padding: 12px 14px;
      }

      .pagination {
        align-self: flex-end;
      }

      .section-purpose {
        align-items: flex-start;
        gap: 12px;
        padding: 15px;
      }

      .section-purpose-metric {
        padding-left: 12px;
      }

      .section-purpose-metric strong {
        font-size: 17px;
      }

      .analytics-card {
        padding: 16px 14px;
        border-radius: 14px;
      }

      .donut-content {
        gap: 14px;
      }

      .donut-chart {
        width: 118px;
        height: 118px;
      }

      .donut-chart::before {
        width: 76px;
        height: 76px;
      }

      .donut-legend {
        gap: 8px;
      }

      .chat-inbox {
        min-height: 0;
        grid-template-columns: 1fr;
        max-height: none;
      }

      .chat-conversation-list {
        max-height: 220px;
      }

      .chat-thread {
        min-height: 440px;
      }

      .chat-thread-heading {
        flex-direction: column;
      }

      #chat-assistant-status {
        text-align: left;
      }

      .admin-chat-message {
        max-width: 90%;
      }

      .analytics-heading-main {
        flex-direction: column;
      }

      .chart-summary {
        width: 100%;
      }

      .chart-summary-item {
        flex: 1;
      }
    }

    @media (max-width: 400px) {
      .page-heading {
        flex-direction: column;
        gap: 12px;
      }

      .page-heading>.primary-button {
        align-self: flex-end;
      }

      .topbar-right,
      .top-search {
        min-width: 0;
      }

      .logout-button {
        white-space: nowrap;
      }

      .stat-icon {
        width: 32px;
        height: 32px;
      }

      .stat-value {
        font-size: 19px;
      }

      .section-purpose {
        flex-direction: column;
      }

      .section-purpose-metric {
        width: 100%;
        padding: 10px 0 0;
        border-top: 1px solid #f0e5db;
        border-left: 0;
        text-align: left;
      }

      .analytics-heading {
        flex-direction: column;
      }

      .donut-content {
        flex-direction: column;
      }

      .donut-legend {
        width: 100%;
      }
    }

    @media (prefers-reduced-motion: reduce) {
      html {
        scroll-behavior: auto;
      }

      .page-heading,
      .stat-card,
      .table-panel,
      dialog[open] {
        animation: none;
      }
    }

    /* === Best Seller & Giờ Vàng Configuration UI === */
    .bestseller-section {
      background: #fff;
      border-radius: 18px;
      padding: 24px;
      box-shadow: var(--shadow);
      border: 1px solid #f1f5f9;
    }

    .bs-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      border-bottom: 1px solid #e2e8f0;
      padding-bottom: 18px;
      margin-bottom: 22px;
      flex-wrap: wrap;
      gap: 14px;
    }

    .bs-header-title {
      font-size: 19px;
      font-weight: 800;
      color: #0f172a;
      margin: 0 0 4px;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .bs-header-icon {
      width: 36px;
      height: 36px;
      border-radius: 10px;
      background: linear-gradient(135deg, #fb923c, #ea580c);
      color: #fff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 18px;
      box-shadow: 0 4px 12px rgba(234, 88, 12, 0.25);
      flex-shrink: 0;
    }

    .bs-header-desc {
      font-size: 13px;
      color: #64748b;
      margin: 0;
    }

    .bs-top-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.08fr) minmax(0, 0.92fr);
      gap: 20px;
      margin-bottom: 26px;
      align-items: stretch;
    }

    .bs-panel-card {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 20px;
      display: flex;
      flex-direction: column;
    }

    .bs-panel-title {
      font-size: 15px;
      font-weight: 800;
      margin: 0 0 16px;
      color: #1e293b;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .bs-step-num {
      width: 24px;
      height: 24px;
      border-radius: 7px;
      background: #ffedd5;
      color: #c2410c;
      font-size: 12px;
      font-weight: 800;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }

    .bs-field {
      margin-bottom: 14px;
    }

    .bs-field:last-child {
      margin-bottom: 0;
    }

    .bs-label {
      display: block;
      font-size: 12.5px;
      font-weight: 700;
      color: #334155;
      margin-bottom: 6px;
    }

    .bs-input {
      width: 100%;
      padding: 10px 12px;
      border: 1px solid #cbd5e1;
      border-radius: 10px;
      font-size: 13.5px;
      color: #0f172a;
      background: #fff;
      transition: border-color .15s, box-shadow .15s;
    }

    .bs-input:focus {
      outline: none;
      border-color: var(--orange);
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.14);
    }

    .bs-toggle-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 11px 14px;
      background: #fff;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      cursor: pointer;
      user-select: none;
    }

    .bs-toggle-label {
      font-size: 13.5px;
      font-weight: 700;
      color: #0f172a;
    }

    .bs-toggle-sub {
      display: block;
      font-size: 11.5px;
      color: #64748b;
      font-weight: 500;
      margin-top: 2px;
    }

    .bs-switch {
      position: relative;
      display: inline-flex;
      width: 44px;
      height: 24px;
      flex-shrink: 0;
    }

    .bs-switch input {
      opacity: 0;
      width: 0;
      height: 0;
      position: absolute;
    }

    .bs-switch-slider {
      position: absolute;
      inset: 0;
      background: #cbd5e1;
      border-radius: 999px;
      transition: background .2s;
    }

    .bs-switch-slider::before {
      content: "";
      position: absolute;
      width: 18px;
      height: 18px;
      left: 3px;
      top: 3px;
      background: #fff;
      border-radius: 50%;
      box-shadow: 0 1px 3px rgba(0, 0, 0, .2);
      transition: transform .2s;
    }

    .bs-switch input:checked + .bs-switch-slider {
      background: var(--orange-dark);
    }

    .bs-switch input:checked + .bs-switch-slider::before {
      transform: translateX(20px);
    }

    .bs-datetime-split {
      display: grid;
      grid-template-columns: 1.25fr 0.95fr;
      gap: 10px;
    }

    .bs-preset-row {
      display: flex;
      gap: 7px;
      margin-top: 10px;
      flex-wrap: wrap;
    }

    .bs-preset-btn,
    .bs-action-btn {
      padding: 6px 11px;
      border-radius: 8px;
      border: 1px solid #fed7aa;
      background: #fff7ed;
      color: #c2410c;
      font-size: 12px;
      font-weight: 700;
      transition: all .15s;
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }

    .bs-preset-btn:hover,
    .bs-action-btn:hover {
      background: #ffedd5;
      border-color: #fb923c;
    }

    .bs-preset-btn.is-active {
      background: #ea580c;
      border-color: #ea580c;
      color: #fff;
      box-shadow: 0 3px 10px rgba(234, 88, 12, 0.25);
    }

    .bs-action-btn.is-secondary {
      background: #fff;
      border-color: #cbd5e1;
      color: #475569;
    }

    .bs-action-btn.is-secondary:hover {
      background: #f1f5f9;
      border-color: #94a3b8;
    }

    /* Live Preview: Homepage Orange Board Replica */
    .bs-preview-wrap {
      background: #fff7ed;
      border: 1.5px dashed #fdba74;
      border-radius: 14px;
      padding: 20px;
      display: flex;
      flex-direction: column;
    }

    .bs-preview-board {
      background: radial-gradient(circle at 10% 18%, rgba(255, 255, 255, 0.16) 0%, transparent 40%),
        radial-gradient(circle at 90% 82%, rgba(255, 255, 255, 0.16) 0%, transparent 45%),
        linear-gradient(135deg, #f97316 0%, #ea580c 52%, #c2410c 100%);
      border-radius: 16px;
      padding: 18px;
      color: #fff;
      box-shadow: 0 12px 28px rgba(234, 88, 12, 0.25);
      display: flex;
      flex-direction: column;
      gap: 14px;
      flex: 1;
    }

    .bs-preview-top {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      flex-wrap: wrap;
      gap: 10px;
    }

    .bs-preview-title-row {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      margin-bottom: 4px;
    }

    .bs-preview-title {
      font-size: 16px;
      font-weight: 900;
      color: #fff;
      line-height: 1.3;
    }

    .bs-preview-badge {
      background: rgba(255, 255, 255, 0.24);
      border: 1px solid rgba(255, 255, 255, 0.45);
      color: #fff;
      font-size: 10px;
      font-weight: 800;
      padding: 3px 9px;
      border-radius: 999px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      white-space: nowrap;
    }

    .bs-preview-subtitle {
      color: rgba(255, 255, 255, 0.92);
      font-size: 12px;
      display: block;
      line-height: 1.45;
    }

    .bs-preview-timer {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: rgba(0, 0, 0, 0.24);
      border: 1px solid rgba(255, 255, 255, 0.28);
      padding: 6px 10px;
      border-radius: 10px;
      font-size: 11.5px;
      font-weight: 700;
      color: #fff;
    }

    .bs-preview-digit {
      background: #fff;
      color: #ea580c;
      font-weight: 900;
      padding: 2px 6px;
      border-radius: 5px;
      min-width: 24px;
      text-align: center;
      font-variant-numeric: tabular-nums;
    }

    .bs-preview-products {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 8px;
    }

    .bs-preview-mini-card {
      background: #fff;
      color: #0f172a;
      border-radius: 10px;
      padding: 8px;
      display: flex;
      align-items: center;
      gap: 8px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
      min-width: 0;
    }

    .bs-preview-mini-card img {
      width: 38px;
      height: 38px;
      border-radius: 7px;
      object-fit: cover;
      flex-shrink: 0;
    }

    .bs-preview-mini-info {
      min-width: 0;
      flex: 1;
    }

    .bs-preview-mini-name {
      display: block;
      font-size: 11.5px;
      font-weight: 700;
      color: #0f172a;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .bs-preview-mini-price {
      font-size: 11px;
      font-weight: 800;
      color: #ea580c;
    }

    .bs-preview-footer {
      margin-top: auto;
      padding-top: 10px;
      border-top: 1px solid rgba(255, 255, 255, 0.22);
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      font-size: 12px;
      color: rgba(255, 255, 255, 0.94);
    }

    .bs-preview-count-pill {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      white-space: nowrap;
      flex-shrink: 0;
      background: #fff;
      color: #ea580c;
      font-weight: 800;
      padding: 4px 12px;
      border-radius: 999px;
      font-size: 12px;
      line-height: 1.2;
    }

    /* Section 3: Product Picker */
    .bs-picker-head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 14px;
      flex-wrap: wrap;
      gap: 12px;
    }

    .bs-picker-controls {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }

    .bs-search-box {
      position: relative;
      display: flex;
      align-items: center;
    }

    .bs-search-box input {
      padding: 8px 12px 8px 32px;
      border: 1px solid #cbd5e1;
      border-radius: 9px;
      font-size: 13px;
      width: 220px;
      background: #fff;
    }

    .bs-search-box input:focus {
      outline: none;
      border-color: var(--orange);
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.14);
    }

    .bs-search-icon {
      position: absolute;
      left: 10px;
      color: #94a3b8;
      font-size: 13px;
      pointer-events: none;
    }

    .bs-filter-tabs {
      display: inline-flex;
      background: #f1f5f9;
      padding: 3px;
      border-radius: 9px;
      gap: 2px;
    }

    .bs-filter-tab {
      border: 0;
      background: transparent;
      color: #64748b;
      font-size: 12px;
      font-weight: 700;
      padding: 5px 10px;
      border-radius: 7px;
      transition: all .15s;
    }

    .bs-filter-tab.is-active {
      background: #fff;
      color: #ea580c;
      box-shadow: 0 1px 3px rgba(0, 0, 0, .08);
    }

    .bs-product-scroll {
      max-height: 440px;
      overflow-y: auto;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 14px;
      background: #f8fafc;
    }

    .bs-product-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(265px, 1fr));
      gap: 11px;
    }

    .bs-prod-card {
      display: flex;
      align-items: center;
      gap: 11px;
      padding: 10px 12px;
      border: 1.5px solid #e2e8f0;
      background: #fff;
      border-radius: 12px;
      cursor: pointer;
      transition: transform .15s, border-color .15s, background .15s, box-shadow .15s;
    }

    .bs-prod-card:hover {
      border-color: #fdba74;
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
    }

    .bs-prod-card.is-selected {
      border-color: #ea580c;
      background: #fff7ed;
      box-shadow: 0 4px 14px rgba(234, 88, 12, 0.12);
    }

    .bs-prod-checkbox {
      width: 18px;
      height: 18px;
      accent-color: #ea580c;
      flex-shrink: 0;
      cursor: pointer;
    }

    .bs-prod-thumb {
      width: 50px;
      height: 50px;
      border-radius: 9px;
      object-fit: cover;
      flex-shrink: 0;
      border: 1px solid #e2e8f0;
      background: #f1f5f9;
    }

    .bs-prod-info {
      min-width: 0;
      flex: 1;
    }

    .bs-prod-name {
      display: block;
      font-size: 13px;
      font-weight: 700;
      color: #0f172a;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
      margin-bottom: 2px;
    }

    .bs-prod-price {
      font-size: 12.5px;
      font-weight: 800;
      color: #ea580c;
    }

    @media (max-width: 1024px) {
      .bs-top-grid {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 600px) {
      .bestseller-section {
        padding: 16px;
      }

      .bs-datetime-split,
      .bs-preview-products {
        grid-template-columns: 1fr;
      }

      .bs-search-box,
      .bs-search-box input {
        width: 100%;
      }
    }

    /* === Bulk Original-Price Discount Controls in Admin === */
    .bulk-discount-panel {
      background: linear-gradient(135deg, #fffaf5 0%, #ffffff 70%);
      border: 1.5px solid #fed7aa;
      border-radius: 14px;
      padding: 14px 18px;
      margin: 14px 0 18px;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 12px 16px;
      box-shadow: 0 4px 14px rgba(234, 88, 12, 0.06);
    }

    .table-panel .bulk-discount-panel {
      margin: 0 20px 14px;
    }

    .bulk-discount-info {
      display: flex;
      align-items: center;
      gap: 10px;
      min-width: 220px;
    }

    .bulk-discount-icon {
      width: 36px;
      height: 36px;
      border-radius: 10px;
      background: linear-gradient(135deg, #f97316, #ea580c);
      color: #ffffff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      box-shadow: 0 4px 10px rgba(234, 88, 12, 0.24);
    }

    .bulk-discount-info strong {
      display: block;
      font-size: 13.5px;
      font-weight: 800;
      color: #0f172a;
    }

    .bulk-discount-info > div > span {
      display: block;
      font-size: 12px;
      color: #64748b;
      margin-top: 2px;
    }

    .bulk-discount-controls {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 8px;
    }

    .bulk-preset-group {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      background: #fff;
      border: 1px solid #fed7aa;
      border-radius: 10px;
      padding: 3px;
    }

    .bulk-preset-pill {
      height: 28px;
      padding: 0 9px;
      border: 0;
      border-radius: 7px;
      background: transparent;
      color: #475569;
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
      transition: background .15s ease, color .15s ease, transform .12s ease;
    }

    .bulk-preset-pill:hover {
      background: #fff7ed;
      color: #ea580c;
    }

    .bulk-preset-pill.is-active,
    .bulk-preset-pill:active {
      background: #ea580c;
      color: #ffffff;
      transform: scale(0.96);
    }

    .bulk-pct-input {
      width: 68px;
      height: 34px;
      padding: 0 8px;
      border: 1.5px solid #e2e8f0;
      border-radius: 9px;
      font-size: 12.5px;
      font-weight: 700;
      color: #0f172a;
      background: #ffffff;
    }

    .bulk-pct-input:focus {
      outline: none;
      border-color: #f97316;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.14);
    }

    .bulk-select {
      height: 34px;
      padding: 0 10px;
      border: 1.5px solid #e2e8f0;
      border-radius: 9px;
      font-size: 12px;
      font-weight: 600;
      color: #334155;
      background: #ffffff;
      cursor: pointer;
    }

    .bulk-select:hover {
      border-color: #fdba74;
    }

    .bulk-apply-btn {
      height: 34px;
      padding: 0 14px;
      border: 1px solid #ea580c;
      border-radius: 9px;
      background: linear-gradient(135deg, #f97316, #ea580c);
      color: #ffffff;
      font-size: 12.5px;
      font-weight: 700;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      box-shadow: 0 3px 10px rgba(234, 88, 12, 0.22);
      transition: background .15s ease, transform .12s ease, box-shadow .15s ease;
    }

    .bulk-apply-btn:hover:not(:disabled) {
      background: linear-gradient(135deg, #ea580c, #c2410c);
      transform: translateY(-1px);
      box-shadow: 0 6px 14px rgba(194, 65, 12, 0.3);
    }

    .bulk-apply-btn:active:not(:disabled) {
      background: #9a3412;
      border-color: #9a3412;
      transform: translateY(1px) scale(0.97);
    }

    .bulk-clear-btn {
      height: 34px;
      padding: 0 12px;
      border: 1.5px solid #e2e8f0;
      border-radius: 9px;
      background: #ffffff;
      color: #64748b;
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
      transition: all .15s ease;
    }

    .bulk-clear-btn:hover:not(:disabled) {
      border-color: #fca5a5;
      background: #fef2f2;
      color: #dc2626;
    }

    .bulk-clear-btn:active:not(:disabled) {
      background: #fee2e2;
      transform: scale(0.97);
    }

    .cell-discount-badge {
      display: inline-flex;
      align-items: center;
      padding: 1px 6px;
      border-radius: 999px;
      background: #fff7ed;
      border: 1px solid #fdba74;
      color: #ea580c;
      font-size: 10.5px;
      font-weight: 800;
      line-height: 1.4;
    }

    /* === Milestone 4: Membership & Dynamic Loyalty Styles === */
    .membership-section,
    /* =========================================================================
       VOUCHER MANAGEMENT SUITE (ISOLATED MODERN ORANGE - WHITE SAAS UI)
       ========================================================================= */
    .vouchers-section {
      background: linear-gradient(180deg, #fffaf5 0%, #ffffff 140px);
      border-radius: 20px;
      padding: 24px;
      box-shadow: 0 10px 30px rgba(15, 23, 42, 0.05);
      border: 1px solid #fed7aa;
    }
    .vouchers-section .bs-header {
      padding-bottom: 16px;
      border-bottom: 1px solid #f1f5f9;
      margin-bottom: 18px !important;
    }

    /* Voucher Admin Bento KPI Cards */
    .vc-kpi-grid {
      display: grid;
      grid-template-columns: repeat(5, minmax(0, 1fr));
      gap: 14px;
      margin: 0 0 20px;
    }
    @media (max-width: 1260px) {
      .vc-kpi-grid {
        grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
      }
    }
    .vc-kpi-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 16px;
      display: flex;
      align-items: center;
      gap: 13px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
      transition: transform 0.22s cubic-bezier(0.16, 1, 0.3, 1),
                  box-shadow 0.22s cubic-bezier(0.16, 1, 0.3, 1),
                  border-color 0.22s ease;
      position: relative;
      overflow: hidden;
      min-width: 0;
    }
    .vc-kpi-card:hover {
      transform: translateY(-4px);
      box-shadow: 0 14px 28px rgba(234, 88, 12, 0.12), 0 4px 12px rgba(15, 23, 42, 0.05);
      border-color: #fb923c;
    }
    .vc-kpi-card::after {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 3px;
      background: linear-gradient(90deg, #f97316, #ea580c);
    }
    .vc-kpi-card.kpi-active::after { background: linear-gradient(90deg, #22c55e, #16a34a); }
    .vc-kpi-card.kpi-usage::after { background: linear-gradient(90deg, #38bdf8, #0284c7); }
    .vc-kpi-card.kpi-disc::after { background: linear-gradient(90deg, #fb923c, #ea580c); }
    .vc-kpi-card.kpi-bday::after { background: linear-gradient(90deg, #fbbf24, #d97706); }
    .vc-kpi-icon {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 21px;
      flex-shrink: 0;
      background: #fff7ed;
      border: 1px solid #fed7aa;
      transition: transform 0.22s ease;
    }
    .vc-kpi-card:hover .vc-kpi-icon {
      transform: scale(1.06);
    }
    .vc-kpi-card.kpi-active .vc-kpi-icon { background: #dcfce7; border-color: #bbf7d0; }
    .vc-kpi-card.kpi-usage .vc-kpi-icon { background: #e0f2fe; border-color: #bae6fd; }
    .vc-kpi-card.kpi-disc .vc-kpi-icon { background: #fff7ed; border-color: #fed7aa; }
    .vc-kpi-card.kpi-bday .vc-kpi-icon { background: #fef3c7; border-color: #fde68a; }
    .vc-kpi-content { flex: 1; min-width: 0; }
    .vc-kpi-label {
      font-size: 11.5px;
      font-weight: 700;
      color: #64748b;
      margin-bottom: 3px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .vc-kpi-val {
      font-size: 1.35rem;
      font-weight: 900;
      color: #0f172a;
      line-height: 1.15;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .vc-kpi-sub {
      font-size: 11px;
      color: #94a3b8;
      margin-top: 3px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    /* Quick Category/Scope Filter Pills */
    .vc-quick-tabs {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      padding-bottom: 12px;
      border-bottom: 1px dashed #e2e8f0;
    }
    .vc-quick-tab {
      height: 33px;
      padding: 0 13px;
      border-radius: 999px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      color: #475569;
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: all 0.16s ease;
    }
    .vc-quick-tab:hover {
      background: #fff7ed;
      border-color: #fdba74;
      color: #c2410c;
      transform: translateY(-1.5px);
      box-shadow: 0 4px 10px rgba(234, 88, 12, 0.12);
    }
    .vc-quick-tab.active {
      background: linear-gradient(135deg, #f97316, #ea580c);
      border-color: #ea580c;
      color: #ffffff;
      box-shadow: 0 4px 12px rgba(234, 88, 12, 0.24);
    }

    /* Toolbar Card */
    .vc-toolbar-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 14px 16px;
      margin-bottom: 18px;
      box-shadow: 0 4px 16px rgba(15, 23, 42, 0.03);
      display: flex;
      flex-direction: column;
      gap: 12px;
    }
    .vc-toolbar-main {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      flex-wrap: wrap;
    }
    .vc-toolbar-filters {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      flex: 1;
      min-width: 260px;
    }
    .vc-toolbar-actions {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      justify-content: flex-end;
    }

    .vc-search-box-wrap {
      position: relative;
      display: flex;
      align-items: center;
      min-width: 200px;
      flex: 1;
      max-width: 270px;
    }
    .vc-search-icon {
      position: absolute;
      left: 12px;
      color: #94a3b8;
      pointer-events: none;
      display: flex;
      align-items: center;
    }
    .vc-search-input {
      width: 100%;
      height: 38px;
      padding: 0 32px 0 35px;
      background: #f8fafc;
      border: 1.5px solid #e2e8f0;
      border-radius: 10px;
      font-size: 12.5px;
      font-weight: 500;
      color: #1e293b;
      outline: none;
      transition: all 0.2s ease;
    }
    .vc-search-input::placeholder { color: #94a3b8; }
    .vc-search-input:hover {
      background: #ffffff;
      border-color: #cbd5e1;
    }
    .vc-search-input:focus {
      background: #ffffff;
      border-color: #f97316;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.12);
    }
    .vc-search-clear {
      position: absolute;
      right: 8px;
      background: #e2e8f0;
      border: none;
      cursor: pointer;
      color: #64748b;
      width: 18px;
      height: 18px;
      font-size: 10px;
      font-weight: 900;
      display: none;
      align-items: center;
      justify-content: center;
      border-radius: 50%;
    }
    .vc-search-clear:hover { color: #fff; background: #ef4444; }

    .vc-select-wrap {
      position: relative;
      display: inline-flex;
      align-items: center;
    }
    .vc-select-icon {
      position: absolute;
      left: 10px;
      pointer-events: none;
      font-size: 12.5px;
      z-index: 1;
    }
    .vc-select-chevron {
      position: absolute;
      right: 10px;
      color: #64748b;
      pointer-events: none;
      display: flex;
      z-index: 1;
    }
    .vc-custom-select {
      height: 38px;
      padding: 0 28px 0 30px;
      background: #f8fafc;
      border: 1.5px solid #e2e8f0;
      border-radius: 10px;
      font-size: 12px;
      font-weight: 600;
      color: #334155;
      outline: none;
      cursor: pointer;
      appearance: none;
      -webkit-appearance: none;
      white-space: nowrap;
      transition: all 0.18s ease;
    }
    .vc-custom-select:hover {
      background: #fffaf5;
      border-color: #fdba74;
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(234, 88, 12, 0.08);
    }
    .vc-custom-select:focus {
      background: #fff;
      border-color: #f97316;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.12);
    }
    .vc-custom-select.is-active-filter {
      border-color: #f97316;
      background: #fff7ed;
      color: #ea580c;
      font-weight: 700;
    }

    .vc-btn-reset-filters {
      height: 38px;
      padding: 0 12px;
      background: #f1f5f9;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      color: #64748b;
      font-size: 12px;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      gap: 5px;
      cursor: pointer;
      transition: all 0.18s ease;
    }
    .vc-btn-reset-filters:hover {
      background: #e2e8f0;
      color: #0f172a;
      transform: translateY(-1px);
    }

    .vc-btn-bday {
      height: 38px;
      padding: 0 14px;
      background: #fff7ed;
      border: 1.5px solid #fed7aa;
      border-radius: 10px;
      color: #c2410c;
      font-size: 12px;
      font-weight: 750;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      cursor: pointer;
      white-space: nowrap;
      transition: all 0.18s ease;
    }
    .vc-btn-bday:hover {
      background: #ffedd5;
      border-color: #f97316;
      transform: translateY(-1.5px);
      box-shadow: 0 6px 14px rgba(234, 88, 12, 0.16);
    }
    .vc-btn-bday:disabled { opacity: 0.6; cursor: not-allowed; }

    .vc-btn-create {
      height: 38px;
      padding: 0 16px;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      border: none;
      border-radius: 10px;
      color: #ffffff;
      font-size: 12.5px;
      font-weight: 800;
      display: inline-flex;
      align-items: center;
      gap: 7px;
      cursor: pointer;
      box-shadow: 0 4px 14px rgba(234, 88, 12, 0.28);
      white-space: nowrap;
      transition: all 0.18s ease;
    }
    .vc-btn-create:hover {
      transform: translateY(-2px);
      box-shadow: 0 10px 22px rgba(234, 88, 12, 0.36);
    }
    .vc-btn-create .vc-plus-badge {
      width: 18px;
      height: 18px;
      background: rgba(255, 255, 255, 0.25);
      border-radius: 5px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 12px;
      font-weight: 900;
    }

    /* Modern SaaS Voucher Table Card (Scoped strictly to .vc-table-card / #vouchers-table) */
    .vc-table-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      box-shadow: 0 4px 18px rgba(15, 23, 42, 0.04);
      overflow: hidden;
    }
    .vc-table-meta-bar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding: 12px 18px;
      background: #f8fafc;
      border-bottom: 1px solid #e2e8f0;
      font-size: 12px;
      color: #64748b;
      font-weight: 600;
    }
    #vouchers-table {
      width: 100%;
      border-collapse: collapse;
    }
    #vouchers-table thead th {
      padding: 12px 15px;
      background: #f8fafc;
      color: #475569;
      font-size: 11px;
      font-weight: 800;
      letter-spacing: 0.45px;
      text-transform: uppercase;
      border-bottom: 1px solid #e2e8f0;
      white-space: nowrap;
    }
    #vouchers-table tbody td {
      padding: 14px 15px;
      font-size: 12.5px;
      color: #334155;
      border-top: 1px solid #f1f5f9;
      vertical-align: middle;
      white-space: normal;
      font-variant-numeric: tabular-nums;
    }
    #vouchers-table tbody tr {
      transition: background-color 0.16s ease;
    }
    #vouchers-table tbody tr:hover {
      background: #fffaf5;
    }
    #vouchers-table .action-button {
      border-radius: 9px;
      transition: all 0.16s ease;
    }
    #vouchers-table .action-button:hover {
      transform: translateY(-1.5px);
      box-shadow: 0 4px 10px rgba(15, 23, 42, 0.08);
    }
    .vc-cell-title-wrap {
      min-width: 210px;
      max-width: 310px;
    }
    .vc-cell-title {
      display: block;
      font-size: 13px;
      font-weight: 800;
      color: #0f172a;
      line-height: 1.35;
      margin-bottom: 2px;
    }
    .vc-cell-desc {
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
      font-size: 11.5px;
      color: #64748b;
      line-height: 1.4;
    }
    .vc-scope-chip {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      margin-top: 5px;
      padding: 2px 8px;
      border-radius: 6px;
      font-size: 11px;
      font-weight: 700;
    }
    .vc-scope-chip.is-specific {
      background: #eff6ff;
      color: #1d4ed8;
      border: 1px solid #bfdbfe;
    }
    .vc-scope-chip.is-all {
      background: #f8fafc;
      color: #475569;
      border: 1px solid #e2e8f0;
    }
    .vc-copy-pill {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
      font-weight: 800;
      color: #ea580c;
      background: #fff7ed;
      border: 1px solid #fed7aa;
      padding: 4px 9px;
      border-radius: 7px;
      font-size: 12px;
      letter-spacing: 0.4px;
      cursor: pointer;
      white-space: nowrap;
      transition: all 0.15s ease;
    }
    .vc-copy-pill:hover {
      background: #ffedd5;
      border-color: #f97316;
      transform: translateY(-1.5px);
      box-shadow: 0 4px 10px rgba(234, 88, 12, 0.14);
    }
    .vc-status-pill {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 4px 10px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 750;
      white-space: nowrap;
    }
    .vc-status-pill.is-active {
      background: #dcfce7;
      color: #15803d;
      border: 1px solid #bbf7d0;
    }
    .vc-status-pill.is-locked {
      background: #fee2e2;
      color: #b91c1c;
      border: 1px solid #fecaca;
    }
    .status-pulse-dot {
      display: inline-block;
      width: 7px;
      height: 7px;
      border-radius: 50%;
      flex-shrink: 0;
    }
    .status-pulse-dot.dot-active {
      background: #16a34a;
      box-shadow: 0 0 0 2px rgba(22, 163, 74, 0.25);
      animation: vcPulse 2s infinite;
    }
    .status-pulse-dot.dot-locked { background: #dc2626; }
    @keyframes vcPulse {
      0% { box-shadow: 0 0 0 0 rgba(22, 163, 74, 0.4); }
      70% { box-shadow: 0 0 0 5px rgba(22, 163, 74, 0); }
      100% { box-shadow: 0 0 0 0 rgba(22, 163, 74, 0); }
    }

    /* Voucher Create / Edit Dialog (Styled Controls & Preview) */
    #voucher-admin-dialog {
      width: min(740px, calc(100vw - 28px));
      max-width: 740px;
      max-height: 90vh;
      border-radius: 20px;
      border: 1px solid #fed7aa;
      box-shadow: 0 25px 65px rgba(15, 23, 42, 0.24);
      padding: 0;
      overflow: hidden;
      background: #ffffff;
    }
    #voucher-admin-dialog .vc-dialog-head {
      background: linear-gradient(135deg, #fff7ed 0%, #ffffff 90%);
      padding: 18px 22px;
      border-bottom: 1.5px solid #fed7aa;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
    }
    #voucher-admin-dialog .vc-dialog-body {
      padding: 20px 22px;
      display: flex;
      flex-direction: column;
      gap: 15px;
      max-height: calc(90vh - 148px);
      overflow-y: auto;
    }
    #voucher-admin-dialog .vc-dialog-footer {
      padding: 14px 22px;
      background: #f8fafc;
      border-top: 1px solid #e2e8f0;
      display: flex;
      justify-content: flex-end;
      gap: 10px;
    }
    #voucher-admin-dialog .form-control {
      width: 100%;
      height: 38px;
      padding: 0 12px;
      border: 1.5px solid #e2e8f0;
      border-radius: 10px;
      background: #f8fafc;
      color: #0f172a;
      font-size: 13px;
      font-weight: 500;
      outline: none;
      transition: all 0.16s ease;
    }
    #voucher-admin-dialog textarea.form-control {
      height: auto;
      padding: 9px 12px;
      resize: vertical;
      line-height: 1.45;
    }
    #voucher-admin-dialog .form-control:focus {
      background: #ffffff;
      border-color: #f97316;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.14);
    }
    #voucher-admin-dialog .vc-btn-outline {
      height: 38px;
      padding: 0 14px;
      border-radius: 10px;
      border: 1.5px solid #cbd5e1;
      background: #ffffff;
      color: #334155;
      font-size: 12.5px;
      font-weight: 700;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      white-space: nowrap;
      transition: all 0.16s ease;
    }
    #voucher-admin-dialog .vc-btn-outline:hover {
      background: #fff7ed;
      border-color: #fdba74;
      color: #c2410c;
    }
    #voucher-admin-dialog .vc-btn-primary {
      height: 38px;
      padding: 0 20px;
      border-radius: 10px;
      border: none;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #ffffff;
      font-size: 13px;
      font-weight: 800;
      cursor: pointer;
      box-shadow: 0 4px 14px rgba(234, 88, 12, 0.28);
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: all 0.16s ease;
    }
    #voucher-admin-dialog .vc-btn-primary:hover {
      transform: translateY(-1px);
      box-shadow: 0 6px 18px rgba(234, 88, 12, 0.36);
    }
    .vc-cat-chip {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 12px;
      font-weight: 650;
      background: #ffffff;
      color: #334155;
      border: 1.5px solid #cbd5e1;
      padding: 5px 10px;
      border-radius: 8px;
      cursor: pointer;
      transition: all 0.15s ease;
    }
    .vc-cat-chip:has(input:checked) {
      background: #fff7ed;
      border-color: #f97316;
      color: #c2410c;
    }

    /* Modal Visual Type Selector */
    .vc-type-selector {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 10px;
    }
    .vc-type-card {
      border: 1.5px solid #e2e8f0;
      border-radius: 12px;
      padding: 10px 8px;
      text-align: center;
      cursor: pointer;
      background: #ffffff;
      transition: all 0.18s ease;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 4px;
    }
    .vc-type-card:hover { border-color: #fb923c; background: #fff7ed; }
    .vc-type-card.active {
      border-color: #ea580c;
      background: #fff7ed;
      box-shadow: 0 4px 12px rgba(234, 88, 12, 0.14);
    }
    .vc-type-card .vc-type-icon { font-size: 20px; line-height: 1; }
    .vc-type-card .vc-type-title { font-size: 12px; font-weight: 800; color: #1e293b; }
    .vc-type-card.active .vc-type-title { color: #ea580c; }
    .vc-type-card .vc-type-desc { font-size: 10.5px; color: #64748b; }

    /* Modal Live Ticket Preview */
    .vc-live-preview-box {
      background: #fffaf5;
      border: 1.5px dashed #fed7aa;
      border-radius: 14px;
      padding: 12px 14px;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .vc-live-preview-head {
      font-size: 11px;
      font-weight: 800;
      color: #9a3412;
      text-transform: uppercase;
      letter-spacing: 0.4px;
    }
    .vc-preview-ticket {
      display: flex;
      background: #ffffff;
      border: 1.5px solid #fed7aa;
      border-radius: 12px;
      overflow: hidden;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.04);
    }
    .vc-prev-stub {
      width: 98px;
      flex-shrink: 0;
      background: linear-gradient(135deg, #f97316, #ea580c);
      color: #fff;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 10px 8px;
      text-align: center;
      border-right: 2px dashed #fed7aa;
    }
    .vc-prev-body {
      flex: 1;
      padding: 10px 14px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      min-width: 0;
    }

    /* --- WEBSITE STATISTICS & ANALYTICS SUITE (BÁO CÁO & THỐNG KÊ) --- */
    .st-section {
      background: linear-gradient(180deg, #f8fafc 0%, #ffffff 180px);
      border-radius: 22px;
      padding: 24px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 10px 30px rgba(15, 23, 42, 0.04);
    }

    .st-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-end;
      flex-wrap: wrap;
      gap: 1rem;
      padding-bottom: 18px;
      margin-bottom: 20px;
      border-bottom: 1px solid #e2e8f0;
    }

    .st-eyebrow {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 11px;
      font-weight: 800;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: #059669;
      background: #ecfdf5;
      border: 1px solid #a7f3d0;
      padding: 3px 10px;
      border-radius: 999px;
      margin-bottom: 8px;
    }

    .st-toolbar {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
      align-items: center;
      background: #f8fafc;
      padding: 6px 8px;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03);
    }

    .st-date-group {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: #ffffff;
      border: 1.5px solid #e2e8f0;
      border-radius: 10px;
      padding: 0 10px;
      height: 36px;
    }

    .st-date-label {
      font-size: 11.5px;
      font-weight: 700;
      color: #64748b;
      user-select: none;
    }

    .st-date-sep {
      color: #94a3b8;
      font-weight: 700;
      font-size: 12px;
    }

    .st-date-group input[type="date"] {
      border: none !important;
      box-shadow: none !important;
      background: transparent;
      font-size: 12.5px;
      font-weight: 600;
      color: #1e293b;
      padding: 0;
      height: 32px;
      width: 122px;
    }

    .st-control-input {
      height: 36px;
      border: 1.5px solid #e2e8f0;
      border-radius: 9px;
      background: #f8fafc;
      color: #1e293b;
      font-size: 12.5px;
      font-weight: 600;
      padding: 0 10px;
      outline: none;
      transition: border-color 0.18s ease, background 0.18s ease, box-shadow 0.18s ease;
    }

    .st-control-input:hover {
      background: #ffffff;
      border-color: #cbd5e1;
    }

    .st-control-input:focus {
      background: #ffffff;
      border-color: #10b981;
      box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.14);
    }

    .st-btn-reset {
      height: 36px;
      padding: 0 12px;
      border-radius: 9px;
      border: 1.5px solid #e2e8f0;
      background: #ffffff;
      color: #475569;
      font-size: 12.5px;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      cursor: pointer;
      transition: all 0.18s ease;
    }

    .st-btn-reset:hover {
      background: #f8fafc;
      border-color: #cbd5e1;
      color: #0f172a;
      transform: translateY(-1px);
    }

    .st-btn-export {
      height: 36px;
      padding: 0 15px;
      border-radius: 9px;
      border: none;
      background: linear-gradient(135deg, #10b981 0%, #059669 100%);
      color: #ffffff;
      font-size: 12.5px;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      cursor: pointer;
      box-shadow: 0 4px 12px rgba(5, 150, 105, 0.25);
      transition: all 0.18s ease;
    }

    .st-btn-export:hover {
      transform: translateY(-1.5px);
      box-shadow: 0 8px 18px rgba(5, 150, 105, 0.34);
    }

    /* 4 Bento KPI Cards */
    .st-kpi-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 14px;
      margin-bottom: 18px;
    }

    .st-kpi-card {
      position: relative;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 16px 18px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
      overflow: hidden;
      transition: transform 0.22s cubic-bezier(0.22, 1, 0.36, 1),
                  box-shadow 0.22s cubic-bezier(0.22, 1, 0.36, 1),
                  border-color 0.22s ease;
    }

    .st-kpi-card::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 3.5px;
      background: linear-gradient(90deg, #10b981, #059669);
    }
    .st-kpi-card.is-blue::before { background: linear-gradient(90deg, #3b82f6, #1d4ed8); }
    .st-kpi-card.is-orange::before { background: linear-gradient(90deg, #f97316, #ea580c); }
    .st-kpi-card.is-slate::before { background: linear-gradient(90deg, #6366f1, #4f46e5); }

    .st-kpi-card:hover {
      transform: translateY(-4px);
      border-color: #cbd5e1;
      box-shadow: 0 14px 28px rgba(15, 23, 42, 0.08);
    }

    .st-kpi-top {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 10px;
    }

    .st-kpi-label {
      font-size: 11.5px;
      font-weight: 700;
      color: #64748b;
      text-transform: uppercase;
      letter-spacing: 0.03em;
      line-height: 1.35;
    }

    .st-kpi-icon {
      width: 38px;
      height: 38px;
      border-radius: 11px;
      display: grid;
      place-items: center;
      flex-shrink: 0;
      transition: transform 0.2s ease;
    }
    .st-kpi-card:hover .st-kpi-icon { transform: scale(1.07); }
    .st-kpi-icon.is-emerald { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
    .st-kpi-icon.is-blue { background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; }
    .st-kpi-icon.is-orange { background: #fff7ed; color: #ea580c; border: 1px solid #fed7aa; }
    .st-kpi-icon.is-indigo { background: #eef2ff; color: #4f46e5; border: 1px solid #c7d2fe; }

    .st-kpi-value {
      font-size: 1.55rem;
      font-weight: 800;
      color: #0f172a;
      line-height: 1.15;
      font-variant-numeric: tabular-nums;
      margin-bottom: 6px;
    }

    .st-kpi-sub {
      font-size: 12px;
      color: #64748b;
      display: flex;
      align-items: center;
      gap: 6px;
      flex-wrap: wrap;
    }

    .st-kpi-pill {
      display: inline-flex;
      align-items: center;
      padding: 2px 7px;
      border-radius: 999px;
      font-size: 11px;
      font-weight: 700;
      background: #ecfdf5;
      color: #059669;
    }
    .st-kpi-pill.is-blue { background: #eff6ff; color: #1d4ed8; }
    .st-kpi-pill.is-orange { background: #fff7ed; color: #c2410c; }
    .st-kpi-pill.is-red { background: #fef2f2; color: #dc2626; }

    /* Charts & Breakdown Grids */
    .st-charts-row {
      display: grid;
      grid-template-columns: minmax(0, 1.8fr) minmax(0, 1fr);
      gap: 16px;
      margin-bottom: 18px;
    }

    .st-details-row {
      display: grid;
      grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr);
      gap: 16px;
      align-items: start;
    }

    .st-panel {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 18px 20px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .st-panel:hover {
      border-color: #cbd5e1;
      box-shadow: 0 10px 24px rgba(15, 23, 42, 0.05);
    }

    .st-panel-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 14px;
      padding-bottom: 12px;
      border-bottom: 1px solid #f1f5f9;
    }

    .st-panel-title {
      margin: 0;
      font-size: 14.5px;
      font-weight: 800;
      color: #0f172a;
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }

    .st-panel-title-icon {
      width: 28px;
      height: 28px;
      border-radius: 8px;
      background: #f1f5f9;
      color: #334155;
      display: grid;
      place-items: center;
      flex-shrink: 0;
    }

    .st-panel-sub {
      font-size: 12px;
      font-weight: 600;
      color: #64748b;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      padding: 3px 9px;
      border-radius: 999px;
    }

    /* Bar Chart Canvas */
    .st-chart-canvas {
      min-height: 215px;
      display: flex;
      align-items: flex-end;
      gap: 10px;
      padding: 20px 8px 6px;
      overflow-x: auto;
      background-image: repeating-linear-gradient(
        to bottom,
        transparent 0,
        transparent 43px,
        rgba(226, 232, 240, 0.65) 43px,
        rgba(226, 232, 240, 0.65) 44px
      );
      border-bottom: 1px solid #cbd5e1;
    }

    .st-bar-col {
      flex: 1;
      min-width: 40px;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 6px;
      cursor: default;
    }

    .st-bar-val {
      font-size: 10.5px;
      font-weight: 700;
      color: #059669;
      white-space: nowrap;
      font-variant-numeric: tabular-nums;
      transition: transform 0.18s ease, color 0.18s ease;
    }

    .st-bar-fill {
      width: 100%;
      max-width: 34px;
      background: linear-gradient(180deg, #34d399 0%, #059669 100%);
      border-radius: 8px 8px 2px 2px;
      box-shadow: 0 4px 10px rgba(16, 185, 129, 0.22);
      transform-origin: bottom;
      transition: transform 0.2s cubic-bezier(0.22, 1, 0.36, 1), filter 0.2s ease, box-shadow 0.2s ease;
    }

    .st-bar-col:hover .st-bar-fill {
      transform: scaleY(1.04);
      filter: brightness(1.06);
      box-shadow: 0 8px 18px rgba(16, 185, 129, 0.34);
    }

    .st-bar-col:hover .st-bar-val {
      transform: translateY(-2px);
      color: #047857;
    }

    .st-bar-date {
      font-size: 11px;
      color: #64748b;
      font-weight: 600;
      font-variant-numeric: tabular-nums;
    }

    /* Stacked Ratio Bar + Status Rows */
    .st-stacked-bar {
      display: flex;
      height: 10px;
      border-radius: 999px;
      overflow: hidden;
      background: #f1f5f9;
      margin-bottom: 14px;
      gap: 2px;
    }

    .st-status-row {
      padding: 7px 8px;
      border-radius: 10px;
      transition: background-color 0.16s ease;
      margin-bottom: 6px;
    }
    .st-status-row:hover {
      background: #f8fafc;
    }
    .st-status-meta {
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 12.5px;
      margin-bottom: 5px;
    }
    .st-status-name {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      font-weight: 600;
      color: #334155;
    }
    .st-status-dot {
      width: 8px;
      height: 8px;
      border-radius: 50%;
      flex-shrink: 0;
    }
    .st-progress-track {
      height: 7px;
      background: #f1f5f9;
      border-radius: 999px;
      overflow: hidden;
    }

    /* Top Foods Table */
    .st-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 13px;
    }
    .st-table th {
      padding: 10px 12px;
      background: #f8fafc;
      border-bottom: 1px solid #e2e8f0;
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: #64748b;
      text-align: left;
      white-space: nowrap;
    }
    .st-table td {
      padding: 11px 12px;
      border-bottom: 1px solid #f1f5f9;
      vertical-align: middle;
      font-variant-numeric: tabular-nums;
    }
    .st-table tbody tr {
      transition: background-color 0.16s ease;
    }
    .st-table tbody tr:hover {
      background: #f0fdf4;
    }

    .st-rank-badge {
      display: inline-grid;
      place-items: center;
      width: 26px;
      height: 26px;
      border-radius: 8px;
      font-size: 11.5px;
      font-weight: 800;
      background: #f1f5f9;
      color: #475569;
    }
    .st-rank-badge.rank-1 { background: #fef3c7; color: #b45309; border: 1px solid #fde68a; }
    .st-rank-badge.rank-2 { background: #e2e8f0; color: #334155; border: 1px solid #cbd5e1; }
    .st-rank-badge.rank-3 { background: #ffedd5; color: #c2410c; border: 1px solid #fed7aa; }

    /* Payment Cards & Top Customers */
    .st-pay-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 10px;
    }
    .st-pay-card {
      border-radius: 12px;
      padding: 13px 14px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
    }
    .st-pay-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 16px rgba(15, 23, 42, 0.06);
      border-color: #cbd5e1;
    }
    .st-pay-card.is-bank {
      background: #f0fdf4;
      border-color: #bbf7d0;
    }
    .st-pay-card.is-bank:hover {
      border-color: #86efac;
      box-shadow: 0 6px 16px rgba(16, 185, 129, 0.12);
    }

    .st-cust-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding: 8px 10px;
      border-radius: 10px;
      transition: background-color 0.16s ease;
    }
    .st-cust-row:hover {
      background: #f8fafc;
    }
    .st-cust-left {
      display: flex;
      align-items: center;
      gap: 10px;
      min-width: 0;
    }
    .st-cust-avatar {
      width: 32px;
      height: 32px;
      border-radius: 50%;
      background: linear-gradient(135deg, #10b981, #059669);
      color: #ffffff;
      font-size: 12px;
      font-weight: 800;
      display: grid;
      place-items: center;
      flex-shrink: 0;
    }

    @media (max-width: 1180px) {
      .st-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
      .st-charts-row,
      .st-details-row {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 640px) {
      .st-section {
        padding: 16px;
      }
      .st-kpi-grid,
      .st-pay-grid {
        grid-template-columns: 1fr;
      }
      .st-toolbar {
        width: 100%;
      }
      .st-control-input {
        flex: 1 1 130px;
      }
    }

    /* --- MEMBERSHIP & LOYALTY SECTION (UI POLISH) --- */
    .membership-section .bs-header {
      margin-bottom: 18px;
      padding-bottom: 16px;
      border-bottom: 1px solid #f1f5f9;
    }

    .mem-kpi-grid {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 14px;
      margin-bottom: 20px;
    }

    .mem-kpi-card {
      background: linear-gradient(180deg, #ffffff 0%, #fffcf7 100%);
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 15px 18px;
      display: flex;
      align-items: center;
      gap: 14px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
      transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
    }

    .mem-kpi-card:hover {
      transform: translateY(-2px);
      border-color: rgba(249, 115, 22, 0.35);
      box-shadow: 0 10px 24px rgba(249, 115, 22, 0.08);
    }

    .mem-kpi-icon {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      display: grid;
      place-items: center;
      flex-shrink: 0;
    }

    .mem-kpi-icon.is-orange { background: #fff7ed; color: #ea580c; border: 1px solid #fed7aa; }
    .mem-kpi-icon.is-amber  { background: #fefce8; color: #d97706; border: 1px solid #fde68a; }
    .mem-kpi-icon.is-purple { background: #f5f3ff; color: #7c3aed; border: 1px solid #ddd6fe; }

    .mem-kpi-body { min-width: 0; }
    .mem-stat-label {
      display: block;
      color: #64748b;
      font-size: 11.5px;
      font-weight: 600;
      margin-bottom: 3px;
    }
    .mem-stat-val {
      display: block;
      color: #0f172a;
      font-size: 20px;
      font-weight: 800;
      line-height: 1.2;
      font-variant-numeric: tabular-nums;
    }
    .mem-kpi-card.is-highlight .mem-stat-val { color: #ea580c; }

    .membership-tab-bar {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: #f1f5f9;
      padding: 5px;
      border-radius: 12px;
      border: 1px solid #e2e8f0;
      margin: 0 0 18px;
    }

    .membership-tab-btn {
      border: 0;
      background: transparent;
      padding: 9px 16px;
      font-size: 13px;
      font-weight: 600;
      color: #64748b;
      cursor: pointer;
      border-radius: 9px;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      transition: all .18s ease;
    }

    .membership-tab-btn:hover {
      color: #0f172a;
      background: rgba(255, 255, 255, 0.6);
    }

    .membership-tab-btn.active {
      color: #ea580c;
      font-weight: 700;
      background: #ffffff;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.07);
    }

    .mem-controls-bar {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      flex-wrap: wrap;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 12px 14px;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.02);
    }

    .mem-search-box {
      display: flex;
      align-items: center;
      gap: 9px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      padding: 0 13px;
      height: 40px;
      flex: 1 1 280px;
      max-width: 460px;
      color: #94a3b8;
      transition: border-color 0.18s ease, background 0.18s ease, box-shadow 0.18s ease;
    }

    .mem-search-box:focus-within {
      background: #ffffff;
      border-color: #fb923c;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.12);
      color: #ea580c;
    }

    .mem-search-box input {
      border: 0;
      background: transparent;
      outline: 0;
      width: 100%;
      font-size: 13px;
      color: var(--ink);
    }

    .mem-filter-group {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }

    .mem-filter-group .filter-select {
      height: 40px;
      border-radius: 10px;
      border: 1px solid #e2e8f0;
      background-color: #f8fafc;
      padding: 0 32px 0 12px;
      font-size: 13px;
      font-weight: 600;
      color: #334155;
      min-width: 190px;
    }

    .mem-filter-group .secondary-button {
      height: 40px;
      border-radius: 10px;
      padding: 0 14px;
      display: inline-flex;
      align-items: center;
      gap: 7px;
      font-size: 13px;
      font-weight: 600;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      color: #334155;
      transition: all 0.18s ease;
    }

    .mem-filter-group .secondary-button:hover {
      border-color: #fb923c;
      color: #ea580c;
      background: #fff7ed;
    }

    .membership-section .table-panel {
      border-radius: 16px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 6px 20px rgba(15, 23, 42, 0.03);
      overflow: hidden;
    }

    .membership-table th {
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 0.04em;
      color: #64748b;
      background: #f8fafc;
      padding: 13px 16px;
      white-space: nowrap;
    }

    .membership-table td {
      padding: 13px 16px;
      vertical-align: middle;
      font-variant-numeric: tabular-nums;
    }

    .membership-table tbody tr {
      transition: background-color 0.16s ease;
    }

    .membership-table tbody tr:hover {
      background: #fffaf5;
    }

    /* Tier Badges */
    .tier-badge {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 4px 11px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 700;
      letter-spacing: .15px;
      white-space: nowrap;
    }

    .tier-badge-bronze { background: #fff7ed; border: 1px solid #fed7aa; color: #c2410c; }
    .tier-badge-silver { background: #f8fafc; border: 1px solid #cbd5e1; color: #475569; }
    .tier-badge-gold { background: #fef9c3; border: 1px solid #fde047; color: #a16207; }
    .tier-badge-diamond { background: #ecfeff; border: 1px solid #a5f3fc; color: #0e7490; }

    .mem-cell-user {
      display: flex;
      align-items: center;
      gap: 11px;
      min-width: 220px;
    }

    .mem-avatar {
      width: 38px;
      height: 38px;
      border-radius: 50%;
      background: linear-gradient(135deg, #fb923c, #ea580c);
      color: #fff;
      display: grid;
      place-items: center;
      font-size: 13px;
      font-weight: 800;
      flex-shrink: 0;
      box-shadow: 0 3px 10px rgba(234, 88, 12, 0.22);
    }

    .mem-details { min-width: 0; }
    .mem-details strong {
      display: block;
      font-size: 13px;
      font-weight: 700;
      color: #0f172a;
      line-height: 1.3;
    }
    .mem-details small {
      display: block;
      color: #64748b;
      font-size: 11.5px;
      margin-top: 2px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
      max-width: 250px;
    }

    .membership-table .row-actions {
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }

    .membership-table .action-button {
      border-radius: 9px;
      padding: 6px 11px;
      font-size: 12px;
      font-weight: 600;
      transition: all 0.16s ease;
    }

    .membership-table .action-button:hover {
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(15, 23, 42, 0.08);
    }

    @media (max-width: 900px) {
      .mem-kpi-grid {
        grid-template-columns: 1fr;
      }
      .membership-tab-bar {
        display: flex;
        width: 100%;
      }
      .membership-tab-btn {
        flex: 1;
        justify-content: center;
      }
    }

    /* Points Modal Dialog */
    .points-modal-dialog {
      width: min(780px, calc(100vw - 32px));
      max-height: min(90vh, 760px);
      padding: 0;
      border-radius: 16px;
      border: 0;
      box-shadow: 0 25px 80px rgba(0,0,0,.22);
    }

    .points-modal-body {
      padding: 16px 20px;
    }

    .mem-summary-strip {
      display: flex;
      align-items: center;
      gap: 14px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 12px 16px;
      flex-wrap: wrap;
    }

    .mem-avatar-box {
      width: 42px;
      height: 42px;
      border-radius: 50%;
      background: linear-gradient(135deg, #fb923c, #ea580c);
      color: #fff;
      display: grid;
      place-items: center;
      font-size: 15px;
      font-weight: 800;
    }

    .mem-info-box strong { display: block; font-size: 13.5px; color: #0f172a; }
    .mem-info-box span { font-size: 11px; color: #64748b; }

    .mem-stat-pill-sm {
      background: #fff;
      border: 1px solid #e2e8f0;
      padding: 4px 10px;
      border-radius: 8px;
      font-size: 11px;
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }

    .pts-positive { color: #16a34a; font-weight: 800; font-size: 12px; }
    .pts-negative { color: #dc2626; font-weight: 800; font-size: 12px; }

    .tx-type-tag {
      display: inline-block;
      padding: 2px 7px;
      border-radius: 6px;
      font-size: 9.5px;
      font-weight: 750;
    }
    .tx-type-earn { background: #dcfce7; color: #15803d; }
    .tx-type-redeem { background: #ffedd5; color: #c2410c; }
    .tx-type-voucher { background: #f3e8ff; color: #7e22ce; }
    .tx-type-restore { background: #e0f2fe; color: #0369a1; }
    .tx-type-revoke { background: #fee2e2; color: #b91c1c; }
    .tx-type-adjust { background: #f1f5f9; color: #475569; }

    .loyalty-alert-banner {
      padding: 10px 14px;
      border-radius: 10px;
      font-size: 12.5px;
      margin-bottom: 14px;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .loyalty-alert-banner.success { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
    .loyalty-alert-banner.error { background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }

    .loyalty-role-notice {
      background: #eff6ff;
      border: 1px solid #bfdbfe;
      border-radius: 10px;
      padding: 12px 16px;
      margin-bottom: 16px;
      display: flex;
      align-items: flex-start;
      gap: 12px;
      color: #1e40af;
      font-size: 12px;
    }
    .loyalty-role-notice strong { display: block; font-size: 13px; margin-bottom: 2px; }
    .loyalty-role-notice p { margin: 0; color: #3b82f6; }

    /* Member Edit / Tier Promotion Modal & Action Button */
    .action-button.edit-tier {
      background: #fff7ed;
      color: #c2410c;
      border: 1px solid #fed7aa;
    }
    .action-button.edit-tier:hover {
      background: #ea580c;
      color: #ffffff;
      border-color: #ea580c;
    }
    .tier-selector-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 10px;
      margin-top: 8px;
    }
    .tier-select-card {
      position: relative;
      border: 1.5px solid #e2e8f0;
      border-radius: 12px;
      padding: 12px 10px;
      background: #ffffff;
      cursor: pointer;
      text-align: center;
      transition: all .18s ease;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 4px;
    }
    .tier-select-card:hover {
      border-color: #fdba74;
      background: #fffaf5;
      transform: translateY(-1px);
    }
    .tier-select-card.is-selected {
      border-color: #ea580c;
      background: #fff7ed;
      box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.14);
    }
    .tier-select-card.tier-bronze.is-selected { border-color: #cd7f32; background: #fff7ed; }
    .tier-select-card.tier-silver.is-selected { border-color: #64748b; background: #f8fafc; box-shadow: 0 0 0 3px rgba(100, 116, 139, 0.14); }
    .tier-select-card.tier-gold.is-selected { border-color: #eab308; background: #fefce8; box-shadow: 0 0 0 3px rgba(234, 179, 8, 0.18); }
    .tier-select-card.tier-diamond.is-selected { border-color: #06b6d4; background: #ecfeff; box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.16); }
    .tier-select-icon { font-size: 22px; line-height: 1; display: inline-flex; align-items: center; justify-content: center; }
    .vc-select-icon,
    .chat-badge-icon,
    .picker-header-icon,
    .ai-avatar-icon,
    .bubble-avatar,
    .vc-type-card .vc-type-icon,
    .mem-inline-icon { display: inline-flex; align-items: center; justify-content: center; }
    .vc-quick-tab,
    .bs-action-btn,
    .prompt-chip,
    .quick-reply-chip,
    .vc-btn-bday,
    .bn-btn-edit,
    .bn-btn-del,
    .bn-add-btn,
    .ft-save-btn,
    .banner-tab-btn,
    .tier-badge,
    .vc-scope-chip,
    .chat-assistant-status-pill,
    .ai-chip,
    .ai-action-btn,
    .ai-clear-btn,
    .btn-picker-trigger { display: inline-flex; align-items: center; gap: 6px; }
    .bn-card-schedule,
    .bn-card-link,
    .ft-preview-hotline,
    .ft-preview-meta { display: flex; align-items: center; gap: 6px; }
    .tier-select-name { font-size: 12.5px; font-weight: 800; color: #0f172a; }
    .tier-select-meta { font-size: 10px; color: #64748b; font-weight: 600; }
    .quick-pts-row {
      display: flex;
      gap: 6px;
      margin-top: 6px;
      flex-wrap: wrap;
    }
    .quick-pts-btn {
      background: #fff7ed;
      color: #c2410c;
      border: 1px solid #fed7aa;
      border-radius: 6px;
      padding: 3px 9px;
      font-size: 11px;
      font-weight: 750;
      cursor: pointer;
      transition: all .15s ease;
    }
    .quick-pts-btn:hover {
      background: #ea580c;
      color: #fff;
      border-color: #ea580c;
    }
    @media (max-width: 600px) {
      .tier-selector-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    /* === MODERN SOFT UI POLISH & BADGE VISIBILITY FIX === */
    [hidden],
    .nav-badge[hidden],
    .notif-badge[hidden] {
      display: none !important;
    }

    body {
      background: #f6f8fb !important;
      color: #1e293b;
      -webkit-font-smoothing: antialiased;
    }

    .sidebar {
      background: #ffffff !important;
      border-right: 1px solid #edf2f7 !important;
      box-shadow: 4px 0 24px rgba(15, 23, 42, 0.03) !important;
      padding: 18px 14px 12px !important;
      overflow: hidden !important;
    }

    .sidebar .brand {
      padding-bottom: 12px !important;
    }

    .sidebar .nav-list {
      display: flex !important;
      flex-direction: column;
      gap: 2px !important;
      flex: 1 1 auto;
      min-height: 0;
      overflow-y: auto;
      overflow-x: hidden;
      scrollbar-width: thin;
      scrollbar-color: rgba(148, 163, 184, 0.45) transparent;
      padding-right: 2px;
    }

    .sidebar .nav-list::-webkit-scrollbar {
      width: 5px;
    }
    .sidebar .nav-list::-webkit-scrollbar-thumb {
      background: rgba(148, 163, 184, 0.45);
      border-radius: 999px;
    }

    .nav-group-label {
      font-size: 10px;
      font-weight: 800;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: #94a3b8;
      padding: 8px 10px 3px;
      margin: 4px 0 0;
      user-select: none;
    }

    .nav-group-label:first-child {
      margin-top: 0;
      padding-top: 2px;
    }

    .nav-item {
      border-radius: 10px !important;
      min-height: 36px !important;
      padding: 7px 11px !important;
      margin: 0 !important;
      gap: 10px !important;
      font-size: 13px !important;
      font-weight: 600 !important;
      color: #475569 !important;
      flex-shrink: 0;
      transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1) !important;
    }

    .nav-item svg {
      width: 17px !important;
      height: 17px !important;
    }

    .nav-item::before {
      top: 7px !important;
      bottom: 7px !important;
    }

    .sidebar-bottom {
      flex-shrink: 0;
      margin-top: 8px !important;
      padding-top: 8px;
      border-top: 1px solid #f1f5f9;
    }

    .sidebar-bottom .sidebar-link {
      margin: 0 !important;
      padding: 8px 11px !important;
      border-radius: 10px;
    }

    .nav-item:hover {
      background: #fff7ed !important;
      color: #ea580c !important;
      transform: translateX(2px);
    }

    .nav-item.active {
      background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%) !important;
      color: #ea580c !important;
      font-weight: 700 !important;
      box-shadow: 0 2px 10px rgba(249, 115, 22, 0.1) !important;
    }

    .nav-badge {
      animation: none !important;
      box-shadow: 0 2px 6px rgba(239, 68, 68, 0.25) !important;
      font-size: 11px !important;
      min-width: 20px !important;
      height: 20px !important;
      line-height: 20px !important;
      padding: 0 6px !important;
    }

    .topbar {
      background: rgba(255, 255, 255, 0.9) !important;
      backdrop-filter: blur(12px);
      border-bottom: 1px solid #edf2f7 !important;
      box-shadow: 0 2px 12px rgba(15, 23, 42, 0.02) !important;
    }

    .table-panel,
    .stat-card,
    .chart-card,
    .bs-panel-card,
    .welcome-banner,
    .purpose-card,
    .bestseller-section > div[style*="background:#fff"] {
      border-radius: 16px !important;
      border-color: #edf2f7 !important;
      box-shadow: 0 4px 20px rgba(15, 23, 42, 0.035) !important;
    }

    .primary-button {
      border-radius: 10px !important;
      transition: all 0.2s ease !important;
      box-shadow: 0 4px 12px rgba(234, 88, 12, 0.18);
    }
    .primary-button:hover {
      transform: translateY(-1px);
      box-shadow: 0 6px 16px rgba(234, 88, 12, 0.25);
    }

    .secondary-button,
    .action-button {
      border-radius: 10px !important;
      transition: all 0.18s ease !important;
    }
    .secondary-button:hover,
    .action-button:hover {
      transform: translateY(-1px);
    }

    .bs-input,
    input[type="text"],
    input[type="number"],
    input[type="date"],
    input[type="datetime-local"],
    input[type="email"],
    select,
    textarea {
      border-radius: 10px !important;
      border: 1.5px solid #e2e8f0 !important;
      transition: border-color 0.18s ease, box-shadow 0.18s ease !important;
    }

    .bs-input:focus,
    input:focus,
    select:focus,
    textarea:focus {
      outline: none !important;
      border-color: #f97316 !important;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.14) !important;
    }

    .top-search input,
    .top-search input:focus,
    .admin-chat-input-wrapper input,
    .admin-chat-input-wrapper input:focus,
    .chat-search-box input,
    .chat-search-box input:focus,
    .mem-search-box input,
    .mem-search-box input:focus {
      border: 0 !important;
      border-radius: 0 !important;
      background: transparent !important;
      box-shadow: none !important;
      outline: none !important;
    }

    table tbody tr {
      transition: background-color 0.15s ease;
    }
    table tbody tr:hover {
      background-color: #fafbfc;
    }

    dialog {
      border-radius: 18px !important;
      box-shadow: 0 24px 60px rgba(15, 23, 42, 0.18) !important;
    }

    /* === COMPREHENSIVE ADMIN UI POLISH & ANTI-OVERFLOW (UNPOLISHED SECTIONS ONLY) === */
    .main {
      min-width: 0;
      overflow-x: clip;
    }

    .topbar,
    .content {
      min-width: 0;
      max-width: 100%;
    }

    .page-heading {
      flex-wrap: wrap;
      gap: 14px 20px;
    }

    /* 1. Dashboard Overview: Stats, Purpose Card, Sales Analytics */
    #dashboard-stats .stat-card {
      padding: 20px 22px;
      border: 1px solid #e2e8f0;
      transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
    }

    #dashboard-stats .stat-card:hover {
      transform: translateY(-2px);
      border-color: #fdba74;
      box-shadow: 0 12px 26px rgba(249, 115, 22, 0.1) !important;
    }

    #dashboard-stats .stat-value {
      font-variant-numeric: tabular-nums;
      letter-spacing: -0.5px;
    }

    #section-purpose.purpose-card {
      min-width: 0;
      max-width: 100%;
      flex-wrap: wrap;
      gap: 14px 20px;
      padding: 18px 22px;
      border: 1px solid #fed7aa !important;
      border-left: 4px solid #f97316 !important;
      background: linear-gradient(135deg, #ffffff 0%, #fffaf5 100%) !important;
      transition: transform .18s ease, box-shadow .18s ease;
    }

    #section-purpose.purpose-card:hover {
      transform: translateY(-1px);
      box-shadow: 0 10px 24px rgba(249, 115, 22, 0.08) !important;
    }

    #sales-analytics.analytics-grid {
      min-width: 0;
      max-width: 100%;
      gap: 20px;
    }

    #sales-analytics .analytics-card {
      min-width: 0;
      max-width: 100%;
      overflow: hidden;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      background: #ffffff;
      box-shadow: 0 4px 20px rgba(15, 23, 42, 0.035);
      transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
    }

    #sales-analytics .analytics-card:hover {
      border-color: #fed7aa;
      box-shadow: 0 12px 28px rgba(15, 23, 42, 0.06);
    }

    #sales-analytics .analytics-heading {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px 16px;
    }

    #sales-analytics .analytics-heading-main,
    #sales-analytics .analytics-heading-controls {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 10px;
      min-width: 0;
      max-width: 100%;
    }

    #sales-analytics .chart-summary {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
      gap: 10px;
      width: 100%;
      margin-top: 6px;
    }

    #sales-analytics .chart-summary-item {
      min-width: 0;
      padding: 10px 12px;
      border-radius: 12px;
      background: #f8fafc;
      border: 1px solid #edf2f7;
    }

    #sales-analytics .legend-name {
      min-width: 0;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    @media (max-width: 1180px) {
      #sales-analytics.analytics-grid {
        grid-template-columns: minmax(0, 1fr) !important;
      }
    }

    /* 2. Shared CRUD Table Panels (Dashboard, Categories, Products, Restaurants, Orders, Users) */
    .content > .table-panel {
      min-width: 0;
      max-width: 100%;
      overflow: hidden;
      border: 1px solid #e2e8f0 !important;
      background: #ffffff;
    }

    .content > .table-panel .panel-heading {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 14px 20px;
      padding: 20px 24px 16px;
      border-bottom: 1px solid #f1f5f9;
    }

    .content > .table-panel .panel-heading h2 {
      font-size: 17px;
      font-weight: 800;
      color: #0f172a;
      margin: 0;
    }

    .content > .table-panel .panel-heading p {
      font-size: 12.5px;
      color: #64748b;
      margin: 4px 0 0;
    }

    .content > .table-panel .panel-filters {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 10px;
      width: auto;
      max-width: 100%;
    }

    .content > .table-panel .filter-select {
      min-width: 170px;
      max-width: 100%;
      height: 38px;
      padding: 0 12px;
      font-size: 13px;
      font-weight: 600;
      color: #334155;
      background: #f8fafc;
    }

    .content > .table-panel {
      min-width: 0;
      max-width: 100%;
      overflow: hidden;
    }

    .content > .table-panel .table-wrap {
      width: 100%;
      max-width: 100%;
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
      scrollbar-width: thin;
    }

    .content > .table-panel table {
      width: 100%;
      border-collapse: collapse;
    }

    .content > .table-panel thead th {
      background: #f8fafc;
      color: #475569;
      font-size: 11.5px;
      font-weight: 800;
      letter-spacing: 0.04em;
      text-transform: uppercase;
      padding: 12px 12px;
      border-bottom: 1px solid #e2e8f0;
      white-space: nowrap;
    }

    .content > .table-panel tbody td {
      padding: 11px 12px;
      font-size: 13px;
      color: #1e293b;
      border-bottom: 1px solid #f1f5f9;
      vertical-align: middle;
      white-space: normal;
      overflow-wrap: break-word;
    }

    .content > .table-panel .row-actions {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      flex-wrap: nowrap;
      white-space: nowrap;
    }

    .order-status-picker {
      display: inline-flex;
      position: relative;
    }

    .order-status-trigger {
      display: inline-flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      min-width: 144px;
      height: 36px;
      padding: 0 11px 0 13px;
      border: 1px solid transparent;
      border-radius: 11px;
      font-family: inherit;
      font-size: 12px;
      font-weight: 700;
      line-height: 1;
      cursor: pointer;
      transition: background .16s ease, border-color .16s ease, box-shadow .16s ease, transform .16s ease;
    }

    .order-status-trigger:hover {
      transform: translateY(-1px);
      box-shadow: 0 5px 12px rgba(15, 23, 42, .1);
    }

    .order-status-trigger:focus-visible,
    .order-status-option:focus-visible {
      outline: 3px solid rgba(59, 130, 246, .28);
      outline-offset: 2px;
    }

    .order-status-trigger:disabled {
      opacity: .65;
      cursor: wait;
      transform: none;
    }

    .order-status-locked {
      cursor: not-allowed;
      opacity: .9;
    }

    .order-status-locked:hover {
      transform: none;
      box-shadow: none;
    }

    .order-status-trigger-chevron {
      width: 14px;
      height: 14px;
      flex: 0 0 auto;
      transition: transform .18s ease;
    }

    .order-status-picker.is-open .order-status-trigger-chevron {
      transform: rotate(180deg);
    }

    .order-status-trigger.is-pending,
    .order-status-option.is-pending {
      background: #fff3cf;
      color: #8a5a00;
      border-color: #f1d27b;
    }

    .order-status-trigger.is-preparing,
    .order-status-option.is-preparing {
      background: #f1e7fb;
      color: #69438d;
      border-color: #ddc5f2;
    }

    .order-status-trigger.is-delivering,
    .order-status-option.is-delivering {
      background: #e0f0fc;
      color: #245b86;
      border-color: #b7d9f3;
    }

    .order-status-trigger.is-completed,
    .order-status-option.is-completed {
      background: #2563c7;
      color: #ffffff;
      border-color: #1d55ad;
    }

    .order-status-trigger.is-cancelled,
    .order-status-option.is-cancelled {
      background: #fde3e3;
      color: #963f46;
      border-color: #f2c3c6;
    }

    .order-status-menu {
      position: fixed;
      z-index: 2500;
      display: grid;
      gap: 5px;
      min-width: 176px;
      max-height: min(320px, calc(100vh - 16px));
      overflow-y: auto;
      padding: 6px;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      background: #ffffff;
      box-shadow: 0 16px 36px rgba(15, 23, 42, .18), 0 3px 8px rgba(15, 23, 42, .08);
      animation: order-status-menu-in .14s ease-out;
    }

    .order-status-menu[hidden] {
      display: none;
    }

    @keyframes order-status-menu-in {
      from { opacity: 0; transform: translateY(-4px) scale(.98); }
      to { opacity: 1; transform: translateY(0) scale(1); }
    }

    .order-status-option {
      display: flex;
      align-items: center;
      gap: 9px;
      width: 100%;
      min-height: 36px;
      padding: 7px 9px;
      border: 1px solid transparent;
      border-radius: 9px;
      font-family: inherit;
      font-size: 12px;
      font-weight: 600;
      line-height: 1.3;
      text-align: left;
      cursor: pointer;
      transition: filter .14s ease, transform .14s ease;
    }

    .order-status-option:hover {
      filter: saturate(1.12) brightness(.98);
      transform: translateX(2px);
    }

    .order-status-option:disabled,
    .order-status-option.is-disabled {
      opacity: .38;
      cursor: not-allowed;
      pointer-events: none;
      filter: grayscale(.35);
      transform: none;
    }

    .order-status-option-dot {
      width: 8px;
      height: 8px;
      flex: 0 0 auto;
      border-radius: 50%;
      background: currentColor;
      opacity: .65;
    }

    .order-status-option.is-completed .order-status-option-dot {
      background: #ffffff;
      opacity: .9;
    }

    .order-status-option-check {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 15px;
      height: 15px;
      margin-left: auto;
    }

    .status-select-proxy {
      display: none;
    }

    .table-filter-toolbar {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-end;
      gap: 10px 12px;
      padding: 12px 14px;
      margin: 0 0 14px;
      border-radius: 14px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      max-width: 100%;
      box-sizing: border-box;
    }

    .table-filter-field {
      display: flex;
      flex-direction: column;
      gap: 5px;
      min-width: 0;
    }

    .table-filter-field.is-search {
      flex: 1 1 220px;
    }

    .table-filter-field label {
      font-size: 12px;
      font-weight: 700;
      color: #475569;
    }

    .table-filter-field .bs-input {
      height: 36px;
      padding: 0 11px;
      border-radius: 10px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      font-size: 13px;
      color: #0f172a;
    }

    .table-date-range-group {
      display: flex;
      align-items: flex-end;
      gap: 8px;
      flex-wrap: wrap;
    }

    .table-date-arrow {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      height: 36px;
      color: #ea580c;
      font-weight: 800;
      padding: 0 2px;
      user-select: none;
    }

    .table-date-box {
      position: relative;
      display: flex;
      align-items: center;
      width: 142px;
    }

    .table-date-box .bs-input {
      width: 100%;
      padding-right: 32px;
      font-variant-numeric: tabular-nums;
    }

    .table-date-picker-btn {
      position: absolute;
      right: 5px;
      top: 50%;
      transform: translateY(-50%);
      width: 26px;
      height: 26px;
      border: none;
      background: transparent;
      color: #64748b;
      border-radius: 6px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      padding: 0;
    }

    .table-date-picker-btn:hover {
      background: #f1f5f9;
      color: #ea580c;
    }

    .table-date-native {
      position: absolute;
      right: 5px;
      bottom: 0;
      width: 26px;
      height: 26px;
      opacity: 0;
      pointer-events: none;
    }

    .content > .table-panel tbody tr {
      transition: background-color .16s ease;
    }

    .content > .table-panel tbody tr:hover {
      background-color: #fffaf5 !important;
    }

    .product-name-cell {
      display: flex;
      align-items: center;
      gap: 11px;
      min-width: 180px;
      max-width: 290px;
    }

    .product-thumb-link {
      flex-shrink: 0;
      display: inline-block;
      border-radius: 10px;
      overflow: hidden;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      line-height: 0;
      transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }

    .product-thumb-link:hover {
      transform: scale(1.06);
      border-color: #f97316;
      box-shadow: 0 4px 12px rgba(249, 115, 22, 0.22);
    }

    .product-thumb-link img,
    .cat-thumb-img {
      width: 44px;
      height: 44px;
      object-fit: cover;
      display: block;
      border-radius: 10px;
      flex-shrink: 0;
    }

    .cat-thumb-img {
      border: 1px solid #fed7aa;
      background: #fff7ed;
    }

    .product-thumb-placeholder,
    .user-avatar-chip {
      width: 40px;
      height: 40px;
      border-radius: 10px;
      display: inline-grid;
      place-items: center;
      flex-shrink: 0;
      background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%);
      color: #ea580c;
      border: 1px solid #fed7aa;
      font-weight: 800;
      font-size: 15px;
    }

    .user-avatar-chip {
      border-radius: 999px;
    }

    .cell-stack {
      display: flex;
      flex-direction: column;
      gap: 2px;
      min-width: 0;
    }

    .cell-title {
      font-weight: 700;
      color: #0f172a;
      line-height: 1.38;
    }

    .cell-strong {
      font-weight: 600;
      color: #334155;
    }

    .cell-title-clamp,
    .cell-clamp {
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
      max-width: 240px;
      line-height: 1.4;
    }

    .cell-sub {
      display: block;
      font-size: 11.5px;
      color: #64748b;
      margin-top: 2px;
    }

    .cell-money {
      font-weight: 800;
      color: #ea580c;
      white-space: nowrap;
      font-variant-numeric: tabular-nums;
    }

    .cell-date {
      white-space: nowrap;
      font-size: 12.5px;
      color: #475569;
      font-variant-numeric: tabular-nums;
    }

    .cell-link {
      color: #2563eb;
      text-decoration: none;
      font-weight: 600;
    }

    .cell-link:hover {
      text-decoration: underline;
    }

    .category-chip,
    .count-chip,
    .role-chip,
    .order-code-chip,
    .topping-pill {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 4px 10px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 700;
      white-space: nowrap;
    }

    .category-chip {
      background: #f1f5f9;
      color: #334155;
      border: 1px solid #e2e8f0;
    }

    .count-chip {
      background: #eff6ff;
      color: #1d4ed8;
      border: 1px solid #bfdbfe;
    }

    .role-chip {
      background: #f8fafc;
      color: #475569;
      border: 1px solid #e2e8f0;
    }

    .order-code-chip {
      background: #fff7ed;
      color: #c2410c;
      border: 1px solid #fed7aa;
      font-weight: 800;
    }

    .topping-pill {
      background: #fff7ed;
      color: #ea580c;
      border: 1px solid #fed7aa;
    }

    .topping-pill.is-empty {
      background: #f8fafc;
      color: #94a3b8;
      border-color: #e2e8f0;
    }

    .content > .table-panel .status-badge {
      white-space: nowrap;
      font-size: 11.5px;
      font-weight: 750;
      padding: 4px 10px;
      border-radius: 999px;
    }

    .content > .table-panel thead th:last-child,
    .content > .table-panel tbody td:last-child {
      text-align: center;
    }

    .content > .table-panel .row-actions {
      display: flex;
      align-items: center;
      justify-content: center;
      width: 100%;
      gap: 6px;
      white-space: nowrap;
    }

    .content > .table-panel .action-button {
      padding: 6px 11px;
      font-size: 12px;
      font-weight: 700;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      color: #334155;
    }

    .content > .table-panel .action-button:hover {
      background: #fff7ed;
      border-color: #fdba74;
      color: #ea580c;
      box-shadow: 0 3px 10px rgba(249, 115, 22, 0.14);
    }

    .content > .table-panel .action-button.delete {
      color: #dc2626;
      border-color: #fecaca;
      background: #fff5f5;
    }

    .content > .table-panel .action-button.delete:hover {
      background: #dc2626;
      border-color: #dc2626;
      color: #ffffff;
    }

    .content > .table-panel .order-shipper-select {
      max-width: 150px;
      min-height: 31px;
      padding: 5px 25px 5px 8px;
      border: 1px solid #fed7aa;
      border-radius: 8px;
      background: #fffaf5;
      color: #9a3412;
      font: inherit;
      font-size: 11px;
      font-weight: 700;
      cursor: pointer;
    }

    .content > .table-panel .table-footer {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 12px 16px;
      padding: 14px 22px;
      background: #fafbfc;
      border-top: 1px solid #f1f5f9;
    }

    /* 3. Customer Messages Inbox (#chat-inbox) */
    #chat-inbox.chat-inbox {
      min-width: 0;
      max-width: 100%;
    }

    #chat-inbox .chat-inbox-panel {
      min-width: 0;
      max-width: 100%;
      border-radius: 16px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 4px 20px rgba(15, 23, 42, 0.04);
    }

    #chat-inbox .chat-thread-heading {
      flex-wrap: wrap;
      gap: 10px 14px;
    }

    #chat-inbox .chat-customer-profile {
      min-width: 0;
      flex: 1 1 220px;
    }

    #chat-inbox .admin-chat-messages {
      min-width: 0;
    }

    #chat-inbox .admin-chat-message {
      min-width: 0;
      max-width: min(86%, 620px);
      overflow-wrap: anywhere;
      word-break: break-word;
    }

    #chat-inbox .admin-chat-message:hover {
      transform: translateY(-1px);
      box-shadow: 0 6px 14px rgba(15, 23, 42, 0.06);
    }

    #chat-inbox .ai-quick-chips {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      max-width: 100%;
    }

    #chat-inbox .admin-chat-form {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 10px;
      min-width: 0;
    }

    #chat-inbox .admin-chat-input-wrapper {
      min-width: 0;
      flex: 1 1 220px;
    }

    @media (max-width: 1080px) {
      #chat-inbox.chat-inbox {
        grid-template-columns: minmax(0, 1fr) !important;
        height: auto !important;
      }

      #chat-inbox .chat-inbox-panel {
        min-height: 360px;
        max-height: 620px;
      }
    }

    /* 4. AI Chatbot Console (#ai-bot-section) */
    #ai-bot-section.ai-bot-panel {
      min-width: 0;
      max-width: 100%;
    }

    #ai-bot-section .ai-bot-container {
      min-width: 0;
      max-width: 100%;
      overflow: hidden;
      border-radius: 18px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 6px 24px rgba(15, 23, 42, 0.045);
    }

    #ai-bot-section .ai-bot-header {
      flex-wrap: wrap;
      gap: 12px 16px;
    }

    #ai-bot-section .ai-bot-header-left {
      min-width: 0;
      flex: 1 1 260px;
    }

    #ai-bot-section .ai-bot-chat-window {
      min-width: 0;
    }

    #ai-bot-section .ai-chat-bubble {
      max-width: min(88%, 740px);
      min-width: 0;
      overflow-wrap: anywhere;
      word-break: break-word;
      transition: transform .16s ease, box-shadow .16s ease;
    }

    #ai-bot-section .ai-chat-bubble:hover {
      box-shadow: 0 6px 16px rgba(15, 23, 42, 0.06);
    }

    #ai-bot-section .ai-bot-input-form {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      min-width: 0;
    }

    #ai-bot-section .ai-bot-input-form input {
      min-width: 0;
      flex: 1 1 220px;
    }

    /* 5. Customer Reviews (#reviews-section) */
    #reviews-section.reviews-panel {
      min-width: 0;
      max-width: 100%;
      padding: 24px;
      border: 1px solid #e2e8f0;
      border-radius: 18px;
      background: #ffffff;
      box-shadow: 0 4px 20px rgba(15, 23, 42, 0.035);
    }

    #reviews-section .reviews-panel-heading {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-end;
      justify-content: space-between;
      gap: 14px 20px;
      margin-bottom: 18px;
      padding-bottom: 16px;
      border-bottom: 1px solid #f1f5f9;
    }

    #reviews-section .reviews-controls {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 10px;
      min-width: 0;
      max-width: 100%;
    }

    #reviews-section .reviews-filter-select {
      max-width: 100%;
      min-width: 150px;
    }

    #reviews-section .reviews-filter-toolbar {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-end;
      gap: 12px;
      padding: 14px 16px;
      margin-bottom: 16px;
      border-radius: 14px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
    }

    #reviews-section .reviews-filter-field {
      display: flex;
      flex-direction: column;
      gap: 5px;
      min-width: 0;
    }

    #reviews-section .reviews-filter-field.is-search {
      flex: 1 1 240px;
    }

    #reviews-section .reviews-filter-field label {
      font-size: 12px;
      font-weight: 700;
      color: #475569;
    }

    #reviews-section .reviews-filter-field .bs-input {
      height: 38px;
      padding: 0 12px;
      border-radius: 10px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      font-size: 13.5px;
      color: #0f172a;
    }

    #reviews-section .reviews-filter-actions {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-left: auto;
    }

    #reviews-section .reviews-date-range-group {
      display: flex;
      align-items: flex-end;
      gap: 8px;
      flex-wrap: wrap;
    }

    #reviews-section .reviews-date-arrow {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      height: 38px;
      color: #ea580c;
      font-weight: 800;
      padding: 0 2px;
      user-select: none;
    }

    #reviews-section .reviews-date-box {
      position: relative;
      display: flex;
      align-items: center;
      width: 148px;
    }

    #reviews-section .reviews-date-box .bs-input {
      width: 100%;
      padding-right: 34px;
      font-variant-numeric: tabular-nums;
    }

    #reviews-section .reviews-date-picker-btn {
      position: absolute;
      right: 6px;
      top: 50%;
      transform: translateY(-50%);
      width: 26px;
      height: 26px;
      border: none;
      background: transparent;
      color: #64748b;
      border-radius: 6px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      padding: 0;
    }

    #reviews-section .reviews-date-picker-btn:hover {
      background: #f1f5f9;
      color: #ea580c;
    }

    #reviews-section .reviews-date-native {
      position: absolute;
      right: 6px;
      bottom: 0;
      width: 26px;
      height: 26px;
      opacity: 0;
      pointer-events: none;
    }

    #reviews-section .reviews-list {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(min(100%, 360px), 1fr));
      gap: 16px;
      min-width: 0;
    }

    #reviews-section .review-card {
      min-width: 0;
      max-width: 100%;
      overflow: hidden;
      padding: 18px 20px;
      border-radius: 15px;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
    }

    #reviews-section .review-card:hover {
      transform: translateY(-2px);
      border-color: #fdba74;
      box-shadow: 0 12px 26px rgba(249, 115, 22, 0.09);
    }

    #reviews-section .review-card-top {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-start;
      justify-content: space-between;
      gap: 8px 12px;
      min-width: 0;
    }

    #reviews-section .review-customer {
      min-width: 0;
      flex: 1 1 160px;
    }

    #reviews-section .review-target {
      display: inline-block;
      max-width: 100%;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      vertical-align: middle;
    }

    #reviews-section .review-comment {
      font-size: 13.5px;
      line-height: 1.58;
      color: #334155;
      overflow-wrap: anywhere;
    }

    #reviews-section .reviews-view-toggle {
      display: inline-flex;
      align-items: center;
      background: #f1f5f9;
      padding: 3px;
      border-radius: 10px;
      border: 1px solid #e2e8f0;
      gap: 2px;
    }

    #reviews-section .reviews-view-btn {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 5px 10px;
      border: none;
      border-radius: 8px;
      background: transparent;
      color: #64748b;
      font-size: 12.5px;
      font-weight: 600;
      cursor: pointer;
      transition: background .18s ease, color .18s ease, box-shadow .18s ease;
    }

    #reviews-section .reviews-view-btn.active {
      background: #ffffff;
      color: #ea580c;
      box-shadow: 0 1px 4px rgba(15, 23, 42, 0.08);
    }

    #reviews-section .reviews-list.view-list {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }

    #reviews-section .reviews-list.view-list .review-card {
      display: grid;
      grid-template-columns: minmax(170px, 210px) 1fr auto;
      grid-template-areas:
        "top stars meta"
        "top comment meta"
        "top reply meta";
      align-items: start;
      gap: 4px 18px;
      padding: 14px 18px;
      border-radius: 12px;
    }

    #reviews-section .reviews-list.view-list .review-card:hover {
      transform: none;
      box-shadow: 0 6px 18px rgba(249, 115, 22, 0.08);
    }

    #reviews-section .reviews-list.view-list .review-card-top {
      grid-area: top;
      flex-direction: column;
      align-items: flex-start;
      gap: 6px;
    }

    #reviews-section .reviews-list.view-list .review-customer {
      flex: none;
      width: 100%;
    }

    #reviews-section .reviews-list.view-list .review-stars {
      grid-area: stars;
      margin: 0;
    }

    #reviews-section .reviews-list.view-list .review-comment {
      grid-area: comment;
      margin: 2px 0 0;
    }

    #reviews-section .reviews-list.view-list .review-card > div[style*="border-left:3px solid #ea580c"] {
      grid-area: reply;
      margin: 6px 0 0 !important;
    }

    #reviews-section .reviews-list.view-list .review-card-meta {
      grid-area: meta;
      flex-direction: column;
      align-items: flex-end !important;
      justify-content: center;
      gap: 8px !important;
      margin: 0;
      padding: 0;
      border-top: none;
      min-width: 165px;
    }

    @media (max-width: 900px) {
      #reviews-section .reviews-list.view-list .review-card {
        display: flex;
        flex-direction: column;
        gap: 8px;
      }
      #reviews-section .reviews-list.view-list .review-card-meta {
        width: 100%;
        flex-direction: row;
        align-items: center !important;
        justify-content: space-between;
        padding-top: 8px;
        border-top: 1px solid #f1f5f9;
      }
    }

    /* 6. Banners Management (#banners-section / .bn-*) */
    .bn-section {
      min-width: 0;
      max-width: 100%;
    }

    .bn-section .bs-header {
      flex-wrap: wrap;
      gap: 14px 20px;
    }

    .bn-header-actions {
      flex-shrink: 0;
    }

    .bn-add-btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }

    .bn-interval-card {
      margin-bottom: 1.25rem;
      padding: 1.15rem 1.35rem;
      background: linear-gradient(135deg, #fffaf5 0%, #fff7ed 100%);
      border: 1.5px solid #fed7aa !important;
      transition: border-color .2s ease, box-shadow .2s ease;
    }

    .bn-interval-card:hover {
      border-color: #fb923c !important;
      box-shadow: 0 10px 24px rgba(249, 115, 22, 0.09) !important;
    }

    .bn-interval-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 14px;
    }

    .bn-interval-title {
      font-weight: 800;
      color: #9a3412;
      margin: 0 0 3px;
      font-size: 15px;
    }

    .bn-interval-sub {
      font-size: 12.5px;
      color: #7c2d12;
      margin: 0;
    }

    .bn-interval-controls {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 8px;
    }

    .bn-interval-input {
      width: 96px !important;
      font-weight: 800;
      text-align: center;
    }

    .bn-interval-unit {
      font-weight: 700;
      color: #9a3412;
      font-size: 13.5px;
    }

    .bn-preset-group {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      margin-left: 4px;
    }

    .banner-interval-preset {
      padding: 6px 11px !important;
      font-size: 12px !important;
      font-weight: 700 !important;
    }

    .bn-tabs-bar {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      margin-bottom: 1rem;
    }

    .banner-tab-btn.primary-button {
      background: linear-gradient(135deg, #f97316, #ea580c) !important;
      border-color: #ea580c !important;
      color: #ffffff !important;
    }

    .bn-toolbar {
      display: grid;
      grid-template-columns: minmax(210px, 1.8fr) repeat(3, minmax(150px, 1fr)) auto;
      gap: 12px;
      align-items: end;
      margin-bottom: 1rem;
      padding: 14px 16px;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      box-shadow: 0 3px 14px rgba(15, 23, 42, 0.03);
    }

    .bn-field {
      min-width: 0;
      display: flex;
      flex-direction: column;
      gap: 4px;
    }

    .bn-field label {
      font-size: 11px;
      font-weight: 750;
      color: #64748b;
      text-transform: uppercase;
      letter-spacing: 0.03em;
    }

    .bn-field .bs-input {
      width: 100%;
      min-width: 0;
      height: 38px;
      font-size: 13px;
    }

    .bn-toolbar-end {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }

    .bn-reset-btn {
      padding: 0 13px !important;
      height: 38px;
      font-size: 12.5px !important;
      font-weight: 700 !important;
    }

    .bn-filter-count {
      font-size: 12.5px;
      color: #64748b;
      font-weight: 700;
      white-space: nowrap;
    }

    .bn-table-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      overflow: hidden;
      box-shadow: 0 4px 20px rgba(15, 23, 42, 0.035);
    }

    .bn-table-wrap {
      width: 100%;
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
    }

    .bn-table {
      width: 100%;
      border-collapse: collapse;
      text-align: left;
    }

    .bn-table thead tr {
      background: #f8fafc;
      border-bottom: 1px solid #e2e8f0;
      font-size: 11.5px;
      color: #475569;
      text-transform: uppercase;
      letter-spacing: 0.04em;
    }

    .bn-table th {
      padding: 13px 16px;
      white-space: nowrap;
    }

    .bn-row {
      border-bottom: 1px solid #f1f5f9;
      transition: background-color .16s ease;
    }

    .bn-row:hover {
      background-color: #fffaf5;
    }

    .bn-row td {
      padding: 13px 16px;
      vertical-align: middle;
    }

    .bn-cell-order {
      font-weight: 800;
      color: #334155;
      white-space: nowrap;
    }

    .bn-thumb {
      width: 104px;
      height: 58px;
      object-fit: cover;
      border-radius: 10px;
      border: 1px solid #e2e8f0;
      display: block;
      transition: transform .18s ease, box-shadow .18s ease;
    }

    .bn-thumb:hover {
      transform: scale(1.04);
      box-shadow: 0 4px 12px rgba(15, 23, 42, 0.12);
    }

    .bn-cell-title {
      font-weight: 750;
      color: #0f172a;
      margin-bottom: 3px;
      font-size: 13.5px;
    }

    .bn-cell-sub {
      font-size: 12px;
      color: #64748b;
      margin-bottom: 4px;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
      max-width: 280px;
    }

    .bn-cell-badge {
      display: inline-block;
      background: #fff7ed;
      color: #ea580c;
      border: 1px solid #fed7aa;
      font-size: 11px;
      font-weight: 750;
      padding: 2px 8px;
      border-radius: 6px;
    }

    .bn-cell-schedule {
      font-size: 12px;
      color: #475569;
      white-space: nowrap;
      line-height: 1.5;
    }

    .bn-status-pill {
      display: inline-flex;
      align-items: center;
      font-size: 12px;
      font-weight: 750;
      padding: 4px 11px;
      border-radius: 999px;
      white-space: nowrap;
    }

    .bn-cell-actions {
      text-align: center;
      white-space: nowrap;
    }

    .bn-action-group {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      flex-wrap: nowrap;
    }

    .bn-btn-toggle,
    .bn-btn-edit,
    .bn-btn-del {
      padding: 6px 11px !important;
      font-size: 12px !important;
      font-weight: 700 !important;
    }

    .bn-btn-edit {
      background: #eff6ff !important;
      color: #2563eb !important;
      border-color: #bfdbfe !important;
    }

    .bn-btn-edit:hover {
      background: #2563eb !important;
      color: #ffffff !important;
    }

    .bn-btn-del {
      background: #fef2f2 !important;
      color: #dc2626 !important;
      border-color: #fecaca !important;
    }

    .bn-btn-del:hover {
      background: #dc2626 !important;
      color: #ffffff !important;
    }

    .bn-empty-cell {
      text-align: center;
      padding: 2.5rem;
      color: #64748b;
    }

    .bn-empty-grid {
      grid-column: 1 / -1;
      text-align: center;
      padding: 3rem;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      color: #64748b;
    }

    .bn-cards-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
      gap: 1.25rem;
    }

    .bn-grid-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      overflow: hidden;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
    }

    .bn-grid-card:hover {
      transform: translateY(-3px);
      border-color: #fdba74 !important;
      box-shadow: 0 14px 30px rgba(249, 115, 22, 0.12) !important;
    }

    .bn-grid-card.is-inactive {
      opacity: 0.7;
    }

    .bn-card-media {
      position: relative;
      height: 165px;
      overflow: hidden;
      background: #0f172a;
    }

    .bn-card-media img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
      transition: transform .35s ease;
    }

    .bn-grid-card:hover .bn-card-media img {
      transform: scale(1.04);
    }

    .bn-card-order {
      position: absolute;
      top: 10px;
      left: 10px;
      background: rgba(15, 23, 42, 0.78);
      color: #ffffff;
      font-size: 11px;
      font-weight: 800;
      padding: 3px 9px;
      border-radius: 8px;
    }

    .bn-card-status {
      position: absolute;
      top: 10px;
      right: 10px;
    }

    .bn-card-status span {
      font-size: 11px;
      font-weight: 750;
      padding: 3px 9px;
      border-radius: 8px;
      display: inline-block;
    }

    .bn-card-badge {
      position: absolute;
      bottom: 10px;
      left: 10px;
      background: #ea580c;
      color: #ffffff;
      font-size: 11px;
      font-weight: 800;
      padding: 3px 9px;
      border-radius: 6px;
    }

    .bn-card-body {
      padding: 16px 18px;
    }

    .bn-card-title {
      font-weight: 800;
      font-size: 15.5px;
      color: #0f172a;
      margin: 0 0 4px;
    }

    .bn-card-sub {
      font-size: 13px;
      color: #64748b;
      margin: 0 0 10px;
      line-height: 1.45;
    }

    .bn-card-schedule {
      font-size: 12px;
      color: #475569;
      background: #f8fafc;
      border: 1px solid #f1f5f9;
      padding: 7px 10px;
      border-radius: 8px;
      margin-bottom: 8px;
    }

    .bn-card-link {
      font-size: 12px;
      color: #64748b;
      display: flex;
      align-items: center;
      gap: 5px;
      min-width: 0;
    }

    .bn-card-link span:last-child {
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .bn-card-foot {
      padding: 12px 16px;
      background: #f8fafc;
      border-top: 1px solid #f1f5f9;
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 8px;
    }

    @media (max-width: 1120px) {
      .bn-toolbar {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }

      .bn-field-search,
      .bn-toolbar-end {
        grid-column: 1 / -1;
      }
    }

    @media (max-width: 600px) {
      .bn-toolbar {
        grid-template-columns: minmax(0, 1fr);
      }
    }

    /* 7. Footer Settings (#footer-settings-section / .ft-*) */
    .ft-section {
      min-width: 0;
      max-width: 100%;
    }

    .ft-section .bs-header {
      flex-wrap: wrap;
      gap: 14px 20px;
    }

    .ft-save-btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 10px 22px;
      flex-shrink: 0;
    }

    .ft-top-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 20px;
      align-items: start;
    }

    .ft-panel-card {
      min-width: 0;
      padding: 22px 24px;
      border: 1px solid #e2e8f0 !important;
      transition: border-color .2s ease, box-shadow .2s ease;
    }

    .ft-panel-card:hover {
      border-color: #fed7aa !important;
      box-shadow: 0 12px 28px rgba(15, 23, 42, 0.05) !important;
    }

    .ft-two-col {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 12px;
    }

    .ft-panel-card .bs-field {
      min-width: 0;
    }

    .ft-panel-card .bs-input {
      width: 100%;
      min-width: 0;
      font-size: 13.5px;
    }

    .ft-preview-box {
      margin-top: 14px;
      padding: 16px 18px;
      background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
      border-radius: 14px;
      color: #f8fafc;
      font-size: 12.5px;
      box-shadow: 0 8px 22px rgba(15, 23, 42, 0.14);
      overflow-wrap: anywhere;
    }

    .ft-preview-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      margin-bottom: 10px;
      padding-bottom: 8px;
      border-bottom: 1px solid rgba(255, 255, 255, 0.12);
    }

    .ft-preview-head strong {
      color: #fb923c;
      font-size: 12.5px;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }

    .ft-live-pill {
      font-size: 10px;
      font-weight: 800;
      padding: 2px 8px;
      border-radius: 999px;
      background: rgba(16, 185, 129, 0.18);
      color: #6ee7b7;
      letter-spacing: 0.04em;
    }

    .ft-preview-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
      gap: 14px;
    }

    .ft-preview-brand {
      font-weight: 800;
      font-size: 13.5px;
      color: #ffffff;
      margin-bottom: 4px;
    }

    .ft-preview-desc {
      color: #cbd5e1;
      line-height: 1.45;
      margin-bottom: 7px;
      font-size: 12px;
    }

    .ft-preview-hotline {
      color: #fb923c;
      font-weight: 800;
    }

    .ft-preview-col-title {
      font-weight: 750;
      color: #e2e8f0;
      margin-bottom: 5px;
    }

    .ft-preview-meta {
      color: #cbd5e1;
      font-size: 12px;
      line-height: 1.5;
    }

    @media (max-width: 1080px) {
      .ft-top-grid {
        grid-template-columns: minmax(0, 1fr);
      }
    }

    @media (max-width: 640px) {
      .ft-two-col,
      .ft-preview-grid {
        grid-template-columns: minmax(0, 1fr);
      }

      #reviews-section.reviews-panel {
        padding: 16px;
      }

      .content > .table-panel .panel-heading {
        padding: 16px;
      }
    }

    @media (max-width: 640px) {
      #stats-section {
        padding: 16px;
        border-radius: 18px;
      }

      #stats-section .st-header {
        align-items: stretch;
        gap: 14px;
        padding-bottom: 16px;
        margin-bottom: 16px;
      }

      #stats-section .st-header > div:first-child {
        min-width: 0;
        flex: 1 1 100%;
      }

      #stats-section .st-header .bs-header-title {
        align-items: flex-start;
        gap: 9px;
        font-size: 17px;
        line-height: 1.35;
      }

      #stats-section .st-header .bs-header-icon {
        flex: 0 0 auto;
      }

      #stats-section .st-header .bs-header-desc {
        margin-top: 8px;
        font-size: 12px;
        line-height: 1.55;
      }

      #stats-section .st-toolbar {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        width: 100%;
        gap: 8px;
        padding: 9px;
      }

      #stats-section .st-control-input,
      #stats-section .st-date-group {
        grid-column: 1 / -1;
        width: 100%;
        min-width: 0;
      }

      #stats-section .st-date-group {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        gap: 6px 10px;
        height: auto;
        padding: 9px 10px;
      }

      #stats-section .st-date-group input[type="date"] {
        width: 100%;
        min-width: 0;
      }

      #stats-section .st-date-sep {
        display: none;
      }

      #stats-section .st-btn-reset,
      #stats-section .st-btn-export {
        justify-content: center;
        min-width: 0;
        padding-right: 8px;
        padding-left: 8px;
      }

      #stats-section .st-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
      }

      #stats-section .st-kpi-card {
        min-width: 0;
        padding: 13px;
      }

      #stats-section .st-kpi-label {
        font-size: 10px;
      }

      #stats-section .st-kpi-icon {
        width: 32px;
        height: 32px;
      }

      #stats-section .st-kpi-value {
        font-size: clamp(1rem, 5vw, 1.35rem);
        overflow-wrap: anywhere;
      }

      #stats-section .st-charts-row,
      #stats-section .st-details-row {
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
      }

      #stats-section .st-panel {
        min-width: 0;
        padding: 15px 13px;
      }

      #stats-section .st-panel-head {
        align-items: flex-start;
      }

      #stats-section .st-panel-title {
        min-width: 0;
        font-size: 13px;
        line-height: 1.4;
      }
    }

    @media (max-width: 360px) {
      #stats-section .st-kpi-grid {
        grid-template-columns: minmax(0, 1fr);
      }
    }
  </style>
</head>

<body>
  <div class="admin-layout">
    <aside class="sidebar" id="sidebar" aria-label="Điều hướng quản trị">
      <div class="sidebar-header-row">
        <a class="brand" href="<?= getUrl('index.php') ?>" aria-label="FASTFOOD Admin, về trang chủ">
          <span class="brand-mark" aria-hidden="true">F</span>
          <span class="brand-name">FASTFOOD<small>TRUNG TÂM QUẢN TRỊ</small></span>
        </a>
        <button type="button" class="sidebar-close-btn" id="sidebar-close-btn" aria-label="Đóng menu" title="Đóng menu">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
          </svg>
        </button>
      </div>
      <nav class="nav-list" id="navigation" aria-label="Điều hướng chính">
        <p class="nav-group-label">Tổng quan</p>
        <button class="nav-item active" type="button" data-section="dashboard" aria-current="page">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <rect x="3" y="3" width="8" height="8" rx="2" />
            <rect x="13" y="3" width="8" height="5" rx="2" />
            <rect x="13" y="10" width="8" height="11" rx="2" />
            <rect x="3" y="13" width="8" height="8" rx="2" />
          </svg><span>Dashboard</span>
        </button>
        <button class="nav-item" type="button" data-section="stats">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <line x1="18" y1="20" x2="18" y2="10"></line>
            <line x1="12" y1="20" x2="12" y2="4"></line>
            <line x1="6" y1="20" x2="6" y2="14"></line>
          </svg><span>Thống Kê</span>
        </button>

        <p class="nav-group-label">Quản lý bán hàng</p>
        <button class="nav-item" type="button" data-section="orders">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path d="M6 3h12l2 4v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7z" />
            <path d="M4 7h16M9 11h6M9 15h6" />
          </svg><span>Đơn hàng</span>
          <span class="nav-badge nav-badge-orders" id="orders-nav-badge" hidden>0</span>
        </button>
        <button class="nav-item" type="button" data-section="products">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path d="M4 8.5 12 4l8 4.5v8L12 21l-8-4.5z" />
            <path d="m4.5 8.7 7.5 4.2 7.5-4.2M12 13v8" />
          </svg><span>Sản phẩm</span>
        </button>
        <button class="nav-item" type="button" data-section="categories">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path
              d="M4 5.5A1.5 1.5 0 0 1 5.5 4h13A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 18.5z" />
            <path d="M8 8h8M8 12h8M8 16h4" />
          </svg><span>Danh mục</span>
        </button>
        <button class="nav-item" type="button" data-section="restaurants" style="display:none !important;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path d="M3 21h18M5 21V8l7-4 7 4v13M9 21v-6h6v6M8 10h.01M12 10h.01M16 10h.01" />
          </svg><span>Quán ăn</span>
        </button>

        <p class="nav-group-label">Khách hàng &amp; CSKH</p>
        <button class="nav-item" type="button" data-section="users">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <circle cx="9" cy="8" r="3.5" />
            <path
              d="M3 20v-1.5A4.5 4.5 0 0 1 7.5 14h3a4.5 4.5 0 0 1 4.5 4.5V20M16 5a3.5 3.5 0 0 1 0 6.8M18 14a4.5 4.5 0 0 1 3 4.2V20" />
          </svg><span>Người dùng</span>
        </button>
        <button class="nav-item" type="button" data-section="membership" id="nav-btn-membership">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <circle cx="12" cy="8" r="6" />
            <path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11" />
          </svg><span>Hạng TV &amp; Điểm thưởng</span>
        </button>
        <button class="nav-item" type="button" data-section="messages">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path d="M4 5h16v12H9l-5 4z" />
            <path d="M8 9h8M8 13h5" />
          </svg><span>Tin nhắn khách hàng</span>
          <span class="nav-badge nav-badge-messages" id="messages-nav-badge" <?= $unreadMessagesCount > 0 ? '' : 'hidden' ?>><?= $unreadMessagesCount > 99 ? '99+' : $unreadMessagesCount ?></span>
        </button>
        <button class="nav-item" type="button" data-section="ai-bot">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path
              d="M12 2a2 2 0 0 1 2 2v2a8 8 0 0 1 8 8v4a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-4a8 8 0 0 1 8-8V4a2 2 0 0 1 2-2z" />
            <circle cx="9" cy="13" r="1.5" />
            <circle cx="15" cy="13" r="1.5" />
            <path d="M10 17h4" />
          </svg><span>Trợ lý AI Chatbot</span>
        </button>
        <button class="nav-item" type="button" data-section="reviews">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path d="m12 3 2.7 5.5 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z" />
          </svg><span>Đánh giá khách hàng</span>
          <span class="nav-badge" id="reviews-nav-badge" hidden>0</span>
        </button>

        <p class="nav-group-label">Khuyến mãi &amp; Giao diện</p>
        <button class="nav-item" type="button" data-section="vouchers" id="nav-btn-vouchers">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path>
            <line x1="7" y1="7" x2="7.01" y2="7"></line>
          </svg><span>Quản lý Voucher</span>
        </button>
        <button class="nav-item" type="button" data-section="flash-sale">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path d="M13 2 3 14h7l-1 8 12-14h-7l-1-6z"></path>
          </svg><span>Flash Sale</span>
        </button>
        <button class="nav-item" type="button" data-section="bestseller">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>
          </svg><span>Best Seller tháng</span>
        </button>
        <button class="nav-item" type="button" data-section="banners">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
            <line x1="8" y1="21" x2="16" y2="21"></line>
            <line x1="12" y1="17" x2="12" y2="21"></line>
            <path d="m5 13 4-4 3 3 4-5 3 4"></path>
          </svg><span>Quản Lý Banner</span>
        </button>
        <button class="nav-item" type="button" data-section="ad-popups">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <rect x="3" y="4" width="18" height="16" rx="3"></rect>
            <path d="M8 9h8M8 13h5"></path>
            <circle cx="17.5" cy="6.5" r="2.5"></circle>
          </svg><span>Pop-up Quảng Cáo</span>
        </button>
        <button class="nav-item" type="button" data-section="footer-settings">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
            <line x1="3" y1="15" x2="21" y2="15"></line>
            <path d="M7 19h10"></path>
          </svg><span>Cài Đặt Chân Trang</span>
        </button>
      </nav>
      <div class="sidebar-bottom">
        <a class="sidebar-link" href="<?= getUrl('index.php') ?>">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path d="M14 5h5v14h-5M10 8l-4 4 4 4M6 12h12" />
          </svg>Về trang chủ
        </a>
      </div>
    </aside>
    <div class="sidebar-resizer" id="sidebar-resizer" role="separator" aria-orientation="vertical" title="Kéo ngang để thay đổi độ rộng menu (Nhấp đúp chuột để đặt lại mặc định)"></div>
    <div class="mobile-backdrop" id="mobile-backdrop" aria-hidden="true"></div>

    <main class="main">
      <header class="topbar">
        <div class="topbar-left">
          <button class="mobile-menu" type="button" id="mobile-menu" aria-label="Mở menu" aria-expanded="false">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <path d="M4 6h16M4 12h16M4 18h16" />
            </svg>
          </button>
          <div class="crumb">Quản trị <span aria-hidden="true">/</span> <strong id="breadcrumb">Dashboard</strong></div>
        </div>
        <div class="topbar-right">
          <form class="top-search" id="search-form" role="search">
            <input id="search-input" type="search" placeholder="Tìm kiếm dữ liệu..." aria-label="Tìm kiếm dữ liệu">
            <button class="search-button" type="submit">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="10.8" cy="10.8" r="6.8" />
                <path d="m16 16 4.5 4.5" />
              </svg>Tìm kiếm
            </button>
          </form>
          <!-- Notification Bell & Dropdown -->
          <div class="notif-wrapper" id="notif-wrapper">
            <button class="notif-bell-btn" id="notif-bell-btn" type="button" aria-label="Thông báo đơn hàng"
              aria-expanded="false" title="Thông báo hệ thống">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
              </svg>
              <span class="notif-bell-badge" id="notif-bell-badge" hidden>0</span>
            </button>
            <div class="notif-dropdown" id="notif-dropdown" hidden>
              <div class="notif-dropdown-header">
                <div>
                  <h3 class="notif-dropdown-title">Thông báo</h3>
                  <span class="notif-unread-tag" id="notif-unread-tag">0 chưa đọc</span>
                </div>
                <button class="notif-mark-all-btn" id="notif-mark-all-btn" type="button">Đánh dấu tất cả đã đọc</button>
              </div>
              <div class="notif-list" id="notif-list" role="feed" aria-busy="false">
                <div class="notif-empty" id="notif-empty">Chưa có thông báo nào</div>
              </div>
            </div>
          </div>

          <span class="profile-divider" aria-hidden="true"></span>
          <div class="admin-profile" id="admin-profile-clickable" style="cursor: pointer; transition: opacity 0.2s;" title="Nhấn vào ảnh để đăng xuất">
            <span class="avatar" aria-hidden="true">AD</span>
            <span class="profile-copy"><strong>Quản trị viên</strong><span>Quản trị hệ thống</span></span>
          </div>
          <button class="logout-button" id="logout-button" type="button" style="display: none;">Đăng xuất</button>
        </div>
      </header>

      <div class="content">
        <section class="page-heading" aria-labelledby="page-title">
          <div>
            <p class="eyebrow">Xin chào, Quản trị viên</p>
            <h1 id="page-title">Tổng quan hệ thống</h1>
            <p class="page-description" id="page-description">Theo dõi hoạt động kinh doanh và quản lý dữ liệu của bạn.
            </p>
            <div class="date-label" id="today-label"></div>
          </div>
          <button class="primary-button" id="add-button" type="button">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <path d="M12 5v14M5 12h14" />
            </svg><span>Thêm mới</span>
          </button>
        </section>

        <div class="st-panel" id="web-stats-lifetime-panel" hidden style="margin-bottom:18px;">
          <div class="st-panel-head">
            <h2 class="bs-header-title">
              <span class="bs-header-icon" style="background: linear-gradient(135deg, #10b981, #059669);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
              </span>
              <span>Tổng Quan Từ Khi Website Hoạt Động</span>
            </h2>
          </div>
          <div id="web-stats-lifetime-kpis" class="st-kpi-grid" style="margin-bottom:0;"></div>
        </div>

        <section class="stats-grid" id="dashboard-stats" aria-label="Chỉ số tổng quan">
          <article class="stat-card">
            <div class="stat-top"><span class="stat-label">Tổng đơn hàng</span><span class="stat-icon"><svg
                  viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                  <path d="M6 3h12l2 4v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7z" />
                  <path d="M4 7h16M9 11h6" />
                </svg></span></div>
            <strong class="stat-value" id="stat-orders">0</strong><span class="stat-note"><span class="positive">↗
                12%</span> so với tháng trước</span>
          </article>
          <article class="stat-card">
            <div class="stat-top"><span class="stat-label">Doanh thu</span><span class="stat-icon"><svg
                  viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                  <path d="M12 2v20M17 6.5c0-1.7-2-3-5-3S7 4.8 7 6.5 9 9 12 9s5 1.3 5 3-2 3.5-5 3.5-5-1.3-5-3" />
                </svg></span></div>
            <strong class="stat-value" id="stat-revenue">0 đ</strong><span class="stat-note"><span class="positive">↗
                8.4%</span> so với tháng trước</span>
          </article>
          <article class="stat-card">
            <div class="stat-top"><span class="stat-label">Sản phẩm</span><span class="stat-icon"><svg
                  viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                  <path d="M4 8.5 12 4l8 4.5v8L12 21l-8-4.5z" />
                  <path d="m4.5 8.7 7.5 4.2 7.5-4.2M12 13v8" />
                </svg></span></div>
            <strong class="stat-value" id="stat-products">0</strong><span class="stat-note">Đang được quản lý trên hệ
              thống</span>
          </article>
          <article class="stat-card">
            <div class="stat-top"><span class="stat-label">Người dùng</span><span class="stat-icon"><svg
                  viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                  <circle cx="9" cy="8" r="3.5" />
                  <path d="M3 20v-1.5A4.5 4.5 0 0 1 7.5 14h3a4.5 4.5 0 0 1 4.5 4.5V20M16 5a3.5 3.5 0 0 1 0 6.8" />
                </svg></span></div>
            <strong class="stat-value" id="stat-users">0</strong><span class="stat-note">Tài khoản trên FASTFOOD</span>
          </article>
        </section>

        <section class="section-purpose" id="section-purpose" aria-labelledby="section-purpose-title">
          <div class="section-purpose-copy">
            <span class="section-purpose-label" id="section-purpose-title">Mục tiêu khu vực</span>
            <p class="section-purpose-text" id="section-purpose-text"></p>
          </div>
          <div class="section-purpose-metric">
            <strong id="section-purpose-value">—</strong>
            <span id="section-purpose-caption"></span>
          </div>
        </section>

        <section class="analytics-grid" id="sales-analytics" aria-label="Phân tích bán hàng 7 ngày gần nhất">
          <article class="analytics-card">
            <div class="analytics-heading">
              <div class="analytics-heading-main">
                <div>
                  <h2 class="analytics-title" id="revenue-chart-heading">Doanh thu 7 ngày gần nhất</h2>
                  <p class="analytics-caption" id="revenue-chart-caption">Tổng giá trị đơn hàng chưa bị hủy theo từng ngày</p>
                </div>
                <div class="chart-summary">
                  <div class="chart-summary-item"><span>Tổng doanh thu</span><strong id="chart-total-revenue">0
                      đ</strong></div>
                  <div class="chart-summary-item"><span>Tổng đơn hàng</span><strong id="chart-total-orders">0</strong>
                  </div>
                </div>
              </div>
              <div class="analytics-heading-controls">
                <select id="revenue-time-select" class="revenue-time-select" aria-label="Chọn khoảng thời gian doanh thu">
                  <option value="1">1 ngày</option>
                  <option value="7" selected>7 ngày</option>
                  <option value="30">1 tháng</option>
                </select>
                <span class="realtime-badge" id="realtime-status" role="status">Đang kết nối</span>
              </div>
            </div>
            <svg class="revenue-chart" id="revenue-chart" viewBox="0 0 760 270" role="img"
              aria-labelledby="revenue-chart-title revenue-chart-description"></svg>
            <div class="chart-empty" id="revenue-empty" hidden>Chưa có đơn hàng trong 7 ngày gần nhất.</div>
            <p class="chart-live-note" id="chart-live-note">Biểu đồ tự cập nhật khi khách đặt hàng thành công hoặc trạng
              thái đơn thay đổi.</p>
          </article>
          <article class="analytics-card">
            <div class="analytics-heading">
              <div>
                <h2 class="analytics-title">Tỉ trọng doanh thu món ăn</h2>
                <p class="analytics-caption" id="donut-chart-caption">Phân bổ theo sản phẩm trên các đơn hàng 7 ngày</p>
              </div>
            </div>
            <div class="donut-content">
              <div class="donut-chart" id="sales-donut" role="img" aria-label="Tỉ trọng doanh thu sản phẩm">
                <div class="donut-center"><strong id="donut-total">0 đ</strong><span>doanh thu</span></div>
              </div>
              <ul class="donut-legend" id="donut-legend" aria-label="Doanh thu theo sản phẩm"></ul>
            </div>
            <div class="chart-empty" id="donut-empty" hidden>Chưa có đơn hàng có sản phẩm trong 7 ngày gần nhất.</div>
          </article>
        </section>

        <section id="shipper-earnings-settings" hidden aria-label="Cấu hình thu nhập tài xế" style="margin-bottom:16px; padding:16px 18px; border:1px solid #fed7aa; border-radius:14px; background:linear-gradient(135deg,#fffaf5,#fff);">
          <div style="display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap;">
            <div>
              <strong style="display:block; color:#172033; font-size:15px;">Thu nhập tài xế theo quãng đường</strong>
              <span style="display:block; margin-top:4px; color:#64748b; font-size:12px;">Mức áp dụng được chốt theo từng đơn khi giao thành công.</span>
            </div>
            <label style="display:flex; align-items:center; gap:8px; color:#334155; font-size:13px; font-weight:700;">
              <span>Đơn giá</span>
              <input id="shipper-rate-per-km" type="number" min="1" max="100000" step="100" inputmode="numeric" value="5000" <?= isAdmin() ? '' : 'disabled' ?> style="width:132px; height:40px; padding:0 10px; border:1px solid #fdba74; border-radius:9px; color:#9a3412; font:inherit;">
              <span>đ/km</span>
            </label>
            <span id="shipper-rate-save-status" role="status" style="min-width:120px; color:#64748b; font-size:12px;">Đang tải cấu hình...</span>
          </div>
          <div style="display:flex; gap:22px; flex-wrap:wrap; margin-top:14px; padding-top:12px; border-top:1px solid #ffedd5; font-size:12px; color:#64748b;">
            <span>Đơn đã chốt thu nhập: <strong id="shipper-earnings-completed-orders" style="color:#334155;">0</strong></span>
            <span>Tổng thu nhập đã ghi nhận: <strong id="shipper-earnings-total" style="color:#c2410c;">0 đ</strong></span>
          </div>
        </section>

        <section class="table-panel" aria-labelledby="table-title">
          <div class="panel-heading">
            <div>
              <h2 class="panel-title" id="table-title">Sản phẩm gần đây</h2>
              <p class="panel-subtitle" id="table-subtitle">Danh sách sản phẩm được cập nhật mới nhất</p>
            </div>
            <div class="panel-filters" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
              <div id="categories-view-toggle" hidden role="group" aria-label="Chế độ hiển thị danh mục" style="display:none;align-items:center;gap:8px;">
                <button type="button" class="banner-tab-btn primary-button" data-categories-view="table" style="height:38px;padding:0 14px;border-radius:10px;font-size:13px;font-weight:700;display:inline-flex;align-items:center;gap:6px;">
                  <?= ffIcon('list', 15) ?><span>Danh Sách</span>
                </button>
                <button type="button" class="banner-tab-btn secondary-button" data-categories-view="cards" style="height:38px;padding:0 14px;border-radius:10px;font-size:13px;font-weight:700;display:inline-flex;align-items:center;gap:6px;">
                  <?= ffIcon('image', 15) ?><span>Giao Diện Thẻ</span>
                </button>
              </div>
              <button type="button" class="secondary-button" id="toggle-bulk-discount-btn" hidden style="display:none;align-items:center;gap:6px;height:38px;padding:0 14px;border-radius:10px;font-size:12.5px;font-weight:700;">
                <?= ffIcon('sparkles', 14) ?><span>Giảm giá gốc hàng loạt</span>
              </button>
              <label class="sr-only" for="status-filter">Lọc theo trạng thái</label>
              <select class="filter-select" id="status-filter">
                <option value="">Tất cả trạng thái</option>
              </select>
            </div>
          </div>
          <div class="bulk-discount-panel" id="products-bulk-discount-bar" hidden data-default-scope="all">
            <div class="bulk-discount-info">
              <span class="bulk-discount-icon"><?= ffIcon('sparkles', 17) ?></span>
              <div>
                <strong>Thiết lập giảm giá gốc hàng loạt</strong>
                <span>Áp dụng giá gốc gạch ngang &amp; mức giảm % cho tất cả sản phẩm</span>
              </div>
            </div>
            <div class="bulk-discount-controls">
              <div class="bulk-preset-group" role="group" aria-label="Chọn nhanh % giảm">
                <button type="button" class="bulk-preset-pill" data-pct="10">-10%</button>
                <button type="button" class="bulk-preset-pill" data-pct="15">-15%</button>
                <button type="button" class="bulk-preset-pill is-active" data-pct="20">-20%</button>
                <button type="button" class="bulk-preset-pill" data-pct="25">-25%</button>
                <button type="button" class="bulk-preset-pill" data-pct="30">-30%</button>
              </div>
              <input type="number" class="bulk-pct-input" id="prod-bulk-pct" min="1" max="70" value="20" aria-label="Phần trăm giảm">
              <select class="bulk-select" id="prod-bulk-mode" aria-label="Cách tính giá">
                <option value="markup">Giữ giá bán, nâng giá gốc</option>
                <option value="discount">Giảm % từ giá gốc hiện tại</option>
              </select>
              <button type="button" class="bulk-apply-btn" id="prod-bulk-apply-btn">
                <?= ffIcon('check', 14) ?><span>Áp dụng tất cả</span>
              </button>
              <button type="button" class="bulk-clear-btn" id="prod-bulk-clear-btn">Gỡ giảm giá</button>
            </div>
          </div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr id="table-head"></tr>
              </thead>
              <tbody id="table-body"></tbody>
            </table>
          </div>
          <div class="bn-cards-grid" id="categories-cards-grid" hidden style="padding:16px 20px;"></div>
          <div class="table-footer">
            <span class="result-count" id="result-count" aria-live="polite"></span>
            <nav class="pagination" id="pagination" aria-label="Phân trang"></nav>
          </div>
        </section>
        <section class="table-panel detail-page-section" id="detail-page-section" aria-label="Chi tiết bản ghi" hidden>
          <div id="detail-page-body" style="padding:20px 24px;"></div>
        </section>
        <section class="chat-inbox" id="chat-inbox" aria-label="Hộp thư tin nhắn khách hàng" hidden>
          <aside class="chat-inbox-panel" aria-label="Danh sách hội thoại khách hàng">
            <div class="chat-inbox-heading">
              <div class="chat-heading-top-row">
                <div class="chat-heading-brand">
                  <span class="chat-badge-icon" style="color:#ea580c;"><?= ffIcon('message', 18) ?></span>
                  <div>
                    <h2>Hộp Thư Khách Hàng</h2>
                    <p>Chat Trực Tiếp Với Khách Hàng</p>
                  </div>
                </div>
                <button type="button" class="chat-refresh-icon-btn" id="btn-refresh-conversations" title="Tải lại danh sách tin nhắn">
                  <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21.5 2v6h-6M2.5 22v-6h6M2 11.5a10 10 0 0 1 18.8-4.3M22 12.5a10 10 0 0 1-18.8 4.2"/></svg>
                </button>
                <button type="button" class="chat-refresh-icon-btn" id="btn-clear-all-conversations" title="Xóa toàn bộ lịch sử tin nhắn" style="color: #ef4444; margin-left: 4px;">
                  <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                </button>
              </div>

              <div class="chat-direct-banner" style="padding: 10px 12px; border-radius: 12px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; font-size: 12.5px; line-height: 1.45; margin-bottom: 12px;">
                <strong style="display:inline-flex;align-items:center;gap:6px;"><?= ffIcon('headset', 15) ?> Chat trực tiếp với khách hàng</strong><br>
                Mọi tin nhắn của khách được gửi thẳng vào đây để Admin phản hồi trực tiếp.
              </div>

              <!-- Tìm kiếm hội thoại -->
              <div class="chat-search-box">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                <input type="text" id="chat-conv-search-input" placeholder="Tìm tên khách, SĐT, tin nhắn..." autocomplete="off">
              </div>
            </div>
            <div class="chat-conversation-list" id="chat-conversation-list" aria-live="polite"></div>
          </aside>

          <section class="chat-inbox-panel chat-thread" aria-label="Nội dung cuộc trò chuyện">
            <header class="chat-thread-heading">
              <div class="chat-customer-profile">
                <div class="chat-customer-avatar" id="chat-customer-avatar"><?= ffIcon('user', 18) ?></div>
                <div class="chat-customer-info">
                  <div class="chat-customer-name-row">
                    <h2 id="chat-thread-title">Chọn một khách hàng</h2>
                    <span class="chat-customer-type-badge" id="chat-customer-type-badge">Khách hàng</span>
                  </div>
                  <p id="chat-customer-meta">Chọn một hội thoại ở danh sách bên trái để bắt đầu chat</p>
                </div>
              </div>
              <div class="chat-thread-actions">
                <span class="chat-assistant-status-pill direct" id="chat-assistant-status"><?= ffIcon('headset', 14) ?> Chat trực tiếp</span>
                <button type="button" class="ai-action-btn btn-sm" id="btn-delete-conv"
                  title="Xóa cuộc trò chuyện này" style="display: none; background: #fee2e2; color: #b91c1c; border-color: #fca5a5; margin-left: 6px;">
                  <?= ffIcon('trash', 14) ?> Xóa hội thoại
                </button>
              </div>
            </header>

            <div class="admin-chat-messages" id="admin-chat-messages" aria-live="polite"></div>

            <!-- Quick Reply & Product Card Toolbar for Admin -->
            <div class="admin-chat-ai-bar" id="admin-chat-ai-bar">
              <div class="ai-bar-header">
                <div class="ai-bar-title">
                  <span><?= ffIcon('message', 15) ?></span>
                  <strong>Công Cụ Phản Hồi Nhanh</strong>
                </div>
                <div class="ai-bar-controls">
                  <button type="button" class="ai-action-btn" id="btn-ai-open-picker"
                    title="Mở Kho Món Ăn FASTFOOD để chọn món và 1-click gửi thẻ vào cuộc trò chuyện">
                    <?= ffIcon('utensils', 15) ?> Kho Món Ăn (1-Click Gửi)
                  </button>
                </div>
              </div>
              <div class="ai-quick-chips" id="ai-quick-chips">
                <span class="quick-chip-label">Mẫu nhanh:</span>
                <button type="button" class="ai-chip"
                  data-text="Dạ chào bạn, FASTFOOD đã nhận được yêu cầu và đang xử lý ngay cho bạn đây ạ!"><?= ffIcon('bolt', 13) ?> Chào &amp; Nhận đơn</button>
                <button type="button" class="ai-chip"
                  data-text="Đơn hàng của bạn đang được quán chuẩn bị nóng hổi và sắp bàn giao cho tài xế rồi bạn nhé!"><?= ffIcon('flame', 13) ?> Quán đang làm món</button>
                <button type="button" class="ai-chip"
                  data-text="Tài xế FASTFOOD đang trên đường giao đến bạn, bạn chú ý điện thoại trong 5-10 phút tới nhé!"><?= ffIcon('truck', 13) ?> Đang giao hàng</button>
                <button type="button" class="ai-chip"
                  data-text="Dạ quán hoạt động từ 06:00 đến 23:30 tại 16 Hoàng Diệu, Buôn Ma Thuột. Bạn cần đặt món nào ạ?"><?= ffIcon('home', 13) ?> Giờ mở cửa &amp; Địa chỉ</button>
                <button type="button" class="ai-chip"
                  data-text="FASTFOOD chân thành xin lỗi bạn vì sự bất tiện này. Quán xin gửi tặng bạn mã giảm giá FASTFOOD20 cho đơn hàng tiếp theo ạ!"><?= ffIcon('gift', 13) ?> Xin lỗi &amp; Tặng mã</button>
              </div>
            </div>

            <!-- Upload Preview Strip (Initially Hidden) -->
            <div class="admin-chat-upload-preview" id="admin-chat-upload-preview" style="display: none;">
              <div class="admin-preview-thumb-wrap">
                <img id="admin-preview-thumb" src="" alt="Xem trước ảnh" />
                <button type="button" class="admin-btn-remove-preview" id="admin-btn-remove-preview" title="Hủy ảnh">&times;</button>
              </div>
              <div class="admin-preview-meta">
                <span class="admin-preview-filename" id="admin-preview-filename"></span>
                <span class="admin-preview-filesize" id="admin-preview-filesize"></span>
              </div>
            </div>

            <form class="admin-chat-form" id="admin-chat-form">
              <div class="admin-chat-tools-cluster">
                <button type="button" class="btn-picker-trigger" id="btn-open-product-picker" title="Mở Kho Món Ăn FASTFOOD tra cứu & 1-click gửi thẻ">
                  <?= ffIcon('utensils', 15) ?><span>Kho Món Ăn</span>
                </button>
                <input type="file" id="admin-chat-file-input" accept="image/jpeg,image/png,image/webp" style="display: none;">
                <button type="button" class="btn-attach-trigger" id="admin-chat-attach-btn" title="Gửi hình ảnh (JPG, PNG, WEBP tối đa 5MB)">
                  <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/>
                    <circle cx="12" cy="13" r="4"/>
                  </svg>
                </button>
              </div>
              <div class="admin-chat-input-wrapper">
                <input type="text" name="message" id="admin-chat-input-field" maxlength="1000" placeholder="Nhập tin nhắn phản hồi cho khách hàng..." autocomplete="off">
                <button type="submit" id="admin-chat-submit-btn" title="Gửi tin nhắn (Enter)">
                  <span>Gửi</span>
                  <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.3"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                </button>
              </div>
            </form>
            <p id="admin-chat-feedback" role="status"></p>

            <!-- Kho Món Ăn FASTFOOD (Product Picker Drawer) -->
            <aside class="admin-product-picker-drawer" id="admin-product-picker-drawer" hidden aria-label="Kho Món Ăn FASTFOOD">
              <div class="picker-drawer-header">
                <div class="picker-header-title">
                  <span class="picker-header-icon" style="color:#ea580c;"><?= ffIcon('utensils', 18) ?></span>
                  <div>
                    <h3>Kho Món Ăn FASTFOOD</h3>
                    <p>Tra cứu nhanh &amp; 1-click gửi thẻ món vào chat</p>
                  </div>
                </div>
                <div class="picker-header-actions">
                  <button type="button" class="picker-icon-btn" id="picker-btn-refresh" title="Làm mới danh sách món">
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21.5 2v6h-6M2.5 22v-6h6M2 11.5a10 10 0 0 1 18.8-4.3M22 12.5a10 10 0 0 1-18.8 4.2"/></svg>
                  </button>
                  <button type="button" class="picker-icon-btn picker-close-btn" id="picker-btn-close" title="Đóng kho món ăn (Esc)">✕</button>
                </div>
              </div>

              <div class="picker-drawer-controls">
                <div class="picker-search-box">
                  <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                  <input type="text" id="picker-search-input" placeholder="Tìm tên món, mã món, danh mục..." autocomplete="off">
                  <button type="button" id="picker-search-clear" class="picker-clear-btn" hidden title="Xóa tìm kiếm">✕</button>
                </div>

                <div class="picker-status-tabs" role="tablist">
                  <button type="button" class="picker-tab active" data-status="all">Tất cả (<span id="picker-cnt-all">0</span>)</button>
                  <button type="button" class="picker-tab tab-available" data-status="in_stock">Còn hàng (<span id="picker-cnt-available">0</span>)</button>
                  <button type="button" class="picker-tab tab-out" data-status="out_of_stock">Tạm hết (<span id="picker-cnt-out">0</span>)</button>
                  <button type="button" class="picker-tab tab-disabled" data-status="unavailable_today">Hôm nay không bán (<span id="picker-cnt-disabled">0</span>)</button>
                </div>

                <div class="picker-category-filter">
                  <label for="picker-cat-select">Danh mục:</label>
                  <select id="picker-cat-select" class="picker-select">
                    <option value="all">-- Tất cả danh mục món --</option>
                  </select>
                </div>
              </div>

              <div class="picker-product-list" id="picker-product-list" aria-live="polite">
                <!-- Render động danh sách món ăn qua JavaScript -->
              </div>

              <div class="picker-drawer-footer">
                <span id="picker-status-summary">Hiển thị 0 món ăn</span>
                <span class="picker-guide-text" style="display:inline-flex;align-items:center;gap:4px;"><?= ffIcon('bolt', 13) ?> Nhấp <strong>"Gửi vào chat"</strong> để gửi ngay thẻ món cho khách</span>
              </div>
            </aside>
          </section>
        </section>
        <!-- Section Trợ lý AI Chatbot Quản trị dành cho Admin -->
        <section class="ai-bot-panel" id="ai-bot-section" aria-label="Trợ lý AI Chatbot Quản trị" hidden>
          <div class="ai-bot-container">
            <header class="ai-bot-header">
              <div class="ai-bot-header-left">
                <div class="ai-avatar-wrap">
                  <span class="ai-avatar-icon" style="color:#fff;"><?= ffIcon('headset', 20) ?></span>
                  <span class="ai-status-indicator online"></span>
                </div>
                <div>
                  <h2>FASTFOOD AI Co-pilot (Trợ Lý Quản Trị)</h2>
                  <p>Trợ lý AI chuyên biệt cho Admin • Tư vấn kinh doanh, chính sách vận hành &amp; CSKH 24/7</p>
                </div>
              </div>
              <div class="ai-bot-header-right">
                <button type="button" class="ai-clear-btn" id="btn-clear-ai-history" title="Làm mới cuộc trò chuyện">
                  <?= ffIcon('refresh', 14) ?><span>Đoạn chat mới</span>
                </button>
              </div>
            </header>

            <div class="ai-bot-chat-window" id="ai-bot-messages" aria-live="polite">
              <!-- Tin nhắn mở đầu của AI -->
              <article class="ai-chat-bubble assistant">
                <div class="bubble-header">
                  <span class="bubble-avatar" style="color:#ea580c;"><?= ffIcon('headset', 15) ?></span>
                  <strong>Trợ lý AI FASTFOOD</strong>
                  <span class="bubble-time">Sẵn sàng</span>
                </div>
                <div class="bubble-body">
                  <p>Xin chào <strong>Quản trị viên</strong>! Tôi là <strong>FASTFOOD AI Co-pilot</strong>, trợ lý ảo
                    thông minh đồng hành cùng bạn trong việc quản lý và phát triển nền tảng đặt đồ ăn.</p>
                  <p>Bạn có thể hỏi tôi bất kỳ nghiệp vụ nào:</p>
                  <ul>
                    <li><span style="display:inline-flex;align-items:center;gap:5px;color:#ea580c;vertical-align:middle;"><?= ffIcon('chart', 14) ?></span> <strong>Doanh thu &amp; Vận hành:</strong> Phân tích giờ cao điểm, xu hướng đặt món của các
                      quán Buôn Ma Thuột.</li>
                    <li><span style="display:inline-flex;align-items:center;gap:5px;color:#2563eb;vertical-align:middle;"><?= ffIcon('clipboard', 14) ?></span> <strong>Chính sách hệ thống:</strong> Quy tắc tăng 3% phí ship khi hủy đơn, điều kiện áp dụng
                      mã giảm giá.</li>
                    <li><span style="display:inline-flex;align-items:center;gap:5px;color:#7c3aed;vertical-align:middle;"><?= ffIcon('edit', 14) ?></span> <strong>Soạn thảo nội dung:</strong> Viết tin nhắn CSKH, kịch bản giải quyết khiếu nại, thông
                      báo ưu đãi.</li>
                    <li><span style="display:inline-flex;align-items:center;gap:5px;color:#059669;vertical-align:middle;"><?= ffIcon('utensils', 14) ?></span> <strong>Thực đơn &amp; Quán ăn:</strong> Quản lý danh sách 260 món ăn, giá tiền và tùy chọn
                      topping.</li>
                  </ul>
                </div>
                <div class="ai-prompt-suggestions" id="ai-starter-prompts">
                  <button type="button" class="prompt-chip"
                    data-prompt="Phân tích tình hình doanh thu và các giờ cao điểm đặt món"><?= ffIcon('trending', 13) ?><span>Phân tích doanh thu &amp; Giờ cao điểm</span></button>
                  <button type="button" class="prompt-chip"
                    data-prompt="Chính sách phí giao hàng và quy tắc tăng 3% khi khách hủy đơn như thế nào?"><?= ffIcon('clipboard', 13) ?><span>Chính sách phí ship &amp; Hủy đơn</span></button>
                  <button type="button" class="prompt-chip"
                    data-prompt="Soạn mẫu thông báo khuyến mãi giảm giá 50K cuối tuần cho khách"><?= ffIcon('edit', 13) ?><span>Soạn tin nhắn khuyến mãi cuối tuần</span></button>
                  <button type="button" class="prompt-chip"
                    data-prompt="Hướng dẫn quy trình chuẩn xử lý khi khách hàng đánh giá 1 sao vì đồ ăn giao trễ"><?= ffIcon('shield', 13) ?><span>Cách xử lý khiếu nại khách hàng 1 sao</span></button>
                </div>
              </article>
            </div>

            <form class="ai-bot-input-form" id="ai-bot-form">
              <input type="text" id="ai-bot-input"
                placeholder="Hỏi Trợ lý AI bất kỳ điều gì về quản trị, đơn hàng, chính sách..." autocomplete="off"
                required>
              <button type="submit" id="ai-bot-send-btn">
                <svg class="ai-send-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                  aria-hidden="true">
                  <path d="m22 2-7 20-4-9-9-4Z" />
                  <path d="M22 2 11 13" />
                </svg>
                <span>Gửi câu hỏi</span>
              </button>
            </form>
          </div>
        </section>
        <section class="reviews-panel" id="reviews-section" aria-label="Đánh giá khách hàng" hidden>
          <header class="reviews-panel-heading">
            <div>
              <h2>Nhận xét &amp; đánh giá khách hàng</h2>
              <p>Đánh giá chi tiết từng món ăn và đánh giá sau khi hoàn thành đơn hàng</p>
            </div>
            <div class="reviews-controls">
              <select class="filter-select reviews-filter-select" id="reviews-filter" aria-label="Lọc đánh giá">
                <option value="all">Tất cả đánh giá</option>
                <option value="product">Đánh giá món ăn</option>
                <option value="restaurant">Đơn hàng / Quán ăn</option>
                <option value="driver">Tài xế</option>
                <option value="5">5 sao ★★★★★</option>
                <option value="4">4 sao ★★★★☆</option>
                <option value="3">3 sao ★★★☆☆</option>
                <option value="2">2 sao ★★☆☆☆</option>
                <option value="1">1 sao ★☆☆☆☆</option>
              </select>
              <div class="reviews-view-toggle" role="group" aria-label="Chế độ hiển thị đánh giá">
                <button type="button" class="reviews-view-btn active" data-reviews-view="list">
                  <?= ffIcon('list', 14) ?><span>Danh sách</span>
                </button>
                <button type="button" class="reviews-view-btn" data-reviews-view="grid">
                  <?= ffIcon('image', 14) ?><span>Thẻ</span>
                </button>
              </div>
              <span class="reviews-count" id="reviews-count">0 đánh giá</span>
            </div>
          </header>
          <div class="reviews-filter-toolbar" id="reviews-filter-toolbar">
            <div class="reviews-filter-field is-search">
              <label for="reviews-search-input">Tìm kiếm đánh giá</label>
              <input type="text" id="reviews-search-input" class="bs-input" placeholder="Tìm tên khách hàng, tên món, mã đơn, nội dung nhận xét...">
            </div>
            <div class="reviews-filter-field">
              <label for="reviews-time-preset">Thời gian</label>
              <select id="reviews-time-preset" class="bs-input">
                <option value="all">Tất cả thời gian</option>
                <option value="today">Hôm nay</option>
                <option value="7d">7 ngày qua</option>
                <option value="30d">30 ngày qua</option>
                <option value="this_month">Tháng này</option>
                <option value="custom">Tùy chọn ngày</option>
              </select>
            </div>
            <div class="reviews-date-range-group">
              <div class="reviews-filter-field">
                <label for="reviews-date-from">Từ ngày</label>
                <div class="reviews-date-box">
                  <input type="text" id="reviews-date-from" class="bs-input" placeholder="dd/mm/yyyy" maxlength="10" inputmode="numeric" autocomplete="off">
                  <button type="button" class="reviews-date-picker-btn" id="reviews-date-from-btn" aria-label="Chọn từ ngày" title="Chọn ngày">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                  </button>
                  <input type="date" id="reviews-date-from-native" class="reviews-date-native" tabindex="-1" aria-hidden="true">
                </div>
              </div>
              <span class="reviews-date-arrow" aria-hidden="true" title="Đến ngày">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
              </span>
              <div class="reviews-filter-field">
                <label for="reviews-date-to">Đến ngày</label>
                <div class="reviews-date-box">
                  <input type="text" id="reviews-date-to" class="bs-input" placeholder="dd/mm/yyyy" maxlength="10" inputmode="numeric" autocomplete="off">
                  <button type="button" class="reviews-date-picker-btn" id="reviews-date-to-btn" aria-label="Chọn đến ngày" title="Chọn ngày">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                  </button>
                  <input type="date" id="reviews-date-to-native" class="reviews-date-native" tabindex="-1" aria-hidden="true">
                </div>
              </div>
            </div>
            <div class="reviews-filter-actions">
              <button type="button" id="btn-reset-reviews-filter" class="secondary-button" style="height:38px; padding:0 14px; font-weight:600;">
                ↺ Đặt lại
              </button>
            </div>
          </div>
          <div class="reviews-list view-list" id="reviews-list" aria-live="polite">
            <p class="reviews-empty">Đang tải đánh giá...</p>
          </div>
        </section>

        <!-- BEST SELLER & FLASH DEAL CONFIGURATION SECTION -->
        <section class="bestseller-section" id="bestseller-section" hidden>
          <div class="bs-header">
            <div>
              <h2 class="bs-header-title">
                <span class="bs-header-icon"><?= ffIcon('flame', 20) ?></span>
                <span>Cài Đặt Best Seller Theo Doanh Số Tháng</span>
              </h2>
              <p class="bs-header-desc">Danh sách Best Seller được xếp tự động theo số lượng món đã bán trong 30 ngày gần nhất. Bạn có thể chỉnh nội dung hiển thị và ưu đãi cho Top 5.</p>
            </div>
            <span id="bs-autosave-status" role="status" aria-live="polite" style="font-size:12px;color:#64748b;font-weight:600;"></span>
          </div>

          <div class="bs-top-grid">
            <!-- Cột trái: Thông tin tiêu đề & Đồng hồ -->
            <div class="bs-panel-card">
              <h3 class="bs-panel-title"><span class="bs-step-num">1</span> Cấu hình tiêu đề &amp; Thời gian</h3>

              <div class="bs-field">
                <label class="bs-label" for="bs-cfg-title">Tiêu đề mục (Title)</label>
                <input type="text" id="bs-cfg-title" class="bs-input" value="<?= escapeHtml($bsConfig['title'] ?? 'Món Ăn Bán Chạy Nhất (Best Sellers)') ?>">
              </div>

              <div class="bs-field">
                <label class="bs-label" for="bs-cfg-subtitle">Mô tả phụ</label>
                <input type="text" id="bs-cfg-subtitle" class="bs-input" value="<?= escapeHtml($bsConfig['subtitle'] ?? 'Được khách hàng đặt nhiều nhất trong 30 ngày gần đây') ?>">
              </div>

              <div class="bs-field">
                <label class="bs-label" for="bs-cfg-badge">Nhãn huy hiệu (Badge Tag)</label>
                <input type="text" id="bs-cfg-badge" class="bs-input" value="<?= escapeHtml($bsConfig['badge'] ?? 'GIỜ VÀNG BEST SELLER') ?>" placeholder="Ví dụ: GIỜ VÀNG BEST SELLER">
              </div>

              <div class="bs-field">
                <label class="bs-toggle-row" for="bs-cfg-timer-enabled">
                  <div>
                    <span class="bs-toggle-label">Bật đồng hồ đếm ngược Best Seller</span>
                    <span class="bs-toggle-sub">Hiển thị đồng hồ đếm ngược ở khu vực Best Seller</span>
                  </div>
                  <span class="bs-switch">
                    <input type="checkbox" id="bs-cfg-timer-enabled" <?= !empty($bsConfig['timer_enabled']) ? 'checked' : '' ?>>
                    <span class="bs-switch-slider"></span>
                  </span>
                </label>
              </div>

              <div class="bs-field" id="bs-endtime-group" style="<?= empty($bsConfig['timer_enabled']) ? 'display:none;' : '' ?>">
                <label class="bs-label" for="bs-cfg-enddate">Thời điểm kết thúc đếm ngược</label>
                <?php 
                  $endTimestamp = !empty($bsConfig['end_time']) ? strtotime($bsConfig['end_time']) : strtotime('+2 days 23:59:59');
                  if (!$endTimestamp) $endTimestamp = strtotime('+2 days 23:59:59');
                  $rawEnd = date('Y-m-d\TH:i', $endTimestamp);
                  $rawEndDate = date('Y-m-d', $endTimestamp);
                  $rawEndTime = date('H:i', $endTimestamp);
                ?>
                <input type="hidden" id="bs-cfg-endtime" value="<?= escapeHtml($rawEnd) ?>">
                <div class="bs-datetime-split">
                  <input type="date" id="bs-cfg-enddate" class="bs-input" value="<?= escapeHtml($rawEndDate) ?>" aria-label="Ngày kết thúc">
                  <input type="time" id="bs-cfg-endtime-part" class="bs-input" value="<?= escapeHtml($rawEndTime) ?>" aria-label="Giờ kết thúc">
                </div>

                <div class="bs-preset-row">
                  <button type="button" class="bs-preset-btn" data-hours="6">+6 Tiếng</button>
                  <button type="button" class="bs-preset-btn" data-hours="12">+12 Tiếng</button>
                  <button type="button" class="bs-preset-btn" data-hours="24">+24 Tiếng</button>
                  <button type="button" class="bs-preset-btn" data-hours="72">+3 Ngày</button>
                  <button type="button" class="bs-preset-btn" data-hours="168">+7 Ngày</button>
                </div>
              </div>
            </div>

            <!-- Cột phải: Xem trước giao diện (Live Preview) -->
            <div class="bs-preview-wrap">
              <h3 class="bs-panel-title" style="color:#c2410c;"><span class="bs-step-num">2</span> Xem trước hiển thị trên Trang Chủ</h3>

              <div class="bs-preview-board">
                <div class="bs-preview-top">
                  <div style="min-width:0; flex:1;">
                    <div class="bs-preview-title-row">
                      <strong class="bs-preview-title" id="preview-bs-title"><?= escapeHtml($bsConfig['title'] ?? 'Món Ăn Bán Chạy Nhất (Best Sellers)') ?></strong>
                      <span class="bs-preview-badge" id="preview-bs-badge" style="<?= empty($bsConfig['badge']) ? 'display:none;' : '' ?>">
                        <?= escapeHtml($bsConfig['badge'] ?? 'GIỜ VÀNG BEST SELLER') ?>
                      </span>
                    </div>
                    <small class="bs-preview-subtitle" id="preview-bs-subtitle"><?= escapeHtml($bsConfig['subtitle'] ?? 'Được khách hàng đặt nhiều nhất trong 30 ngày gần đây') ?></small>
                  </div>

                  <div class="bs-preview-timer" id="preview-bs-timer" style="<?= empty($bsConfig['timer_enabled']) ? 'display:none;' : '' ?>">
                    <span style="display:inline-flex;align-items:center;gap:4px;"><?= ffIcon('clock', 13) ?> Kết thúc:</span>
                    <span class="bs-preview-digit" id="preview-bs-days">00</span>
                    <span style="font-size:11px;font-weight:700;opacity:0.95;margin-right:2px;">ngày</span>
                    <span class="bs-preview-digit" id="preview-bs-hours">00</span> :
                    <span class="bs-preview-digit" id="preview-bs-minutes">00</span> :
                    <span class="bs-preview-digit" id="preview-bs-seconds">00</span>
                  </div>
                </div>

                <div class="bs-preview-products" id="preview-bs-products"></div>

                <div class="bs-preview-footer">
                  <span>Top món bán chạy tự động trong 30 ngày gần nhất</span>
                  <span class="bs-preview-count-pill">Đã chọn <b id="preview-selected-count"><?= count($bsConfig['product_ids'] ?? [1,2,3,5]) ?></b> món</span>
                </div>
              </div>
            </div>
          </div>

          <!-- THIẾT LẬP GIẢM GIÁ GỐC CHO CÁC MÓN ƯU ĐÃI -->
          <div class="bulk-discount-panel" id="bs-bulk-discount-bar" data-default-scope="bestseller">
            <div class="bulk-discount-info">
              <span class="bulk-discount-icon"><?= ffIcon('flame', 17) ?></span>
              <div>
                <strong>Ưu đãi cho Top 5 Best Seller tháng này</strong>
                <span>Best Seller được tính tự động từ đơn hàng trong 30 ngày gần nhất</span>
              </div>
            </div>
            <div class="bulk-discount-controls">
              <div class="bulk-preset-group" role="group" aria-label="Chọn nhanh % giảm">
                <button type="button" class="bulk-preset-pill" data-pct="15">-15%</button>
                <button type="button" class="bulk-preset-pill is-active" data-pct="20">-20%</button>
                <button type="button" class="bulk-preset-pill" data-pct="25">-25%</button>
                <button type="button" class="bulk-preset-pill" data-pct="30">-30%</button>
              </div>
              <input type="number" class="bulk-pct-input" id="bs-bulk-pct" min="1" max="70" value="20" aria-label="Phần trăm giảm">
              <select class="bulk-select" id="bs-bulk-scope" aria-label="Phạm vi áp dụng">
                <option value="bestseller">Top 5 Best Seller tháng này</option>
                <option value="all">Toàn bộ sản phẩm</option>
              </select>
              <select class="bulk-select" id="bs-bulk-mode" aria-label="Cách tính giá">
                <option value="markup">Giữ giá bán, nâng giá gốc</option>
                <option value="discount">Giảm % từ giá gốc hiện tại</option>
              </select>
              <button type="button" class="bulk-apply-btn" id="bs-bulk-apply-btn">
                <?= ffIcon('check', 14) ?><span>Áp dụng ưu đãi</span>
              </button>
              <button type="button" class="bulk-clear-btn" id="bs-bulk-clear-btn">Gỡ giảm giá</button>
            </div>
          </div>

          <!-- PHẦN 3: BẢNG CHỌN MÓN ĂN LÀM BEST SELLER -->
          <div>
            <div class="bs-picker-head">
              <div>
                <h3 class="bs-panel-title" style="margin-bottom:4px;"><span class="bs-step-num">3</span> Top 5 món bán chạy trong 30 ngày</h3>
                <p style="font-size:12.5px; color:#64748b; margin:0;">Danh sách tự động lấy từ lượt bán thực tế; không thể thay bằng món chưa bán chạy.</p>
              </div>
              <div class="bs-picker-controls">
                <div class="bs-search-box">
                  <span class="bs-search-icon" style="color:#64748b;display:inline-flex;align-items:center;"><?= ffIcon('search', 14) ?></span>
                  <input type="text" id="bs-search-product" placeholder="Tìm tên món ăn...">
                </div>
                <div class="bs-filter-tabs" role="group" aria-label="Lọc món ăn">
                  <button type="button" class="bs-filter-tab is-active" data-bs-filter="all">Tất cả</button>
                  <button type="button" class="bs-filter-tab" data-bs-filter="selected">Đã chọn (<span id="bs-filter-selected-count"><?= count($bsConfig['product_ids'] ?? [1,2,3,5]) ?></span>)</button>
                </div>
              </div>
            </div>

            <div class="bs-product-scroll">
              <div id="bs-product-grid" class="bs-product-grid">
                <?php 
                  $selectedIds = array_map('intval', $bsConfig['product_ids'] ?? [1, 2, 3, 5]);
                  foreach ($productsRaw as $p): 
                    $pId = (int)$p['id'];
                    $monthlyStats = $monthlySalesById[$pId] ?? null;
                    $pImg = getFoodImageUrl($p['image'] ?? ($p['image_url'] ?? ''));
                    $pBase = (int)$p['price'];
                    $pDisc = (int)($p['discount_price'] ?? 0);
                    $pHasDisc = ($pDisc > 0 && $pDisc < $pBase);
                    $pSell = $pHasDisc ? $pDisc : $pBase;
                    $pDiscPct = $pHasDisc ? (int)round((($pBase - $pDisc) / $pBase) * 100) : 0;
                    $isChecked = in_array($pId, $selectedIds);
                ?>
                  <label class="bs-prod-card<?= $isChecked ? ' is-selected' : '' ?>" data-id="<?= $pId ?>" data-name="<?= escapeHtml(mb_strtolower($p['name'])) ?>" data-title="<?= escapeHtml($p['name']) ?>" data-price="<?= escapeHtml(formatVND($pSell)) ?>" data-old-price="<?= $pHasDisc ? escapeHtml(formatVND($pBase)) : '' ?>" data-discount-pct="<?= $pDiscPct ?>" data-img="<?= escapeHtml($pImg) ?>">
                    <input type="checkbox" class="bs-prod-checkbox" value="<?= $pId ?>" <?= $isChecked ? 'checked' : '' ?> disabled>
                    <img class="bs-prod-thumb" src="<?= escapeHtml($pImg) ?>" alt="<?= escapeHtml($p['name']) ?>" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=160&auto=format&fit=crop&q=80';">
                    <div class="bs-prod-info">
                      <strong class="bs-prod-name" title="<?= escapeHtml($p['name']) ?>"><?= escapeHtml($p['name']) ?></strong>
                      <?php if ($monthlyStats): ?><small style="font-size:11px;color:#059669;font-weight:700;">Top <?= $monthlyStats['rank'] ?> tháng • Đã bán <?= number_format($monthlyStats['quantity']) ?></small><?php endif; ?>
                      <span class="bs-prod-price"><?= formatVND($pSell) ?><?php if ($pHasDisc): ?> <del style="color:#94a3b8;font-weight:500;font-size:11px;"><?= formatVND($pBase) ?></del> <span class="cell-discount-badge">-<?= $pDiscPct ?>%</span><?php endif; ?></span>
                    </div>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
        </section>

        <section class="bestseller-section" id="flash-sale-section" hidden>
          <div class="bs-header">
            <div>
              <h2 class="bs-header-title"><span class="bs-header-icon"><?= ffIcon('bolt', 20) ?></span><span>Quản Lý Flash Sale</span></h2>
              <p class="bs-header-desc">Chọn tối đa 5 món và đặt giảm giá; mục Flash Sale trên Trang Chủ sẽ hiển thị theo giao diện Best Seller.</p>
            </div>
            <span id="flash-autosave-status" role="status" aria-live="polite" style="font-size:12px;color:#64748b;font-weight:600;"></span>
          </div>

          <?php
            $fsTimerEnabled = !isset($flashSaleConfig['timer_enabled']) || !empty($flashSaleConfig['timer_enabled']);
            $fsAutoRotate   = !isset($flashSaleConfig['auto_rotate']) || !empty($flashSaleConfig['auto_rotate']);
            $fsCycleMins    = max(1, (int)($flashSaleConfig['cycle_minutes'] ?? 120));
            $fsDiscPct      = max(5, min(70, (int)($flashSaleConfig['discount_percent'] ?? 20)));
            $fsDiscMode     = (($flashSaleConfig['discount_mode'] ?? 'discount') === 'markup') ? 'markup' : 'discount';
            $fsEndTs        = !empty($flashSaleConfig['end_time']) ? strtotime((string)$flashSaleConfig['end_time']) : false;
            if (!$fsEndTs || $fsEndTs <= time()) {
                $fsEndTs = time() + ($fsCycleMins * 60);
            }
            $fsRawEndFull = date('Y-m-d H:i:s', $fsEndTs);
            $fsRawEndDate = date('Y-m-d', $fsEndTs);
            $fsRawEndTime = date('H:i', $fsEndTs);
          ?>
          <div class="bs-top-grid" style="grid-template-columns:1fr 1fr; align-items:start;">
            <div class="bs-panel-card">
              <h3 class="bs-panel-title"><span class="bs-step-num">1</span> Nội dung &amp; Thời gian Flash Sale</h3>
              <div class="bs-field">
                <label class="bs-label" for="flash-cfg-title">Tiêu đề mục</label>
                <input type="text" id="flash-cfg-title" class="bs-input" value="<?= escapeHtml($flashSaleConfig['title'] ?? 'Flash Sale - Món ngon giá tốt') ?>">
              </div>
              <div class="bs-field">
                <label class="bs-label" for="flash-cfg-subtitle">Mô tả</label>
                <input type="text" id="flash-cfg-subtitle" class="bs-input" value="<?= escapeHtml($flashSaleConfig['subtitle'] ?? 'Ưu đãi hấp dẫn cho các món ăn đang giảm giá') ?>">
              </div>
              <div class="bs-field">
                <label class="bs-label" for="flash-cfg-badge">Nhãn huy hiệu</label>
                <input type="text" id="flash-cfg-badge" class="bs-input" value="<?= escapeHtml($flashSaleConfig['badge'] ?? 'FLASH SALE') ?>">
              </div>

              <div class="bs-field">
                <label class="bs-toggle-row" for="flash-cfg-timer-enabled">
                  <div>
                    <span class="bs-toggle-label">Bật đồng hồ đếm ngược Flash Sale</span>
                    <span class="bs-toggle-sub">Hiển thị bộ đếm thời gian kết thúc ngoài Trang Chủ</span>
                  </div>
                  <span class="bs-switch">
                    <input type="checkbox" id="flash-cfg-timer-enabled" <?= $fsTimerEnabled ? 'checked' : '' ?>>
                    <span class="bs-switch-slider"></span>
                  </span>
                </label>
              </div>

              <div class="bs-field" id="flash-endtime-group" style="<?= $fsTimerEnabled ? '' : 'display:none;' ?>">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
                  <label class="bs-label" for="flash-cfg-enddate" style="margin:0;">Thời điểm kết thúc đợt hiện tại</label>
                  <span id="flash-admin-live-countdown" style="display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:999px;background:#fff7ed;border:1px solid #fed7aa;color:#c2410c;font-size:12px;font-weight:800;">Đang tính...</span>
                </div>
                <input type="hidden" id="flash-cfg-endtime" value="<?= escapeHtml($fsRawEndFull) ?>">
                <div class="bs-datetime-split">
                  <input type="date" id="flash-cfg-enddate" class="bs-input" value="<?= escapeHtml($fsRawEndDate) ?>" aria-label="Ngày kết thúc Flash Sale">
                  <input type="time" id="flash-cfg-endtime-part" class="bs-input" value="<?= escapeHtml($fsRawEndTime) ?>" step="60" aria-label="Giờ kết thúc Flash Sale">
                </div>
                <div class="bs-preset-row">
                  <button type="button" class="bs-preset-btn fs-preset-btn" data-minutes="1">+1 Phút (Test)</button>
                  <button type="button" class="bs-preset-btn fs-preset-btn" data-minutes="30">+30 Phút</button>
                  <button type="button" class="bs-preset-btn fs-preset-btn" data-minutes="120">+2 Tiếng</button>
                  <button type="button" class="bs-preset-btn fs-preset-btn" data-minutes="360">+6 Tiếng</button>
                  <button type="button" class="bs-preset-btn fs-preset-btn" data-minutes="720">+12 Tiếng</button>
                  <button type="button" class="bs-preset-btn fs-preset-btn" data-minutes="1440">+24 Tiếng</button>
                </div>
              </div>
            </div>

            <div style="display:grid;gap:14px;">
              <div class="bulk-discount-panel" id="flash-bulk-discount-bar" data-default-scope="flash_sale" style="margin:0;">
                <div class="bulk-discount-info">
                  <span class="bulk-discount-icon"><?= ffIcon('tag', 17) ?></span>
                  <div><strong>Thiết lập giảm giá</strong><span>Chọn món bên dưới hoặc áp mức giảm mặc định cho đợt mới.</span></div>
                </div>
                <div class="bulk-discount-controls">
                  <div class="bulk-preset-group" role="group" aria-label="Chọn nhanh phần trăm giảm Flash Sale">
                    <?php foreach ([15, 20, 25, 30] as $presetPct): ?>
                      <button type="button" class="bulk-preset-pill<?= $fsDiscPct === $presetPct ? ' is-active' : '' ?>" data-pct="<?= $presetPct ?>">-<?= $presetPct ?>%</button>
                    <?php endforeach; ?>
                  </div>
                  <input type="number" class="bulk-pct-input" id="flash-bulk-pct" min="1" max="70" value="<?= $fsDiscPct ?>" aria-label="Phần trăm giảm Flash Sale">
                  <select class="bulk-select" id="flash-bulk-mode" aria-label="Cách tính giá Flash Sale">
                    <option value="discount" <?= $fsDiscMode === 'discount' ? 'selected' : '' ?>>Giảm % từ giá gốc hiện tại</option>
                    <option value="markup" <?= $fsDiscMode === 'markup' ? 'selected' : '' ?>>Giữ giá bán, nâng giá gốc</option>
                  </select>
                  <button type="button" class="bulk-apply-btn" id="flash-bulk-apply-btn"><?= ffIcon('check', 14) ?><span>Áp dụng ưu đãi</span></button>
                  <button type="button" class="bulk-clear-btn" id="flash-bulk-clear-btn">Gỡ giảm giá</button>
                </div>
              </div>

              <div class="bs-panel-card">
                <h3 class="bs-panel-title" style="margin-bottom:10px;"><?= ffIcon('bolt', 16) ?> <span>Tự động đổi món khi hết giờ</span></h3>
                <div class="bs-field">
                  <label class="bs-toggle-row" for="flash-cfg-auto-rotate">
                    <div>
                      <span class="bs-toggle-label">Hết thời gian tự động đổi sang 5 món khác</span>
                      <span class="bs-toggle-sub">Hệ thống tự chọn 5 món mới, áp mức giảm giá trên và đặt lại đồng hồ</span>
                    </div>
                    <span class="bs-switch">
                      <input type="checkbox" id="flash-cfg-auto-rotate" <?= $fsAutoRotate ? 'checked' : '' ?>>
                      <span class="bs-switch-slider"></span>
                    </span>
                  </label>
                </div>
                <div class="bs-field" style="margin-bottom:0;">
                  <label class="bs-label" for="flash-cfg-cycle">Chu kỳ thời gian cho mỗi đợt món mới</label>
                  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    <select id="flash-cfg-cycle" class="bs-input" style="flex:1;min-width:180px;">
                      <?php
                        $cycleOptions = [
                          1    => '1 phút / đợt (Test nhanh)',
                          15   => '15 phút / đợt',
                          30   => '30 phút / đợt',
                          60   => '1 tiếng / đợt',
                          120  => '2 tiếng / đợt',
                          360  => '6 tiếng / đợt',
                          720  => '12 tiếng / đợt',
                          1440 => '24 tiếng / đợt',
                        ];
                        if (!isset($cycleOptions[$fsCycleMins])) {
                            $cycleOptions[$fsCycleMins] = $fsCycleMins . ' phút / đợt';
                            ksort($cycleOptions);
                        }
                        foreach ($cycleOptions as $minsVal => $minsLabel):
                      ?>
                        <option value="<?= $minsVal ?>" <?= $fsCycleMins === (int)$minsVal ? 'selected' : '' ?>><?= escapeHtml($minsLabel) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button type="button" id="flash-force-rotate-btn" class="bulk-apply-btn" style="white-space:nowrap;padding:9px 14px;">
                      ↻ Đổi 5 món khác ngay
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="bs-picker-head">
            <div>
              <h3 class="bs-panel-title" style="margin-bottom:4px;"><span class="bs-step-num">2</span> Chọn món Flash Sale</h3>
              <p style="font-size:12.5px;color:#64748b;margin:0;">Chọn tối đa 5 món đang giảm giá để hiển thị ngoài Trang Chủ.</p>
            </div>
            <div class="bs-search-box">
              <span class="bs-search-icon" style="color:#64748b;display:inline-flex;align-items:center;"><?= ffIcon('search', 14) ?></span>
              <input type="text" id="flash-search-product" placeholder="Tìm tên món ăn...">
            </div>
          </div>
          <div class="bs-product-scroll">
            <div id="flash-product-grid" class="bs-product-grid">
              <?php foreach ($productsRaw as $p):
                $pId = (int)$p['id'];
                $pBase = (int)$p['price'];
                $pDisc = (int)($p['discount_price'] ?? 0);
                $pHasDisc = $pDisc > 0 && $pDisc < $pBase;
                $pSell = $pHasDisc ? $pDisc : $pBase;
                $pDiscPct = $pHasDisc ? (int)round((($pBase - $pDisc) / $pBase) * 100) : 0;
                $isFlashSelected = in_array($pId, $flashSaleSelectedIds, true);
                $pImg = getFoodImageUrl($p['image'] ?? '');
              ?>
                <label class="bs-prod-card fs-prod-card<?= $isFlashSelected ? ' is-selected' : '' ?>" data-id="<?= $pId ?>" data-name="<?= escapeHtml(mb_strtolower($p['name'])) ?>" data-title="<?= escapeHtml($p['name']) ?>" data-price="<?= escapeHtml(formatVND($pSell)) ?>" data-old-price="<?= $pHasDisc ? escapeHtml(formatVND($pBase)) : '' ?>" data-discount-pct="<?= $pDiscPct ?>" data-img="<?= escapeHtml($pImg) ?>">
                  <input type="checkbox" class="fs-prod-checkbox" value="<?= $pId ?>" <?= $isFlashSelected ? 'checked' : '' ?>>
                  <img class="bs-prod-thumb" src="<?= escapeHtml($pImg) ?>" alt="<?= escapeHtml($p['name']) ?>" loading="lazy">
                  <div class="bs-prod-info">
                    <strong class="bs-prod-name" title="<?= escapeHtml($p['name']) ?>"><?= escapeHtml($p['name']) ?></strong>
                    <span class="bs-prod-price"><?= formatVND($pSell) ?><?php if ($pHasDisc): ?> <del style="color:#94a3b8;font-weight:500;font-size:11px;"><?= formatVND($pBase) ?></del> <span class="cell-discount-badge">-<?= $pDiscPct ?>%</span><?php endif; ?></span>
                  </div>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        </section>

        <?php
          $exploreLines = [];
          if (!empty($footerConfig['explore_links']) && is_array($footerConfig['explore_links'])) {
              foreach ($footerConfig['explore_links'] as $el) {
                  $exploreLines[] = ($el['label'] ?? '') . '|' . ($el['url'] ?? '');
              }
          }
          $exploreText = implode("\n", $exploreLines);

          $policyLines = [];
          if (!empty($footerConfig['policy_links']) && is_array($footerConfig['policy_links'])) {
              foreach ($footerConfig['policy_links'] as $pl) {
                  $policyLines[] = ($pl['label'] ?? '') . '|' . ($pl['url'] ?? '');
              }
          }
          $policyText = implode("\n", $policyLines);
        ?>

        <!-- BANNER MANAGEMENT SECTION (QUẢN LÝ BANNER & HERO SLIDER) -->
        <section class="bestseller-section bn-section" id="banners-section" hidden>
          <div class="bs-header bn-header">
            <div>
              <h2 class="bs-header-title">
                <span class="bs-header-icon" style="background: linear-gradient(135deg, #f97316, #ea580c);"><?= ffIcon('palette', 20) ?></span>
                <span>Quản Lý Banner &amp; Trình Chiếu Trang Chủ</span>
              </h2>
              <p class="bs-header-desc">Cấu hình ảnh bìa trang chủ, lịch bật/tắt tự động và tốc độ chuyển slide theo thời gian thực.</p>
            </div>
            <div class="bn-header-actions">
              <button type="button" class="primary-button bn-add-btn" id="btn-add-banner">
                <?= ffIcon('plus', 15) ?><span>Thêm Banner Mới</span>
              </button>
            </div>
          </div>

          <!-- Tùy chỉnh tốc độ tự chuyển ảnh -->
          <div class="bs-panel-card bn-interval-card">
            <div class="bn-interval-row">
              <div>
                <h4 class="bn-interval-title" style="display:flex;align-items:center;gap:6px;"><?= ffIcon('bolt', 16) ?><span>Thời Gian Tự Động Chuyển Slide (Giây)</span></h4>
                <p class="bn-interval-sub">Áp dụng tức thì cho trình chiếu trang chủ (từ 0.5 đến 60 giây)</p>
              </div>
              <div class="bn-interval-controls">
                <input type="number" id="banner-slide-interval" class="bs-input bn-interval-input" min="0.5" max="60" step="0.1" value="1.8">
                <span class="bn-interval-unit">giây</span>
                <div class="bn-preset-group">
                  <button type="button" class="secondary-button banner-interval-preset" data-sec="1">1s</button>
                  <button type="button" class="secondary-button banner-interval-preset" data-sec="1.8">1.8s</button>
                  <button type="button" class="secondary-button banner-interval-preset" data-sec="3">3s</button>
                  <button type="button" class="secondary-button banner-interval-preset" data-sec="5">5s</button>
                </div>
              </div>
            </div>
          </div>

          <!-- Tabs Quản Lý Banner -->
          <div class="bn-tabs-bar">
            <button type="button" class="banner-tab-btn primary-button" data-banner-tab="list">
              <?= ffIcon('list', 15) ?><span>Danh Sách Banner</span>
            </button>
            <button type="button" class="banner-tab-btn secondary-button" data-banner-tab="grid">
              <?= ffIcon('image', 15) ?><span>Giao Diện Thẻ</span>
            </button>
          </div>

          <!-- Thanh Tìm Kiếm & Lọc -->
          <div id="banner-filter-toolbar" class="bn-toolbar">
            <div class="bn-field bn-field-search">
              <label for="banner-search-input">Tìm kiếm</label>
              <input type="text" id="banner-search-input" class="bs-input" placeholder="Tìm tiêu đề, mô tả, nhãn badge, link...">
            </div>
            <div class="bn-field">
              <label for="banner-filter-status">Trạng thái</label>
              <select id="banner-filter-status" class="bs-input">
                <option value="all">Tất cả trạng thái</option>
                <option value="showing">Đang hiển thị</option>
                <option value="scheduled">Chờ hiển thị (Lên lịch)</option>
                <option value="expired">Đã hết hạn</option>
                <option value="hidden">Đang tắt / Ẩn</option>
              </select>
            </div>
            <div class="bn-field bn-field-date">
              <label for="banner-filter-from">Từ ngày</label>
              <input type="date" id="banner-filter-from" class="bs-input">
            </div>
            <div class="bn-field bn-field-date">
              <label for="banner-filter-to">Đến ngày</label>
              <input type="date" id="banner-filter-to" class="bs-input">
            </div>
            <div class="bn-toolbar-end">
              <button type="button" id="btn-reset-banner-filter" class="secondary-button bn-reset-btn">
                ↺ Đặt lại
              </button>
              <span id="banner-filter-count" class="bn-filter-count"></span>
            </div>
          </div>

          <!-- TAB 1: DANH SÁCH BANNER (BẢNG) -->
          <div id="banner-tab-list" class="bn-table-card">
            <div class="table-wrap bn-table-wrap">
              <table class="bn-table">
                <thead>
                  <tr>
                    <th>Thứ tự</th>
                    <th>Hình ảnh</th>
                    <th>Tiêu đề &amp; Mô tả</th>
                    <th>Thời gian hiển thị - ẩn</th>
                    <th>Trạng thái</th>
                    <th style="text-align:center;">Thao tác</th>
                  </tr>
                </thead>
                <tbody id="admin-banners-tbody">
                  <!-- JS sẽ nạp danh sách banner dạng bảng vào đây -->
                </tbody>
              </table>
            </div>
          </div>

          <!-- TAB 2: GIAO DIỆN THẺ (GRID) -->
          <div id="banner-tab-grid" hidden>
            <div id="admin-banners-grid" class="bn-cards-grid">
              <!-- JS sẽ nạp danh sách banner dạng thẻ vào đây -->
            </div>
          </div>
        </section>

        <!-- AD POPUPS MANAGEMENT SECTION (QUẢN LÝ POP-UP QUẢNG CÁO SẢN PHẨM) -->
        <section class="bestseller-section bn-section" id="ad-popups-section" hidden>
          <div class="bs-header bn-header">
            <div>
              <h2 class="bs-header-title">
                <span class="bs-header-icon" style="background: linear-gradient(135deg, #f97316, #dc2626);"><?= ffIcon('gift', 20) ?></span>
                <span>Quản Lý Pop-up Quảng Cáo Sản Phẩm</span>
              </h2>
              <p class="bs-header-desc">Cấu hình các pop-up quảng cáo sản phẩm hiển thị cho tài khoản khách hàng (mặc định gồm 2 pop-up nối tiếp nhau).</p>
            </div>
            <div class="bn-header-actions">
              <button type="button" class="primary-button bn-add-btn" id="btn-add-ad-popup">
                <?= ffIcon('plus', 15) ?><span>Thêm Pop-up Mới</span>
              </button>
            </div>
          </div>

          <!-- Cấu hình chung Pop-up Quảng cáo -->
          <div class="bs-panel-card bn-interval-card">
            <div class="bn-interval-row" style="flex-wrap:wrap; gap:16px;">
              <div>
                <h4 class="bn-interval-title" style="display:flex;align-items:center;gap:6px;"><?= ffIcon('bolt', 16) ?><span>Cấu Hình Hiển Thị Cho Tài Khoản Khách Hàng</span></h4>
                <p class="bn-interval-sub">Chỉ hiển thị khi khách hàng đã đăng nhập (không hiện cho khách vãng lai hoặc quản trị viên).</p>
              </div>
              <div class="bn-interval-controls" style="flex-wrap:wrap; gap:12px;">
                <div style="display:flex; align-items:center; gap:8px;">
                  <label for="ad-popup-frequency" style="font-size:13px; font-weight:700; color:#334155;">Tần suất:</label>
                  <select id="ad-popup-frequency" class="bs-input" style="min-width:190px; font-weight:600;">
                    <option value="session">1 lần / phiên đăng nhập</option>
                    <option value="daily">1 lần / ngày</option>
                    <option value="always">Mỗi lần tải trang</option>
                  </select>
                </div>
                <div style="display:flex; align-items:center; gap:6px;">
                  <label for="ad-popup-delay" style="font-size:13px; font-weight:700; color:#334155;">Độ trễ:</label>
                  <input type="number" id="ad-popup-delay" class="bs-input bn-interval-input" min="0.3" max="30" step="0.1" value="1.2">
                  <span class="bn-interval-unit">giây</span>
                </div>
                <button type="button" class="primary-button" id="btn-save-ad-popup-settings" style="padding:8px 14px; font-weight:700;">
                  Lưu Cài Đặt
                </button>
              </div>
            </div>
          </div>

          <!-- Danh sách Pop-up Quảng cáo -->
          <div class="bn-table-card">
            <div class="table-wrap bn-table-wrap">
              <table class="bn-table">
                <thead>
                  <tr>
                    <th>Thứ tự</th>
                    <th>Hình ảnh</th>
                    <th>Tiêu đề &amp; Sản phẩm quảng cáo</th>
                    <th>Lịch hiển thị</th>
                    <th>Trạng thái</th>
                    <th style="text-align:center;">Thao tác</th>
                  </tr>
                </thead>
                <tbody id="admin-ad-popups-tbody">
                  <!-- JS sẽ nạp danh sách pop-up vào đây -->
                </tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- WEBSITE STATISTICS SECTION (MÓN ĂN & DOANH THU - CHUYÊN SÂU) -->
        <section class="st-section" id="stats-section" hidden>
          <div class="st-header">
            <div>
              <span class="st-eyebrow">PHÂN TÍCH &amp; DOANH THU</span>
              <h2 class="bs-header-title">
                <span class="bs-header-icon" style="background: linear-gradient(135deg, #10b981, #059669);">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                </span>
                <span>Báo Cáo &amp; Thống Kê Doanh Thu, Món Ăn</span>
              </h2>
              <p class="bs-header-desc">Phân tích chuyên sâu xu hướng doanh thu theo ngày, tỷ trọng danh mục, top món bán chạy, trạng thái đơn và khách hàng chi tiêu cao.</p>
            </div>
            <div class="st-toolbar">
              <select id="stats-range-filter" class="st-control-input" title="Chọn nhanh khoảng thời gian">
                <option value="all">Toàn thời gian</option>
                <option value="today">Hôm nay</option>
                <option value="7d">7 ngày gần nhất</option>
                <option value="30d">30 ngày gần nhất</option>
                <option value="month">Tháng này</option>
                <option value="custom">Tùy chọn ngày</option>
              </select>
              <div class="st-date-group">
                <span class="st-date-label">Từ</span>
                <input type="date" id="stats-date-from" title="Từ ngày">
                <span class="st-date-sep">→</span>
                <span class="st-date-label">Đến</span>
                <input type="date" id="stats-date-to" title="Đến ngày">
              </div>
              <button type="button" id="btn-stats-reset" class="st-btn-reset">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                <span>Đặt lại</span>
              </button>
              <button type="button" id="btn-stats-export-csv" class="st-btn-export">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                <span>Xuất CSV</span>
              </button>
            </div>
          </div>

          <!-- KPI Tổng Quan -->
          <div id="web-stats-kpis" class="st-kpi-grid"></div>

          <!-- Biểu đồ Xu Hướng Doanh Thu & Phân Bổ Trạng Thái Đơn -->
          <div class="st-charts-row">
            <div class="st-panel">
              <div class="st-panel-head">
                <h4 class="st-panel-title">
                  <span class="st-panel-title-icon" style="background:#ecfdf5; color:#059669;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                  </span>
                  <span>Xu Hướng Doanh Thu Theo Ngày</span>
                </h4>
                <span id="stats-chart-subtitle" class="st-panel-sub"></span>
              </div>
              <div id="stats-daily-chart" class="st-chart-canvas"></div>
            </div>
            <div class="st-panel">
              <div class="st-panel-head">
                <h4 class="st-panel-title">
                  <span class="st-panel-title-icon" style="background:#eff6ff; color:#2563eb;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                  </span>
                  <span>Tỷ Lệ Trạng Thái Đơn Hàng</span>
                </h4>
              </div>
              <div id="stats-order-status-breakdown"></div>
            </div>
          </div>

          <!-- Bảng Top Món Ăn & Doanh Thu theo Danh Mục / Thanh Toán / Top Khách Hàng -->
          <div class="st-details-row">
            <div class="st-panel">
              <div class="st-panel-head">
                <h4 class="st-panel-title">
                  <span class="st-panel-title-icon" style="background:#fff7ed; color:#ea580c;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                  </span>
                  <span>Top Món Ăn Bán Chạy &amp; Doanh Thu</span>
                </h4>
              </div>
              <div style="overflow-x:auto;">
                <table class="st-table">
                  <thead>
                    <tr>
                      <th>Hạng</th>
                      <th>Món ăn</th>
                      <th style="text-align:right;">SL bán</th>
                      <th style="text-align:right;">Doanh thu</th>
                      <th style="text-align:right;">Tỷ trọng</th>
                    </tr>
                  </thead>
                  <tbody id="stats-top-foods-tbody"></tbody>
                </table>
              </div>
            </div>

            <div style="display:flex; flex-direction:column; gap:16px;">
              <div class="st-panel">
                <div class="st-panel-head">
                  <h4 class="st-panel-title">
                    <span class="st-panel-title-icon" style="background:#fff7ed; color:#ea580c;">
                      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                    </span>
                    <span>Doanh Thu Theo Danh Mục</span>
                  </h4>
                </div>
                <div id="stats-categories-list"></div>
              </div>
              <div class="st-panel">
                <div class="st-panel-head">
                  <h4 class="st-panel-title">
                    <span class="st-panel-title-icon" style="background:#ecfdf5; color:#059669;">
                      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                    </span>
                    <span>Theo Phương Thức Thanh Toán</span>
                  </h4>
                </div>
                <div id="stats-payment-methods"></div>
              </div>
              <div class="st-panel">
                <div class="st-panel-head">
                  <h4 class="st-panel-title">
                    <span class="st-panel-title-icon" style="background:#fefce8; color:#ca8a04;">
                      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    </span>
                    <span>Top Khách Hàng Chi Tiêu</span>
                  </h4>
                </div>
                <div id="stats-top-customers"></div>
              </div>
            </div>
          </div>
        </section>

        <!-- FOOTER SETTINGS SECTION -->
        <section class="bestseller-section ft-section" id="footer-settings-section" hidden>
          <div class="bs-header">
            <div>
              <h2 class="bs-header-title">
                <span class="bs-header-icon" style="background: linear-gradient(135deg, #3b82f6, #1d4ed8);"><?= ffIcon('settings', 20) ?></span>
                <span>Cài Đặt Thông Tin Chân Trang (Footer)</span>
              </h2>
              <p class="bs-header-desc">Chỉnh sửa thông tin liên hệ, hotline, email, giờ hoạt động, địa chỉ và các liên kết hiển thị ở chân trang website.</p>
            </div>
            <button type="button" class="primary-button ft-save-btn" id="btn-save-footer">
              <?= ffIcon('save', 15) ?><span>Lưu Cài Đặt Chân Trang</span>
            </button>
          </div>

          <div class="bs-top-grid ft-top-grid">
            <!-- Cột 1: Thông tin thương hiệu & Liên hệ -->
            <div class="bs-panel-card ft-panel-card">
              <h3 class="bs-panel-title"><span class="bs-step-num">1</span> Thông tin thương hiệu &amp; Liên hệ</h3>

              <div class="bs-field">
                <label class="bs-label" for="ft-cfg-brand-desc">Giới thiệu ngắn gọn thương hiệu (Cột 1)</label>
                <textarea id="ft-cfg-brand-desc" class="bs-input" rows="3" style="resize:vertical;"><?= escapeHtml($footerConfig['brand_desc'] ?? '') ?></textarea>
              </div>

              <div class="ft-two-col">
                <div class="bs-field">
                  <label class="bs-label" for="ft-cfg-hotline">Hotline đặt món (24/7)</label>
                  <input type="text" id="ft-cfg-hotline" class="bs-input" value="<?= escapeHtml($footerConfig['hotline'] ?? '1900 8888') ?>">
                </div>

                <div class="bs-field">
                  <label class="bs-label" for="ft-cfg-email">Email hỗ trợ khách hàng</label>
                  <input type="email" id="ft-cfg-email" class="bs-input" value="<?= escapeHtml($footerConfig['email'] ?? 'hotro@fastfood.vn') ?>">
                </div>
              </div>

              <div class="bs-field">
                <label class="bs-label" for="ft-cfg-working-hours">Giờ hoạt động phục vụ</label>
                <input type="text" id="ft-cfg-working-hours" class="bs-input" value="<?= escapeHtml($footerConfig['working_hours'] ?? '06:00 - 23:30 hàng ngày') ?>">
              </div>

              <div class="bs-field">
                <label class="bs-label" for="ft-cfg-address">Địa chỉ cơ sở / cửa hàng</label>
                <input type="text" id="ft-cfg-address" class="bs-input" value="<?= escapeHtml($footerConfig['address'] ?? '16 Hoàng Diệu, P. Thắng Lợi, TP. Buôn Ma Thuột') ?>">
              </div>

              <div class="bs-field">
                <label class="bs-label" for="ft-cfg-map-url">Đường dẫn Google Maps (Mở khi bấm icon bản đồ)</label>
                <input type="text" id="ft-cfg-map-url" class="bs-input" value="<?= escapeHtml($footerConfig['map_url'] ?? '') ?>">
              </div>

              <div class="bs-field">
                <label class="bs-label" for="ft-cfg-copyright">Dòng chữ bản quyền (Copyright dòng cuối)</label>
                <input type="text" id="ft-cfg-copyright" class="bs-input" value="<?= escapeHtml($footerConfig['copyright'] ?? '') ?>">
              </div>
            </div>

            <!-- Cột 2: Liên kết cột 2, cột 3 & Xem trước -->
            <div class="bs-panel-card ft-panel-card">
              <h3 class="bs-panel-title"><span class="bs-step-num">2</span> Danh sách liên kết &amp; Xem trước</h3>

              <div class="bs-field">
                <label class="bs-label" for="ft-cfg-explore-links">
                  Liên kết cột "Khám Phá" (Định dạng: <code>Tên hiển thị|Đường dẫn</code>)
                </label>
                <textarea id="ft-cfg-explore-links" class="bs-input" rows="4" style="resize:vertical; font-family:monospace; font-size:12.5px;"><?= escapeHtml($exploreText) ?></textarea>
                <small style="color:#64748b; font-size:11.5px; margin-top:3px; display:block;">Mỗi dòng 1 liên kết. Ví dụ: Thực đơn hôm nay|foods.php</small>
              </div>

              <div class="bs-field">
                <label class="bs-label" for="ft-cfg-policy-links">
                  Liên kết cột "Chính Sách &amp; Hỗ Trợ" (Định dạng: <code>Tên hiển thị|Đường dẫn</code>)
                </label>
                <textarea id="ft-cfg-policy-links" class="bs-input" rows="4" style="resize:vertical; font-family:monospace; font-size:12.5px;"><?= escapeHtml($policyText) ?></textarea>
                <small style="color:#64748b; font-size:11.5px; margin-top:3px; display:block;">Mỗi dòng 1 liên kết. Ví dụ: Chính sách giao hàng|policies.php</small>
              </div>

              <!-- Mini Footer Live Preview -->
              <div class="ft-preview-box">
                <div class="ft-preview-head">
                  <strong style="display:inline-flex;align-items:center;gap:6px;">
                    <?= ffIcon('eye', 14) ?><span>Bản xem trước chân trang trực tiếp</span>
                  </strong>
                  <span class="ft-live-pill">LIVE</span>
                </div>
                <div class="ft-preview-grid">
                  <div style="min-width:0;">
                    <div class="ft-preview-brand">FASTFOOD BMT</div>
                    <div id="prev-ft-desc" class="ft-preview-desc"><?= escapeHtml(mb_substr($footerConfig['brand_desc'] ?? '', 0, 70)) ?>...</div>
                    <div class="ft-preview-hotline"><?= ffIcon('phone', 13) ?><span id="prev-ft-hotline"><?= escapeHtml($footerConfig['hotline'] ?? '') ?></span></div>
                  </div>
                  <div style="min-width:0;">
                    <div class="ft-preview-col-title">Tổng Đài Hỗ Trợ</div>
                    <div class="ft-preview-meta"><?= ffIcon('clock', 13) ?><span id="prev-ft-hours"><?= escapeHtml($footerConfig['working_hours'] ?? '') ?></span></div>
                    <div class="ft-preview-meta"><?= ffIcon('pin', 13) ?><span id="prev-ft-addr"><?= escapeHtml(mb_substr($footerConfig['address'] ?? '', 0, 45)) ?>...</span></div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- MEMBERSHIP & DYNAMIC LOYALTY CONFIGURATION SECTION -->
        <section class="membership-section" id="membership-section" hidden>
          <div class="bs-header">
            <div>
              <h2 class="bs-header-title">
                <span class="bs-header-icon" style="background: linear-gradient(135deg, #f59e0b, #d97706);"><?= ffIcon('crown', 20) ?></span>
                <span>Quản Lý Hạng Thành Viên &amp; Điểm Thưởng</span>
              </h2>
              <p class="bs-header-desc">Theo dõi sổ cái thành viên, lịch sử biến động điểm và cấu hình linh hoạt điều kiện nâng hạng / quy đổi điểm thưởng.</p>
            </div>
          </div>

          <!-- KPI Bento Cards -->
          <div class="mem-kpi-grid">
            <div class="mem-kpi-card">
              <div class="mem-kpi-icon is-orange" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
              </div>
              <div class="mem-kpi-body">
                <span class="mem-stat-label">Tổng thành viên</span>
                <strong class="mem-stat-val" id="mem-stat-total">0</strong>
              </div>
            </div>
            <div class="mem-kpi-card is-highlight">
              <div class="mem-kpi-icon is-amber" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M14.8 9A2 2 0 0 0 13 8h-2a2 2 0 1 0 0 4h2a2 2 0 1 1 0 4h-2a2 2 0 0 1-1.8-1"/><path d="M12 6v2m0 8v2"/></svg>
              </div>
              <div class="mem-kpi-body">
                <span class="mem-stat-label">Điểm đang lưu hành</span>
                <strong class="mem-stat-val" id="mem-stat-points" style="display:inline-flex;align-items:center;gap:6px;">0 <?= ffIcon('coin', 16) ?></strong>
              </div>
            </div>
            <div class="mem-kpi-card">
              <div class="mem-kpi-icon is-purple" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
              </div>
              <div class="mem-kpi-body">
                <span class="mem-stat-label">Thành viên VIP (Vàng / KC)</span>
                <strong class="mem-stat-val" id="mem-stat-vip">0</strong>
              </div>
            </div>
          </div>

          <!-- Sub-navigation Tabs -->
          <div class="membership-tab-bar" role="tablist">
            <button type="button" class="membership-tab-btn active" id="tab-btn-members" data-tab="members">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
              Danh Sách Thành Viên (Ledger)
            </button>
            <button type="button" class="membership-tab-btn" id="tab-btn-config" data-tab="config">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
              Cấu Hình Điểm &amp; Hạng
            </button>
          </div>

          <!-- TAB 1: MEMBERS LEDGER -->
          <div class="membership-tab-content active" id="membership-tab-ledger">
            <div class="mem-controls-bar">
              <div class="mem-search-box">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                <input type="text" id="member-search-input" placeholder="Tìm tên khách hàng, email, SĐT..." autocomplete="off">
              </div>
              <div class="mem-filter-group">
                <label for="member-tier-filter" class="sr-only">Lọc theo hạng</label>
                <select id="member-tier-filter" class="filter-select">
                  <option value="">Tất cả các hạng</option>
                  <option value="BRONZE">Hạng Đồng (Bronze)</option>
                  <option value="SILVER">Hạng Bạc (Silver)</option>
                  <option value="GOLD">Hạng Vàng (Gold)</option>
                  <option value="DIAMOND">Hạng Kim Cương (Diamond)</option>
                </select>
                <button type="button" class="secondary-button" id="btn-refresh-members" title="Tải lại danh sách">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                  Làm mới
                </button>
              </div>
            </div>

            <div class="table-panel" style="margin-top: 14px;">
              <div class="table-wrap">
                <table class="membership-table">
                  <thead>
                    <tr>
                      <th style="width: 64px;">ID</th>
                      <th>Khách hàng</th>
                      <th style="text-align: center;">Hạng TV</th>
                      <th style="text-align: right;">Điểm khả dụng</th>
                      <th style="text-align: right;">Tổng chi tiêu</th>
                      <th style="text-align: center;">Ngày tham gia</th>
                      <th style="text-align: right; min-width: 210px;">Thao tác</th>
                    </tr>
                  </thead>
                  <tbody id="membership-table-body">
                    <tr><td colspan="7" class="empty-state">Đang tải danh sách thành viên...</td></tr>
                  </tbody>
                </table>
              </div>
              <div class="table-footer">
                <span class="result-count" id="member-result-count">Hiển thị 0 thành viên</span>
                <nav class="pagination" id="member-pagination" aria-label="Phân trang thành viên"></nav>
              </div>
            </div>
          </div>

          <!-- TAB 2: DYNAMIC LOYALTY CONFIGURATION -->
          <div class="membership-tab-content" id="membership-tab-config" hidden>
            <div id="loyalty-role-notice-container"></div>
            <div id="loyalty-config-alert" class="loyalty-alert-banner" hidden></div>

            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
              <div>
                <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #1e293b;">Bảng Điều Khiển Cấu Hình Điểm &amp; Nâng Hạng</h3>
                <p style="margin: 4px 0 0; font-size: 12px; color: #64748b;">Mọi thay đổi sẽ có hiệu lực ngay lập tức cho các giao dịch và đơn hàng tiếp theo.</p>
              </div>
              <button type="button" class="primary-button" id="btn-save-loyalty-config" style="background:#ea580c; border-color:#ea580c; padding:10px 22px; font-size:14px; font-weight:700; border-radius:10px; display:inline-flex; align-items:center; gap:7px; box-shadow:0 6px 16px rgba(234,88,12,.22);">
                <?= ffIcon('save', 15) ?><span>Lưu Cấu Hình</span>
              </button>
            </div>

            <form id="form-loyalty-config">
              <div class="bs-top-grid" style="grid-template-columns: repeat(auto-fit, minmax(310px, 1fr));">
                <!-- Card 1: Hạn mức nâng hạng (min_spent) -->
                <div class="bs-panel-card">
                  <h4 class="bs-panel-title"><span class="bs-step-num">1</span> Điều kiện Nâng Hạng (Tổng chi tiêu VNĐ)</h4>
                  <div class="bs-field">
                    <label class="bs-label" style="display:flex;align-items:center;gap:6px;"><?= renderTierIconSvg('BRONZE', 15) ?><span>Hạng Đồng (Bronze)</span></label>
                    <input type="text" class="bs-input" value="0 đ (Mặc định khi đăng ký)" disabled style="background:#f1f5f9; color:#64748b;">
                  </div>
                  <div class="bs-field">
                    <label class="bs-label" for="cfg-silver-min-spent" style="display:flex;align-items:center;gap:6px;"><?= renderTierIconSvg('SILVER', 15) ?><span>Hạng Bạc (Silver) - Chi tiêu từ (VNĐ)</span></label>
                    <input type="number" id="cfg-silver-min-spent" class="bs-input loyalty-cfg-input" min="0" step="50000" required>
                  </div>
                  <div class="bs-field">
                    <label class="bs-label" for="cfg-gold-min-spent" style="display:flex;align-items:center;gap:6px;"><?= renderTierIconSvg('GOLD', 15) ?><span>Hạng Vàng (Gold) - Chi tiêu từ (VNĐ)</span></label>
                    <input type="number" id="cfg-gold-min-spent" class="bs-input loyalty-cfg-input" min="0" step="50000" required>
                  </div>
                  <div class="bs-field">
                    <label class="bs-label" for="cfg-diamond-min-spent" style="display:flex;align-items:center;gap:6px;"><?= renderTierIconSvg('DIAMOND', 15) ?><span>Hạng Kim Cương (Diamond) - Chi tiêu từ (VNĐ)</span></label>
                    <input type="number" id="cfg-diamond-min-spent" class="bs-input loyalty-cfg-input" min="0" step="50000" required>
                  </div>
                </div>

                <!-- Card 2: Tỷ lệ tích điểm (ratios) -->
                <div class="bs-panel-card">
                  <h4 class="bs-panel-title"><span class="bs-step-num">2</span> Tỷ Lệ Tích Điểm (Điểm / 10.000 VNĐ chi tiêu)</h4>
                  <div class="bs-field">
                    <label class="bs-label" for="cfg-bronze-ratio" style="display:flex;align-items:center;gap:6px;"><?= renderTierIconSvg('BRONZE', 15) ?><span>Hạng Đồng (Mặc định 1.0)</span></label>
                    <input type="number" id="cfg-bronze-ratio" class="bs-input loyalty-cfg-input" min="0.1" step="0.1" required>
                  </div>
                  <div class="bs-field">
                    <label class="bs-label" for="cfg-silver-ratio" style="display:flex;align-items:center;gap:6px;"><?= renderTierIconSvg('SILVER', 15) ?><span>Hạng Bạc (Mặc định 1.5)</span></label>
                    <input type="number" id="cfg-silver-ratio" class="bs-input loyalty-cfg-input" min="0.1" step="0.1" required>
                  </div>
                  <div class="bs-field">
                    <label class="bs-label" for="cfg-gold-ratio" style="display:flex;align-items:center;gap:6px;"><?= renderTierIconSvg('GOLD', 15) ?><span>Hạng Vàng (Mặc định 2.0)</span></label>
                    <input type="number" id="cfg-gold-ratio" class="bs-input loyalty-cfg-input" min="0.1" step="0.1" required>
                  </div>
                  <div class="bs-field">
                    <label class="bs-label" for="cfg-diamond-ratio" style="display:flex;align-items:center;gap:6px;"><?= renderTierIconSvg('DIAMOND', 15) ?><span>Hạng Kim Cương (Mặc định 3.0)</span></label>
                    <input type="number" id="cfg-diamond-ratio" class="bs-input loyalty-cfg-input" min="0.1" step="0.1" required>
                  </div>
                </div>

                <!-- Card 3: Quy đổi điểm & Thanh toán -->
                <div class="bs-panel-card">
                  <h4 class="bs-panel-title"><span class="bs-step-num">3</span> Tỷ Lệ Quy Đổi Điểm Thưởng &amp; Thanh Toán</h4>
                  <div class="bs-field">
                    <label class="bs-label" for="cfg-point-to-vnd">Tỷ lệ quy đổi: 1 điểm = ? VNĐ</label>
                    <input type="number" id="cfg-point-to-vnd" class="bs-input loyalty-cfg-input" min="1" step="1" required>
                    <small style="color:#64748b; font-size:11px; margin-top:3px; display:block;">Chuẩn hệ thống: 100 VNĐ/điểm (100 điểm = 10.000 VNĐ giảm giá)</small>
                  </div>
                  <div class="bs-field">
                    <label class="bs-label" for="cfg-spending-step">Bước tính điểm theo chi tiêu (VNĐ)</label>
                    <input type="number" id="cfg-spending-step" class="bs-input loyalty-cfg-input" min="1000" step="1000" required>
                    <small style="color:#64748b; font-size:11px; margin-top:3px; display:block;">Mặc định: 10.000 VNĐ cho mỗi bước tích điểm</small>
                  </div>
                  <div class="bs-field">
                    <label class="bs-label" for="cfg-min-redeem-points">Số điểm tối thiểu để quy đổi tại Checkout</label>
                    <input type="number" id="cfg-min-redeem-points" class="bs-input loyalty-cfg-input" min="0" step="10" required>
                    <small style="color:#64748b; font-size:11px; margin-top:3px; display:block;">Mặc định: 100 điểm</small>
                  </div>
                </div>
              </div>
            </form>
          </div>
        </section>

        <!-- VOUCHER MANAGEMENT SECTION -->
        <section class="vouchers-section" id="vouchers-section" hidden>
          <div class="bs-header" style="margin-bottom: 8px;">
            <div>
              <h2 class="bs-header-title">
                <span class="bs-header-icon" style="background: linear-gradient(135deg, #f97316, #ea580c);"><?= ffIcon('ticket', 20) ?></span>
                <span>Quản Lý Voucher &amp; Mã Khuyến Mãi</span>
              </h2>
              <p class="bs-header-desc">Tạo mới, phân loại 4 hình thức ưu đãi (%, Tiền mặt, Freeship, Mua 1 tặng 1), thiết lập điều kiện hạng TV và theo dõi hiệu quả sử dụng.</p>
            </div>
          </div>

          <!-- Bento KPI Cards Overview -->
          <div class="vc-kpi-grid">
            <div class="vc-kpi-card">
              <div class="vc-kpi-icon" style="color:#ea580c;"><?= ffIcon('ticket', 20) ?></div>
              <div class="vc-kpi-content">
                <div class="vc-kpi-label">Tổng Số Voucher</div>
                <div class="vc-kpi-val" id="vc-stat-total">0</div>
                <div class="vc-kpi-sub">Đang chạy: <strong id="vc-stat-active-sub" style="color:#16a34a;">0</strong></div>
              </div>
            </div>
            <div class="vc-kpi-card kpi-active">
              <div class="vc-kpi-icon" style="color:#16a34a;"><?= ffIcon('check', 20) ?></div>
              <div class="vc-kpi-content">
                <div class="vc-kpi-label">Đang Áp Dụng</div>
                <div class="vc-kpi-val" id="vc-stat-active" style="color:#16a34a;">0</div>
                <div class="vc-kpi-sub">Sẵn sàng phát hành</div>
              </div>
            </div>
            <div class="vc-kpi-card kpi-usage">
              <div class="vc-kpi-icon" style="color:#0284c7;"><?= ffIcon('trending', 20) ?></div>
              <div class="vc-kpi-content">
                <div class="vc-kpi-label">Lượt Đổi Voucher</div>
                <div class="vc-kpi-val" id="vc-stat-usages" style="color:#0284c7;">0</div>
                <div class="vc-kpi-sub">Lượt dùng thành công</div>
              </div>
            </div>
            <div class="vc-kpi-card kpi-disc">
              <div class="vc-kpi-icon" style="color:#ea580c;"><?= ffIcon('banknote', 20) ?></div>
              <div class="vc-kpi-content">
                <div class="vc-kpi-label">Tổng Tiền Đã Giảm</div>
                <div class="vc-kpi-val" id="vc-stat-discount" style="color:#ea580c;">0đ</div>
                <div class="vc-kpi-sub">Ngân sách trợ giá ưu đãi</div>
              </div>
            </div>
            <div class="vc-kpi-card kpi-bday">
              <div class="vc-kpi-icon" style="color:#d97706;"><?= ffIcon('cake', 20) ?></div>
              <div class="vc-kpi-content">
                <div class="vc-kpi-label">Quà Tặng Sinh Nhật</div>
                <div class="vc-kpi-val" id="vc-stat-birthday" style="color:#d97706;">0</div>
                <div class="vc-kpi-sub">Tự động trao theo hạng</div>
              </div>
            </div>
          </div>

          <!-- Controls Toolbar (Redesigned Modern SaaS Suite) -->
          <div class="vc-toolbar-card">
            <div class="vc-quick-tabs" id="vc-quick-tabs">
              <button type="button" class="vc-quick-tab active" data-quick-type="" data-quick-scope="">Tất cả</button>
              <button type="button" class="vc-quick-tab" data-quick-type="percentage" data-quick-scope=""><?= ffIcon('percent', 13) ?><span>Giảm %</span></button>
              <button type="button" class="vc-quick-tab" data-quick-type="fixed" data-quick-scope=""><?= ffIcon('banknote', 13) ?><span>Giảm VND</span></button>
              <button type="button" class="vc-quick-tab" data-quick-type="free_shipping" data-quick-scope=""><?= ffIcon('truck', 13) ?><span>Freeship</span></button>
              <button type="button" class="vc-quick-tab" data-quick-type="bogo" data-quick-scope=""><?= ffIcon('gift', 13) ?><span>Mua 1 Tặng 1</span></button>
              <button type="button" class="vc-quick-tab" data-quick-type="" data-quick-scope="specific"><?= ffIcon('utensils', 13) ?><span>Theo món ăn</span></button>
            </div>

            <div class="vc-toolbar-main">
              <!-- Left: Search & Filter Controls -->
              <div class="vc-toolbar-filters">
                <div class="vc-search-box-wrap">
                  <span class="vc-search-icon">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                      <circle cx="11" cy="11" r="8"></circle>
                      <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                  </span>
                  <input type="text" id="vc-search-input" class="vc-search-input" placeholder="Tìm theo mã, tên hoặc món ăn..." autocomplete="off">
                  <button type="button" class="vc-search-clear" id="vc-search-clear" title="Xóa tìm kiếm">✕</button>
                </div>

                <!-- Hidden/synced Type Select for API filters -->
                <select id="vc-filter-type" style="display:none;" aria-hidden="true">
                  <option value="">Tất cả</option>
                  <option value="percentage">percentage</option>
                  <option value="fixed">fixed</option>
                  <option value="free_shipping">free_shipping</option>
                  <option value="bogo">bogo</option>
                </select>

                <!-- Filter: Scope -->
                <div class="vc-select-wrap">
                  <span class="vc-select-icon" style="color:#64748b;"><?= ffIcon('utensils', 13) ?></span>
                  <select id="vc-filter-scope" class="vc-custom-select" title="Lọc theo phạm vi áp dụng">
                    <option value="">Tất cả phạm vi</option>
                    <option value="all">Toàn thực đơn</option>
                    <option value="specific">Đúng món chỉ định</option>
                  </select>
                  <span class="vc-select-chevron">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
                  </span>
                </div>

                <!-- Filter: Member Tier -->
                <div class="vc-select-wrap">
                  <span class="vc-select-icon" style="color:#d97706;"><?= ffIcon('crown', 13) ?></span>
                  <select id="vc-filter-tier" class="vc-custom-select" title="Lọc theo hạng thành viên">
                    <option value="">Tất cả hạng TV</option>
                    <option value="ALL">Khách hàng chung (ALL)</option>
                    <option value="BRONZE">Hạng Đồng (Bronze)</option>
                    <option value="SILVER">Hạng Bạc (Silver)</option>
                    <option value="GOLD">Hạng Vàng (Gold)</option>
                    <option value="DIAMOND">Kim Cương (Diamond)</option>
                  </select>
                  <span class="vc-select-chevron">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
                  </span>
                </div>

                <!-- Filter: Status -->
                <div class="vc-select-wrap">
                  <span class="vc-select-icon" style="color:#16a34a;"><?= ffIcon('circle-dot', 13) ?></span>
                  <select id="vc-filter-status" class="vc-custom-select" title="Lọc theo trạng thái">
                    <option value="">Tất cả trạng thái</option>
                    <option value="1">Đang hoạt động</option>
                    <option value="0">Đã khóa</option>
                  </select>
                  <span class="vc-select-chevron">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
                  </span>
                </div>

                <button type="button" class="vc-btn-reset-filters" id="vc-btn-reset-filters" title="Đặt lại bộ lọc về mặc định" style="display:none;">
                  <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path></svg>
                  <span>Đặt lại</span>
                </button>
              </div>

              <!-- Right: Action Buttons -->
              <div class="vc-toolbar-actions">
                <button type="button" class="vc-btn-bday" id="btn-trigger-bday-cron" title="Quét tự động và tặng voucher cho khách hàng có sinh nhật hôm nay">
                  <?= ffIcon('cake', 14) ?>
                  <span>Quét Sinh Nhật</span>
                </button>
                <button type="button" class="vc-btn-create" id="btn-open-create-voucher" title="Tạo mới chương trình ưu đãi hoặc mã voucher">
                  <span class="vc-plus-badge"><?= ffIcon('plus', 13) ?></span>
                  <span>Tạo Voucher Mới</span>
                </button>
              </div>
            </div>
          </div>

          <!-- Table Card -->
          <div class="vc-table-card">
            <div class="vc-table-meta-bar">
              <span id="vc-table-result-label">Hiển thị danh sách voucher</span>
              <span>Click vào mã để sao chép nhanh</span>
            </div>
            <div class="table-wrap">
              <table id="vouchers-table" class="data-table">
                <thead>
                  <tr>
                    <th>Mã Voucher</th>
                    <th>Chương Trình &amp; Phạm Vi</th>
                    <th>Ưu Đãi &amp; Điều Kiện</th>
                    <th>Tiến Độ Dùng</th>
                    <th>Hạng &amp; HSD</th>
                    <th>Trạng Thái</th>
                    <th style="text-align:right;">Thao Tác</th>
                  </tr>
                </thead>
                <tbody id="vouchers-table-body">
                  <tr><td colspan="7" class="empty-state">Đang tải danh sách voucher...</td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </section>
      </div>
    </main>
  </div>

  <!-- VOUCHER CREATE / EDIT MODAL DIALOG -->
  <dialog id="voucher-admin-dialog" class="record-dialog" aria-labelledby="voucher-dialog-title">
    <div class="vc-dialog-head">
      <div>
        <h2 id="voucher-dialog-title" style="font-size:1.15rem; font-weight:850; color:#9a3412; margin:0;">Tạo Voucher Mới</h2>
        <p style="font-size:0.8rem; color:#c2410c; margin:2px 0 0;">Thiết lập thông tin, hình thức giảm giá và món ăn áp dụng.</p>
      </div>
      <button class="modal-close" type="button" onclick="closeVoucherAdminModal()" aria-label="Đóng" style="border-color:#fed7aa; border-radius:999px; color:#9a3412;"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    </div>

    <form id="voucher-admin-form" onsubmit="saveVoucherAdminForm(event)">
      <div class="vc-dialog-body">
      <input type="hidden" id="v-field-id" value="">

      <!-- Live Ticket Preview -->
      <div class="vc-live-preview-box">
        <div class="vc-live-preview-head">
          <span style="display:inline-flex;align-items:center;gap:5px;"><?= ffIcon('eye', 14) ?> Xem trước hiển thị phía khách hàng</span>
        </div>
        <div class="vc-preview-ticket" id="vc-preview-ticket-wrap">
          <div class="vc-prev-stub" id="vc-prev-stub">
            <span style="display:inline-flex;align-items:center;justify-content:center;" id="vc-prev-icon"><?= ffIcon('percent', 22) ?></span>
            <strong style="font-size:1.15rem; font-weight:900; margin-top:4px;" id="vc-prev-discount">15%</strong>
            <span style="font-size:9.5px; opacity:0.9; text-transform:uppercase; letter-spacing:0.5px;" id="vc-prev-stub-label">GIẢM GIÁ</span>
          </div>
          <div class="vc-prev-body">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
              <div style="min-width:0;">
                <strong style="font-size:0.92rem; color:#0f172a; display:block; line-height:1.3;" id="vc-prev-title">Tiêu đề voucher</strong>
                <span style="font-size:11.5px; color:#64748b; margin-top:2px; display:block;" id="vc-prev-cond">Đơn tối thiểu 0đ</span>
              </div>
              <span style="background:#fff7ed; color:#ea580c; border:1px dashed #ea580c; padding:3px 8px; border-radius:6px; font-size:11.5px; font-weight:800; letter-spacing:0.5px; white-space:nowrap;" id="vc-prev-code">FASTCODE</span>
            </div>
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-top:8px; font-size:11px; color:#64748b; flex-wrap:wrap;">
              <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                <span id="vc-prev-tier" style="display:inline-flex;align-items:center;gap:4px;"><?= ffIcon('crown', 12) ?> Tất cả thành viên</span>
                <span id="vc-prev-scope" style="display:none; background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; padding:1px 6px; border-radius:5px; font-weight:700; align-items:center; gap:4px;"></span>
              </div>
              <span id="vc-prev-status" style="color:#16a34a; font-weight:750;">● Hoạt động</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Visual Voucher Type Selector -->
      <div>
        <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:6px;">Hình thức ưu đãi *</label>
        <div class="vc-type-selector" id="vc-modal-type-selector">
          <div class="vc-type-card active" data-type="percentage" onclick="window.selectVoucherTypeModal('percentage')">
            <div class="vc-type-icon" style="color:#ea580c;"><?= ffIcon('percent', 20) ?></div>
            <div class="vc-type-title">Giảm %</div>
            <div class="vc-type-desc">Theo tỷ lệ %</div>
          </div>
          <div class="vc-type-card" data-type="fixed" onclick="window.selectVoucherTypeModal('fixed')">
            <div class="vc-type-icon" style="color:#d97706;"><?= ffIcon('banknote', 20) ?></div>
            <div class="vc-type-title">Giảm VND</div>
            <div class="vc-type-desc">Cố định VNĐ</div>
          </div>
          <div class="vc-type-card" data-type="free_shipping" onclick="window.selectVoucherTypeModal('free_shipping')">
            <div class="vc-type-icon" style="color:#16a34a;"><?= ffIcon('truck', 20) ?></div>
            <div class="vc-type-title">Freeship</div>
            <div class="vc-type-desc">Phí giao hàng</div>
          </div>
          <div class="vc-type-card" data-type="bogo" onclick="window.selectVoucherTypeModal('bogo')">
            <div class="vc-type-icon" style="color:#db2777;"><?= ffIcon('gift', 20) ?></div>
            <div class="vc-type-title">Mua 1 Tặng 1</div>
            <div class="vc-type-desc">Tặng món quy đổi</div>
          </div>
        </div>
        <select id="v-field-type" class="form-control" onchange="window.updateVoucherFormTypeLabels()" style="display:none;" required>
          <option value="percentage">Giảm theo % (Phần trăm)</option>
          <option value="fixed">Giảm tiền mặt cố định (VNĐ)</option>
          <option value="free_shipping">Miễn phí vận chuyển (Freeship)</option>
          <option value="bogo">Mua 1 tặng 1 (BOGO)</option>
        </select>
      </div>

      <!-- Row 1: Code & Generator -->
      <div style="display:grid; grid-template-columns:1fr auto; gap:10px; align-items:flex-end;">
        <div>
          <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Mã Voucher (Code) *</label>
          <input type="text" id="v-field-code" class="form-control" placeholder="VD: FASTFOOD20" style="text-transform:uppercase; font-weight:800; letter-spacing:0.5px;" required>
        </div>
        <button type="button" class="vc-btn-outline" onclick="generateRandomVoucherCode()" style="display:inline-flex;align-items:center;gap:5px;">
          <?= ffIcon('bolt', 14) ?><span>Sinh mã ngẫu nhiên</span>
        </button>
      </div>

      <!-- Row 2: Title -->
      <div>
        <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Tiêu đề hiển thị *</label>
        <input type="text" id="v-field-title" class="form-control" placeholder="VD: Giảm 20.000đ cho đơn hàng từ 60.000đ" required>
      </div>

      <!-- Row 3: Description -->
      <div>
        <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Mô tả / Thể lệ áp dụng</label>
        <textarea id="v-field-desc" class="form-control" rows="2" placeholder="Áp dụng cho mọi món ăn trên toàn hệ thống FASTFOOD..."></textarea>
      </div>

      <!-- Row 4 & 5: Discount, Min Order, Max Discount -->
      <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px;">
        <div>
          <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;" id="lbl-discount-val">Mức giảm (% hoặc VNĐ) *</label>
          <input type="number" id="v-field-disc-val" class="form-control" min="0" step="any" placeholder="VD: 15 hoặc 20000" required>
        </div>
        <div>
          <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Đơn tối thiểu (VNĐ)</label>
          <input type="number" id="v-field-min-order" class="form-control" min="0" step="1000" value="0" placeholder="0 = không yêu cầu">
        </div>
        <div>
          <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Giảm tối đa (VNĐ)</label>
          <input type="number" id="v-field-max-disc" class="form-control" min="0" step="1000" placeholder="Để trống nếu vô hạn">
        </div>
      </div>

      <!-- Row 6: Limits & Tier -->
      <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px;">
        <div>
          <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Tổng số phát hành</label>
          <input type="number" id="v-field-usage-limit" class="form-control" min="0" value="0" placeholder="0 = vô hạn">
        </div>
        <div>
          <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Lượt dùng / Mỗi khách</label>
          <input type="number" id="v-field-user-limit" class="form-control" min="1" value="1" required>
          <small id="v-field-user-limit-hint" style="display:none; font-size:0.7rem; color:#ea580c; font-weight:700;">Cố định 1 lần/tài khoản cho các hạng thành viên</small>
        </div>
        <div>
          <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Hạng thành viên</label>
          <select id="v-field-tier" class="form-control" onchange="syncTierUserLimitRule(); updateLiveVoucherPreview();">
            <option value="ALL">Tất cả khách hàng</option>
            <option value="BRONZE">Từ Hạng Đồng (Bronze)+</option>
            <option value="SILVER">Từ Hạng Bạc (Silver)+</option>
            <option value="GOLD">Từ Hạng Vàng (Gold)+</option>
            <option value="DIAMOND">Chỉ Kim Cương (Diamond)</option>
          </select>
        </div>
      </div>

      <!-- Row 6B: Food/Category Scope -->
      <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:12px 14px;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
          <label for="v-field-scope" style="font-size:0.8rem; font-weight:750; color:#334155; margin:0;">Phạm vi món ăn áp dụng</label>
          <select id="v-field-scope" class="form-control" style="max-width:300px;" onchange="toggleVoucherScopeFields(); updateLiveVoucherPreview();">
            <option value="all">Toàn bộ thực đơn / Freeship / Mã giảm giá chung</option>
            <option value="specific">Chỉ áp dụng đúng món ăn / danh mục chỉ định</option>
          </select>
        </div>
        <div id="v-scope-specific-wrap" style="display:none; margin-top:10px; padding-top:10px; border-top:1px dashed #cbd5e1; flex-direction:column; gap:10px;">
          <div>
            <span style="display:block; font-size:0.75rem; font-weight:700; color:#475569; margin-bottom:6px;">Chọn danh mục áp dụng (tùy chọn):</span>
            <div style="display:flex; flex-wrap:wrap; gap:7px;">
              <?php
                $vScopeCats = $db->query("SELECT c.id, c.name FROM categories c INNER JOIN products p ON p.category_id = c.id GROUP BY c.id, c.name ORDER BY c.id")->fetchAll();
                foreach ($vScopeCats as $scCat):
              ?>
                <label class="vc-cat-chip">
                  <input type="checkbox" class="v-scope-cat-cb" value="<?= (int)$scCat['id'] ?>" style="accent-color:#ea580c;">
                  <?= escapeHtml($scCat['name']) ?>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div>
              <label style="display:block; font-size:0.75rem; font-weight:700; color:#475569; margin-bottom:4px;">Từ khóa tên món (cách nhau dấu phẩy)</label>
              <input type="text" id="v-field-keywords" class="form-control" placeholder="VD: burger hoặc pizza hoặc gà rán">
            </div>
            <div>
              <label style="display:block; font-size:0.75rem; font-weight:700; color:#475569; margin-bottom:4px;">Nhãn hiển thị phạm vi</label>
              <input type="text" id="v-field-scope-label" class="form-control" placeholder="VD: Các món Burger">
            </div>
          </div>
        </div>
      </div>

      <!-- Row 7: Date Range -->
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
        <div>
          <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Ngày bắt đầu hiệu lực</label>
          <input type="datetime-local" id="v-field-start" class="form-control">
        </div>
        <div>
          <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Ngày kết thúc (Hết hạn)</label>
          <input type="datetime-local" id="v-field-end" class="form-control">
        </div>
      </div>

      <!-- Row 8: Checkboxes -->
      <div style="display:flex; gap:20px; align-items:center; flex-wrap:wrap; background:#f8fafc; padding:10px 14px; border-radius:10px; border:1px solid #e2e8f0;">
        <label style="display:flex; align-items:center; gap:6px; font-size:0.84rem; font-weight:700; color:#334155; cursor:pointer;">
          <input type="checkbox" id="v-field-public" checked style="accent-color:#ea580c;">
          Công khai trên Sàn Săn Voucher
        </label>
        <label style="display:flex; align-items:center; gap:6px; font-size:0.84rem; font-weight:700; color:#334155; cursor:pointer;">
          <input type="checkbox" id="v-field-active" checked style="accent-color:#16a34a;" onchange="updateLiveVoucherPreview()">
          Kích hoạt hoạt động ngay
        </label>
      </div>
      </div>

      <!-- Sticky Footer Buttons -->
      <div class="vc-dialog-footer">
        <button type="button" class="vc-btn-outline" onclick="closeVoucherAdminModal()">Hủy Bỏ</button>
        <button type="submit" id="btn-save-voucher-submit" class="vc-btn-primary" style="display:inline-flex;align-items:center;gap:6px;">
          <?= ffIcon('save', 15) ?><span>Lưu Voucher</span>
        </button>
      </div>
    </form>
  </dialog>

  <dialog id="record-dialog" aria-labelledby="dialog-title">
    <div class="modal-head">
      <div class="rd-head-title-wrap">
        <span class="rd-head-icon" id="dialog-head-icon" aria-hidden="true"><?= ffIcon('edit', 18) ?></span>
        <div>
          <h2 id="dialog-title">Thêm mới</h2>
          <p id="dialog-description">Điền thông tin để cập nhật dữ liệu.</p>
        </div>
      </div>
      <button class="modal-close" type="button" id="dialog-close" aria-label="Đóng"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    </div>
    <form class="modal-form" id="record-form">
      <div class="form-fields" id="form-fields"></div>
      <div class="modal-actions">
        <button class="secondary-button" type="button" id="dialog-cancel">Hủy</button>
        <button class="primary-button" type="submit" id="save-button">Lưu thông tin</button>
      </div>
    </form>
  </dialog>

  <dialog id="review-reply-dialog" aria-labelledby="review-reply-title">
    <div class="modal-head">
      <div>
        <h2 id="review-reply-title">Phản hồi đánh giá</h2>
        <p id="review-reply-description">Nhập nội dung phản hồi gửi tới khách hàng.</p>
      </div>
      <button class="modal-close" type="button" id="review-reply-close" aria-label="Đóng">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>
    <form class="modal-form" id="review-reply-form">
      <label for="review-reply-text">Nội dung phản hồi</label>
      <textarea id="review-reply-text" maxlength="3000" required placeholder="Nhập phản hồi của bạn..."></textarea>
      <div class="modal-actions">
        <button class="secondary-button" type="button" id="review-reply-cancel">Hủy</button>
        <button class="primary-button" type="submit">Gửi phản hồi</button>
      </div>
    </form>
  </dialog>

  <!-- BANNER EDIT/ADD DIALOG -->
  <dialog id="banner-dialog" style="max-width:550px; width:90%; border-radius:16px; border:none; padding:0; box-shadow:0 25px 50px -12px rgba(0,0,0,0.25);">
    <div class="modal-head" style="padding:1.25rem 1.5rem; background:#f8fafc; border-bottom:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center;">
      <div>
        <h2 id="banner-dialog-title" style="font-size:1.25rem; font-weight:800; color:#0f172a; margin:0;">Chỉnh Sửa Banner</h2>
        <p style="font-size:0.85rem; color:#64748b; margin-top:2px; margin-bottom:0;">Cập nhật thông tin và hình ảnh hiển thị trên trình chiếu trang chủ.</p>
      </div>
      <button class="modal-close" type="button" id="banner-dialog-close" aria-label="Đóng"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    </div>
    <form class="modal-form" id="banner-form" style="padding:1.5rem;">
      <input type="hidden" id="banner-edit-id">
      <div style="display:flex; flex-direction:column; gap:1rem;">
        <div class="bs-field">
          <label class="bs-label" for="banner-title" style="font-weight:700;">Tiêu đề Banner <span style="color:#ef4444;">*</span></label>
          <input type="text" id="banner-title" class="bs-input" required placeholder="Ví dụ: Burger Bò Nướng Phô Mai" style="width:100%;">
        </div>
        <div class="bs-field">
          <label class="bs-label" for="banner-subtitle" style="font-weight:700;">Mô tả phụ</label>
          <input type="text" id="banner-subtitle" class="bs-input" placeholder="Ví dụ: Burger King Station • Nóng hổi giao 15 phút" style="width:100%;">
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
          <div class="bs-field">
            <label class="bs-label" for="banner-badge" style="font-weight:700;">Nhãn ưu đãi</label>
            <input type="text" id="banner-badge" class="bs-input" placeholder="Ví dụ: ƯU ĐÃI GIẢM 50%" style="width:100%;">
          </div>
          <div class="bs-field">
            <label class="bs-label" for="banner-order" style="font-weight:700;">Thứ tự (1, 2, 3...)</label>
            <input type="number" id="banner-order" class="bs-input" value="1" min="1" style="width:100%;">
          </div>
        </div>
        <div class="bs-field">
          <label class="bs-label" for="banner-image" style="font-weight:700;">Nhập link hình ảnh <span style="color:#ef4444;">*</span></label>
          <div style="display:flex; gap:8px; align-items:center; margin-bottom:8px; flex-wrap:wrap;">
            <label for="banner-image-file" class="secondary-button" style="cursor:pointer; padding:7px 14px; font-size:13px; font-weight:700; border-radius:8px; display:inline-flex; align-items:center; gap:6px; background:#eff6ff; color:#2563eb; border:1px solid #bfdbfe;">
              <?= ffIcon('upload', 15) ?><span>Tải ảnh từ máy tính</span>
            </label>
            <input type="file" id="banner-image-file" accept="image/jpeg,image/png,image/webp" style="display:none;">
            <span id="banner-upload-status" style="font-size:12px; color:#64748b;">Hỗ trợ JPG, PNG, WebP (tối đa 5MB)</span>
          </div>
          <input type="text" id="banner-image" class="bs-input" placeholder="Nhập link hình ảnh (https://...)" style="width:100%;">
          <div id="banner-image-preview-box" style="margin-top:8px; border-radius:8px; overflow:hidden; max-height:160px; background:#f1f5f9; display:flex; align-items:center; justify-content:center;">
            <img id="banner-image-preview" src="" alt="Xem trước ảnh" style="width:100%; height:160px; object-fit:cover; display:none;">
          </div>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
          <div class="bs-field">
            <label class="bs-label" for="banner-start-at" style="font-weight:700;">Thời gian bắt đầu hiển thị</label>
            <input type="datetime-local" id="banner-start-at" class="bs-input" style="width:100%;">
          </div>
          <div class="bs-field">
            <label class="bs-label" for="banner-end-at" style="font-weight:700;">Thời gian kết thúc (Ẩn)</label>
            <input type="datetime-local" id="banner-end-at" class="bs-input" style="width:100%;">
          </div>
        </div>
        <div class="bs-field">
          <label class="bs-label" for="banner-link" style="font-weight:700;">Liên kết điều hướng khi nhấp</label>
          <input type="text" id="banner-link" class="bs-input" placeholder="Ví dụ: foods.php?search=Burger" value="foods.php" style="width:100%;">
        </div>
        <div class="bs-field">
          <label class="bs-label" for="banner-active" style="font-weight:700;">Trạng thái hiển thị</label>
          <select id="banner-active" class="bs-input" style="width:100%; font-weight:600;">
            <option value="1">Hiển thị</option>
            <option value="0">Ẩn</option>
          </select>
        </div>
      </div>
      <div class="modal-actions" style="margin-top:1.5rem; display:flex; justify-content:flex-end; gap:10px;">
        <button class="secondary-button" type="button" id="banner-dialog-cancel">Hủy</button>
        <button class="primary-button" type="submit" id="banner-save-btn" style="background:#ea580c; border-color:#ea580c; font-weight:700;">Lưu Banner</button>
      </div>
    </form>
  </dialog>

  <!-- AD POPUP EDIT/ADD DIALOG -->
  <dialog id="ad-popup-dialog" style="max-width:580px; width:92%; border-radius:16px; border:none; padding:0; box-shadow:0 25px 50px -12px rgba(0,0,0,0.25);">
    <div class="modal-head" style="padding:1.25rem 1.5rem; background:#f8fafc; border-bottom:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center;">
      <div>
        <h2 id="ad-popup-dialog-title" style="font-size:1.25rem; font-weight:800; color:#0f172a; margin:0;">Chỉnh Sửa Pop-up Quảng Cáo</h2>
        <p style="font-size:0.85rem; color:#64748b; margin-top:2px; margin-bottom:0;">Chọn sản phẩm bất kỳ hoặc cố định để quảng cáo tới tài khoản khách hàng.</p>
      </div>
      <button class="modal-close" type="button" id="ad-popup-dialog-close" aria-label="Đóng"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    </div>
    <form class="modal-form" id="ad-popup-form" style="padding:1.5rem;">
      <input type="hidden" id="ad-popup-edit-id">
      <div style="display:flex; flex-direction:column; gap:1rem;">
        <div class="bs-field">
          <label class="bs-label" for="ad-popup-title" style="font-weight:700;">Tiêu đề Pop-up <span style="color:#ef4444;">*</span></label>
          <input type="text" id="ad-popup-title" class="bs-input" required placeholder="Ví dụ: 🔥 Siêu Phẩm Bán Chạy Hôm Nay!" style="width:100%;">
        </div>
        <div class="bs-field">
          <label class="bs-label" for="ad-popup-subtitle" style="font-weight:700;">Mô tả ngắn</label>
          <input type="text" id="ad-popup-subtitle" class="bs-input" placeholder="Ví dụ: Ưu đãi đặc biệt dành riêng cho thành viên FASTFOOD..." style="width:100%;">
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
          <div class="bs-field">
            <label class="bs-label" for="ad-popup-badge" style="font-weight:700;">Nhãn nổi bật (Badge)</label>
            <input type="text" id="ad-popup-badge" class="bs-input" placeholder="Ví dụ: DEAL ĐỘC QUYỀN" style="width:100%;">
          </div>
          <div class="bs-field">
            <label class="bs-label" for="ad-popup-order" style="font-weight:700;">Thứ tự hiển thị</label>
            <input type="number" id="ad-popup-order" class="bs-input" value="1" min="1" style="width:100%;">
          </div>
        </div>
        <div class="bs-field">
          <label class="bs-label" for="ad-popup-product-id" style="font-weight:700;">Sản phẩm quảng cáo</label>
          <select id="ad-popup-product-id" class="bs-input" style="width:100%; font-weight:600;">
            <option value="0">🎲 Chọn ngẫu nhiên sản phẩm bất kỳ đang bán</option>
          </select>
        </div>
        <div class="bs-field">
          <label class="bs-label" for="ad-popup-image" style="font-weight:700;">Hình ảnh tùy chỉnh (để trống sẽ tự lấy ảnh của sản phẩm)</label>
          <div style="display:flex; gap:8px; align-items:center; margin-bottom:8px; flex-wrap:wrap;">
            <label for="ad-popup-image-file" class="secondary-button" style="cursor:pointer; padding:7px 14px; font-size:13px; font-weight:700; border-radius:8px; display:inline-flex; align-items:center; gap:6px; background:#eff6ff; color:#2563eb; border:1px solid #bfdbfe;">
              <?= ffIcon('upload', 15) ?><span>Tải ảnh từ máy tính</span>
            </label>
            <input type="file" id="ad-popup-image-file" accept="image/jpeg,image/png,image/webp" style="display:none;">
            <span id="ad-popup-upload-status" style="font-size:12px; color:#64748b;">Hỗ trợ JPG, PNG, WebP (tối đa 5MB)</span>
          </div>
          <input type="text" id="ad-popup-image" class="bs-input" placeholder="Dán link ảnh hoặc để trống để dùng ảnh sản phẩm..." style="width:100%;">
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
          <div class="bs-field">
            <label class="bs-label" for="ad-popup-cta-text" style="font-weight:700;">Chữ nút hành động</label>
            <input type="text" id="ad-popup-cta-text" class="bs-input" value="Đặt Món Ngay" placeholder="Đặt Món Ngay" style="width:100%;">
          </div>
          <div class="bs-field">
            <label class="bs-label" for="ad-popup-cta-link" style="font-weight:700;">Link tùy chỉnh (tùy chọn)</label>
            <input type="text" id="ad-popup-cta-link" class="bs-input" placeholder="Để trống = trang chi tiết món" style="width:100%;">
          </div>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
          <div class="bs-field">
            <label class="bs-label" for="ad-popup-start-at" style="font-weight:700;">Bắt đầu hiển thị</label>
            <input type="datetime-local" id="ad-popup-start-at" class="bs-input" style="width:100%;">
          </div>
          <div class="bs-field">
            <label class="bs-label" for="ad-popup-end-at" style="font-weight:700;">Kết thúc (Ẩn)</label>
            <input type="datetime-local" id="ad-popup-end-at" class="bs-input" style="width:100%;">
          </div>
        </div>
        <div class="bs-field">
          <label class="bs-label" for="ad-popup-active" style="font-weight:700;">Trạng thái hiển thị</label>
          <select id="ad-popup-active" class="bs-input" style="width:100%; font-weight:600;">
            <option value="1">Đang bật (Hiển thị)</option>
            <option value="0">Đang tắt (Ẩn)</option>
          </select>
        </div>
      </div>
      <div class="modal-actions" style="margin-top:1.5rem; display:flex; justify-content:flex-end; gap:10px;">
        <button class="secondary-button" type="button" id="ad-popup-dialog-cancel">Hủy</button>
        <button class="primary-button" type="submit" id="ad-popup-save-btn" style="background:#ea580c; border-color:#ea580c; font-weight:700;">Lưu Pop-up</button>
      </div>
    </form>
  </dialog>

  <!-- RECORD DETAIL DIALOG (XEM CHI TIẾT) -->
  <dialog id="detail-dialog">
    <div class="modal-head">
      <div>
        <h2 id="detail-dialog-title" style="font-size:1.18rem; font-weight:850; color:#0f172a; margin:0; letter-spacing:-0.01em;">Chi Tiết</h2>
        <p id="detail-dialog-subtitle" style="font-size:0.84rem; color:#64748b; margin-top:3px; margin-bottom:0;">Thông tin chi tiết bản ghi trên hệ thống.</p>
      </div>
      <button class="modal-close" type="button" id="detail-dialog-close" aria-label="Đóng"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    </div>
    <div id="detail-dialog-body"></div>
    <div class="modal-actions">
      <button class="secondary-button" type="button" id="detail-dialog-edit-btn" style="display:none;">Chỉnh sửa</button>
      <button class="primary-button" type="button" id="detail-dialog-ok-btn">Đóng</button>
    </div>
  </dialog>

  <!-- POINTS HISTORY AUDIT MODAL -->
  <dialog id="points-history-dialog" class="points-modal-dialog">
    <div class="modal-head">
      <div>
        <h2 id="points-dialog-title" style="margin:0; font-size:1.15rem; font-weight:800; color:#0f172a; display:flex; align-items:center; gap:8px;">
          <span style="color:#ea580c;display:inline-flex;"><?= ffIcon('history', 18) ?></span><span>Lịch Sử Điểm Thưởng</span>
        </h2>
        <p id="points-dialog-subtitle" style="margin:2px 0 0; font-size:0.8rem; color:#64748b;">Chi tiết biến động điểm tích lũy và sử dụng của thành viên.</p>
      </div>
      <button class="modal-close" type="button" id="btn-close-points-dialog" aria-label="Đóng"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    </div>

    <div class="points-modal-body">
      <!-- Member Summary Strip -->
      <div class="mem-summary-strip" id="points-mem-summary">
        <div class="mem-avatar-box" id="pts-avatar">--</div>
        <div class="mem-info-box">
          <strong class="mem-name" id="pts-name">Khách hàng</strong>
          <span class="mem-email" id="pts-email">email@example.com</span>
        </div>
        <div class="mem-stat-pill-sm">
          <span>Hạng:</span>
          <span id="pts-tier-badge" class="tier-badge">--</span>
        </div>
        <div class="mem-stat-pill-sm">
          <span>Điểm khả dụng:</span>
          <strong id="pts-balance" style="color:#ea580c; font-size:14px; display:inline-flex; align-items:center; gap:4px;">0 <?= ffIcon('coin', 14) ?></strong>
        </div>
        <div class="mem-stat-pill-sm">
          <span>Tổng chi tiêu:</span>
          <strong id="pts-spent" style="color:#0f172a;">0 đ</strong>
        </div>
      </div>

      <!-- Transaction Table -->
      <div class="table-wrap" style="max-height: 380px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 10px; margin-top: 14px;">
        <table style="width: 100%; border-collapse: collapse; font-size: 11.5px;">
          <thead style="position: sticky; top: 0; background: #f8fafc; z-index: 2;">
            <tr>
              <th style="padding: 10px 14px;">Thời gian</th>
              <th style="padding: 10px 14px;">Loại giao dịch</th>
              <th style="padding: 10px 14px;">Biến động điểm</th>
              <th style="padding: 10px 14px;">Mô tả / Đơn hàng</th>
              <th style="padding: 10px 14px; text-align: right;">Số dư sau GD</th>
            </tr>
          </thead>
          <tbody id="points-history-table-body">
            <tr><td colspan="5" class="empty-state">Đang tải lịch sử giao dịch...</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="modal-actions" style="padding: 14px 20px; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end;">
      <button class="secondary-button" type="button" id="btn-cancel-points-dialog">Đóng</button>
    </div>
  </dialog>

  <!-- MEMBER LOYALTY EDIT / TIER PROMOTION MODAL -->
  <dialog id="member-loyalty-edit-dialog" class="points-modal-dialog" style="width: min(640px, calc(100vw - 32px));">
    <form id="form-edit-member-loyalty" method="dialog">
      <div class="modal-head">
        <div>
          <h2 style="margin:0; font-size:1.15rem; font-weight:800; color:#0f172a; display:flex; align-items:center; gap:8px;">
            <span style="color:#d97706;display:inline-flex;"><?= ffIcon('crown', 18) ?></span><span>Sửa &amp; Thăng Hạng Thành Viên</span>
          </h2>
          <p style="margin:2px 0 0; font-size:0.8rem; color:#64748b;">Nâng hạng thành viên, điều chỉnh điểm thưởng hoặc tổng chi tiêu tích lũy.</p>
        </div>
        <button class="modal-close" type="button" id="btn-close-edit-member-dialog" aria-label="Đóng"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
      </div>

      <div class="points-modal-body" style="display:flex; flex-direction:column; gap:14px;">
        <input type="hidden" id="edit-mem-user-id" value="">
        <input type="hidden" id="edit-mem-tier-value" value="BRONZE">

        <!-- Member Summary Strip -->
        <div class="mem-summary-strip">
          <div class="mem-avatar-box" id="edit-mem-avatar">--</div>
          <div class="mem-info-box" style="flex:1; min-width:150px;">
            <strong id="edit-mem-name">Thành viên</strong>
            <span id="edit-mem-email">email@example.com</span>
          </div>
          <div class="mem-stat-pill-sm">
            <span>Hạng hiện tại:</span>
            <span id="edit-mem-current-tier-badge" class="tier-badge tier-badge-bronze">--</span>
          </div>
        </div>

        <!-- Tier Selector Cards -->
        <div>
          <label class="bs-label" style="font-weight:800; color:#0f172a; display:block; margin-bottom:4px;">
            Chọn Hạng Thành Viên Mới <span style="color:#ea580c;">*</span>
          </label>
          <div class="tier-selector-grid" id="edit-mem-tier-grid">
            <button type="button" class="tier-select-card tier-bronze" data-tier="BRONZE" data-min-spent="0">
              <span class="tier-select-icon"><?= renderTierIconSvg('BRONZE', 24) ?></span>
              <span class="tier-select-name">Đồng</span>
              <span class="tier-select-meta">x1 điểm • 0đ</span>
            </button>
            <button type="button" class="tier-select-card tier-silver" data-tier="SILVER" data-min-spent="1000000">
              <span class="tier-select-icon"><?= renderTierIconSvg('SILVER', 24) ?></span>
              <span class="tier-select-name">Bạc</span>
              <span class="tier-select-meta">x1.5 điểm • 1Tr</span>
            </button>
            <button type="button" class="tier-select-card tier-gold" data-tier="GOLD" data-min-spent="3000000">
              <span class="tier-select-icon"><?= renderTierIconSvg('GOLD', 24) ?></span>
              <span class="tier-select-name">Vàng</span>
              <span class="tier-select-meta">x2 điểm • 3Tr</span>
            </button>
            <button type="button" class="tier-select-card tier-diamond" data-tier="DIAMOND" data-min-spent="5000000">
              <span class="tier-select-icon"><?= renderTierIconSvg('DIAMOND', 24) ?></span>
              <span class="tier-select-name">Kim Cương</span>
              <span class="tier-select-meta">x3 điểm • 5Tr</span>
            </button>
          </div>
        </div>

        <!-- Sync Min Spent Checkbox -->
        <label style="display:flex; align-items:center; gap:8px; background:#fff7ed; border:1px solid #fed7aa; padding:9px 12px; border-radius:10px; cursor:pointer; font-size:12px; font-weight:650; color:#9a3412;">
          <input type="checkbox" id="edit-mem-sync-spent" style="width:16px; height:16px; accent-color:#ea580c; cursor:pointer;">
          <span>Tự động nâng Tổng chi tiêu đạt mốc tối thiểu của hạng mới (nếu đang thấp hơn)</span>
        </label>

        <!-- Points & Total Spent Inputs -->
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:12px;">
          <div class="bs-field" style="margin:0;">
            <label class="bs-label" for="edit-mem-points" style="font-weight:750;">Điểm khả dụng (pts)</label>
            <input type="number" id="edit-mem-points" class="bs-input" min="0" step="1" required style="width:100%;">
            <div class="quick-pts-row">
              <button type="button" class="quick-pts-btn" data-add-pts="100">+100 điểm</button>
              <button type="button" class="quick-pts-btn" data-add-pts="500">+500 điểm</button>
              <button type="button" class="quick-pts-btn" data-add-pts="1000">+1.000 điểm</button>
            </div>
          </div>
          <div class="bs-field" style="margin:0;">
            <label class="bs-label" for="edit-mem-spent" style="font-weight:750;">Tổng chi tiêu tích lũy (VNĐ)</label>
            <input type="number" id="edit-mem-spent" class="bs-input" min="0" step="1000" required style="width:100%;">
            <small id="edit-mem-spent-hint" style="display:block; margin-top:5px; font-size:11px; color:#64748b;">Hiện tại: 0 đ</small>
          </div>
        </div>

        <!-- Reason / Note -->
        <div class="bs-field" style="margin:0;">
          <label class="bs-label" for="edit-mem-reason" style="font-weight:750;">Ghi chú / Lý do điều chỉnh (lưu vào Lịch sử điểm)</label>
          <input type="text" id="edit-mem-reason" class="bs-input" maxlength="200" placeholder="Ví dụ: Admin thăng hạng VIP khách hàng thân thiết" style="width:100%;">
        </div>
      </div>

      <div class="modal-actions" style="padding: 14px 20px; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end; gap:10px;">
        <button class="secondary-button" type="button" id="btn-cancel-edit-member-dialog">Hủy</button>
        <button class="primary-button" type="submit" id="btn-save-edit-member" style="background:#ea580c; border-color:#ea580c; font-weight:800; display:inline-flex; align-items:center; gap:6px;">
          <?= ffIcon('save', 15) ?><span>Lưu Thay Đổi</span>
        </button>
      </div>
    </form>
  </dialog>

  <script>
    // Global Admin Messages Nav Badge API
    (function () {
      window.getMessagesNavBadgeCount = function () {
        const badge = document.getElementById('messages-nav-badge');
        if (!badge) return 0;
        if (badge.hasAttribute('hidden') || badge.style.display === 'none') return 0;
        const text = (badge.textContent || '').trim();
        if (!text) return 0;
        if (text === '99+') return 100;
        const parsed = parseInt(text, 10);
        return isNaN(parsed) ? 0 : Math.max(0, parsed);
      };

      window.updateMessagesNavBadge = function (count) {
        const badge = document.getElementById('messages-nav-badge');
        if (!badge) return;
        const parsedCount = parseInt(count, 10);
        const finalCount = isNaN(parsedCount) ? 0 : Math.max(0, parsedCount);

        if (finalCount > 0) {
          badge.textContent = finalCount > 99 ? '99+' : String(finalCount);
          badge.removeAttribute('hidden');
          badge.style.display = '';
        } else {
          badge.textContent = '0';
          badge.setAttribute('hidden', '');
        }
      };

      window.clearMessagesBadge = function () {
        window.updateMessagesNavBadge(0);
      };

      window.addEventListener('support:unread_count', function (event) {
        const count = event && event.detail !== undefined
          ? (typeof event.detail === 'object' && event.detail !== null && event.detail.count !== undefined ? event.detail.count : event.detail)
          : 0;
        window.updateMessagesNavBadge(count);
      });
    })();
  </script>
  <script>
    window.FASTFOOD_DATA = <?= json_encode($initialData, JSON_UNESCAPED_UNICODE) ?>;
    window.FF_SVG_PATHS = <?= ffSvgPathsJson() ?>;
    window.ffIcon = function(name, size = 16, cls = '') {
      const paths = window.FF_SVG_PATHS || {};
      const body = paths[name] || paths.sparkles || '';
      const s = Math.max(10, Number(size) || 16);
      const clsAttr = cls ? ` class="${String(cls).replace(/"/g, '&quot;')}"` : '';
      return `<svg${clsAttr} width="${s}" height="${s}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:inline-block;vertical-align:middle;flex-shrink:0;">${body}</svg>`;
    };
    window.ffTierSvg = function(tierCode, size = 14) {
      const code = String(tierCode || 'BRONZE').toUpperCase();
      const s = Math.max(12, Number(size) || 14);
      const palettes = {
        BRONZE:  { stroke: '#b45309', fill: '#d97706' },
        SILVER:  { stroke: '#475569', fill: '#94a3b8' },
        GOLD:    { stroke: '#b45309', fill: '#f59e0b' },
        DIAMOND: { stroke: '#0284c7', fill: '#06b6d4' }
      };
      const pal = palettes[code] || palettes.BRONZE;
      let inner = '';
      if (code === 'DIAMOND') {
        inner = `<polygon points="6 3 18 3 22 9 12 21 2 9" fill="${pal.fill}" fill-opacity="0.16" stroke="${pal.stroke}" stroke-width="1.8" stroke-linejoin="round"/><path d="M2 9h20M8 3l-2 6 6 12 6-12-2-6" fill="none" stroke="${pal.stroke}" stroke-width="1.5" stroke-linejoin="round"/>`;
      } else if (code === 'GOLD') {
        inner = `<path d="M3 17l1.5-9 5 4.2L12 5l2.5 7.2 5-4.2L21 17H3z" fill="${pal.fill}" fill-opacity="0.16" stroke="${pal.stroke}" stroke-width="1.8" stroke-linejoin="round"/><line x1="4" y1="20" x2="20" y2="20" stroke="${pal.stroke}" stroke-width="1.8" stroke-linecap="round"/>`;
      } else if (code === 'SILVER') {
        inner = `<polygon points="12 2.5 20 7 20 17 12 21.5 4 17 4 7" fill="${pal.fill}" fill-opacity="0.16" stroke="${pal.stroke}" stroke-width="1.8" stroke-linejoin="round"/><path d="M8.5 13.5L12 10l3.5 3.5M8.5 10L12 6.5 15.5 10" fill="none" stroke="${pal.stroke}" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>`;
      } else {
        inner = `<path d="M12 2.5l7.5 3v6.2c0 4.8-3.2 8.7-7.5 9.8-4.3-1.1-7.5-5-7.5-9.8V5.5L12 2.5z" fill="${pal.fill}" fill-opacity="0.16" stroke="${pal.stroke}" stroke-width="1.8" stroke-linejoin="round"/><path d="M9 12.2l3-2.7 3 2.7" fill="none" stroke="${pal.stroke}" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>`;
      }
      return `<svg width="${s}" height="${s}" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" style="display:inline-block;vertical-align:middle;flex-shrink:0;">${inner}</svg>`;
    };
  </script>
  <script src="<?= getUrl('js/realtime.js') ?>?v=<?= @filemtime(__DIR__ . '/../js/realtime.js') ?: '20261126' ?>"></script>
  <script src="<?= getUrl('js/admin-chat.js') ?>?v=<?= @filemtime(__DIR__ . '/../js/admin-chat.js') ?: '20261126' ?>"></script>
  <script>
    (async () => {
      if (window.location.protocol === 'file:') {
        window.location.replace('http://localhost:5000/pages/admin/dashboard.html');
        return;
      }

      window.BASE_URL = <?= json_encode(BASE_URL) ?>;
      const serverToken = <?= json_encode($adminToken) ?>;
      const serverUser = <?= json_encode([
          'id' => (int)$currentUser['id'],
          'fullName' => $currentUser['full_name'],
          'email' => $currentUser['email'],
          'role' => $isAdmin ? 'admin' : 'staff',
          'roleId' => (int)$currentUser['role_id']
      ]) ?>;
      const isAdminUser = <?= $isAdmin ? 'true' : 'false' ?>;
      const isSuperAdmin = isAdminUser;
      const isStaffUser = <?= $isStaff ? 'true' : 'false' ?>;

      const STORAGE_KEY = 'fastfood-admin-dashboard-v1';
      const pageSize = 5;
      const tokenKey = 'fastfood_auth_token';
      let token = serverToken || sessionStorage.getItem(tokenKey);
      if (serverToken) {
        sessionStorage.setItem(tokenKey, serverToken);
      }

      function showAccessMessage(title, message) {
        const content = document.querySelector('.content');
        if (!content) return;
        content.innerHTML = '';
        const panel = document.createElement('section');
        panel.className = 'table-panel';
        panel.style.padding = '30px';
        const heading = document.createElement('h1');
        heading.textContent = title;
        const description = document.createElement('p');
        description.textContent = message;
        const loginLink = document.createElement('a');
        loginLink.className = 'primary-button';
        loginLink.href = '/login.php';
        loginLink.textContent = 'Đến trang đăng nhập';
        panel.append(heading, description, loginLink);
        content.appendChild(panel);
      }

      let authenticatedUser = serverUser;

      const liveSocket = (typeof window.initFastfoodRealtime === 'function') ? await window.initFastfoodRealtime(authenticatedUser) : null;
      let reviewsUiReady = false;
      const pendingReviewEvents = new Map();
      let renderedReviews = [];
      let reviewsLoaded = false;
      let reviewsRequestId = 0;

      let unreadReviewsBadgeCount = 0;
      const reviewsNavBadge = document.getElementById('reviews-nav-badge');

      function updateReviewsBadge(count) {
        if (!reviewsNavBadge) return;
        if (typeof count === 'number') {
          unreadReviewsBadgeCount = Math.max(0, count);
        }
        if (unreadReviewsBadgeCount > 0 && activeSection !== 'reviews') {
          reviewsNavBadge.textContent = unreadReviewsBadgeCount > 9 ? '9+' : String(unreadReviewsBadgeCount);
          reviewsNavBadge.hidden = false;
        } else {
          reviewsNavBadge.hidden = true;
          reviewsNavBadge.textContent = '0';
        }
      }

      function clearReviewsBadge() {
        unreadReviewsBadgeCount = 0;
        try {
          localStorage.setItem('fastfood_admin_last_seen_review_time', String(Date.now()));
        } catch {}
        if (reviewsNavBadge) {
          reviewsNavBadge.hidden = true;
          reviewsNavBadge.textContent = '0';
        }
      }

      liveSocket?.on('review:new', (review) => {
        const target = review.target === 'driver' ? 'tài xế' : 'quán ăn';
        showToast(`Đánh giá mới từ ${review.customerName || 'khách hàng'} cho ${target}: ${review.rating}/5 sao.`);
        const cleanCode = String(review.orderCode || '').replace(/^#/, '');
        const normalizedReview = {
          ...review,
          orderCode: cleanCode,
          isNew: true,
        };
        const key = `${cleanCode}:${review.target}`;
        pendingReviewEvents.set(key, normalizedReview);
        renderedReviews = mergeReviews(renderedReviews, [normalizedReview]);
        reviewsLoaded = true;

        if (reviewsUiReady && activeSection === 'reviews') {
          renderOrderReviews(renderedReviews);
        } else {
          unreadReviewsBadgeCount += 1;
          updateReviewsBadge();
        }
        loadOrderReviews({ silent: true });
      });

      if (typeof window.initAdminChatInbox === 'function') {
        window.adminChatInbox = window.initAdminChatInbox({
          socket: liveSocket,
          token: serverToken || token,
          apiUrl: '<?= BASE_URL ?>/api/v1',
        });
      }

      let dashboardReady = false;
      const pendingOrderEvents = [];
      const pendingPaymentEvents = [];
      const realtimeStatus = document.getElementById('realtime-status');
      function setRealtimeStatus(connected) {
        if (!realtimeStatus) return;
        realtimeStatus.textContent = connected ? 'Đang trực tuyến' : 'Mất kết nối';
        realtimeStatus.classList.toggle('connected', connected);
        realtimeStatus.classList.toggle('disconnected', !connected);
      }
      setRealtimeStatus(true);

      if (liveSocket) {
        liveSocket.on('connect', () => {
          setRealtimeStatus(true);
          if (dashboardReady) refreshOrders();
          if (activeSection === 'reviews') loadOrderReviews({ silent: true });
        });
        liveSocket.on('disconnect', () => setRealtimeStatus(false));
        liveSocket.on('order:new', ({ order } = {}) => {
          if (!dashboardReady) {
            pendingOrderEvents.push({ type: 'new', order });
            return;
          }
          handleNewOrder(order);
        });
        liveSocket.on('order:updated', (update) => {
          if (!dashboardReady) {
            pendingOrderEvents.push({ type: 'updated', update });
            return;
          }
          handleOrderUpdate(update);
        });
        liveSocket.on('user:new', ({ user } = {}) => {
          handleNewUser(user);
        });
        liveSocket.on('payment:updated', (update) => {
          if (!dashboardReady) {
            pendingPaymentEvents.push(update);
            return;
          }
          handlePaymentUpdate(update);
        });
        liveSocket.on('notification:new', (notification) => {
          handleIncomingNotification(notification);
        });
        liveSocket.on('support:unread_count', ({ count } = {}) => {
          if (typeof window.updateMessagesNavBadge === 'function') {
            window.updateMessagesNavBadge(count);
          }
        });
        window.addEventListener('fastfood:notification-new', (event) => {
          if (event.detail) handleIncomingNotification(event.detail);
        });
      }

      let publishedContent = window.FASTFOOD_DATA || {};

      document.querySelector('.profile-copy strong').textContent = authenticatedUser.fullName;
      document.querySelector('.profile-copy span').textContent = authenticatedUser.email;
      document.getElementById('admin-profile-clickable')?.addEventListener('click', () => {
        if (confirm('Bạn có muốn đăng xuất khỏi trang quản trị không?')) {
          document.getElementById('logout-button')?.click();
        }
      });
      document.getElementById('logout-button').addEventListener('click', () => {
        sessionStorage.removeItem(tokenKey);
        for (const key of ['fastfood_user', 'fastfood_cart', 'fastfood_orders', 'fastfood_active_order', 'fastfood_applied_coupon', 'fastfood_available_coupons']) {
          sessionStorage.removeItem(key);
        }
        window.location.href = '<?= BASE_URL ?>/admin/logout.php';
      });

      const sections = {
        dashboard: {
          title: 'Tổng quan hệ thống', description: 'Theo dõi hoạt động kinh doanh và quản lý dữ liệu của bạn.',
          tableTitle: 'Sản phẩm gần đây', subtitle: 'Danh sách sản phẩm được cập nhật mới nhất', collection: 'products',
          goal: 'Theo dõi doanh thu, đơn hàng và sản phẩm nổi bật để nắm bắt tình hình kinh doanh trong tuần.',
          metricLabel: 'đơn mới trong 7 ngày',
        },
        categories: {
          title: 'Quản lý danh mục', description: 'Sắp xếp và cập nhật các danh mục món ăn trên hệ thống.',
          tableTitle: 'Danh sách danh mục', subtitle: 'Quản lý các nhóm sản phẩm đang hiển thị', collection: 'categories',
          goal: 'Phân nhóm món ăn rõ ràng để khách dễ tìm kiếm; rà soát danh mục đang hoạt động và số sản phẩm thuộc từng nhóm.',
          metricLabel: 'danh mục đang hoạt động',
        },
        products: {
          title: 'Quản lý sản phẩm', description: 'Theo dõi thực đơn và tình trạng kinh doanh của sản phẩm.',
          tableTitle: 'Danh sách sản phẩm', subtitle: 'Tất cả sản phẩm trên hệ thống', collection: 'products',
          goal: 'Cập nhật tên món, danh mục, quán, giá bán và tình trạng còn hàng để thực đơn hiển thị chính xác.',
          metricLabel: 'sản phẩm đang bán',
        },
        restaurants: {
          title: 'Quản lý quán ăn', description: 'Cập nhật địa chỉ và đường dẫn của các quán trên website.',
          tableTitle: 'Danh sách quán ăn', subtitle: 'Thông tin quán được hiển thị trên FASTFOOD', collection: 'restaurants',
          goal: 'Quản lý thông tin, địa chỉ và trạng thái hiển thị của từng quán để khách đặt món đúng địa điểm.',
          metricLabel: 'quán đang hoạt động',
        },
        orders: {
          title: 'Quản lý đơn hàng', description: 'Theo dõi tiến độ và thông tin các đơn hàng gần đây.',
          tableTitle: 'Danh sách đơn hàng', subtitle: 'Đơn hàng mới nhất trên FASTFOOD', collection: 'orders',
          goal: 'Theo dõi trạng thái đơn từ lúc xác nhận đến khi giao xong; xử lý đơn đang chờ và cập nhật trạng thái kịp thời.',
          metricLabel: 'đơn đang chờ xác nhận',
        },
        users: {
          title: 'Quản lý người dùng', description: 'Xem và quản lý thông tin tài khoản trên hệ thống.',
          tableTitle: 'Danh sách người dùng', subtitle: 'Tài khoản khách hàng và đối tác', collection: 'users',
          goal: 'Quản lý thông tin liên hệ, vai trò và trạng thái tài khoản để duy trì dữ liệu người dùng chính xác.',
          metricLabel: 'tài khoản đang hoạt động',
        },
      };
      const schemas = {
        categories: {
          singular: 'danh mục', statusOptions: ['Đang hoạt động', 'Đã ẩn'],
          columns: [{ key: 'name', label: 'Tên danh mục' }, { key: 'description', label: 'Mô tả' }, { key: 'itemCount', label: 'Số sản phẩm' }, { key: 'status', label: 'Trạng thái' }],
          fields: [{ key: 'name', label: 'Tên danh mục', required: true }, { key: 'description', label: 'Mô tả' }, { key: 'itemCount', label: 'Số sản phẩm', type: 'number', min: 0 }, { key: 'status', label: 'Trạng thái', type: 'status' }],
        },
        products: {
          singular: 'sản phẩm', statusOptions: ['Đang bán', 'Tạm hết'],
          columns: [{ key: 'name', label: 'Sản phẩm' }, { key: 'category', label: 'Danh mục' }, { key: 'price', label: 'Giá bán' }, { key: 'status', label: 'Trạng thái' }],
          fields: [{ key: 'name', label: 'Tên sản phẩm', required: true }, { key: 'description', label: 'Mô tả sản phẩm', type: 'textarea', rows: 4, placeholder: 'Nhập mô tả chi tiết cho sản phẩm...' }, { key: 'category', label: 'Danh mục', required: true }, { key: 'restaurant', label: 'Nhà hàng', required: true }, { key: 'address', label: 'Địa chỉ món ăn', required: true }, { key: 'image', label: 'URL ảnh món ăn', type: 'image' }, { key: 'price', label: 'Giá gốc (đ)', type: 'number', min: 0, required: true }, { key: 'discountPrice', label: 'Giá ưu đãi (đ, 0 = không giảm)', type: 'number', min: 0 }, { key: 'status', label: 'Trạng thái', type: 'status' }],
        },
        restaurants: {
          singular: 'quán ăn', statusOptions: ['Đang hoạt động', 'Đã ẩn'],
          columns: [{ key: 'name', label: 'Tên quán ăn' }, { key: 'address', label: 'Địa chỉ' }, { key: 'url', label: 'URL quán ăn' }, { key: 'status', label: 'Trạng thái' }],
          fields: [{ key: 'name', label: 'Tên quán ăn', required: true }, { key: 'address', label: 'Địa chỉ', required: true }, { key: 'url', label: 'URL quán ăn', type: 'url' }, { key: 'status', label: 'Trạng thái', type: 'status' }],
        },
        orders: {
          singular: 'đơn hàng', statusOptions: ['Chờ xác nhận', 'Đang chuẩn bị', 'Đang giao', 'Đã giao', 'Đã hủy'],
          columns: [{ key: 'orderNo', label: 'Mã đơn hàng' }, { key: 'customer', label: 'Khách hàng' }, { key: 'restaurant', label: 'Nhà hàng' }, { key: 'total', label: 'Tổng tiền' }, { key: 'paymentLabel', label: 'Thanh toán' }, { key: 'date', label: 'Ngày đặt' }, { key: 'status', label: 'Trạng thái' }],
          fields: [{ key: 'status', label: 'Trạng thái', type: 'status' }],
        },
        users: {
          singular: 'người dùng', statusOptions: ['Đang hoạt động', 'Không hoạt động', 'Đã khóa'],
          columns: [{ key: 'name', label: 'Họ và tên' }, { key: 'email', label: 'Email' }, { key: 'phone', label: 'Số điện thoại' }, { key: 'role', label: 'Vai trò' }, { key: 'status', label: 'Trạng thái' }],
          fields: [{ key: 'name', label: 'Họ và tên', required: true }, { key: 'email', label: 'Email', type: 'email', required: true }, { key: 'phone', label: 'Số điện thoại', type: 'tel' }, { key: 'role', label: 'Vai trò', required: true }, { key: 'status', label: 'Trạng thái', type: 'status' }],
        },
      };
      const seedData = {
        restaurants: (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.restaurants))
          ? window.FASTFOOD_DATA.restaurants
          : [],
        categories: (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.categories))
          ? window.FASTFOOD_DATA.categories
          : [],
        products: (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.products))
          ? window.FASTFOOD_DATA.products
          : [],
        orders: (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.orders))
          ? window.FASTFOOD_DATA.orders
          : [],
        users: (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.users))
          ? window.FASTFOOD_DATA.users
          : [],
      };

      let data = {
        restaurants: [...seedData.restaurants],
        categories: [...seedData.categories],
        products: [...seedData.products],
        orders: [...seedData.orders],
        users: [...seedData.users],
      };

      let activeSection = 'dashboard';
      let categoriesViewMode = 'table';
      let currentPage = 1;
      let searchTerm = '';
      let statusFilter = '';
      let tableExtraFilter = '';
      let tableDateFrom = '';
      let tableDateTo = '';
      let editingId = null;
      let imagePreviewObjectUrl = null;
      const tableHead = document.getElementById('table-head');
      const tableBody = document.getElementById('table-body');
      const filterSelect = document.getElementById('status-filter');
      const chatInbox = document.getElementById('chat-inbox');
      const aiBotSection = document.getElementById('ai-bot-section');
      const tablePanel = document.getElementById('table-title').closest('.table-panel');
      const reviewsSection = document.getElementById('reviews-section');
      const bestsellerSection = document.getElementById('bestseller-section');
      const flashSaleSection = document.getElementById('flash-sale-section');
      const bannersSection = document.getElementById('banners-section');
      const adPopupsSection = document.getElementById('ad-popups-section');
      const statsSection = document.getElementById('stats-section');
      const footerSettingsSection = document.getElementById('footer-settings-section');
      const reviewsList = document.getElementById('reviews-list');
      const reviewsCount = document.getElementById('reviews-count');
      document.querySelectorAll('.reviews-view-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          const mode = btn.dataset.reviewsView === 'grid' ? 'grid' : 'list';
          document.querySelectorAll('.reviews-view-btn').forEach((b) => {
            b.classList.toggle('active', b === btn);
          });
          if (reviewsList) {
            reviewsList.classList.toggle('view-list', mode === 'list');
          }
        });
      });
      reviewsUiReady = true;
      const dialog = document.getElementById('record-dialog');
      const form = document.getElementById('record-form');

      function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
          '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        })[char]);
      }

      function showToast(message, isError = false) {
        let container = document.getElementById('toast-container');
        if (!container) {
          container = document.createElement('div');
          container.id = 'toast-container';
          document.body.appendChild(container);
        }
        const toast = document.createElement('div');
        toast.className = `toast${isError ? ' error' : ''}`;
        toast.style.display = 'flex';
        toast.style.alignItems = 'center';
        toast.style.gap = '8px';
        const iconSpan = document.createElement('span');
        iconSpan.style.display = 'inline-flex';
        iconSpan.style.flexShrink = '0';
        iconSpan.innerHTML = ffIcon(isError ? 'alert' : 'check', 16);
        const msgSpan = document.createElement('span');
        msgSpan.textContent = String(message || '').replace(/^[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}\u2705\u26A0\uFE0F\s]+/u, '');
        toast.append(iconSpan, msgSpan);
        container.appendChild(toast);
        window.setTimeout(() => toast.remove(), 3400);
      }

      let reviewFilterValue = 'all';
      let reviewSearchTerm = '';
      let reviewDateFrom = '';
      let reviewDateTo = '';

      async function loadOrderReviews(options = {}) {
        const requestId = ++reviewsRequestId;
        let rawOrderReviews = (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.reviews)) ? window.FASTFOOD_DATA.reviews : [];
        let rawProdReviews = (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.productReviews)) ? window.FASTFOOD_DATA.productReviews : [];

        if (!options.skipFetch) {
          try {
            const [orderResponse, productResponse] = await Promise.all([
              fetch('api.php?action=get_order_reviews'),
              fetch('api.php?action=get_product_reviews')
            ]);
            const [orderResult, productResult] = await Promise.all([orderResponse.json(), productResponse.json()]);
            if (orderResponse.ok && orderResult.success && Array.isArray(orderResult.data?.order_reviews)) {
              rawOrderReviews = orderResult.data.order_reviews;
              if (window.FASTFOOD_DATA) window.FASTFOOD_DATA.reviews = rawOrderReviews;
            } else {
              throw new Error(orderResult.message || 'Không thể tải đánh giá quán.');
            }
            if (productResponse.ok && productResult.success && Array.isArray(productResult.data?.product_reviews)) {
              rawProdReviews = productResult.data.product_reviews;
              if (window.FASTFOOD_DATA) window.FASTFOOD_DATA.productReviews = rawProdReviews;
            } else {
              throw new Error(productResult.message || 'Không thể tải đánh giá món ăn.');
            }
          } catch (error) {
            console.warn('[loadOrderReviews]', error);
          }
        }
        if (requestId !== reviewsRequestId) return;

        const mappedOrders = rawOrderReviews.map(r => ({
          id: 'ord_' + r.id,
          rawId: r.id,
          orderCode: r.order_code || r.order_id || '',
          customerName: r.customer_name || 'Khách hàng',
          restaurantName: r.restaurant_name || '',
          target: r.target || 'restaurant',
          rating: Number(r.rating || 5),
          comment: r.comment || '',
          replyContent: r.reply_from_restaurant || '',
          isApproved: Number(r.is_approved ?? 1) === 1,
          submittedAt: r.created_at || new Date().toISOString()
        }));

        const mappedProducts = rawProdReviews.map(pr => ({
          id: 'prod_' + pr.id,
          rawId: Number(pr.id),
          productId: Number(pr.product_id),
          productName: pr.product_name || ('Món #' + pr.product_id),
          customerName: pr.customer_name || 'Thực khách FASTFOOD',
          target: 'product',
          rating: Number(pr.rating || 5),
          comment: pr.comment || '',
          variantInfo: pr.variant_info || '',
          replyContent: pr.reply_content || '',
          isVerifiedPurchase: Number(pr.is_verified_purchase) === 1,
          isApproved: Number(pr.is_approved ?? 1) === 1,
          helpfulCount: Number(pr.helpful_count || 0),
          submittedAt: pr.created_at || new Date().toISOString()
        }));

        renderedReviews = [...mappedProducts, ...mappedOrders].sort((a, b) => (
          new Date(b.submittedAt || 0).getTime() - new Date(a.submittedAt || 0).getTime()
        ));

        reviewsLoaded = true;
        let lastSeenReviewMs = Number(localStorage.getItem('fastfood_admin_last_seen_review_time') || 0);
        if (!lastSeenReviewMs) {
          lastSeenReviewMs = Date.now();
          try { localStorage.setItem('fastfood_admin_last_seen_review_time', String(lastSeenReviewMs)); } catch {}
        }
        const unseenReviewsCount = renderedReviews.filter((r) => {
          const ts = new Date(r.submittedAt || 0).getTime();
          return !Number.isNaN(ts) && ts > lastSeenReviewMs;
        }).length;
        updateReviewsBadge(unseenReviewsCount);
        if (activeSection === 'reviews' || options.forceRender) {
          renderOrderReviews(renderedReviews);
        }
      }

      function mergeReviews(...groups) {
        const byKey = new Map();
        groups.flat().forEach((review) => {
          if (review?.target === 'product' && review?.rawId) {
            byKey.set(`product:${review.rawId}`, review);
          } else if (review?.orderCode && ['driver', 'restaurant'].includes(review.target)) {
            const cleanCode = String(review.orderCode).replace(/^#/, '');
            const existing = byKey.get(`${cleanCode}:${review.target}`);
            byKey.set(`${cleanCode}:${review.target}`, {
              ...existing,
              ...review,
              orderCode: cleanCode,
              isNew: review.isNew || existing?.isNew || false,
            });
          }
        });
        return [...byKey.values()].sort((first, second) => (
          new Date(second.submittedAt || 0).getTime() - new Date(first.submittedAt || 0).getTime()
        ));
      }

      function openReviewReplyDialog(review) {
        return new Promise((resolve) => {
          const dialog = document.getElementById('review-reply-dialog');
          const form = document.getElementById('review-reply-form');
          const textarea = document.getElementById('review-reply-text');
          const description = document.getElementById('review-reply-description');
          const finish = (value) => {
            dialog.removeEventListener('close', onClose);
            form.removeEventListener('submit', onSubmit);
            resolve(value);
          };
          const onClose = () => finish(null);
          const onSubmit = (event) => {
            event.preventDefault();
            const reply = textarea.value.trim();
            if (!reply) {
              textarea.focus();
              showToast('Vui lòng nhập nội dung phản hồi.', true);
              return;
            }
            finish(reply);
            dialog.close();
          };

          description.textContent = `Phản hồi đánh giá của ${review.customerName || 'khách hàng'}.`;
          textarea.value = review.replyContent || '';
          document.getElementById('review-reply-close').onclick = () => dialog.close();
          document.getElementById('review-reply-cancel').onclick = () => dialog.close();
          dialog.addEventListener('close', onClose);
          form.addEventListener('submit', onSubmit);
          dialog.showModal();
          requestAnimationFrame(() => textarea.focus());
        });
      }

      function renderOrderReviews(reviews) {
        renderedReviews = reviews;
        let filtered = reviews;
        if (reviewFilterValue === 'product' || reviewFilterValue === 'driver' || reviewFilterValue === 'restaurant') {
          filtered = filtered.filter((r) => r.target === reviewFilterValue);
        } else if (['1', '2', '3', '4', '5'].includes(reviewFilterValue)) {
          filtered = filtered.filter((r) => Number(r.rating) === Number(reviewFilterValue));
        }
        if (reviewSearchTerm) {
          filtered = filtered.filter((r) =>
            String(r.orderCode || '').toLocaleLowerCase('vi').includes(reviewSearchTerm)
            || String(r.productName || '').toLocaleLowerCase('vi').includes(reviewSearchTerm)
            || String(r.customerName || '').toLocaleLowerCase('vi').includes(reviewSearchTerm)
            || String(r.restaurantName || '').toLocaleLowerCase('vi').includes(reviewSearchTerm)
            || String(r.comment || '').toLocaleLowerCase('vi').includes(reviewSearchTerm)
          );
        }
        if (reviewDateFrom || reviewDateTo) {
          filtered = filtered.filter((r) => {
            const d = new Date(r.submittedAt || '');
            if (Number.isNaN(d.getTime())) return false;
            const key = vietnamDateKey(d);
            if (reviewDateFrom && key < reviewDateFrom) return false;
            if (reviewDateTo && key > reviewDateTo) return false;
            return true;
          });
        }

        reviewsCount.textContent = `${filtered.length} / ${reviews.length} đánh giá`;
        reviewsList.replaceChildren();
        if (!filtered.length) {
          const empty = document.createElement('p');
          empty.className = 'reviews-empty';
          empty.textContent = reviews.length === 0
            ? 'Chưa có đánh giá nào từ khách hàng.'
            : 'Không tìm thấy đánh giá phù hợp với tìm kiếm hoặc bộ lọc.';
          reviewsList.appendChild(empty);
          return;
        }

        filtered.forEach((review) => {
          const card = document.createElement('article');
          card.className = `review-card${review.isNew ? ' just-added' : ''}`;
          if (review.isApproved === false) {
            card.style.opacity = '0.62';
            card.style.borderStyle = 'dashed';
          }

          const top = document.createElement('div');
          top.className = 'review-card-top';
          const customer = document.createElement('div');
          customer.className = 'review-customer';
          const name = document.createElement('strong');
          name.textContent = review.customerName || 'Khách hàng';
          if (review.isNew) {
            const newTag = document.createElement('span');
            newTag.className = 'new-tag';
            newTag.textContent = 'MỚI';
            name.appendChild(newTag);
          }
          const subMeta = document.createElement('span');
          if (review.target === 'product') {
            subMeta.textContent = review.isVerifiedPurchase ? '✓ Đã mua hàng' : 'Đánh giá trực tiếp';
            if (review.isApproved === false) subMeta.textContent += ' · Đang ẩn';
          } else {
            subMeta.textContent = `Đơn #${review.orderCode || ''}`;
            if (review.isApproved === false) subMeta.textContent += ' · Đang ẩn';
          }
          customer.append(name, subMeta);

          const target = document.createElement('span');
          target.className = 'review-target';
          if (review.target === 'product') {
            const link = document.createElement('a');
            link.href = `../food-detail.php?id=${review.productId}`;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.style.color = '#ea580c';
            link.style.fontWeight = '700';
            link.style.textDecoration = 'none';
            link.style.display = 'inline-flex';
            link.style.alignItems = 'center';
            link.style.gap = '5px';
            link.innerHTML = `${ffIcon('utensils', 14)}<span>${escapeHtml(review.productName)}</span>`;
            target.appendChild(link);
          } else {
            target.style.display = 'inline-flex';
            target.style.alignItems = 'center';
            target.style.gap = '5px';
            target.innerHTML = review.target === 'driver'
              ? `${ffIcon('truck', 14)}<span>Tài xế</span>`
              : `${ffIcon('store', 14)}<span>Quán · ${escapeHtml(review.restaurantName || '')}</span>`;
          }
          top.append(customer, target);

          const stars = document.createElement('div');
          stars.className = 'review-stars';
          stars.setAttribute('aria-label', `${review.rating} trên 5 sao`);
          stars.textContent = `${'★'.repeat(Math.max(0, Math.min(5, Number(review.rating) || 0)))}${'☆'.repeat(5 - Math.max(0, Math.min(5, Number(review.rating) || 0)))}`;

          const comment = document.createElement('p');
          comment.className = 'review-comment';
          comment.textContent = (review.variantInfo ? `[${review.variantInfo}] ` : '') + (review.comment || 'Khách hàng không để lại nhận xét.');

          card.append(top, stars, comment);

          if (review.replyContent) {
            const replyBox = document.createElement('div');
            replyBox.style.cssText = 'background:#fff7ed;border-left:3px solid #ea580c;padding:8px 12px;border-radius:0 8px 8px 0;margin:8px 0;font-size:13px;color:#431407;';
            const replyStrong = document.createElement('strong');
            replyStrong.style.cssText = 'color:#c2410c;display:inline-flex;align-items:center;gap:5px;vertical-align:middle;margin-right:4px;';
            replyStrong.innerHTML = `${ffIcon('store', 14)}<span>Phản hồi của quán:</span>`;
            replyBox.append(replyStrong, document.createTextNode(review.replyContent));
            card.appendChild(replyBox);
          }

          const meta = document.createElement('div');
          meta.className = 'review-card-meta';
          meta.style.cssText = 'display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;';
          const submittedAt = new Date(review.submittedAt || '');
          const timeText = document.createElement('span');
          timeText.textContent = Number.isNaN(submittedAt.getTime())
            ? ''
            : submittedAt.toLocaleString('vi-VN', { dateStyle: 'medium', timeStyle: 'short' });
          meta.appendChild(timeText);

          if (review.target === 'product' || review.target === 'restaurant') {
            const actions = document.createElement('div');
            actions.style.cssText = 'display:flex;gap:6px;flex-wrap:wrap;';
            const isProductReview = review.target === 'product';
            const reviewAction = (action) => `${action}_${isProductReview ? 'product' : 'order'}_review`;

            const replyBtn = document.createElement('button');
            replyBtn.type = 'button';
            replyBtn.className = 'action-button';
            replyBtn.innerHTML = `${ffIcon('message', 13)}<span>Phản hồi</span>`;
            replyBtn.onclick = async () => {
              const txt = await openReviewReplyDialog(review);
              if (!txt) return;
              const r = await fetch('api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: reviewAction('reply'), review_id: review.rawId, reply_content: txt.trim() })
              });
              const j = await r.json();
              if (j.success) {
                showToast(j.message);
                loadOrderReviews({ forceRender: true });
              } else showToast(j.message || 'Lỗi gửi phản hồi.', true);
            };

            const toggleBtn = document.createElement('button');
            toggleBtn.type = 'button';
            toggleBtn.className = 'action-button';
            toggleBtn.innerHTML = review.isApproved
              ? `${ffIcon('eye-off', 13)}<span>Ẩn</span>`
              : `${ffIcon('eye', 13)}<span>Hiện</span>`;
            toggleBtn.onclick = async () => {
              const r = await fetch('api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: reviewAction('toggle'), review_id: review.rawId })
              });
              const j = await r.json();
              if (j.success) {
                showToast(j.message);
                loadOrderReviews({ forceRender: true });
              } else showToast(j.message || 'Lỗi cập nhật.', true);
            };

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'action-button delete';
            delBtn.innerHTML = `${ffIcon('trash', 13)}<span>Xóa</span>`;
            delBtn.onclick = async () => {
              if (!confirm(isProductReview ? 'Xóa đánh giá món ăn này?' : 'Xóa đánh giá quán này?')) return;
              const r = await fetch('api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: reviewAction('delete'), review_id: review.rawId })
              });
              const j = await r.json();
              if (j.success) {
                showToast(j.message);
                loadOrderReviews({ forceRender: true });
              } else showToast(j.message || 'Lỗi khi xóa.', true);
            };

            actions.append(replyBtn, toggleBtn, delBtn);
            meta.appendChild(actions);
          }

          card.appendChild(meta);
          reviewsList.appendChild(card);
        });
      }

      document.getElementById('reviews-filter')?.addEventListener('change', (event) => {
        reviewFilterValue = event.target.value;
        renderOrderReviews(renderedReviews);
      });

      document.getElementById('reviews-search-input')?.addEventListener('input', (event) => {
        reviewSearchTerm = event.target.value.trim().toLocaleLowerCase('vi');
        renderOrderReviews(renderedReviews);
      });

      function formatYmdToDmy(ymd) {
        if (!ymd || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return '';
        const [y, m, d] = ymd.split('-');
        return `${d}/${m}/${y}`;
      }

      function parseDmyToYmd(dmy) {
        const match = String(dmy || '').trim().match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
        if (!match) return '';
        const day = Number(match[1]);
        const month = Number(match[2]);
        const year = Number(match[3]);
        const dt = new Date(year, month - 1, day);
        if (dt.getFullYear() !== year || dt.getMonth() !== month - 1 || dt.getDate() !== day) return '';
        return `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
      }

      function setReviewDateInputs(fromYmd, toYmd) {
        const fromEl = document.getElementById('reviews-date-from');
        const toEl = document.getElementById('reviews-date-to');
        const fromNative = document.getElementById('reviews-date-from-native');
        const toNative = document.getElementById('reviews-date-to-native');
        if (fromEl) fromEl.value = formatYmdToDmy(fromYmd);
        if (toEl) toEl.value = formatYmdToDmy(toYmd);
        if (fromNative) fromNative.value = fromYmd || '';
        if (toNative) toNative.value = toYmd || '';
      }

      function autoFormatDmyInput(inputEl) {
        const digits = inputEl.value.replace(/\D/g, '').slice(0, 8);
        let formatted = digits;
        if (digits.length > 4) {
          formatted = `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
        } else if (digits.length > 2) {
          formatted = `${digits.slice(0, 2)}/${digits.slice(2)}`;
        }
        inputEl.value = formatted;
      }

      document.getElementById('reviews-time-preset')?.addEventListener('change', (event) => {
        const preset = event.target.value;
        const now = new Date();
        const todayKey = vietnamDateKey(now);

        if (preset === 'all') {
          reviewDateFrom = '';
          reviewDateTo = '';
        } else if (preset === 'today') {
          reviewDateFrom = todayKey;
          reviewDateTo = todayKey;
        } else if (preset === '7d') {
          const d = new Date(now);
          d.setDate(d.getDate() - 6);
          reviewDateFrom = vietnamDateKey(d);
          reviewDateTo = todayKey;
        } else if (preset === '30d') {
          const d = new Date(now);
          d.setDate(d.getDate() - 29);
          reviewDateFrom = vietnamDateKey(d);
          reviewDateTo = todayKey;
        } else if (preset === 'this_month') {
          reviewDateFrom = todayKey.slice(0, 7) + '-01';
          reviewDateTo = todayKey;
        }
        if (preset !== 'custom') {
          setReviewDateInputs(reviewDateFrom, reviewDateTo);
        }
        renderOrderReviews(renderedReviews);
      });

      function handleReviewCustomDateChange() {
        const fromEl = document.getElementById('reviews-date-from');
        const toEl = document.getElementById('reviews-date-to');
        const fromNative = document.getElementById('reviews-date-from-native');
        const toNative = document.getElementById('reviews-date-to-native');
        const presetEl = document.getElementById('reviews-time-preset');

        reviewDateFrom = fromEl ? parseDmyToYmd(fromEl.value) : '';
        reviewDateTo = toEl ? parseDmyToYmd(toEl.value) : '';
        if (fromNative) fromNative.value = reviewDateFrom;
        if (toNative) toNative.value = reviewDateTo;
        if (presetEl) {
          presetEl.value = (reviewDateFrom || reviewDateTo) ? 'custom' : 'all';
        }
        renderOrderReviews(renderedReviews);
      }

      ['reviews-date-from', 'reviews-date-to'].forEach((id) => {
        const el = document.getElementById(id);
        el?.addEventListener('input', () => {
          autoFormatDmyInput(el);
          if (el.value.length === 10 || el.value.length === 0) {
            handleReviewCustomDateChange();
          }
        });
        el?.addEventListener('change', handleReviewCustomDateChange);
      });

      [
        ['reviews-date-from-btn', 'reviews-date-from-native', 'reviews-date-from'],
        ['reviews-date-to-btn', 'reviews-date-to-native', 'reviews-date-to'],
      ].forEach(([btnId, nativeId, textId]) => {
        const btn = document.getElementById(btnId);
        const nativeEl = document.getElementById(nativeId);
        const textEl = document.getElementById(textId);
        btn?.addEventListener('click', () => {
          if (!nativeEl) return;
          if (typeof nativeEl.showPicker === 'function') {
            nativeEl.showPicker();
          } else {
            nativeEl.click();
          }
        });
        nativeEl?.addEventListener('change', () => {
          if (textEl) {
            textEl.value = formatYmdToDmy(nativeEl.value);
          }
          handleReviewCustomDateChange();
        });
      });

      document.getElementById('btn-reset-reviews-filter')?.addEventListener('click', () => {
        reviewFilterValue = 'all';
        reviewSearchTerm = '';
        reviewDateFrom = '';
        reviewDateTo = '';
        const filterEl = document.getElementById('reviews-filter');
        const searchEl = document.getElementById('reviews-search-input');
        const presetEl = document.getElementById('reviews-time-preset');
        if (filterEl) filterEl.value = 'all';
        if (searchEl) searchEl.value = '';
        if (presetEl) presetEl.value = 'all';
        setReviewDateInputs('', '');
        renderOrderReviews(renderedReviews);
      });

      // === BỘ LỌC & TÌM KIẾM CHO BẢNG DANH MỤC, SẢN PHẨM, ĐƠN HÀNG, NGƯỜI DÙNG ===
      function setTableDateInputs(fromYmd, toYmd) {
        const fromEl = document.getElementById('table-date-from');
        const toEl = document.getElementById('table-date-to');
        const fromNative = document.getElementById('table-date-from-native');
        const toNative = document.getElementById('table-date-to-native');
        if (fromEl) fromEl.value = formatYmdToDmy(fromYmd);
        if (toEl) toEl.value = formatYmdToDmy(toYmd);
        if (fromNative) fromNative.value = fromYmd || '';
        if (toNative) toNative.value = toYmd || '';
      }

      document.getElementById('table-search-input')?.addEventListener('input', (event) => {
        searchTerm = event.target.value.trim().toLocaleLowerCase('vi');
        const topSearch = document.getElementById('search-input');
        if (topSearch) topSearch.value = event.target.value;
        currentPage = 1;
        renderTable();
      });

      document.getElementById('table-extra-filter')?.addEventListener('change', (event) => {
        tableExtraFilter = event.target.value;
        currentPage = 1;
        renderTable();
      });

      document.getElementById('table-time-preset')?.addEventListener('change', (event) => {
        const preset = event.target.value;
        const now = new Date();
        const todayKey = vietnamDateKey(now);

        if (preset === 'all') {
          tableDateFrom = '';
          tableDateTo = '';
        } else if (preset === 'today') {
          tableDateFrom = todayKey;
          tableDateTo = todayKey;
        } else if (preset === '7d') {
          const d = new Date(now);
          d.setDate(d.getDate() - 6);
          tableDateFrom = vietnamDateKey(d);
          tableDateTo = todayKey;
        } else if (preset === '30d') {
          const d = new Date(now);
          d.setDate(d.getDate() - 29);
          tableDateFrom = vietnamDateKey(d);
          tableDateTo = todayKey;
        } else if (preset === 'this_month') {
          tableDateFrom = todayKey.slice(0, 7) + '-01';
          tableDateTo = todayKey;
        }
        if (preset !== 'custom') {
          setTableDateInputs(tableDateFrom, tableDateTo);
        }
        currentPage = 1;
        renderTable();
      });

      function handleTableCustomDateChange() {
        const fromEl = document.getElementById('table-date-from');
        const toEl = document.getElementById('table-date-to');
        const fromNative = document.getElementById('table-date-from-native');
        const toNative = document.getElementById('table-date-to-native');
        const presetEl = document.getElementById('table-time-preset');

        tableDateFrom = fromEl ? parseDmyToYmd(fromEl.value) : '';
        tableDateTo = toEl ? parseDmyToYmd(toEl.value) : '';
        if (fromNative) fromNative.value = tableDateFrom;
        if (toNative) toNative.value = tableDateTo;
        if (presetEl) {
          presetEl.value = (tableDateFrom || tableDateTo) ? 'custom' : 'all';
        }
        currentPage = 1;
        renderTable();
      }

      ['table-date-from', 'table-date-to'].forEach((id) => {
        const el = document.getElementById(id);
        el?.addEventListener('input', () => {
          autoFormatDmyInput(el);
          if (el.value.length === 10 || el.value.length === 0) {
            handleTableCustomDateChange();
          }
        });
        el?.addEventListener('change', handleTableCustomDateChange);
      });

      [
        ['table-date-from-btn', 'table-date-from-native', 'table-date-from'],
        ['table-date-to-btn', 'table-date-to-native', 'table-date-to'],
      ].forEach(([btnId, nativeId, textId]) => {
        const btn = document.getElementById(btnId);
        const nativeEl = document.getElementById(nativeId);
        const textEl = document.getElementById(textId);
        btn?.addEventListener('click', () => {
          if (!nativeEl) return;
          if (typeof nativeEl.showPicker === 'function') {
            nativeEl.showPicker();
          } else {
            nativeEl.click();
          }
        });
        nativeEl?.addEventListener('change', () => {
          if (textEl) {
            textEl.value = formatYmdToDmy(nativeEl.value);
          }
          handleTableCustomDateChange();
        });
      });

      document.getElementById('btn-reset-table-filter')?.addEventListener('click', () => {
        searchTerm = '';
        statusFilter = '';
        tableExtraFilter = '';
        tableDateFrom = '';
        tableDateTo = '';
        const topSearch = document.getElementById('search-input');
        const tableSearch = document.getElementById('table-search-input');
        const extraEl = document.getElementById('table-extra-filter');
        const presetEl = document.getElementById('table-time-preset');
        if (topSearch) topSearch.value = '';
        if (tableSearch) tableSearch.value = '';
        if (filterSelect) filterSelect.value = '';
        if (extraEl) extraEl.value = '';
        if (presetEl) presetEl.value = 'all';
        setTableDateInputs('', '');
        currentPage = 1;
        renderTable();
      });

      function toOrderRecord(order) {
        const orderDate = new Date(order.createdAt || '');
        const vietnamDate = Number.isNaN(orderDate.getTime()) ? '' : vietnamDateKey(orderDate);
        const statusText = order.statusText || ({
          pending: 'Chờ xác nhận',
          preparing: 'Đang chuẩn bị',
          delivering: 'Đang giao',
          delivered: 'Đã giao',
          cancelled: 'Đã hủy',
        })[order.status] || order.status;
        return {
          ...order,
          id: String(order.id),
          orderNo: `#${order.id}`,
          customer: order.recipient?.name || 'Khách hàng',
          restaurant: order.restaurantName || 'FASTFOOD Partner',
          total: Number(order.total) || 0,
          paymentMethod: String(order.paymentMethod || '').toLowerCase(),
          paymentStatus: String(order.paymentStatus || 'pending').toLowerCase(),
          paymentLabel: order.paymentStatus === 'completed' ? 'Đã thanh toán'
            : String(order.paymentMethod || '').toLowerCase() === 'momo' ? 'Chờ MoMo'
              : String(order.paymentMethod || '').toLowerCase() === 'banking' ? 'Chờ QR' : 'COD',
          date: vietnamDate || String(order.createdAt || '').slice(0, 10),
          status: statusText || 'Chờ xác nhận',
        };
      }

      function formatVietnamDateTime(value) {
        let raw = String(value || '').trim();
        if (!raw) return '—';
        if (/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/.test(raw)) {
          raw = raw.replace(' ', 'T') + (raw.length === 16 ? ':00+07:00' : '+07:00');
        }
        const date = new Date(raw);
        if (Number.isNaN(date.getTime())) return String(value || '');
        return new Intl.DateTimeFormat('vi-VN', {
          timeZone: 'Asia/Ho_Chi_Minh',
          day: '2-digit',
          month: '2-digit',
          year: 'numeric',
          hour: '2-digit',
          minute: '2-digit',
          second: '2-digit',
          hourCycle: 'h23',
        }).format(date);
      }

      async function refreshOrders() {
        try {
          const res = await fetch('api.php?action=get_all_data');
          const result = await res.json();
          if (result.success && result.data && Array.isArray(result.data.orders)) {
            data.orders = result.data.orders;
            renderAll();
          }
        } catch (error) {
          console.warn('[refreshOrders]', error);
        }
      }

      function saveRealtimeSnapshot() {
        try {
          localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
        } catch (error) {
          showToast('Không thể lưu bản sao dữ liệu realtime trên trình duyệt.', true);
        }
      }

      // ===== ADMIN NOTIFICATIONS & REAL-TIME ALERTS =====
      let adminNotifications = [];
      let unreadNotifCount = 0;
      let unreadOrdersBadgeCount = 0;
      const notifBellBtn = document.getElementById('notif-bell-btn');
      const notifDropdown = document.getElementById('notif-dropdown');
      const notifBellBadge = document.getElementById('notif-bell-badge');
      const notifUnreadTag = document.getElementById('notif-unread-tag');
      const notifList = document.getElementById('notif-list');
      const notifMarkAllBtn = document.getElementById('notif-mark-all-btn');
      const ordersNavBadge = document.getElementById('orders-nav-badge');

      function updateOrdersNavBadge() {
        if (!ordersNavBadge) return;
        if (unreadOrdersBadgeCount > 0) {
          ordersNavBadge.textContent = unreadOrdersBadgeCount > 9 ? '9+' : String(unreadOrdersBadgeCount);
          ordersNavBadge.hidden = false;
        } else {
          ordersNavBadge.hidden = true;
          ordersNavBadge.textContent = '0';
        }
      }

      function updateNotifBellBadge() {
        unreadNotifCount = adminNotifications.filter((n) => !n.isRead).length;
        if (notifBellBadge) {
          if (unreadNotifCount > 0) {
            notifBellBadge.textContent = unreadNotifCount > 99 ? '99+' : String(unreadNotifCount);
            notifBellBadge.hidden = false;
          } else {
            notifBellBadge.hidden = true;
            notifBellBadge.textContent = '0';
          }
        }
        if (notifUnreadTag) {
          notifUnreadTag.textContent = `${unreadNotifCount} chưa đọc`;
        }
      }

      function playNewOrderSound() {
        try {
          const AudioContextClass = window.AudioContext || window.webkitAudioContext;
          if (!AudioContextClass) return;
          const ctx = new AudioContextClass();
          const now = ctx.currentTime;

          // Sound chord: Ding-dong chime (A5 880Hz -> C#6 1108Hz)
          const osc1 = ctx.createOscillator();
          const gain1 = ctx.createGain();
          osc1.type = 'sine';
          osc1.frequency.setValueAtTime(880, now);
          osc1.frequency.exponentialRampToValueAtTime(1108, now + 0.12);
          gain1.gain.setValueAtTime(0.35, now);
          gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.6);
          osc1.connect(gain1);
          gain1.connect(ctx.destination);
          osc1.start(now);
          osc1.stop(now + 0.6);

          const osc2 = ctx.createOscillator();
          const gain2 = ctx.createGain();
          osc2.type = 'triangle';
          osc2.frequency.setValueAtTime(1320, now + 0.14);
          gain2.gain.setValueAtTime(0.25, now + 0.14);
          gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.75);
          osc2.connect(gain2);
          gain2.connect(ctx.destination);
          osc2.start(now + 0.14);
          osc2.stop(now + 0.75);
        } catch (err) {
          console.warn('[Audio] Could not synthesize chime:', err.message);
        }
      }

      const ADMIN_SECTION_STORAGE_KEY = 'fastfood_admin_active_section';
      function persistAdminSection(sectionName) {
        if (!sectionName) return;
        try { sessionStorage.setItem(ADMIN_SECTION_STORAGE_KEY, sectionName); } catch {}
        const nextHash = '#' + sectionName;
        if (window.location.hash !== nextHash) {
          try { history.replaceState(null, '', window.location.pathname + window.location.search + nextHash); } catch {}
        }
      }

      function navigateToOrders(orderCode = '') {
        const button = document.querySelector('.nav-item[data-section="orders"]');
        if (!button) return;
        activeSection = 'orders';
        persistAdminSection(activeSection);
        currentPage = 1;
        searchTerm = orderCode ? String(orderCode).replace(/^#/, '').trim().toLocaleLowerCase('vi') : '';
        statusFilter = '';
        const searchInput = document.getElementById('search-input');
        if (searchInput) searchInput.value = orderCode ? String(orderCode).replace(/^#/, '').trim() : '';
        document.querySelectorAll('.nav-item').forEach((item) => {
          item.classList.toggle('active', item === button);
          if (item === button) item.setAttribute('aria-current', 'page');
          else item.removeAttribute('aria-current');
        });
        unreadOrdersBadgeCount = 0;
        updateOrdersNavBadge();
        renderSection();
        closeMobileMenu();
        const main = document.querySelector('.main');
        if (main) main.scrollTo({ top: 0, behavior: 'smooth' });
      }

      function showOrderToast(order) {
        const container = document.getElementById('toast-container');
        if (!container) return;
        const card = document.createElement('div');
        card.className = 'order-toast-card';
        const cleanId = String(order.id || order.orderCode || '').replace(/^#/, '');
        const customerName = order.recipient?.name || order.customer || order.customerName || 'Khách hàng';
        const totalAmount = Number(order.total) || 0;
        const totalStr = money(totalAmount);
        const itemsList = Array.isArray(order.items)
          ? order.items.map((it) => `${it.qty || 1}x ${it.name}`).slice(0, 2).join(', ') + (order.items.length > 2 ? '...' : '')
          : (order.itemsSummary || '');

        card.innerHTML = `
          <div class="order-toast-icon" aria-hidden="true">${ffIcon('bag', 18)}</div>
          <div class="order-toast-body">
            <div class="order-toast-header">
              <span class="order-toast-title">Đơn hàng mới #${escapeHtml(cleanId)}</span>
              <span class="order-toast-badge">Mới</span>
            </div>
            <div class="order-toast-detail">
              <strong>${escapeHtml(customerName)}</strong> vừa đặt món.<br>
              Tổng tiền: <span class="order-toast-total">${escapeHtml(totalStr)}</span>
              ${itemsList ? `<div style="font-size: 11px; color: #64748b; margin-top: 3px;">${escapeHtml(itemsList)}</div>` : ''}
            </div>
            <button class="order-toast-action" type="button" data-order-code="${escapeHtml(cleanId)}">
              Xem đơn hàng
              <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
            </button>
          </div>
          <button class="order-toast-close" type="button" aria-label="Đóng">&times;</button>
        `;

        card.querySelector('.order-toast-action').addEventListener('click', () => {
          navigateToOrders(cleanId);
          card.remove();
        });

        card.querySelector('.order-toast-close').addEventListener('click', () => {
          card.remove();
        });

        container.prepend(card);
        window.setTimeout(() => {
          if (card.parentElement) card.remove();
        }, 12000);
      }

      function formatNotifTime(dateString) {
        if (!dateString) return 'Vừa xong';
        const date = new Date(dateString);
        if (Number.isNaN(date.getTime())) return String(dateString);
        const now = new Date();
        const diffMs = now - date;
        const diffMinutes = Math.floor(diffMs / 60000);
        if (diffMinutes < 1) return 'Vừa xong';
        if (diffMinutes < 60) return `${diffMinutes} phút trước`;
        const diffHours = Math.floor(diffMinutes / 60);
        if (diffHours < 24) return `${diffHours} giờ trước`;
        return new Intl.DateTimeFormat('vi-VN', {
          day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
        }).format(date);
      }

      function renderAdminNotifications() {
        if (!notifList) return;
        if (adminNotifications.length === 0) {
          notifList.innerHTML = '<div class="notif-empty">Chưa có thông báo nào</div>';
          return;
        }

        notifList.innerHTML = adminNotifications.map((notif) => {
          const isUnread = !notif.isRead;
          const isOrder = notif.type === 'order';
          const icon = isOrder ? ffIcon('bag', 16) : notif.type === 'review' ? ffIcon('star', 16) : ffIcon('bell', 16);
          const iconClass = isOrder ? 'order' : notif.type === 'review' ? 'review' : '';
          const timeFormatted = formatNotifTime(notif.createdAt);
          const orderCode = notif.orderCode || notif.metadata?.orderCode || '';

          return `
            <div class="notif-item${isUnread ? ' unread' : ''}" data-notif-id="${notif.id}" data-order-code="${escapeHtml(orderCode)}" role="article" tabindex="0">
              <div class="notif-icon ${iconClass}" aria-hidden="true">${icon}</div>
              <div class="notif-item-body">
                <div class="notif-item-top">
                  <span class="notif-item-title">${escapeHtml(notif.title || 'Thông báo mới')}</span>
                  <span class="notif-item-time">${escapeHtml(timeFormatted)}</span>
                </div>
                <p class="notif-item-text">${escapeHtml(notif.content || '')}</p>
              </div>
            </div>
          `;
        }).join('');

        notifList.querySelectorAll('.notif-item').forEach((itemEl) => {
          itemEl.addEventListener('click', async () => {
            const notifId = itemEl.dataset.notifId;
            const orderCode = itemEl.dataset.orderCode;
            if (notifId) await markNotificationRead(notifId);
            if (orderCode) {
              closeNotifDropdown();
              navigateToOrders(orderCode);
            }
          });
        });
      }

      async function loadAdminNotifications() {
        let clearedAt = Number(localStorage.getItem('fastfood_admin_notif_cleared_at') || 0);
        if (!clearedAt) {
          clearedAt = Date.now();
          try { localStorage.setItem('fastfood_admin_notif_cleared_at', String(clearedAt)); } catch {}
        }
        let readIds = [];
        try { readIds = JSON.parse(localStorage.getItem('fastfood_admin_read_notifs') || '[]'); } catch {}
        const readSet = new Set(Array.isArray(readIds) ? readIds.map(String) : []);

        const pendingOrders = (data.orders || []).filter(o => o.status === 'Chờ xác nhận' || o.status === 'pending');
        adminNotifications = pendingOrders.slice(0, 10).map((o) => {
          const id = `order_${String(o.id).replace(/^#/, '')}`;
          const createdMs = new Date(o.createdAt || o.date || 0).getTime();
          const isOld = Number.isNaN(createdMs) || createdMs <= clearedAt;
          return {
            id,
            title: 'Đơn hàng mới',
            content: `Đơn ${o.orderNo || ('#' + o.id)} từ ${o.customer || 'Khách hàng'} đang chờ xác nhận`,
            orderCode: String(o.id).replace(/^#/, ''),
            type: 'order',
            isRead: isOld || readSet.has(id),
            createdAt: o.createdAt || o.date || new Date().toISOString()
          };
        });
        updateNotifBellBadge();
        renderAdminNotifications();
      }

      async function markNotificationRead(notifId) {
        const item = adminNotifications.find((n) => String(n.id) === String(notifId));
        if (item && !item.isRead) {
          item.isRead = true;
          try {
            const readIds = JSON.parse(localStorage.getItem('fastfood_admin_read_notifs') || '[]');
            const next = Array.isArray(readIds) ? readIds : [];
            if (!next.includes(String(notifId))) next.push(String(notifId));
            localStorage.setItem('fastfood_admin_read_notifs', JSON.stringify(next.slice(-100)));
          } catch {}
          updateNotifBellBadge();
          renderAdminNotifications();
        }
      }

      async function markAllAdminNotificationsRead() {
        adminNotifications.forEach((n) => { n.isRead = true; });
        try { localStorage.setItem('fastfood_admin_notif_cleared_at', String(Date.now())); } catch {}
        updateNotifBellBadge();
        renderAdminNotifications();
        showToast('Đã đánh dấu tất cả thông báo là đã đọc.');
      }

      function toggleNotifDropdown() {
        if (!notifDropdown) return;
        const isHidden = notifDropdown.hidden;
        if (isHidden) {
          notifDropdown.hidden = false;
          notifBellBtn?.setAttribute('aria-expanded', 'true');
        } else {
          closeNotifDropdown();
        }
      }

      function closeNotifDropdown() {
        if (!notifDropdown) return;
        notifDropdown.hidden = true;
        notifBellBtn?.setAttribute('aria-expanded', 'false');
      }

      function handleIncomingNotification(notif) {
        if (!notif) return;
        const existingIdx = adminNotifications.findIndex((n) => n.id && notif.id && n.id === notif.id);
        if (existingIdx >= 0) {
          adminNotifications[existingIdx] = { ...adminNotifications[existingIdx], ...notif };
        } else {
          adminNotifications.unshift({
            id: notif.id || Date.now(),
            title: notif.title || 'Thông báo mới',
            content: notif.content || '',
            type: notif.type || 'order',
            orderCode: notif.orderCode || '',
            isRead: false,
            createdAt: notif.createdAt || new Date().toISOString(),
          });
        }
        updateNotifBellBadge();
        renderAdminNotifications();
      }

      function handleNewOrder(order) {
        if (!order?.id) return;
        const orderId = String(order.id).replace(/^#/, '');
        const exists = data.orders.some((item) => String(item.id).replace(/^#/, '') === orderId);
        if (!exists) {
          data.orders.unshift(toOrderRecord(order));
          saveRealtimeSnapshot();
          renderAll();
        }

        // 1. Play chime sound
        playNewOrderSound();

        // 2. Increment sidebar unread badge
        unreadOrdersBadgeCount++;
        updateOrdersNavBadge();

        // 3. Show rich notification toast card
        showOrderToast(order);

        // 4. Register notification if not present
        handleIncomingNotification({
          id: `order_${orderId}_${Date.now()}`,
          title: 'Đơn hàng mới',
          content: `Khách hàng ${order.recipient?.name || order.customer || 'Khách'} vừa đặt đơn #${orderId} (${money(order.total || 0)}).`,
          type: 'order',
          orderCode: orderId,
          createdAt: order.createdAt || new Date().toISOString(),
        });
      }

      function handleNewUser(user) {
        if (!user || !user.id) return;
        const uid = String(user.id);
        const exists = data.users.some((u) => String(u.id) === uid);
        if (!exists) {
          data.users.push({
            id: uid,
            name: user.name || user.full_name || 'Khách hàng',
            email: user.email || '',
            phone: user.phone || 'Chưa cập nhật',
            role: user.role || 'Khách hàng',
            roleId: Number(user.roleId || 2),
            status: user.status || 'Đang hoạt động'
          });
          saveRealtimeSnapshot();
          renderAll();
          if (typeof membershipLoaded !== 'undefined' && membershipLoaded && typeof loadMembershipMembers === 'function') {
            loadMembershipMembers();
          }
          showToast(`Khách hàng mới đăng ký: ${user.name || user.email}`);
          handleIncomingNotification({
            id: `user_${uid}_${Date.now()}`,
            title: 'Khách hàng mới đăng ký',
            content: `${user.name || 'Khách hàng'} (${user.email || ''}) vừa tạo tài khoản mới.`,
            type: 'user',
            createdAt: new Date().toISOString()
          });
        }
      }

      function handleOrderUpdate(update) {
        const code = String(update?.orderCode || update?.id || '').replace(/^#/, '');
        if (!code) return;
        const rawMap = {
          pending: 'Chờ xác nhận',
          awaiting_payment: 'Chờ thanh toán',
          preparing: 'Đang chuẩn bị',
          delivering: 'Đang giao',
          delivered: 'Đã giao',
          completed: 'Đã giao',
          cancelled: 'Đã hủy'
        };
        const raw = String(update.status || update.order_status || '').toLowerCase();
        const displayStatus = update.displayStatus || rawMap[raw] || update.status || '';
        const hasShipperUpdate = Object.prototype.hasOwnProperty.call(update, 'shipperId')
          || Object.prototype.hasOwnProperty.call(update, 'shipperName')
          || Object.prototype.hasOwnProperty.call(update, 'shipperPhone');
        const hasEarningsUpdate = Object.prototype.hasOwnProperty.call(update, 'deliveryDistanceKm')
          || Object.prototype.hasOwnProperty.call(update, 'shipperRatePerKm')
          || Object.prototype.hasOwnProperty.call(update, 'shipperEarning');
        const recipientUpdates = update.recipient && typeof update.recipient === 'object' ? update.recipient : {};
        const hasRecipientUpdate = ['customerName', 'customer', 'phone', 'address', 'deliveryAddress', 'notes']
          .some((key) => Object.prototype.hasOwnProperty.call(update, key))
          || Object.keys(recipientUpdates).length > 0;
        if (!displayStatus && !hasShipperUpdate && !hasEarningsUpdate && !hasRecipientUpdate) return;

        const record = data.orders.find((item) => String(item.id).replace(/^#/, '') === code);
        if (!record) {
          refreshOrders();
          refreshLifetimeOrderStats();
          return;
        }
        const nextShipperId = update.shipperId ? Number(update.shipperId) : null;
        const shipperChanged = hasShipperUpdate
          && (Number(record.shipperId || 0) !== Number(nextShipperId || 0)
            || (update.shipperName !== undefined && record.shipperName !== update.shipperName)
            || (update.shipperPhone !== undefined && record.shipperPhone !== update.shipperPhone));
        const earningsChanged = hasEarningsUpdate
          && ((update.deliveryDistanceKm !== undefined && Number(record.deliveryDistanceKm || 0) !== Number(update.deliveryDistanceKm || 0))
            || (update.shipperRatePerKm !== undefined && Number(record.shipperRatePerKm || 0) !== Number(update.shipperRatePerKm || 0))
            || (update.shipperEarning !== undefined && Number(record.shipperEarning || 0) !== Number(update.shipperEarning || 0)));
        const nextCustomer = update.customerName ?? update.customer ?? recipientUpdates.name;
        const nextPhone = update.phone ?? recipientUpdates.phone;
        const nextAddress = update.address ?? update.deliveryAddress ?? recipientUpdates.address;
        const recipientChanged = hasRecipientUpdate
          && ((nextCustomer !== undefined && record.customer !== nextCustomer)
            || (nextPhone !== undefined && record.phone !== nextPhone)
            || (nextAddress !== undefined && record.address !== nextAddress)
            || (update.notes !== undefined && record.notes !== update.notes));
        if ((!displayStatus || record.status === displayStatus)
          && (!update.paymentStatus || record.paymentStatus === update.paymentStatus)
          && !shipperChanged && !earningsChanged && !recipientChanged) return;
        if (displayStatus) {
          record.status = displayStatus;
          record.statusText = displayStatus;
        }
        if (hasShipperUpdate) {
          record.shipperId = nextShipperId;
          record.shipperName = update.shipperName || '';
          record.shipperPhone = update.shipperPhone || '';
        }
        if (hasEarningsUpdate) {
          if (update.deliveryDistanceKm !== undefined) record.deliveryDistanceKm = update.deliveryDistanceKm === null ? null : Number(update.deliveryDistanceKm);
          if (update.shipperRatePerKm !== undefined) record.shipperRatePerKm = update.shipperRatePerKm === null ? null : Number(update.shipperRatePerKm);
          if (update.shipperEarning !== undefined) record.shipperEarning = update.shipperEarning === null ? null : Number(update.shipperEarning);
        }
        if (hasRecipientUpdate) {
          if (nextCustomer !== undefined) record.customer = String(nextCustomer);
          if (nextPhone !== undefined) record.phone = String(nextPhone);
          if (nextAddress !== undefined) record.address = String(nextAddress);
          if (update.notes !== undefined) record.notes = String(update.notes);
          record.recipient = {
            ...(record.recipient && typeof record.recipient === 'object' ? record.recipient : {}),
            name: record.customer,
            phone: record.phone,
            address: record.address
          };
        }
        if (update.paymentStatus === 'completed') {
          record.paymentStatus = 'completed';
          record.paymentLabel = 'Đã thanh toán';
        }
        saveRealtimeSnapshot();
        renderAll();
        if (displayStatus === 'Đã giao' || displayStatus === 'Đã hủy') {
          refreshLifetimeOrderStats();
        }
        showToast(earningsChanged
          ? `Thu nhập đơn #${code} đã được cập nhật.`
          : shipperChanged
          ? `Đơn #${code} đã cập nhật phân công tài xế.`
          : `Đơn #${code} đã cập nhật: ${displayStatus}.`);
      }

      function handlePaymentUpdate(update) {
        if (!update?.orderCode) return;
        const record = data.orders.find((item) => String(item.id).replace(/^#/, '') === String(update.orderCode));
        if (!record) {
          refreshOrders();
          return;
        }
        record.paymentStatus = update.paymentStatus;
        record.paymentLabel = update.paymentStatus === 'completed'
          ? 'Đã thanh toán'
          : record.paymentMethod === 'momo' ? 'Chờ MoMo' : 'Chờ QR';
        saveRealtimeSnapshot();
        renderAll();
        showToast(update.paymentStatus === 'completed'
          ? `Đơn ${update.orderCode} đã thanh toán thành công.`
          : `Thanh toán đơn ${update.orderCode} chưa thành công.`,
          update.paymentStatus !== 'completed');
      }

      async function persist(collection, actionType = 'save', targetRecord = null) {
        try {
          localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
          const currentRecord = targetRecord || (editingId ? data[collection].find(item => item.id === editingId) : data[collection][0]);

          if (collection === 'products') {
            if (actionType === 'delete') {
              const numId = parseInt(targetRecord?.id) || 0;
              if (numId > 0) {
                await fetch('api.php', {
                  method: 'POST',
                  headers: { 'Content-Type': 'application/json' },
                  body: JSON.stringify({ action: 'delete_product', id: numId })
                });
              }
            } else if (currentRecord) {
              const numId = parseInt(currentRecord.id) || 0;
              const saveResp = await fetch('api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                  action: 'save_product',
                  id: numId,
                  name: currentRecord.name,
                  description: currentRecord.description || '',
                  price: currentRecord.price,
                  discountPrice: Number(currentRecord.discountPrice) || 0,
                  categoryId: currentRecord.categoryId || 1,
                  image: currentRecord.image,
                  gallery: Array.isArray(currentRecord.gallery) ? currentRecord.gallery : (currentRecord.image ? [currentRecord.image] : []),
                  isAvailable: currentRecord.status === 'Đang bán' ? 1 : 0,
                  options: currentRecord.options || { sizes: currentRecord.sizes || [], toppings: currentRecord.toppings || [], attributes: currentRecord.attributes || [] }
                })
              });
              const saveJson = await saveResp.json();
              if (!saveResp.ok || !saveJson.success) {
                throw new Error(saveJson?.message || 'Không thể lưu món ăn vào cơ sở dữ liệu.');
              }
              if (saveJson?.data?.id) {
                currentRecord.id = String(saveJson.data.id);
              }
            }
          } else if (collection === 'categories') {
            if (actionType === 'delete') {
              const numId = parseInt(targetRecord?.id) || 0;
              if (numId > 0) {
                await fetch('api.php', {
                  method: 'POST',
                  headers: { 'Content-Type': 'application/json' },
                  body: JSON.stringify({ action: 'delete_category', id: numId })
                });
              }
            } else if (currentRecord) {
              const numId = parseInt(currentRecord.id) || 0;
              await fetch('api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                  action: 'save_category',
                  id: numId,
                  name: currentRecord.name,
                  icon: currentRecord.icon || '🍔'
                })
              });
            }
          } else if (collection === 'orders') {
            if (currentRecord) {
              const cleanCode = String(currentRecord.orderNo || currentRecord.id).replace(/^#/, '').trim();
              const statusMapReverse = {
                'Chờ xác nhận': 'pending',
                'Chờ thanh toán': 'awaiting_payment',
                'Đã xác nhận': 'confirmed',
                'Đang chuẩn bị': 'preparing',
                'Đang giao': 'delivering',
                'Đã giao': 'delivered',
                'Đã hủy': 'cancelled'
              };
              const rawStatus = statusMapReverse[currentRecord.status] || currentRecord.status;
              const statusResponse = await fetch('api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                  action: 'update_order_status',
                  orderCode: cleanCode,
                  status: rawStatus
                })
              });
              const statusResult = await statusResponse.json();
              if (!statusResponse.ok || !statusResult.success) {
                throw new Error(statusResult.message || 'Không thể cập nhật trạng thái đơn hàng.');
              }
              if (statusResult.data?.delivery_distance_km !== undefined) {
                currentRecord.deliveryDistanceKm = statusResult.data.delivery_distance_km;
                currentRecord.shipperRatePerKm = statusResult.data.shipper_rate_per_km;
                currentRecord.shipperEarning = statusResult.data.shipper_earning;
              }
              refreshLifetimeOrderStats();

              // Bắn broadcast trực tiếp tới các tab khách hàng ngay lập tức
              try {
                const channel = new BroadcastChannel('fastfood_realtime');
                channel.postMessage({
                  type: 'order:updated',
                  data: {
                    id: cleanCode,
                    orderCode: cleanCode,
                    orderNo: '#' + cleanCode,
                    status: rawStatus,
                    order_status: rawStatus
                  }
                });
                channel.postMessage({ type: 'content:updated', collection: 'orders' });
              } catch(e) {}
            }
          } else if (collection === 'users') {
            if (currentRecord) {
              const numId = parseInt(currentRecord.id) || 0;
              const roleMapReverse = {
                'Quản trị viên': 1,
                'Khách hàng': 2,
                'Chủ nhà hàng': 3,
                'Tài xế': 4,
                'Nhân viên hỗ trợ': 5
              };
              const roleId = roleMapReverse[currentRecord.role] || currentRecord.roleId || 2;
              const statusVal = {
                'Đang hoạt động': 'active',
                'Không hoạt động': 'inactive',
                'Đã khóa': 'banned'
              }[currentRecord.status] || 'inactive';
              const response = await fetch('api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                  action: 'save_user',
                  id: numId,
                  name: currentRecord.name,
                  email: currentRecord.email,
                  phone: currentRecord.phone === 'Chưa cập nhật' ? '' : (currentRecord.phone || ''),
                  roleId: roleId,
                  status: statusVal
                })
              });
              const result = await response.json();
              if (!response.ok || !result.success) {
                throw new Error(result.message || 'Không thể cập nhật thông tin người dùng.');
              }
            }
          }

          try {
            const channel = new BroadcastChannel('fastfood_realtime');
            channel.postMessage({ type: 'content:updated', collection });
          } catch(e) {}

          return true;
        } catch (error) {
          console.warn('[Persist] Error:', error);
          if (collection === 'orders' || collection === 'users' || collection === 'products') {
            const fallbackMessage = collection === 'users'
              ? 'Không thể cập nhật thông tin người dùng.'
              : collection === 'products'
                ? 'Không thể lưu món ăn vào cơ sở dữ liệu.'
                : 'Không thể cập nhật trạng thái đơn hàng.';
            showToast(error.message || fallbackMessage, true);
            return false;
          }
          return true;
        }
      }

      function money(amount) {
        return `${new Intl.NumberFormat('vi-VN').format(Number(amount) || 0)} đ`;
      }

      function statusClass(status) {
        const value = String(status || '').toLocaleLowerCase('vi');
        if (value.includes('đang giao')) return 'status-shipping';
        if (value.includes('chuẩn bị') || value.includes('chờ xác nhận')) return 'status-processing';
        if (value.includes('đã giao')) return 'status-delivered';
        if (value.includes('hủy') || value.includes('không hoạt động') || value.includes('đã khóa') || value.includes('tạm hết') || value.includes('đã ẩn')) return 'status-inactive';
        return 'status-active';
      }

      function orderStatusTone(status) {
        const value = String(status || '').toLocaleLowerCase('vi');
        if (value.includes('hủy') || value === 'cancelled') return 'is-cancelled';
        if (value.includes('đang giao') || value === 'delivering') return 'is-delivering';
        if (value.includes('đã giao') || value.includes('hoàn thành') || value === 'completed' || value === 'delivered') return 'is-completed';
        if (value.includes('chuẩn bị') || value === 'preparing') return 'is-preparing';
        return 'is-pending';
      }

      function orderStatusLabel(status) {
        return status === 'Đã giao' ? 'Hoàn thành' : status;
      }

      function isCompletedOrderStatus(status) {
        const value = String(status || '').toLocaleLowerCase('vi');
        return ['completed', 'delivered', 'đã giao', 'hoàn thành'].includes(value);
      }

      function isCancelledOrderStatus(status) {
        const value = String(status || '').toLocaleLowerCase('vi');
        return value === 'cancelled' || value.includes('hủy');
      }

      function isTerminalOrderStatus(status) {
        return isCompletedOrderStatus(status) || isCancelledOrderStatus(status);
      }

      function orderStatusRank(status) {
        const value = String(status || '').toLocaleLowerCase('vi');
        if (value.includes('hủy') || value === 'cancelled') return 99;
        if (value.includes('đã giao') || value.includes('hoàn thành') || value === 'completed' || value === 'delivered') return 4;
        if (value.includes('đang giao') || value === 'delivering') return 3;
        if (value.includes('chuẩn bị') || value === 'preparing') return 2;
        return 1;
      }

      function updateOrderStatusPicker(picker, status) {
        if (!picker) return;
        const trigger = picker.querySelector('[data-status-menu-toggle]');
        const label = trigger?.querySelector('.order-status-trigger-label');
        if (label) label.textContent = orderStatusLabel(status);
        if (trigger) trigger.className = `order-status-trigger ${orderStatusTone(status)}`;
        const curRank = orderStatusRank(status);
        const menuScope = picker._portalMenu || picker;
        menuScope.querySelectorAll('[data-status-choice]').forEach((option) => {
          const optVal = option.dataset.statusValue;
          const selected = optVal === status;
          const isBackward = orderStatusRank(optVal) < curRank;
          option.disabled = isBackward;
          option.classList.toggle('is-disabled', isBackward);
          option.setAttribute('aria-disabled', String(isBackward));
          option.setAttribute('aria-selected', String(selected));
          const check = option.querySelector('.order-status-option-check');
          if (check) {
            check.innerHTML = selected
              ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>'
              : '';
          }
        });
      }

      function isCancelledOrder(order) {
        const status = String(order.status || order.statusText || '').toLocaleLowerCase('vi');
        return status === 'cancelled' || status.includes('hủy');
      }

      function orderDateKey(order) {
        const value = String(order.createdAt || order.date || '');
        if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return value;
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return '';
        return vietnamDateKey(date);
      }

      function vietnamDateKey(date) {
        const parts = new Intl.DateTimeFormat('en-CA', {
          timeZone: 'Asia/Ho_Chi_Minh',
          year: 'numeric',
          month: '2-digit',
          day: '2-digit',
        }).formatToParts(date).reduce((result, part) => {
          if (part.type !== 'literal') result[part.type] = part.value;
          return result;
        }, {});
        return `${parts.year}-${parts.month}-${parts.day}`;
      }

      let revenueTimeRange = 7;

      function getVietnamHour(order) {
        const val = String(order.createdAt || order.date || '');
        const date = new Date(val);
        if (Number.isNaN(date.getTime())) return 12;
        const parts = new Intl.DateTimeFormat('en-US', {
          timeZone: 'Asia/Ho_Chi_Minh',
          hour: 'numeric',
          hour12: false,
        }).formatToParts(date);
        const hourPart = parts.find((p) => p.type === 'hour');
        return hourPart ? parseInt(hourPart.value, 10) : date.getHours();
      }

      function getLastSevenDays() {
        const [year, month, day] = vietnamDateKey(new Date()).split('-').map(Number);
        const today = new Date(Date.UTC(year, month - 1, day));
        return Array.from({ length: 7 }, (_, index) => {
          const date = new Date(today.getTime() - (6 - index) * 24 * 60 * 60 * 1000);
          return {
            date,
            key: date.toISOString().slice(0, 10),
            label: new Intl.DateTimeFormat('vi-VN', {
              timeZone: 'UTC',
              day: '2-digit',
              month: '2-digit',
            }).format(date),
          };
        });
      }

      function getRevenueSlots(range) {
        if (range === 1) {
          const slotLabels = ['00:00', '03:00', '06:00', '09:00', '12:00', '15:00', '18:00', '21:00'];
          return slotLabels.map((label, index) => {
            const nextHour = (index + 1) * 3;
            const tooltipLabel = `${label} - ${String(nextHour).padStart(2, '0')}:00`;
            return {
              key: `slot-${index}`,
              slotIndex: index,
              label,
              tooltipLabel,
              showLabel: true,
              revenue: 0,
              orders: 0,
            };
          });
        }

        const [year, month, day] = vietnamDateKey(new Date()).split('-').map(Number);
        const today = new Date(Date.UTC(year, month - 1, day));
        const count = range === 30 ? 30 : 7;
        return Array.from({ length: count }, (_, index) => {
          const date = new Date(today.getTime() - (count - 1 - index) * 24 * 60 * 60 * 1000);
          const key = date.toISOString().slice(0, 10);
          const label = new Intl.DateTimeFormat('vi-VN', {
            timeZone: 'UTC',
            day: '2-digit',
            month: '2-digit',
          }).format(date);
          return {
            key,
            label,
            tooltipLabel: label,
            showLabel: count === 7 ? true : ((index % 5 === 0) || (index === count - 1)),
            revenue: 0,
            orders: 0,
          };
        });
      }

      function compactMoney(amount) {
        return `${new Intl.NumberFormat('vi-VN', { notation: 'compact', maximumFractionDigits: 1 }).format(Number(amount) || 0)} đ`;
      }

      function renderSalesCharts() {
        const slots = getRevenueSlots(revenueTimeRange);
        const salesOrders = data.orders.filter((order) => !isCancelledOrder(order));
        let matchingOrders = [];

        if (revenueTimeRange === 1) {
          const todayKey = vietnamDateKey(new Date());
          matchingOrders = salesOrders.filter((order) => orderDateKey(order) === todayKey);
          matchingOrders.forEach((order) => {
            const hour = getVietnamHour(order);
            const slotIndex = Math.min(7, Math.max(0, Math.floor(hour / 3)));
            if (slots[slotIndex]) {
              slots[slotIndex].orders += 1;
              slots[slotIndex].revenue += Math.max(0, Number(order.total) || 0);
            }
          });
        } else {
          const slotByKey = new Map(slots.map((s) => [s.key, s]));
          matchingOrders = salesOrders.filter((order) => slotByKey.has(orderDateKey(order)));
          matchingOrders.forEach((order) => {
            const slot = slotByKey.get(orderDateKey(order));
            if (slot) {
              slot.orders += 1;
              slot.revenue += Math.max(0, Number(order.total) || 0);
            }
          });
        }

        const rangeConfigs = {
          1: {
            title: 'Doanh thu hôm nay (1 ngày)',
            caption: 'Tổng giá trị đơn hàng chưa bị hủy theo từng khung giờ hôm nay',
            emptyRevenue: 'Chưa có đơn hàng nào trong ngày hôm nay.',
            donutCaption: 'Phân bổ theo sản phẩm trong ngày hôm nay',
            donutEmpty: 'Chưa có dữ liệu sản phẩm trong hôm nay.',
            donutAria: 'Tỉ trọng doanh thu sản phẩm hôm nay',
          },
          7: {
            title: 'Doanh thu 7 ngày gần nhất',
            caption: 'Tổng giá trị đơn hàng chưa bị hủy theo từng ngày',
            emptyRevenue: 'Chưa có đơn hàng trong 7 ngày gần nhất.',
            donutCaption: 'Phân bổ theo sản phẩm trên các đơn hàng 7 ngày',
            donutEmpty: 'Chưa có dữ liệu sản phẩm trong 7 ngày gần nhất.',
            donutAria: 'Tỉ trọng doanh thu sản phẩm trong 7 ngày',
          },
          30: {
            title: 'Doanh thu 1 tháng (30 ngày gần nhất)',
            caption: 'Tổng giá trị đơn hàng chưa bị hủy trong 30 ngày qua',
            emptyRevenue: 'Chưa có đơn hàng trong 30 ngày gần nhất.',
            donutCaption: 'Phân bổ theo sản phẩm trên các đơn hàng 30 ngày qua',
            donutEmpty: 'Chưa có dữ liệu sản phẩm trong 30 ngày gần nhất.',
            donutAria: 'Tỉ trọng doanh thu sản phẩm trong 30 ngày qua',
          },
        };

        const config = rangeConfigs[revenueTimeRange] || rangeConfigs[7];
        const headingEl = document.getElementById('revenue-chart-heading');
        const captionEl = document.getElementById('revenue-chart-caption');
        const emptyEl = document.getElementById('revenue-empty');
        const donutCaptionEl = document.getElementById('donut-chart-caption');
        const emptyDonut = document.getElementById('donut-empty');

        if (headingEl) headingEl.textContent = config.title;
        if (captionEl) captionEl.textContent = config.caption;
        if (emptyEl) emptyEl.textContent = config.emptyRevenue;
        if (donutCaptionEl) donutCaptionEl.textContent = config.donutCaption;
        if (emptyDonut) emptyDonut.textContent = config.donutEmpty;

        const hasRecentOrders = slots.some((s) => s.orders > 0);
        const chart = document.getElementById('revenue-chart');
        emptyEl.hidden = hasRecentOrders;
        chart.hidden = !hasRecentOrders;

        if (hasRecentOrders) {
          const chartTop = 24;
          const chartBottom = 214;
          const chartLeft = 72;
          const chartRight = 742;
          const maxRevenue = Math.max(100000, Math.ceil(Math.max(...slots.map((s) => s.revenue)) / 50000) * 50000);
          const points = slots.map((day, index) => ({
            ...day,
            x: chartLeft + index * (chartRight - chartLeft) / (slots.length - 1),
            y: chartBottom - day.revenue / maxRevenue * (chartBottom - chartTop),
          }));
          const linePath = points.slice(1).reduce((path, point, index) => {
            const previous = points[index];
            const middleX = (previous.x + point.x) / 2;
            return `${path} C${middleX.toFixed(1)},${previous.y.toFixed(1)} ${middleX.toFixed(1)},${point.y.toFixed(1)} ${point.x.toFixed(1)},${point.y.toFixed(1)}`;
          }, `M${points[0].x.toFixed(1)},${points[0].y.toFixed(1)}`);
          const areaPath = `${linePath} L${chartRight},${chartBottom} L${chartLeft},${chartBottom} Z`;
          const grid = Array.from({ length: 5 }, (_, index) => {
            const y = chartTop + index * (chartBottom - chartTop) / 4;
            const value = maxRevenue * (4 - index) / 4;
            return `<line class="chart-grid" x1="${chartLeft}" y1="${y.toFixed(1)}" x2="${chartRight}" y2="${y.toFixed(1)}"></line><text x="${chartLeft - 12}" y="${(y + 3).toFixed(1)}" text-anchor="end">${escapeHtml(compactMoney(value))}</text>`;
          }).join('');
          const labels = points.map((point) => point.showLabel !== false ? `<text x="${point.x.toFixed(1)}" y="246" text-anchor="middle">${escapeHtml(point.label)}</text>` : '').join('');
          const markers = points.map((point, index) => (
            `<g class="chart-point-group"><line class="chart-guide" x1="${point.x.toFixed(1)}" y1="${chartTop}" x2="${point.x.toFixed(1)}" y2="${chartBottom}"></line><circle class="chart-point-halo" cx="${point.x.toFixed(1)}" cy="${point.y.toFixed(1)}" r="${points.length > 15 ? 5 : (index === points.length - 1 ? 9 : 7)}"></circle><circle class="chart-point" cx="${point.x.toFixed(1)}" cy="${point.y.toFixed(1)}" r="${points.length > 15 ? 2.8 : (index === points.length - 1 ? 4.5 : 3.5)}"><title>${escapeHtml(point.tooltipLabel || point.label)}: ${escapeHtml(money(point.revenue))} · ${point.orders} đơn</title></circle></g>`
          )).join('');
          chart.innerHTML = `<title id="revenue-chart-title">${escapeHtml(config.title)}</title><desc id="revenue-chart-description">Biểu đồ đường doanh thu, tổng ${escapeHtml(money(slots.reduce((sum, day) => sum + day.revenue, 0)))} từ ${slots.reduce((sum, day) => sum + day.orders, 0)} đơn không bị hủy.</desc><defs><linearGradient id="sales-area-gradient" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#f97316" stop-opacity=".19"></stop><stop offset="100%" stop-color="#f97316" stop-opacity=".01"></stop></linearGradient><linearGradient id="sales-line-gradient" x1="0" x2="1" y1="0" y2="0"><stop offset="0%" stop-color="#fb923c"></stop><stop offset="100%" stop-color="#ea580c"></stop></linearGradient></defs>${grid}<line class="chart-axis" x1="${chartLeft}" y1="${chartBottom}" x2="${chartRight}" y2="${chartBottom}"></line><path class="chart-area" d="${areaPath}"></path><path class="chart-line" d="${linePath}"></path>${markers}${labels}`;
        }
        document.getElementById('chart-total-revenue').textContent = compactMoney(slots.reduce((sum, day) => sum + day.revenue, 0));
        document.getElementById('chart-total-orders').textContent = new Intl.NumberFormat('vi-VN').format(slots.reduce((sum, day) => sum + day.orders, 0));

        const productTotals = new Map();
        matchingOrders.forEach((order) => {
          if (!Array.isArray(order.items)) return;
          order.items.forEach((item) => {
            const name = String(item?.name || '').trim();
            const amount = (Number(item?.price) || 0) * (Number(item?.qty) || 0);
            if (!name || !Number.isFinite(amount) || amount <= 0) return;
            productTotals.set(name, (productTotals.get(name) || 0) + amount);
          });
        });
        const sortedProducts = [...productTotals.entries()].sort((first, second) => second[1] - first[1]);
        const topProducts = sortedProducts.slice(0, 4).map(([name, revenue]) => ({ name, revenue }));
        const otherRevenue = sortedProducts.slice(4).reduce((sum, [, revenue]) => sum + revenue, 0);
        if (otherRevenue > 0) topProducts.push({ name: 'Sản phẩm khác', revenue: otherRevenue });

        const totalProductRevenue = topProducts.reduce((sum, product) => sum + product.revenue, 0);
        const donut = document.getElementById('sales-donut');
        const legend = document.getElementById('donut-legend');
        const palette = ['#f97316', '#fb923c', '#fdba74', '#fed7aa', '#ffedd5'];
        document.getElementById('donut-total').textContent = compactMoney(totalProductRevenue);
        emptyDonut.hidden = topProducts.length > 0;
        donut.hidden = topProducts.length === 0;
        legend.hidden = topProducts.length === 0;
        if (!topProducts.length) {
          donut.style.background = '#f2f2f2';
          legend.innerHTML = '';
          donut.setAttribute('aria-label', config.donutEmpty);
          return;
        }

        let progress = 0;
        const slices = topProducts.map((product, index) => {
          const start = progress;
          progress += product.revenue / totalProductRevenue * 100;
          return `${palette[index]} ${start.toFixed(2)}% ${progress.toFixed(2)}%`;
        });
        donut.style.background = `conic-gradient(${slices.join(', ')})`;
        donut.setAttribute('aria-label', `${config.donutAria}: ${topProducts.length} nhóm sản phẩm, tổng ${money(totalProductRevenue)}`);
        legend.innerHTML = topProducts.map((product, index) => {
          const share = Math.round(product.revenue / totalProductRevenue * 100);
          return `<li><span class="legend-swatch" style="background-color:${palette[index]}" aria-hidden="true"></span><span class="legend-name" title="${escapeHtml(product.name)}">${escapeHtml(product.name)}</span><span class="legend-value">${share}% · ${escapeHtml(compactMoney(product.revenue))}</span></li>`;
        }).join('');
      }

      document.getElementById('revenue-time-select')?.addEventListener('change', (event) => {
        revenueTimeRange = Number(event.target.value) || 7;
        renderSalesCharts();
      });

      function renderStats() {
        document.getElementById('stat-orders').textContent = data.orders.length;
        document.getElementById('stat-revenue').textContent = money(data.orders.filter((order) => !isCancelledOrder(order)).reduce((sum, order) => sum + Number(order.total || 0), 0));
        document.getElementById('stat-products').textContent = data.products.length;
        document.getElementById('stat-users').textContent = data.users.length;
      }

      function filteredRecords() {
        const collection = sections[activeSection].collection;
        return data[collection].filter((record) => {
          const matchesSearch = !searchTerm || Object.values(record).some((value) => String(value).toLocaleLowerCase('vi').includes(searchTerm));
          const matchesStatus = !statusFilter || record.status === statusFilter;
          let matchesExtra = true;
          if (tableExtraFilter) {
            if (collection === 'products') {
              matchesExtra = record.category === tableExtraFilter;
            } else if (collection === 'users') {
              matchesExtra = record.role === tableExtraFilter;
            }
          }
          let matchesDate = true;
          if (tableDateFrom || tableDateTo) {
            const d = new Date(record.createdAt || '');
            if (Number.isNaN(d.getTime())) {
              matchesDate = false;
            } else {
              const key = vietnamDateKey(d);
              if (tableDateFrom && key < tableDateFrom) matchesDate = false;
              if (tableDateTo && key > tableDateTo) matchesDate = false;
            }
          }
          return matchesSearch && matchesStatus && matchesExtra && matchesDate;
        });
      }

      function renderFilter() {
        const collection = sections[activeSection].collection;
        const options = [...new Set(data[collection].map((record) => record.status).filter(Boolean))];
        filterSelect.innerHTML = '<option value="">Tất cả trạng thái</option>';
        options.forEach((status) => {
          const option = document.createElement('option');
          option.value = status;
          option.textContent = status;
          filterSelect.appendChild(option);
        });
        filterSelect.value = statusFilter;

        const extraWrap = document.getElementById('table-extra-filter-wrap');
        const extraLabel = document.getElementById('table-extra-filter-label');
        const extraSelect = document.getElementById('table-extra-filter');
        const searchInp = document.getElementById('table-search-input');

        if (searchInp) {
          const placeholders = {
            categories: 'Tìm tên danh mục, mô tả...',
            products: 'Tìm tên món, mã SP, danh mục...',
            orders: 'Tìm mã đơn, tên khách, SĐT, địa chỉ...',
            users: 'Tìm họ tên, email, SĐT, vai trò...',
          };
          searchInp.placeholder = placeholders[collection] || 'Tìm kiếm dữ liệu...';
        }

        if (extraWrap && extraSelect && extraLabel) {
          if (collection === 'products') {
            extraWrap.hidden = false;
            extraLabel.textContent = 'Danh mục';
            const cats = [...new Set(data.products.map((p) => p.category).filter(Boolean))];
            extraSelect.innerHTML = '<option value="">Tất cả danh mục</option>' + cats.map((c) => `<option value="${escapeHtml(c)}">${escapeHtml(c)}</option>`).join('');
            extraSelect.value = cats.includes(tableExtraFilter) ? tableExtraFilter : '';
            if (!extraSelect.value) tableExtraFilter = '';
          } else if (collection === 'users') {
            extraWrap.hidden = false;
            extraLabel.textContent = 'Vai trò';
            const roles = [...new Set(data.users.map((u) => u.role).filter(Boolean))];
            extraSelect.innerHTML = '<option value="">Tất cả vai trò</option>' + roles.map((r) => `<option value="${escapeHtml(r)}">${escapeHtml(r)}</option>`).join('');
            extraSelect.value = roles.includes(tableExtraFilter) ? tableExtraFilter : '';
            if (!extraSelect.value) tableExtraFilter = '';
          } else {
            extraWrap.hidden = true;
            tableExtraFilter = '';
          }
        }
      }

      const ADMIN_BASE_URL = <?= json_encode(defined('BASE_URL') ? BASE_URL : '') ?>;

      function resolveAdminMediaUrl(url) {
        const raw = String(url || '').trim();
        if (!raw) return '';
        if (/^(https?:\/\/|data:image\/|blob:)/i.test(raw)) return raw;
        if (raw.startsWith('/')) {
          if (ADMIN_BASE_URL && (raw.startsWith('/assets/') || raw.startsWith('/uploads/')) && !raw.startsWith(ADMIN_BASE_URL + '/')) {
            return ADMIN_BASE_URL + raw;
          }
          return raw;
        }
        return (ADMIN_BASE_URL ? ADMIN_BASE_URL + '/' : '../') + raw.replace(/^\.?\//, '');
      }

      function isSafeAdminMediaUrl(url) {
        const resolved = resolveAdminMediaUrl(url);
        return /^https?:\/\/\S+$/i.test(resolved) ||
          /^\/([^/\s]+\/)?(assets|uploads)\/\S+$/i.test(resolved) ||
          /^\.\.?\/assets\/\S+$/i.test(resolved) ||
          /^data:image\/(png|jpeg|webp|gif);base64,/i.test(resolved);
      }

      const categoriesViewToggle = document.getElementById('categories-view-toggle');
      const categoriesCardsGrid = document.getElementById('categories-cards-grid');
      const tableWrapEl = document.querySelector('.table-panel .table-wrap');
      categoriesViewToggle?.querySelectorAll('[data-categories-view]').forEach((btn) => {
        btn.addEventListener('click', () => {
          categoriesViewMode = btn.dataset.categoriesView === 'cards' ? 'cards' : 'table';
          categoriesViewToggle.querySelectorAll('[data-categories-view]').forEach((b) => {
            const isActive = b === btn;
            b.classList.toggle('primary-button', isActive);
            b.classList.toggle('secondary-button', !isActive);
          });
          renderTable();
        });
      });

      function renderTable() {
        closeOrderStatusMenus();
        const section = sections[activeSection];
        const collection = section.collection;
        const schema = schemas[collection];
        const records = filteredRecords();
        const pages = Math.max(1, Math.ceil(records.length / pageSize));
        currentPage = Math.min(currentPage, pages);
        const first = (currentPage - 1) * pageSize;
        const visibleRecords = records.slice(first, first + pageSize);
        const columns = schema.columns;

        const isCategories = activeSection === 'categories';
        if (categoriesViewToggle) {
          categoriesViewToggle.hidden = !isCategories;
          categoriesViewToggle.style.display = isCategories ? 'inline-flex' : 'none';
        }
        const showCards = isCategories && categoriesViewMode === 'cards';
        if (tableWrapEl) tableWrapEl.hidden = showCards;
        if (categoriesCardsGrid) categoriesCardsGrid.hidden = !showCards;

        if (showCards && categoriesCardsGrid) {
          if (!visibleRecords.length) {
            categoriesCardsGrid.innerHTML = '<p class="empty-state" style="grid-column:1/-1; text-align:center; padding:28px;">Không tìm thấy danh mục phù hợp.</p>';
          } else {
            categoriesCardsGrid.innerHTML = visibleRecords.map((record) => {
              const iconUrl = resolveAdminMediaUrl(record.icon);
              const hasImg = iconUrl && isSafeAdminMediaUrl(record.icon);
              const thumbHtml = hasImg
                ? `<img src="${escapeHtml(iconUrl)}" alt="${escapeHtml(record.name || '')}" style="width:60px; height:60px; border-radius:12px; object-fit:cover; border:1px solid #e2e8f0; flex-shrink:0;">`
                : `<span class="product-thumb-placeholder" style="width:60px; height:60px; font-size:24px; flex-shrink:0;" aria-hidden="true">${ffIcon('folder', 22)}</span>`;
              return `
                <article style="background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:16px; display:flex; flex-direction:column; gap:12px; box-shadow:0 4px 14px rgba(15,23,42,0.03);">
                  <div style="display:flex; align-items:center; gap:12px;">
                    ${thumbHtml}
                    <div style="min-width:0; flex:1;">
                      <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                        <strong style="font-size:15px; color:#0f172a;">${escapeHtml(record.name || '')}</strong>
                        <span class="count-chip">${escapeHtml(record.itemCount || 0)} món</span>
                      </div>
                      <span class="status-badge ${statusClass(record.status)}">${escapeHtml(record.status || '')}</span>
                    </div>
                  </div>
                  <p style="margin:0; font-size:13px; color:#64748b; line-height:1.45;">${escapeHtml(record.description || 'Chưa có mô tả.')}</p>
                  <div class="row-actions" style="margin-top:auto; padding-top:10px; border-top:1px solid #f1f5f9; justify-content:flex-end;">
                    <button class="action-button" type="button" data-action="detail" data-id="${escapeHtml(record.id)}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>Chi tiết</button>
                    <button class="action-button" type="button" data-action="edit" data-id="${escapeHtml(record.id)}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11z"/></svg>Sửa</button>
                    <button class="action-button delete" type="button" data-action="delete" data-id="${escapeHtml(record.id)}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 14h12l1-14M9 7V4h6v3"/></svg>Xóa</button>
                  </div>
                </article>
              `;
            }).join('');
          }
          const from = records.length ? first + 1 : 0;
          const to = Math.min(first + pageSize, records.length);
          document.getElementById('result-count').textContent = `Hiển thị ${from}–${to} trong tổng số ${records.length} ${schema.singular}`;
          renderPagination(pages);
          return;
        }

        tableHead.innerHTML = columns.map((column) => `<th scope="col">${escapeHtml(column.label)}</th>`).join('') + '<th scope="col" style="text-align:center">Thao tác</th>';
        if (!visibleRecords.length) {
          tableBody.innerHTML = `<tr><td class="empty-state" colspan="${columns.length + 1}">Không tìm thấy dữ liệu phù hợp.</td></tr>`;
        } else {
          tableBody.innerHTML = visibleRecords.map((record) => {
            const cells = columns.map((column) => {
              const value = record[column.key];
              if (column.key === 'status') {
                const canChangeStatus = collection === 'orders';
                if (canChangeStatus && Array.isArray(schema.statusOptions) && schema.statusOptions.length) {
                  if (isTerminalOrderStatus(value)) {
                    const lockHint = isCancelledOrderStatus(value)
                      ? 'Đơn hàng đã hủy; không thể đổi trạng thái'
                      : 'Đơn hàng đã hoàn thành; không thể đổi trạng thái';
                    return `<td><span class="order-status-trigger ${orderStatusTone(value)} order-status-locked" aria-disabled="true" aria-label="${lockHint}" title="${lockHint}"><span>${escapeHtml(orderStatusLabel(value))}</span>${ffIcon('lock', 14)}</span></td>`;
                  }
                  const curRank = orderStatusRank(value);
                  const statusOpts = schema.statusOptions.includes(value) ? schema.statusOptions : [value, ...schema.statusOptions].filter(Boolean);
                  const statusOptionsHtml = statusOpts.map((opt) => {
                    const selected = opt === value;
                    const label = orderStatusLabel(opt);
                    const isBackward = orderStatusRank(opt) < curRank;
                    return `
                      <button type="button" class="order-status-option ${orderStatusTone(opt)}${isBackward ? ' is-disabled' : ''}" data-status-choice data-status-value="${escapeHtml(opt)}" role="option" aria-selected="${selected}" aria-disabled="${isBackward}" ${isBackward ? 'disabled' : ''}>
                        <span class="order-status-option-dot" aria-hidden="true"></span>
                        <span>${escapeHtml(label)}</span>
                        <span class="order-status-option-check">${selected ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>' : ''}</span>
                      </button>
                    `;
                  }).join('');
                  const nativeOptions = statusOpts.map((opt) => {
                    const isBackward = orderStatusRank(opt) < curRank;
                    return `<option value="${escapeHtml(opt)}" ${opt === value ? 'selected' : ''} ${isBackward ? 'disabled' : ''}>${escapeHtml(orderStatusLabel(opt))}</option>`;
                  }).join('');
                  return `<td>
                    <div class="order-status-picker">
                      <button type="button" class="order-status-trigger ${orderStatusTone(value)}" data-status-menu-toggle aria-haspopup="listbox" aria-expanded="false" aria-label="Thay đổi trạng thái đơn ${escapeHtml(record.orderNo || record.id)}">
                        <span class="order-status-trigger-label">${escapeHtml(orderStatusLabel(value))}</span>
                        <svg class="order-status-trigger-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
                      </button>
                      <div class="order-status-menu" role="listbox" aria-label="Chọn trạng thái đơn hàng" hidden>${statusOptionsHtml}</div>
                      <select class="status-select status-select-proxy" data-action="change-status" data-id="${escapeHtml(record.id)}" aria-label="Trạng thái đơn hàng" aria-hidden="true" tabindex="-1">${nativeOptions}</select>
                    </div>
                  </td>`;
                }
                return `<td><span class="status-badge ${statusClass(value)}">${escapeHtml(value)}</span></td>`;
              }
              if ((column.key === 'date' || column.key === 'createdAtFormatted')) {
                const dtText = record.createdAt ? formatVietnamDateTime(record.createdAt) : (value || '—');
                return `<td><span class="cell-date" style="white-space:nowrap;">${escapeHtml(dtText)}</span></td>`;
              }
              if (column.key === 'toppings') {
                const sList = Array.isArray(record.sizes) ? record.sizes : (record.options?.sizes || []);
                const tList = Array.isArray(record.toppings) ? record.toppings : (record.options?.toppings || []);
                const aList = Array.isArray(record.attributes) ? record.attributes : (record.options?.attributes || []);
                const parts = [];
                if (sList.length) parts.push(`${sList.length} size`);
                if (tList.length) parts.push(`${tList.length} topping`);
                if (aList.length) parts.push(`${aList.length} vị`);
                const label = parts.length ? parts.join(' • ') : 'Mặc định';
                return `<td><span class="topping-pill${parts.length ? '' : ' is-empty'}">${parts.length ? `${ffIcon('sliders', 12)} ` : ''}${escapeHtml(label)}</span></td>`;
              }
              if (column.key === 'price' || column.key === 'total') {
                if (collection === 'products' && Number(record.discountPrice) > 0 && Number(record.discountPrice) < Number(value)) {
                  const pct = Math.round(((Number(value) - Number(record.discountPrice)) / Number(value)) * 100);
                  return `<td><div style="display:flex;flex-direction:column;gap:2px;"><div style="display:inline-flex;align-items:center;gap:5px;"><span class="cell-money">${escapeHtml(money(record.discountPrice))}</span><span class="cell-discount-badge">-${pct}%</span></div><span style="font-size:11px;color:#94a3b8;text-decoration:line-through;">${escapeHtml(money(value))}</span></div></td>`;
                }
                return `<td><span class="cell-money">${escapeHtml(money(value))}</span></td>`;
              }
              if (column.key === 'image' && value) {
                const resolved = resolveAdminMediaUrl(value);
                const gCount = Array.isArray(record.gallery) ? record.gallery.length : 1;
                const badge = gCount > 1 ? `<span style="margin-left:5px;font-size:10.5px;font-weight:700;padding:2px 6px;border-radius:999px;background:#fff7ed;color:#ea580c;border:1px solid #fed7aa;white-space:nowrap;">${gCount} ảnh</span>` : '';
                return `<td><div style="display:inline-flex;align-items:center;">${isSafeAdminMediaUrl(value) ? `<a class="product-image-cell" href="${escapeHtml(resolved)}" target="_blank" rel="noopener noreferrer"><img src="${escapeHtml(resolved)}" alt="" loading="lazy"></a>` : escapeHtml(value)}${badge}</div></td>`;
              }
              if (column.key === 'name') {
                if (collection === 'products') {
                  const resolvedImg = resolveAdminMediaUrl(record.image);
                  const hasValidImg = resolvedImg && isSafeAdminMediaUrl(record.image);
                  const thumb = hasValidImg
                    ? `<a class="product-thumb-link" href="${escapeHtml(resolvedImg)}" target="_blank" rel="noopener noreferrer" title="Xem ảnh gốc"><img src="${escapeHtml(resolvedImg)}" alt="${escapeHtml(value)}" loading="lazy"></a>`
                    : `<span class="product-thumb-placeholder" aria-hidden="true">${ffIcon('utensils', 16)}</span>`;
                  return `<td><div class="product-name-cell">${thumb}<div class="cell-stack"><span class="cell-title cell-title-clamp" title="${escapeHtml(value)}">${escapeHtml(value)}</span></div></div></td>`;
                }
                if (collection === 'categories') {
                  const iconUrl = resolveAdminMediaUrl(record.icon);
                  const iconHtml = iconUrl && isSafeAdminMediaUrl(record.icon)
                    ? `<img class="cat-thumb-img" src="${escapeHtml(iconUrl)}" alt="${escapeHtml(value)}" loading="lazy">`
                    : `<span class="product-thumb-placeholder" aria-hidden="true">${ffIcon('folder', 16)}</span>`;
                  return `<td><div class="product-name-cell">${iconHtml}<span class="cell-title" title="${escapeHtml(value)}">${escapeHtml(value)}</span></div></td>`;
                }
                if (collection === 'users') {
                  const initial = String(value || 'U').trim().charAt(0).toUpperCase() || 'U';
                  return `<td><div class="product-name-cell"><span class="user-avatar-chip" aria-hidden="true">${escapeHtml(initial)}</span><span class="cell-title" title="${escapeHtml(value)}">${escapeHtml(value)}</span></div></td>`;
                }
                return `<td><span class="cell-title cell-clamp" title="${escapeHtml(value)}">${escapeHtml(value)}</span></td>`;
              }
              if (column.key === 'category') return `<td><span class="category-chip">${escapeHtml(value)}</span></td>`;
              if (column.key === 'itemCount') return `<td><span class="count-chip">${escapeHtml(value)} món</span></td>`;
              if (column.key === 'role') return `<td><span class="role-chip">${escapeHtml(value)}</span></td>`;
              if (column.key === 'restaurant') {
                if (collection === 'products' && record.address) {
                  return `<td><div class="cell-stack"><span class="cell-clamp cell-strong" title="${escapeHtml(value)}">${escapeHtml(value)}</span><span class="cell-sub cell-clamp" title="${escapeHtml(record.address)}">${escapeHtml(record.address)}</span></div></td>`;
                }
                return `<td><span class="cell-clamp cell-strong" title="${escapeHtml(value)}">${escapeHtml(value)}</span></td>`;
              }
              if (column.key === 'url' && value) {
                const url = String(value).trim();
                const safeUrl = /^https?:\/\/\S+$/i.test(url) || /^(\/(?!\/)|\.{1,2}\/)\S*$/.test(url);
                return `<td>${safeUrl ? `<a class="cell-link cell-clamp" href="${escapeHtml(url)}" title="${escapeHtml(url)}" ${/^https?:\/\//i.test(url) ? 'target="_blank" rel="noopener noreferrer"' : ''}>${escapeHtml(url)}</a>` : escapeHtml(url)}</td>`;
              }
              if (column.key === 'orderNo') return `<td><span class="order-code-chip">${escapeHtml(value)}</span></td>`;
              if (column.key === 'customer') return `<td><span class="cell-title cell-clamp" title="${escapeHtml(value)}">${escapeHtml(value)}</span></td>`;
              if (column.key === 'description' || column.key === 'address' || column.key === 'email' || column.key === 'paymentLabel') {
                return `<td><span class="cell-clamp" title="${escapeHtml(value)}">${escapeHtml(value)}</span></td>`;
              }
              return `<td>${escapeHtml(value)}</td>`;
            }).join('');
            const detailBtn = `<button class="action-button" type="button" data-action="detail" data-id="${escapeHtml(record.id)}" aria-label="Xem chi tiết ${escapeHtml(record.name || record.orderNo || record.email || '')}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>Chi tiết</button>`;
            const activeShippers = (data.users || []).filter((user) => Number(user.roleId) === 4 && user.status === 'Đang hoạt động');
            if (collection === 'orders' && record.shipperId && !activeShippers.some((user) => Number(user.id) === Number(record.shipperId))) {
              activeShippers.unshift({ id: record.shipperId, name: record.shipperName || 'Tài xế đã khóa' });
            }
            const shipperOptions = activeShippers.map((user) => {
              const label = user.status === 'Đang hoạt động' ? user.name : `${user.name} (không hoạt động)`;
              return `<option value="${escapeHtml(user.id)}" ${Number(user.id) === Number(record.shipperId) ? 'selected' : ''}>${escapeHtml(label)}</option>`;
            }).join('');
            const shipperSelect = collection === 'orders'
              ? `<select class="order-shipper-select" data-action="assign-shipper" data-id="${escapeHtml(record.id)}" aria-label="Phân công tài xế cho đơn ${escapeHtml(record.orderNo || record.id)}" ${['Đã giao', 'Đã hủy'].includes(record.status) ? 'disabled' : ''}>
                   <option value="" ${!record.shipperId ? 'selected' : ''}>${activeShippers.length ? 'Chọn tài xế' : 'Chưa có tài xế'}</option>${shipperOptions}
                 </select>`
              : '';
            const editBtn = `<button class="action-button" type="button" data-action="edit" data-id="${escapeHtml(record.id)}" aria-label="Sửa ${escapeHtml(record.name || record.email || '')}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11z"/></svg>Sửa</button>`;
            const deleteBtn = `<button class="action-button delete" type="button" data-action="delete" data-id="${escapeHtml(record.id)}" aria-label="Xóa ${escapeHtml(record.name || record.email || '')}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 14h12l1-14M9 7V4h6v3"/></svg>Xóa</button>`;
            const orderActions = collection === 'orders'
              ? `${shipperSelect}${detailBtn}`
              : (collection === 'users' && (!isSuperAdmin || Number(record.id) === Number(serverUser.id))
                ? `${detailBtn}<span class="status-pill status-active" style="font-size:11px; padding:4px 8px; color:var(--muted); background:#f1f5f9;">Chỉ xem</span>`
                : `${detailBtn}${editBtn}${deleteBtn}`);
            return `<tr>${cells}<td><div class="row-actions">${orderActions}</div></td></tr>`;
          }).join('');
        }

        const from = records.length ? first + 1 : 0;
        const to = Math.min(first + pageSize, records.length);
        document.getElementById('result-count').textContent = `Hiển thị ${from}–${to} trong tổng số ${records.length} ${schema.singular}`;
        renderPagination(pages);
      }

      function renderPagination(pages) {
        const pagination = document.getElementById('pagination');
        const buttons = [`<button class="page-button" type="button" data-page="${currentPage - 1}" aria-label="Trang trước" ${currentPage === 1 ? 'disabled' : ''}>‹</button>`];
        for (let page = 1; page <= pages; page += 1) {
          if (pages > 5 && page > 2 && page < pages - 1 && Math.abs(page - currentPage) > 1) {
            if (page === 3 || page === pages - 2) buttons.push('<span class="pagination-ellipsis" aria-hidden="true">…</span>');
            continue;
          }
          buttons.push(`<button class="page-button${page === currentPage ? ' current' : ''}" type="button" data-page="${page}" aria-label="Trang ${page}" ${page === currentPage ? 'aria-current="page"' : ''}>${page}</button>`);
        }
        buttons.push(`<button class="page-button" type="button" data-page="${currentPage + 1}" aria-label="Trang sau" ${currentPage === pages ? 'disabled' : ''}>›</button>`);
        pagination.innerHTML = buttons.join('');
      }

      function renderSectionPurpose(section) {
        const recentDayKeys = new Set(getLastSevenDays().map((day) => day.key));
        const values = {
          dashboard: data.orders.filter((order) => recentDayKeys.has(orderDateKey(order))).length,
          categories: data.categories.filter((record) => record.status === 'Đang hoạt động').length,
          products: data.products.filter((record) => record.status === 'Đang bán').length,
          restaurants: data.restaurants.filter((record) => record.status === 'Đang hoạt động').length,
          orders: data.orders.filter((order) => order.status === 'Chờ xác nhận' || order.status === 'pending').length,
          users: data.users.filter((record) => record.status === 'Đang hoạt động').length,
        };
        document.getElementById('section-purpose-text').textContent = section.goal;
        document.getElementById('section-purpose-value').textContent = new Intl.NumberFormat('vi-VN').format(values[activeSection] || 0);
        document.getElementById('section-purpose-caption').textContent = section.metricLabel;
      }

      let shipperRateSaveTimer = null;
      let shipperRateSaveRevision = 0;
      async function loadShipperEarningsSettings() {
        const status = document.getElementById('shipper-rate-save-status');
        try {
          const response = await fetch('api.php?action=get_shipper_earnings_settings', {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
          });
          const result = await response.json();
          if (!response.ok || !result.success) throw new Error(result.message || 'Không thể tải cấu hình thu nhập.');
          document.getElementById('shipper-rate-per-km').value = String(result.data.ratePerKm);
          document.getElementById('shipper-earnings-completed-orders').textContent =
            new Intl.NumberFormat('vi-VN').format(Number(result.data.completedOrders) || 0);
          document.getElementById('shipper-earnings-total').textContent =
            new Intl.NumberFormat('vi-VN').format(Number(result.data.totalEarnings) || 0) + ' đ';
          status.textContent = document.getElementById('shipper-rate-per-km').disabled
            ? 'Chỉ Admin được chỉnh'
            : 'Tự lưu khi thay đổi';
          status.style.color = '#15803d';
        } catch (error) {
          status.textContent = 'Không tải được cấu hình';
          status.style.color = '#b91c1c';
          showToast(error.message || 'Không thể tải cấu hình thu nhập tài xế.', true);
        }
      }

      document.getElementById('shipper-rate-per-km').addEventListener('input', () => {
        window.clearTimeout(shipperRateSaveTimer);
        const revision = ++shipperRateSaveRevision;
        const input = document.getElementById('shipper-rate-per-km');
        const status = document.getElementById('shipper-rate-save-status');
        const ratePerKm = Number(input.value);
        if (!Number.isInteger(ratePerKm) || ratePerKm < 1 || ratePerKm > 100000) {
          status.textContent = 'Nhập số từ 1 đến 100.000';
          status.style.color = '#b91c1c';
          return;
        }
        status.textContent = 'Đang chờ lưu...';
        status.style.color = '#64748b';
        shipperRateSaveTimer = window.setTimeout(async () => {
          status.textContent = 'Đang lưu...';
          try {
            const response = await fetch('api.php', {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
              body: JSON.stringify({ action: 'save_shipper_earnings_settings', ratePerKm })
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Không thể lưu đơn giá.');
            if (revision !== shipperRateSaveRevision) return;
            status.textContent = 'Đã tự lưu';
            status.style.color = '#15803d';
          } catch (error) {
            if (revision !== shipperRateSaveRevision) return;
            status.textContent = 'Lưu thất bại';
            status.style.color = '#b91c1c';
            showToast(error.message || 'Không thể lưu đơn giá tài xế.', true);
          }
        }, 500);
      });

      function renderSection() {
        const detailPageSection = document.getElementById('detail-page-section');
        if (detailPageSection) detailPageSection.hidden = true;
        const shipperEarningsSettings = document.getElementById('shipper-earnings-settings');
        if (shipperEarningsSettings) shipperEarningsSettings.hidden = activeSection !== 'orders';
        document.querySelectorAll('.nav-item').forEach((btn) => {
          btn.classList.toggle('active', btn.dataset.section === activeSection);
        });
        const section = sections[activeSection];
        const lifetimeStatsPanel = document.getElementById('web-stats-lifetime-panel');
        if (lifetimeStatsPanel) lifetimeStatsPanel.hidden = activeSection !== 'stats';
        const addButton = document.getElementById('add-button');
        if (activeSection === 'messages' || activeSection === 'reviews' || activeSection === 'ai-bot' || activeSection === 'bestseller' || activeSection === 'flash-sale' || activeSection === 'banners' || activeSection === 'ad-popups' || activeSection === 'stats' || activeSection === 'footer-settings' || activeSection === 'membership' || activeSection === 'vouchers') {
          const isMessages = activeSection === 'messages';
          const isReviews = activeSection === 'reviews';
          const isAiBot = activeSection === 'ai-bot';
          const isBestseller = activeSection === 'bestseller';
          const isFlashSale = activeSection === 'flash-sale';
          const isBanners = activeSection === 'banners';
          const isAdPopups = activeSection === 'ad-popups';
          const isStats = activeSection === 'stats';
          const isFooterSettings = activeSection === 'footer-settings';
          const isMembership = activeSection === 'membership';
          const isVouchers = activeSection === 'vouchers';
          let sectionTitle = 'Tin nhắn khách hàng';
          let sectionDesc = 'Theo dõi và trả lời tin nhắn hỗ trợ từ khách hàng.';
          if (isReviews) {
            sectionTitle = 'Đánh giá khách hàng';
            sectionDesc = 'Nhận thông báo tức thì và theo dõi nhận xét của khách sau khi hoàn thành đơn.';
          } else if (isAiBot) {
            sectionTitle = 'Trợ lý AI Chatbot Quản Trị';
            sectionDesc = 'Trợ lý ảo thông minh giải đáp nghiệp vụ, tư vấn doanh thu & hỗ trợ vận hành FASTFOOD.';
          } else if (isBestseller) {
            sectionTitle = 'Cài Đặt Best Seller Theo Doanh Số Tháng';
            sectionDesc = 'Tự động xếp hạng những món bán chạy nhất trong 30 ngày gần nhất và cấu hình nội dung hiển thị.';
          } else if (isFlashSale) {
            sectionTitle = 'Quản Lý Flash Sale';
            sectionDesc = 'Chọn món giảm giá và quản lý các sản phẩm hiển thị trong mục Flash Sale trên Trang Chủ.';
          } else if (isBanners) {
            sectionTitle = 'Quản Lý Banner & Trình Chiếu';
            sectionDesc = 'Tự động lưu & đồng bộ realtime hình ảnh, lịch hiển thị và tốc độ chuyển slide.';
          } else if (isAdPopups) {
            sectionTitle = 'Quản Lý Pop-up Quảng Cáo Sản Phẩm';
            sectionDesc = 'Cấu hình các pop-up quảng cáo sản phẩm hiển thị cho tài khoản khách hàng.';
          } else if (isStats) {
            sectionTitle = 'Thống Kê Món Ăn & Doanh Thu';
            sectionDesc = 'Phân tích doanh thu, đơn hàng, món ăn bán chạy và danh mục trên toàn hệ thống.';
          } else if (isFooterSettings) {
            sectionTitle = 'Cài Đặt Chân Trang (Footer)';
            sectionDesc = 'Chỉnh sửa thông tin liên hệ, hotline, email, địa chỉ và các liên kết hiển thị ở chân trang.';
          } else if (isMembership) {
            sectionTitle = 'Hạng Thành Viên & Điểm Thưởng';
            sectionDesc = 'Quản lý danh sách thành viên, xem lịch sử giao dịch và cấu hình tỷ lệ quy đổi điểm.';
          } else if (isVouchers) {
            sectionTitle = 'Quản Lý Voucher & Mã Khuyến Mãi';
            sectionDesc = 'Tạo mới, phân loại 4 hình thức ưu đãi, thiết lập điều kiện hạng TV và theo dõi hiệu quả sử dụng voucher.';
          }
          document.getElementById('breadcrumb').textContent = isAiBot ? 'Trợ lý AI Chatbot' : sectionTitle;
          document.getElementById('page-title').textContent = sectionTitle;
          document.getElementById('page-description').textContent = sectionDesc;
          addButton.hidden = true;
          addButton.style.display = 'none';
          document.getElementById('dashboard-stats').hidden = true;
          document.getElementById('section-purpose').hidden = true;
          document.getElementById('sales-analytics').hidden = true;
          tablePanel.hidden = true;
          chatInbox.hidden = !isMessages;
          reviewsSection.hidden = !isReviews;
          if (aiBotSection) aiBotSection.hidden = !isAiBot;
          if (bestsellerSection) bestsellerSection.hidden = !isBestseller;
          if (flashSaleSection) flashSaleSection.hidden = !isFlashSale;
          if (bannersSection) bannersSection.hidden = !isBanners;
          if (adPopupsSection) adPopupsSection.hidden = !isAdPopups;
          if (statsSection) statsSection.hidden = !isStats;
          if (footerSettingsSection) footerSettingsSection.hidden = !isFooterSettings;
          if (membershipSection) membershipSection.hidden = !isMembership;
          const vouchersSection = document.getElementById('vouchers-section');
          if (vouchersSection) vouchersSection.hidden = !isVouchers;
          window.adminChatInbox?.setActive(isMessages);
          if (isReviews) {
            clearReviewsBadge();
            renderOrderReviews(renderedReviews);
            loadOrderReviews({ silent: renderedReviews.length > 0 });
          }
          if (isBanners) {
            loadAdminBanners();
          }
          if (isAdPopups) {
            loadAdminAdPopups();
          }
          if (isStats) {
            renderWebStats();
          }
          if (isMembership && !membershipLoaded) {
            loadMembershipData();
          }
          if (isVouchers && !vouchersLoaded) {
            loadAdminVouchers();
          }
          return;
        }
        chatInbox.hidden = true;
        reviewsSection.hidden = true;
        if (aiBotSection) aiBotSection.hidden = true;
        if (bestsellerSection) bestsellerSection.hidden = true;
        if (bannersSection) bannersSection.hidden = true;
        if (adPopupsSection) adPopupsSection.hidden = true;
        if (statsSection) statsSection.hidden = true;
        if (footerSettingsSection) footerSettingsSection.hidden = true;
        if (membershipSection) membershipSection.hidden = true;
        const vouchersSection = document.getElementById('vouchers-section');
        if (vouchersSection) vouchersSection.hidden = true;
        tablePanel.hidden = false;
        window.adminChatInbox?.setActive(false);
        const collection = section.collection;
        document.getElementById('breadcrumb').textContent = section.title;
        document.getElementById('page-title').textContent = section.title;
        document.getElementById('page-description').textContent = section.description;
        document.getElementById('table-title').textContent = section.tableTitle;
        document.getElementById('table-subtitle').textContent = section.subtitle;
        document.querySelector('#add-button span').textContent = `Thêm ${schemas[collection].singular}`;
        addButton.hidden = collection === 'orders';
        addButton.style.display = collection === 'orders' ? 'none' : '';
        const toggleBulkBtn = document.getElementById('toggle-bulk-discount-btn');
        const bulkBar = document.getElementById('products-bulk-discount-bar');
        if (toggleBulkBtn) {
          const showBulkBtn = activeSection === 'products';
          toggleBulkBtn.hidden = !showBulkBtn;
          toggleBulkBtn.style.display = showBulkBtn ? 'inline-flex' : 'none';
          if (!showBulkBtn && bulkBar) bulkBar.hidden = true;
        }
        document.getElementById('dashboard-stats').hidden = activeSection !== 'dashboard';
        document.getElementById('section-purpose').hidden = activeSection !== 'dashboard';
        document.getElementById('sales-analytics').hidden = activeSection !== 'dashboard';
        renderSectionPurpose(section);
        renderFilter();
        renderTable();
      }

      function renderAll() {
        renderStats();
        renderSection();
        renderSalesCharts();
        if (activeSection === 'stats' && typeof renderWebStats === 'function') {
          renderWebStats();
        }
      }

      function openForm(record) {
        const collection = sections[activeSection].collection;
        const schema = schemas[collection];
        editingId = record ? record.id : null;
        document.getElementById('save-button').disabled = false;
        const headIconEl = document.getElementById('dialog-head-icon');
        if (headIconEl) {
          headIconEl.innerHTML = record
            ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4Z"/></svg>'
            : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="M5 12h14"/></svg>';
        }
        document.getElementById('dialog-title').textContent = `${record ? 'Chỉnh sửa' : 'Thêm'} ${schema.singular}`;
        document.getElementById('dialog-description').textContent = record ? 'Cập nhật thông tin bên dưới.' : 'Điền thông tin để thêm dữ liệu mới.';
        document.getElementById('save-button').textContent = record ? 'Lưu thay đổi' : 'Thêm mới';
        const fullWidthKeys = new Set(['name', 'address', 'description', 'email', 'url', 'image']);
        document.getElementById('form-fields').innerHTML = schema.fields.map((field) => {
          const value = record
            ? (field.key === 'image'
              ? record.image || ''
              : (field.key === 'phone' && record.phone === 'Chưa cập nhật' ? '' : record[field.key] ?? ''))
            : (field.type === 'status' ? schema.statusOptions[0] : '');
          const required = field.required ? 'required' : '';
          const spanClass = (fullWidthKeys.has(field.key) || schema.fields.length === 1) ? ' field-span-full' : '';
          const inputType = field.type === 'status' ? 'select' : 'input';
          if (inputType === 'select') {
            const options = schema.statusOptions.map((option) => `<option value="${escapeHtml(option)}" ${value === option ? 'selected' : ''}>${escapeHtml(option)}</option>`).join('');
            return `<div class="field${spanClass}"><label for="field-${field.key}">${escapeHtml(field.label)}</label><select id="field-${field.key}" name="${field.key}" ${required}>${options}</select></div>`;
          }
          if (field.type === 'image') {
            return `<div class="field image-field field-span-full">
              <div class="rd-media-card">
                <div class="rd-media-inputs">
                  <label for="field-image">URL ảnh món ăn</label>
                  <input id="field-image" name="image" type="text" maxlength="500" value="${escapeHtml(value)}" placeholder="https://..." required>
                  <div class="image-upload">
                    <label for="field-image-file">Hoặc tải ảnh từ thiết bị</label>
                    <input id="field-image-file" type="file" accept="image/jpeg,image/png,image/webp">
                    <span class="image-upload-hint">Hỗ trợ JPG, PNG, WebP; tối đa 5 MB. Ảnh tải lên sẽ thay URL hiện tại.</span>
                  </div>
                </div>
                <div class="rd-media-preview-wrap">
                  <img class="image-preview" id="image-preview" alt="Xem trước ảnh món ăn" ${value ? `src="${escapeHtml(value)}"` : 'hidden'}>
                  <span style="font-size:12px;color:#94a3b8;font-weight:600;padding:12px;text-align:center;">Chưa có ảnh xem trước</span>
                </div>
              </div>
            </div>`;
          }
          if (field.type === 'textarea') {
            return `<div class="field${spanClass}"><label for="field-${field.key}">${escapeHtml(field.label)}</label><textarea id="field-${field.key}" name="${field.key}" rows="${field.rows || 4}" placeholder="${escapeHtml(field.placeholder || '')}" ${required} style="min-height:110px; padding:10px 12px; line-height:1.5; resize:vertical;">${escapeHtml(value)}</textarea></div>`;
          }
          const type = field.type || 'text';
          const numericAttributes = type === 'number' ? `min="${field.min ?? 0}" step="1"` : '';
          return `<div class="field${spanClass}"><label for="field-${field.key}">${escapeHtml(field.label)}</label><input id="field-${field.key}" name="${field.key}" type="${type}" value="${escapeHtml(value)}" ${numericAttributes} ${required}></div>`;
        }).join('');

        if (collection === 'products') {
          const sizes = Array.isArray(record?.sizes) ? record.sizes : (record?.options?.sizes || []);
          const toppings = Array.isArray(record?.toppings) ? record.toppings : (record?.options?.toppings || []);
          const attributes = Array.isArray(record?.attributes) ? record.attributes : (record?.options?.attributes || []);
          const rawGallery = Array.isArray(record?.gallery) ? record.gallery : [];
          const primaryVal = String(record?.image || '').trim();
          const extraGallery = rawGallery.filter((u) => String(u || '').trim() && String(u).trim() !== primaryVal);

          const buildGalleryRowHtml = (urlVal = '') => {
            const safePreview = urlVal && isSafeAdminMediaUrl(urlVal) ? resolveAdminMediaUrl(urlVal) : '';
            return `
              <div class="gallery-form-row">
                <img class="gallery-thumb-mini" src="${escapeHtml(safePreview || '')}" alt="" ${safePreview ? '' : 'style="visibility:hidden;"'} onerror="this.style.visibility='hidden'">
                <input type="text" class="gallery-url-input" placeholder="https://... hoặc /uploads/..." value="${escapeHtml(urlVal)}">
                <button type="button" class="gallery-primary-btn" title="Đặt làm ảnh chính">Đặt chính</button>
                <button type="button" class="topping-del-btn" title="Xóa ảnh phụ" onclick="this.closest('.gallery-form-row').remove()">✕</button>
              </div>
            `;
          };

          const optionsHtml = `
            <div class="options-master-box" style="margin-top:14px; display:grid; gap:12px;">
              <!-- 0. Bộ sưu tập nhiều ảnh món ăn -->
              <div class="toppings-editor-box" style="border-color:#fed7aa; background:#fffaf5;">
                <div class="toppings-editor-header" style="flex-wrap:wrap; gap:6px;">
                  <strong style="color:#c2410c;display:inline-flex;align-items:center;gap:6px;">${ffIcon('image', 15)} Ảnh Phụ Món Ăn (Bộ sưu tập 2-3+ ảnh)</strong>
                  <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                    <label class="btn-add-topping" style="margin:0; cursor:pointer; display:inline-flex; align-items:center; gap:4px;">
                      <span>+ Tải từ máy</span>
                      <input type="file" id="field-gallery-files" accept="image/jpeg,image/png,image/webp" multiple style="display:none;">
                    </label>
                    <button type="button" class="btn-add-topping" id="btn-add-gallery-row">+ Thêm URL</button>
                  </div>
                </div>
                <p class="toppings-editor-sub">Thêm nhiều góc chụp hoặc ảnh chi tiết món ăn (hiển thị dạng gallery trượt ở trang Chi tiết món).</p>
                <div class="toppings-rows-list" id="gallery-rows-container">
                  ${extraGallery.map((gUrl) => buildGalleryRowHtml(gUrl)).join('')}
                </div>
              </div>

              <!-- 1. Quản lý Size -->
              <div class="toppings-editor-box" style="border-color:#bfdbfe; background:#eff6ff;">
                <div class="toppings-editor-header">
                  <strong style="color:#1d4ed8;display:inline-flex;align-items:center;gap:6px;">${ffIcon('ruler', 15)} 1. Kích Cỡ / Khẩu Phần (Biến thể Size)</strong>
                  <button type="button" class="btn-add-topping" id="btn-add-size-row" style="border-color:#2563eb; color:#2563eb;">+ Thêm Size</button>
                </div>
                <p class="toppings-editor-sub">Khách sẽ chọn 1 size khi đặt món (giá cộng thêm sẽ tính vào đơn giá).</p>
                <div class="toppings-rows-list" id="sizes-rows-container">
                  ${sizes.map((s, idx) => `
                    <div class="size-form-row" style="display:grid; grid-template-columns:1fr 110px 32px; gap:6px; align-items:center;">
                      <input type="text" class="size-name-input" placeholder="Tên kích cỡ (vd: Size L (700ml))" value="${escapeHtml(s.name || '')}" required>
                      <div class="topping-price-wrap">
                        <input type="number" class="size-price-input" placeholder="Giá thêm" value="${Number(s.price) || 0}" min="0" step="1000" required>
                        <span>đ</span>
                      </div>
                      <button type="button" class="topping-del-btn" title="Xóa kích cỡ" onclick="this.closest('.size-form-row').remove()">✕</button>
                    </div>
                  `).join('')}
                </div>
              </div>

              <!-- 2. Quản lý Topping -->
              <div class="toppings-editor-box">
                <div class="toppings-editor-header">
                  <strong style="display:inline-flex;align-items:center;gap:6px;">${ffIcon('sparkles', 15)} 2. Món Ăn Kèm / Topping (Tùy chọn)</strong>
                  <button type="button" class="btn-add-topping" id="btn-add-topping-row">+ Thêm Topping</button>
                </div>
                <p class="toppings-editor-sub">Khách hàng có thể chọn nhiều món ăn kèm hoặc topping này.</p>
                <div class="toppings-rows-list" id="toppings-rows-container">
                  ${toppings.map((t) => `
                    <div class="topping-form-row" style="display:grid; grid-template-columns:1fr 110px 32px; gap:6px; align-items:center;">
                      <input type="text" class="topping-name-input" placeholder="Tên topping (vd: Thêm phô mai)" value="${escapeHtml(t.name || '')}" required>
                      <div class="topping-price-wrap">
                        <input type="number" class="topping-price-input" placeholder="Giá" value="${Number(t.price) || 0}" min="0" step="1000" required>
                        <span>đ</span>
                      </div>
                      <button type="button" class="topping-del-btn" title="Xóa topping" onclick="this.closest('.topping-form-row').remove()">✕</button>
                    </div>
                  `).join('')}
                </div>
              </div>

              <!-- 3. Quản lý Khẩu vị / Thuộc tính -->
              <div class="toppings-editor-box" style="border-color:#bbf7d0; background:#f0fdf4;">
                <div class="toppings-editor-header">
                  <strong style="color:#15803d;display:inline-flex;align-items:center;gap:6px;">${ffIcon('sliders', 15)} 3. Khẩu Vị / Thuộc Tính Tùy Chọn</strong>
                  <button type="button" class="btn-add-topping" id="btn-add-attr-row" style="border-color:#16a34a; color:#16a34a;">+ Thêm Khẩu Vị</button>
                </div>
                <p class="toppings-editor-sub">Ví dụ: Mức độ cay, Lượng đường, Đá, Đế bánh... Các lựa chọn cách nhau bằng dấu phẩy.</p>
                <div class="toppings-rows-list" id="attrs-rows-container">
                  ${attributes.map((a) => {
                    const optStr = Array.isArray(a.options) ? a.options.join(', ') : (a.options || '');
                    return `
                      <div class="attr-form-row" style="display:grid; grid-template-columns:130px 1fr 32px; gap:6px; align-items:center;">
                        <input type="text" class="attr-name-input" placeholder="Tên nhóm (vd: Độ cay)" value="${escapeHtml(a.name || '')}" required>
                        <input type="text" class="attr-opts-input" placeholder="Các lựa chọn (vd: Không cay, Cay vừa)" value="${escapeHtml(optStr)}" required>
                        <button type="button" class="topping-del-btn" title="Xóa khẩu vị" onclick="this.closest('.attr-form-row').remove()">✕</button>
                      </div>
                    `;
                  }).join('')}
                </div>
              </div>
            </div>
          `;
          document.getElementById('form-fields').insertAdjacentHTML('beforeend', optionsHtml);

          // Sự kiện thêm Size
          document.getElementById('btn-add-size-row')?.addEventListener('click', () => {
            const container = document.getElementById('sizes-rows-container');
            if (!container) return;
            const newRow = document.createElement('div');
            newRow.className = 'size-form-row';
            newRow.style = 'display:grid; grid-template-columns:1fr 110px 32px; gap:6px; align-items:center;';
            newRow.innerHTML = `
              <input type="text" class="size-name-input" placeholder="Tên size (vd: Size Lớn)" value="" required>
              <div class="topping-price-wrap">
                <input type="number" class="size-price-input" placeholder="Giá thêm" value="10000" min="0" step="1000" required>
                <span>đ</span>
              </div>
              <button type="button" class="topping-del-btn" title="Xóa" onclick="this.closest('.size-form-row').remove()">✕</button>
            `;
            container.appendChild(newRow);
            newRow.querySelector('.size-name-input')?.focus();
          });

          // Sự kiện thêm Topping
          document.getElementById('btn-add-topping-row')?.addEventListener('click', () => {
            const container = document.getElementById('toppings-rows-container');
            if (!container) return;
            const newRow = document.createElement('div');
            newRow.className = 'topping-form-row';
            newRow.style = 'display:grid; grid-template-columns:1fr 110px 32px; gap:6px; align-items:center;';
            newRow.innerHTML = `
              <input type="text" class="topping-name-input" placeholder="Tên topping (vd: Trân châu...)" value="" required>
              <div class="topping-price-wrap">
                <input type="number" class="topping-price-input" placeholder="Giá" value="10000" min="0" step="1000" required>
                <span>đ</span>
              </div>
              <button type="button" class="topping-del-btn" title="Xóa" onclick="this.closest('.topping-form-row').remove()">✕</button>
            `;
            container.appendChild(newRow);
            newRow.querySelector('.topping-name-input')?.focus();
          });

          // Sự kiện thêm Khẩu vị
          document.getElementById('btn-add-attr-row')?.addEventListener('click', () => {
            const container = document.getElementById('attrs-rows-container');
            if (!container) return;
            const newRow = document.createElement('div');
            newRow.className = 'attr-form-row';
            newRow.style = 'display:grid; grid-template-columns:130px 1fr 32px; gap:6px; align-items:center;';
            newRow.innerHTML = `
              <input type="text" class="attr-name-input" placeholder="Tên nhóm (vd: Độ cay)" value="" required>
              <input type="text" class="attr-opts-input" placeholder="Các lựa chọn (vd: Không cay, Cay vừa)" value="" required>
              <button type="button" class="topping-del-btn" title="Xóa" onclick="this.closest('.attr-form-row').remove()">✕</button>
            `;
            container.appendChild(newRow);
            newRow.querySelector('.attr-name-input')?.focus();
          });

          // Sự kiện Bộ sưu tập ảnh phụ (Thêm URL, Tải nhiều ảnh từ máy, Preview & Đặt chính)
          const galleryContainer = document.getElementById('gallery-rows-container');
          const bindGalleryRow = (row) => {
            if (!row) return;
            const urlInp = row.querySelector('.gallery-url-input');
            const thumb = row.querySelector('.gallery-thumb-mini');
            const setPrimaryBtn = row.querySelector('.gallery-primary-btn');
            urlInp?.addEventListener('input', () => {
              const v = urlInp.value.trim();
              if (thumb) {
                if (v && isSafeAdminMediaUrl(v)) {
                  thumb.src = resolveAdminMediaUrl(v);
                  thumb.style.visibility = 'visible';
                } else {
                  thumb.style.visibility = 'hidden';
                }
              }
            });
            setPrimaryBtn?.addEventListener('click', () => {
              const mainUrlEl = document.getElementById('field-image');
              const mainPrevEl = document.getElementById('image-preview');
              const subUrl = urlInp?.value.trim() || '';
              if (!mainUrlEl || !subUrl) return;
              const oldMain = mainUrlEl.value.trim();
              mainUrlEl.value = subUrl;
              if (mainPrevEl) {
                mainPrevEl.src = resolveAdminMediaUrl(subUrl);
                mainPrevEl.hidden = false;
                mainPrevEl.classList.remove('image-preview-error');
              }
              if (oldMain && oldMain !== subUrl) {
                urlInp.value = oldMain;
                urlInp.dispatchEvent(new Event('input'));
              } else {
                row.remove();
              }
              showToast('Đã đặt làm ảnh chính cho món ăn.');
            });
          };
          galleryContainer?.querySelectorAll('.gallery-form-row').forEach(bindGalleryRow);

          document.getElementById('btn-add-gallery-row')?.addEventListener('click', () => {
            if (!galleryContainer) return;
            const wrapper = document.createElement('div');
            wrapper.innerHTML = buildGalleryRowHtml('');
            const row = wrapper.firstElementChild;
            galleryContainer.appendChild(row);
            bindGalleryRow(row);
            row.querySelector('.gallery-url-input')?.focus();
          });

          document.getElementById('field-gallery-files')?.addEventListener('change', async (ev) => {
            const files = Array.from(ev.target.files || []);
            if (!files.length || !galleryContainer) return;
            for (const f of files) {
              if (f.size > 5 * 1024 * 1024) {
                showToast(`Ảnh ${f.name} vượt quá 5 MB.`, true);
                continue;
              }
              if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) {
                showToast(`Ảnh ${f.name} phải là JPG, PNG hoặc WebP.`, true);
                continue;
              }
              const fd = new FormData();
              fd.append('action', 'upload_image');
              fd.append('image', f);
              try {
                const resp = await fetch('api.php', { method: 'POST', body: fd });
                const resJson = await resp.json();
                const uploadedUrl = resJson?.data?.relative_url || resJson?.data?.url;
                if (resp.ok && resJson?.success && uploadedUrl) {
                  const wrapper = document.createElement('div');
                  wrapper.innerHTML = buildGalleryRowHtml(uploadedUrl);
                  const row = wrapper.firstElementChild;
                  galleryContainer.appendChild(row);
                  bindGalleryRow(row);
                  showToast(`Đã tải lên ${f.name}`);
                } else {
                  showToast(resJson?.message || `Không thể tải lên ${f.name}`, true);
                }
              } catch (err) {
                showToast(`Lỗi tải ${f.name}: ${err.message}`, true);
              }
            }
            ev.target.value = '';
          });
        }

        dialog.showModal();
        const imageUrlInput = document.getElementById('field-image');
        const imageFileInput = document.getElementById('field-image-file');
        const imagePreview = document.getElementById('image-preview');
        if (imagePreviewObjectUrl) {
          URL.revokeObjectURL(imagePreviewObjectUrl);
          imagePreviewObjectUrl = null;
        }
        if (imageUrlInput && imagePreview) {
          imageUrlInput.addEventListener('input', () => {
            if (imageFileInput?.files?.length) imageFileInput.value = '';
            imageUrlInput.required = true;
            if (imagePreviewObjectUrl) {
              URL.revokeObjectURL(imagePreviewObjectUrl);
              imagePreviewObjectUrl = null;
            }
            imagePreview.src = imageUrlInput.value.trim();
            imagePreview.hidden = !imageUrlInput.value.trim();
            imagePreview.classList.remove('image-preview-error');
          });
          imagePreview.addEventListener('error', () => {
            imagePreview.hidden = true;
            imagePreview.classList.add('image-preview-error');
          });
        }
        if (imageFileInput && imagePreview) {
          imageFileInput.addEventListener('change', () => {
            const file = imageFileInput.files?.[0];
            if (!file) {
              imageUrlInput.required = true;
              return;
            }
            imageUrlInput.required = false;
            if (imagePreviewObjectUrl) URL.revokeObjectURL(imagePreviewObjectUrl);
            imagePreviewObjectUrl = URL.createObjectURL(file);
            imagePreview.src = imagePreviewObjectUrl;
            imagePreview.hidden = false;
            imagePreview.classList.remove('image-preview-error');
          });
        }
        const firstInput = dialog.querySelector('input, select');
        if (firstInput) firstInput.focus();
      }

      function closeDialog() {
        dialog.close();
        form.reset();
        editingId = null;
        document.getElementById('save-button').disabled = false;
        document.getElementById('dialog-close').disabled = false;
        document.getElementById('dialog-cancel').disabled = false;
        if (imagePreviewObjectUrl) {
          URL.revokeObjectURL(imagePreviewObjectUrl);
          imagePreviewObjectUrl = null;
        }
      }

      document.getElementById('navigation').addEventListener('click', (event) => {
        const button = event.target.closest('[data-section]');
        if (!button) return;
        activeSection = button.dataset.section;
        persistAdminSection(activeSection);
        if (activeSection === 'orders') {
          unreadOrdersBadgeCount = 0;
          updateOrdersNavBadge();
        }
        currentPage = 1;
        searchTerm = '';
        statusFilter = '';
        document.getElementById('search-input').value = '';
        document.querySelectorAll('.nav-item').forEach((item) => {
          item.classList.toggle('active', item === button);
          if (item === button) item.setAttribute('aria-current', 'page');
          else item.removeAttribute('aria-current');
        });
        renderSection();
        closeMobileMenu();
      });

      notifBellBtn?.addEventListener('click', (event) => {
        event.stopPropagation();
        toggleNotifDropdown();
      });

      notifMarkAllBtn?.addEventListener('click', (event) => {
        event.stopPropagation();
        markAllAdminNotificationsRead();
      });

      document.addEventListener('click', (event) => {
        const wrapper = document.getElementById('notif-wrapper');
        if (wrapper && !wrapper.contains(event.target)) {
          closeNotifDropdown();
        }
      });

      document.getElementById('search-form').addEventListener('submit', (event) => {
        event.preventDefault();
        if (activeSection === 'messages' || activeSection === 'ai-bot' || activeSection === 'bestseller' || activeSection === 'banners' || activeSection === 'footer-settings' || activeSection === 'membership' || activeSection === 'vouchers') return;
        if (activeSection === 'reviews') {
          reviewSearchTerm = document.getElementById('search-input').value.trim().toLocaleLowerCase('vi');
          renderOrderReviews(renderedReviews);
          return;
        }
        searchTerm = document.getElementById('search-input').value.trim().toLocaleLowerCase('vi');
        currentPage = 1;
        renderTable();
      });
      document.getElementById('search-input').addEventListener('input', (event) => {
        if (activeSection === 'reviews') {
          reviewSearchTerm = event.target.value.trim().toLocaleLowerCase('vi');
          renderOrderReviews(renderedReviews);
          return;
        }
        if (!event.target.value && activeSection !== 'messages' && activeSection !== 'ai-bot' && activeSection !== 'bestseller' && activeSection !== 'banners' && activeSection !== 'footer-settings' && activeSection !== 'membership') {
          searchTerm = '';
          currentPage = 1;
          renderTable();
        }
      });
      filterSelect.addEventListener('change', () => {
        statusFilter = filterSelect.value;
        currentPage = 1;
        renderTable();
      });
      document.getElementById('add-button').addEventListener('click', () => {
        if (sections[activeSection].collection === 'orders') {
          showToast('Đơn hàng chỉ được tạo bởi khách hàng qua quy trình đặt hàng.', true);
          return;
        }
        openForm(null);
      });
      function closeOrderStatusMenus(restoreFocus = false) {
        document.querySelectorAll('body > .order-status-menu').forEach((menu) => {
          menu.setAttribute('hidden', '');
          const owner = menu._ownerPicker;
          if (owner && owner.isConnected) {
            owner.appendChild(menu);
          } else {
            menu.remove();
          }
        });
        document.querySelectorAll('.order-status-picker.is-open').forEach((picker) => {
          picker.classList.remove('is-open');
          const menu = picker._portalMenu || picker.querySelector('.order-status-menu');
          menu?.setAttribute('hidden', '');
          const trigger = picker.querySelector('[data-status-menu-toggle]');
          trigger?.setAttribute('aria-expanded', 'false');
          if (restoreFocus) trigger?.focus({ preventScroll: true });
        });
      }

      function openOrderStatusMenu(picker, trigger) {
        const menu = picker._portalMenu || picker.querySelector('.order-status-menu');
        if (!menu) return;
        menu._ownerPicker = picker;
        picker._portalMenu = menu;
        if (menu.parentElement !== document.body) {
          document.body.appendChild(menu);
        }
        menu.removeAttribute('hidden');
        picker.classList.add('is-open');
        trigger.setAttribute('aria-expanded', 'true');

        const triggerRect = trigger.getBoundingClientRect();
        const menuWidth = Math.min(Math.max(triggerRect.width, 184), window.innerWidth - 16);
        menu.style.minWidth = `${menuWidth}px`;
        menu.style.width = `${menuWidth}px`;
        const menuHeight = menu.offsetHeight;
        const left = Math.max(8, Math.min(triggerRect.left, window.innerWidth - menuWidth - 8));
        const opensAbove = window.innerHeight - triggerRect.bottom < menuHeight + 8
          && triggerRect.top > menuHeight + 8;
        menu.style.left = `${left}px`;
        menu.style.top = `${Math.max(8, opensAbove ? triggerRect.top - menuHeight - 7 : triggerRect.bottom + 7)}px`;
        menu.querySelector('[aria-selected="true"]')?.focus({ preventScroll: true });
      }

      document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const trigger = target?.closest('[data-status-menu-toggle]');
        if (!trigger) return;
        event.preventDefault();
        event.stopPropagation();
        const picker = trigger.closest('.order-status-picker');
        const wasOpen = picker?.classList.contains('is-open');
        closeOrderStatusMenus();
        if (picker && !wasOpen) openOrderStatusMenu(picker, trigger);
      }, true);

      document.addEventListener('click', (event) => {
        const option = event.target.closest('.order-status-menu [data-status-choice]');
        if (option) {
          event.preventDefault();
          if (option.disabled || option.getAttribute('aria-disabled') === 'true') return;
          const menu = option.closest('.order-status-menu');
          const picker = menu?._ownerPicker || option.closest('.order-status-picker');
          const select = picker?.querySelector('select[data-action="change-status"]');
          const nextStatus = option.dataset.statusValue;
          closeOrderStatusMenus();
          if (!select || !nextStatus || select.value === nextStatus) return;
          select.value = nextStatus;
          select.dispatchEvent(new Event('change', { bubbles: true }));
          return;
        }
        if (!event.target.closest('.order-status-picker') && !event.target.closest('.order-status-menu')) {
          closeOrderStatusMenus();
        }
      });
      document.addEventListener('focusin', (event) => {
        const openPicker = document.querySelector('.order-status-picker.is-open');
        const openMenu = openPicker?._portalMenu;
        if (openPicker && !openPicker.contains(event.target) && !(openMenu && openMenu.contains(event.target))) {
          closeOrderStatusMenus();
        }
      });
      document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeOrderStatusMenus(true);
        const target = event.target instanceof Element ? event.target : null;
        if (event.key === 'ArrowDown' && target?.closest('[data-status-menu-toggle]')) {
          event.preventDefault();
          target.click();
          return;
        }
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
          const option = target?.closest('[data-status-choice]');
          if (!option) return;
          const options = [...option.closest('.order-status-menu').querySelectorAll('[data-status-choice]')];
          const nextIndex = Math.max(0, Math.min(options.length - 1, options.indexOf(option) + (event.key === 'ArrowDown' ? 1 : -1)));
          event.preventDefault();
          options[nextIndex]?.focus({ preventScroll: true });
        }
      });
      window.addEventListener('scroll', (event) => {
        if (event.target instanceof Element && event.target.closest('.order-status-menu')) return;
        closeOrderStatusMenus();
      }, true);

      tableBody.addEventListener('change', async (event) => {
        const shipperSelect = event.target.closest('select[data-action="assign-shipper"]');
        if (shipperSelect) {
          const record = data.orders.find((item) => String(item.id) === String(shipperSelect.dataset.id));
          if (!record) return;
          const previousShipperId = record.shipperId ? String(record.shipperId) : '';
          const nextShipperId = shipperSelect.value;
          if (nextShipperId === previousShipperId) return;
          shipperSelect.disabled = true;
          try {
            const response = await fetch('api.php', {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
              body: JSON.stringify({
                action: 'assign_shipper',
                orderCode: String(record.orderNo || record.id).replace(/^#/, ''),
                shipperId: nextShipperId ? Number(nextShipperId) : 0
              })
            });
            const contentType = response.headers.get('content-type') || '';
            if (!contentType.includes('application/json')) {
              throw new Error(response.status === 401
                ? 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'
                : 'Máy chủ không trả về phản hồi JSON. Vui lòng tải lại trang hoặc kiểm tra nhật ký máy chủ.');
            }
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Không thể phân công tài xế.');
            record.shipperId = result.data.shipperId;
            record.shipperName = result.data.shipperName;
            record.shipperPhone = result.data.shipperPhone;
            try {
              const channel = new BroadcastChannel('fastfood_realtime');
              channel.postMessage({
                type: 'order:updated',
                data: {
                  id: String(record.orderNo || record.id).replace(/^#/, ''),
                  orderCode: String(record.orderNo || record.id).replace(/^#/, ''),
                  shipperId: result.data.shipperId,
                  shipperName: result.data.shipperName,
                  shipperPhone: result.data.shipperPhone
                }
              });
              channel.close();
            } catch (error) {
              console.warn('[Shipper assignment broadcast]', error);
            }
            renderTable();
            showToast(result.message || 'Đã cập nhật tài xế giao hàng.');
          } catch (error) {
            shipperSelect.value = previousShipperId;
            showToast(error.message || 'Không thể phân công tài xế.', true);
          } finally {
            shipperSelect.disabled = false;
          }
          return;
        }

        const select = event.target.closest('select[data-action="change-status"]');
        if (!select) return;
        const collection = sections[activeSection].collection;
        const record = data[collection].find((item) => String(item.id) === String(select.dataset.id));
        if (!record) return;
        const picker = select.closest('.order-status-picker');
        const trigger = picker?.querySelector('[data-status-menu-toggle]');
        const prevStatus = record.status;
        const nextStatus = select.value;
        if (nextStatus === prevStatus) return;
        if (isTerminalOrderStatus(prevStatus) || orderStatusRank(nextStatus) < orderStatusRank(prevStatus)) {
          select.value = prevStatus;
          updateOrderStatusPicker(picker, prevStatus);
          showToast('Không thể chuyển ngược lại trạng thái trước đó.', true);
          return;
        }

        record.status = nextStatus;
        select.className = `status-badge status-select ${statusClass(nextStatus)}`;
        select.disabled = true;
        if (trigger) trigger.disabled = true;
        updateOrderStatusPicker(picker, nextStatus);
        try {
          const ok = await persist(collection, 'save', record);
          if (!ok) {
            record.status = prevStatus;
            select.value = prevStatus;
            select.className = `status-badge status-select ${statusClass(prevStatus)}`;
            updateOrderStatusPicker(picker, prevStatus);
            saveRealtimeSnapshot();
            return;
          }
          renderAll();
          showToast(`Đã cập nhật trạng thái thành "${nextStatus}".`);
        } finally {
          select.disabled = false;
          if (trigger) trigger.disabled = false;
        }
      });

      async function handleTableActionClick(event) {
        const button = event.target.closest('[data-action]');
        if (!button) return;
        const collection = sections[activeSection].collection;
        if (collection === 'orders' && button.dataset.action === 'delete') {
          showToast('Không thể xóa đơn hàng tại đây; hãy cập nhật trạng thái để giữ đồng bộ.', true);
          return;
        }
        const record = data[collection].find((item) => String(item.id) === String(button.dataset.id));
        if (!record) return;
        if (button.dataset.action === 'detail') {
          openDetailModal(collection, record);
          return;
        }
        if (button.dataset.action === 'edit') {
          openForm(record);
          return;
        }
        if (button.dataset.action !== 'delete') return;
        if (window.confirm(`Bạn có chắc muốn xóa ${schemas[collection].singular} này không?`)) {
          const previous = data[collection];
          data[collection] = previous.filter((item) => String(item.id) !== String(record.id));
          if (!await persist(collection, 'delete', record)) {
            data[collection] = previous;
            return;
          }
          renderAll();
          showToast(`Đã xóa ${schemas[collection].singular}.`);
        }
      }
      tableBody.addEventListener('click', handleTableActionClick);
      categoriesCardsGrid?.addEventListener('click', handleTableActionClick);
      document.getElementById('pagination').addEventListener('click', (event) => {
        const button = event.target.closest('[data-page]');
        if (!button || button.disabled) return;
        currentPage = Number(button.dataset.page);
        renderTable();
      });
      form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        const collection = sections[activeSection].collection;
        const schema = schemas[collection];
        const wasEditing = Boolean(editingId);
        const saveButton = document.getElementById('save-button');
        const originalButtonText = saveButton.textContent;
        const selectedImage = collection === 'products' ? document.getElementById('field-image-file')?.files?.[0] : null;
        saveButton.disabled = true;
        document.getElementById('dialog-close').disabled = true;
        document.getElementById('dialog-cancel').disabled = true;
        try {
          if (selectedImage) {
            if (selectedImage.size > 5 * 1024 * 1024) throw new Error('Ảnh vượt quá dung lượng tối đa 5 MB.');
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(selectedImage.type)) {
              throw new Error('Vui lòng chọn ảnh JPG, PNG hoặc WebP.');
            }
            saveButton.textContent = 'Đang tải ảnh...';
            const uploadFd = new FormData();
            uploadFd.append('action', 'upload_image');
            uploadFd.append('image', selectedImage);
            const uploadResponse = await fetch('api.php', {
              method: 'POST',
              body: uploadFd
            });
            const uploadResult = await uploadResponse.json();
            if (!uploadResponse.ok || !uploadResult.success || !uploadResult.data?.url) {
              throw new Error(uploadResult.message || 'Không thể tải ảnh lên máy chủ.');
            }
            document.getElementById('field-image').value = uploadResult.data.url;
            saveButton.textContent = originalButtonText;
          }

          const values = Object.fromEntries(new FormData(form).entries());
          if (collection === 'products') {
            const selectedCategory = (data.categories || []).find((category) => category.name === values.category);
            const existingProduct = editingId
              ? (data.products || []).find((product) => String(product.id) === String(editingId))
              : null;
            const selectedCategoryId = String(selectedCategory?.id || existingProduct?.categoryId || '1').replace(/^cat-/, '');
            values.categoryId = Number(selectedCategoryId) || 1;

            // 1. Thu thập Sizes
            const sizeRows = dialog.querySelectorAll('.size-form-row');
            const sizes = [];
            sizeRows.forEach((row, sIdx) => {
              const name = row.querySelector('.size-name-input')?.value.trim();
              const price = Number(row.querySelector('.size-price-input')?.value) || 0;
              if (name) sizes.push({ name, price, is_default: sIdx === 0 });
            });

            // 2. Thu thập Toppings
            const toppingRows = dialog.querySelectorAll('.topping-form-row');
            const toppings = [];
            toppingRows.forEach((row) => {
              const nameInput = row.querySelector('.topping-name-input');
              const priceInput = row.querySelector('.topping-price-input');
              const name = nameInput ? nameInput.value.trim() : '';
              const price = priceInput ? Number(priceInput.value) || 0 : 0;
              if (name) toppings.push({ name, price });
            });

            // 3. Thu thập Attributes / Khẩu vị
            const attrRows = dialog.querySelectorAll('.attr-form-row');
            const attributes = [];
            attrRows.forEach((row) => {
              const name = row.querySelector('.attr-name-input')?.value.trim();
              const rawOpts = row.querySelector('.attr-opts-input')?.value.trim() || '';
              if (name && rawOpts) {
                const optList = rawOpts.split(',').map(s => s.trim()).filter(Boolean);
                if (optList.length) attributes.push({ name, options: optList });
              }
            });

            const options = { sizes, toppings, attributes };
            values.options = options;
            values.sizes = sizes;
            values.toppings = toppings;
            values.attributes = attributes;

            // 4. Thu thập Bộ sưu tập ảnh (ảnh chính + ảnh phụ)
            const primaryImg = String(values.image || '').trim();
            const galleryUrls = [];
            const seenGallery = new Set();
            if (primaryImg) {
              galleryUrls.push(primaryImg);
              seenGallery.add(primaryImg);
            }
            dialog.querySelectorAll('.gallery-url-input').forEach((inp) => {
              const u = inp.value.trim();
              if (!u) return;
              if (!isSafeAdminMediaUrl(u)) {
                throw new Error(`URL ảnh phụ không hợp lệ: ${u}`);
              }
              if (!seenGallery.has(u)) {
                galleryUrls.push(u);
                seenGallery.add(u);
              }
            });
            values.gallery = galleryUrls;
          }
          const imageUrl = String(values.image || '').trim();
          if (collection === 'products' && imageUrl && !isSafeAdminMediaUrl(imageUrl)) {
            throw new Error('URL ảnh cần bắt đầu bằng http://, https:// hoặc là ảnh đã tải lên (/uploads/..., /assets/...).');
          }
          schema.fields.forEach((field) => {
            if (field.type === 'number' && values[field.key] !== '') values[field.key] = Number(values[field.key]);
          });
          const previous = data[collection];
          if (editingId) {
            data[collection] = previous.map((record) => record.id === editingId ? { ...record, ...values } : record);
          } else {
            data[collection] = [{ id: `${collection.slice(0, 3)}-${Date.now()}`, ...values }, ...previous];
          }
          if (!await persist(collection)) {
            data[collection] = previous;
            try {
              localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
            } catch (storageError) {
              console.warn('[Form] Could not restore local data:', storageError);
            }
            saveButton.disabled = false;
            saveButton.textContent = originalButtonText;
            document.getElementById('dialog-close').disabled = false;
            document.getElementById('dialog-cancel').disabled = false;
            return;
          }
          closeDialog();
          currentPage = 1;
          renderAll();
          showToast(wasEditing ? `Đã cập nhật ${schema.singular}.` : `Đã thêm ${schema.singular} mới.`);
        } catch (error) {
          showToast(`Không thể lưu sản phẩm: ${error.message}`, true);
          saveButton.disabled = false;
          saveButton.textContent = originalButtonText;
          document.getElementById('dialog-close').disabled = false;
          document.getElementById('dialog-cancel').disabled = false;
        }
      });
      dialog.addEventListener('cancel', (event) => {
        if (document.getElementById('save-button').disabled) event.preventDefault();
      });

      document.getElementById('dialog-close').addEventListener('click', closeDialog);
      document.getElementById('dialog-cancel').addEventListener('click', closeDialog);
      dialog.addEventListener('click', (event) => {
        if (event.target === dialog && !document.getElementById('save-button').disabled) closeDialog();
      });

      const detailDialog = document.getElementById('detail-dialog');
      const detailPageSection = document.getElementById('detail-page-section');
      const detailPageBody = document.getElementById('detail-page-body');
      const closeDetailDialog = () => {
        detailDialog?.close();
        if (detailPageSection) detailPageSection.hidden = true;
        renderSection();
      };
      document.getElementById('detail-dialog-close')?.addEventListener('click', closeDetailDialog);
      document.getElementById('detail-dialog-ok-btn')?.addEventListener('click', closeDetailDialog);
      detailDialog?.addEventListener('click', (event) => {
        if (event.target === detailDialog) closeDetailDialog();
      });

      function openDetailModal(collection, record, backToCategory = null) {
        if (!detailPageSection || !detailPageBody || !record) return;
        const canEdit = !(collection === 'users' && (!isSuperAdmin || Number(record.id) === Number(serverUser.id)));
        const goBack = () => {
          if (collection === 'products' && backToCategory) {
            openDetailModal('categories', backToCategory);
          } else {
            detailPageSection.hidden = true;
            renderSection();
          }
        };
        const goEdit = () => {
          if (collection === 'products' && backToCategory) {
            activeSection = 'products';
          }
          detailPageSection.hidden = true;
          renderSection();
          openForm(record);
        };

        document.getElementById('dashboard-stats').hidden = true;
        document.getElementById('section-purpose').hidden = true;
        document.getElementById('sales-analytics').hidden = true;
        const shipperEarningsSettings = document.getElementById('shipper-earnings-settings');
        if (shipperEarningsSettings) shipperEarningsSettings.hidden = true;
        const lifetimeStatsPanel = document.getElementById('web-stats-lifetime-panel');
        if (lifetimeStatsPanel) lifetimeStatsPanel.hidden = true;
        const addButton = document.getElementById('add-button');
        if (addButton) {
          addButton.hidden = true;
          addButton.style.display = 'none';
        }
        tablePanel.hidden = true;
        chatInbox.hidden = true;
        reviewsSection.hidden = true;
        if (aiBotSection) aiBotSection.hidden = true;
        if (bestsellerSection) bestsellerSection.hidden = true;
        if (flashSaleSection) flashSaleSection.hidden = true;
        if (bannersSection) bannersSection.hidden = true;
        if (adPopupsSection) adPopupsSection.hidden = true;
        if (statsSection) statsSection.hidden = true;
        if (footerSettingsSection) footerSettingsSection.hidden = true;
        if (membershipSection) membershipSection.hidden = true;
        const vouchersSection = document.getElementById('vouchers-section');
        if (vouchersSection) vouchersSection.hidden = true;
        detailPageSection.hidden = false;

        const titleEl = document.getElementById('page-title');
        const subEl = document.getElementById('page-description');
        const breadcrumbEl = document.getElementById('breadcrumb');
        const bodyEl = detailPageBody;
        if (breadcrumbEl) breadcrumbEl.textContent = (sections[activeSection]?.title || 'Quản lý') + ' / Chi tiết';

        if (collection === 'categories') {
          titleEl.textContent = 'Chi tiết danh mục';
          subEl.textContent = '';
          if (breadcrumbEl) breadcrumbEl.textContent = `Danh mục / ${record.name || ''}`;
          const catId = String(record.id || '').replace(/^cat-/, '');
          const productsInCat = (data.products || []).filter((p) => {
            const pCatId = String(p.categoryId || p.category_id || '').replace(/^cat-/, '');
            const pCatName = p.category || p.category_name || '';
            return (catId && pCatId && pCatId === catId) || (pCatName && record.name && pCatName === record.name);
          });
          const rawCatMedia = String(record.image || record.icon || '').trim();
          const isMediaPath = rawCatMedia && (rawCatMedia.includes('/') || rawCatMedia.includes('.'));
          const imgUrl = isMediaPath ? resolveAdminMediaUrl(rawCatMedia) : '';
          const statusClass = record.status === 'Đang hoạt động' ? 'status-active' : 'status-hidden';

          bodyEl.innerHTML = `
            <div style="display:flex; gap:16px; align-items:center; padding:14px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:14px; margin-bottom:16px;">
              ${imgUrl
                ? `<img src="${escapeHtml(imgUrl)}" alt="${escapeHtml(record.name || '')}" style="width:68px; height:68px; border-radius:12px; object-fit:cover; border:1px solid #e2e8f0; flex-shrink:0;">`
                : `<div style="width:68px; height:68px; border-radius:12px; background:#fff7ed; border:1px solid #fed7aa; display:flex; align-items:center; justify-content:center; font-size:28px; flex-shrink:0;">${escapeHtml(rawCatMedia || '🍽️')}</div>`}
              <div style="min-width:0; flex:1;">
                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                  <strong style="font-size:1.05rem; color:#0f172a;">${escapeHtml(record.name || '')}</strong>
                  <span class="status-pill ${statusClass}">${escapeHtml(record.status || 'Đang hoạt động')}</span>
                </div>
                <p style="margin:0 0 6px; font-size:0.86rem; color:#475569;">${escapeHtml(record.description || 'Chưa có mô tả cho danh mục này.')}</p>
                <div style="font-size:0.8rem; color:#64748b; display:flex; gap:14px; flex-wrap:wrap;">
                  <span><strong>Mã / ID:</strong> ${escapeHtml(record.id || '')}</span>
                  <span><strong>Số sản phẩm:</strong> ${productsInCat.length || record.itemCount || record.count || 0} món</span>
                  <span><strong>Ngày giờ tạo:</strong> ${escapeHtml(record.createdAt ? formatVietnamDateTime(record.createdAt) : (record.createdAtFormatted || '—'))}</span>
                </div>
              </div>
            </div>
            <div>
              <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
                <h4 style="margin:0; font-size:0.92rem; font-weight:800; color:#0f172a;">Danh sách món ăn trong danh mục (${productsInCat.length})</h4>
                ${productsInCat.length > 0 ? `<input type="text" id="detail-cat-product-search" class="bs-input" placeholder="Tìm nhanh món ăn..." style="height:34px; padding:0 10px; font-size:0.82rem; min-width:200px; border-radius:8px; border:1px solid #cbd5e1;">` : ''}
              </div>
              ${productsInCat.length === 0
                ? '<p style="margin:0; padding:14px; border-radius:10px; background:#f8fafc; color:#64748b; font-size:0.86rem;">Chưa có món ăn nào trong danh mục này.</p>'
                : `<div id="detail-cat-products-list" style="display:flex; flex-direction:column; gap:12px;">
                    ${productsInCat.map((prod) => {
                      const rawPImg = prod.image || prod.image_url || '';
                      const pImg = rawPImg ? resolveAdminMediaUrl(rawPImg) : 'https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=200&auto=format&fit=crop&q=80';
                      const baseP = Number(prod.price || prod.base_price || 0);
                      const discP = Number(prod.discountPrice || prod.discount_price || 0);
                      const hasDiscount = discP > 0 && discP < baseP;
                      const finalP = hasDiscount ? discP : baseP;
                      const discountPct = hasDiscount ? Math.round(((baseP - discP) / baseP) * 100) : 0;
                      const fmt = (n) => new Intl.NumberFormat('vi-VN').format(Number(n) || 0) + 'đ';
                      const pStatusClass = prod.status === 'Đang bán' ? 'status-active' : 'status-hidden';
                      const sizes = Array.isArray(prod.sizes) ? prod.sizes : (prod.options?.sizes || []);
                      const toppings = Array.isArray(prod.toppings) ? prod.toppings : (prod.options?.toppings || []);
                      const attributes = Array.isArray(prod.attributes) ? prod.attributes : (prod.options?.attributes || []);
                      const prodReviews = ((window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.productReviews)) ? window.FASTFOOD_DATA.productReviews : [])
                        .filter((rv) => String(rv.product_id || '') === String(prod.id || ''));
                      const avgRating = prodReviews.length
                        ? (prodReviews.reduce((sum, rv) => sum + (Number(rv.rating) || 0), 0) / prodReviews.length).toFixed(1)
                        : null;

                      return `
                        <div class="js-detail-view-product" data-prod-id="${escapeHtml(prod.id)}" data-prod-name="${escapeHtml((prod.name || '').toLowerCase())}" style="padding:14px; border:1px solid #e2e8f0; border-radius:14px; background:#ffffff; display:flex; flex-direction:column; gap:10px;">
                          <div style="display:flex; gap:14px; align-items:flex-start; flex-wrap:wrap;">
                            <img src="${escapeHtml(pImg)}" alt="${escapeHtml(prod.name || '')}" style="width:76px; height:76px; border-radius:12px; object-fit:cover; flex-shrink:0; border:1px solid #e2e8f0;" onerror="this.onerror=null;this.src='https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=200&auto=format&fit=crop&q=80';">
                            <div style="min-width:190px; flex:1;">
                              <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                                <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                  <strong style="font-size:0.96rem; color:#0f172a;">${escapeHtml(prod.name || '')}</strong>
                                  <span class="status-pill ${pStatusClass}">${escapeHtml(prod.status || 'Đang bán')}</span>
                                  ${prod.isFeatured ? '<span style="background:#fef3c7; color:#b45309; font-size:11px; font-weight:800; padding:2px 7px; border-radius:999px;">★ Nổi bật</span>' : ''}
                                </div>
                                <div style="display:flex; align-items:baseline; gap:6px;">
                                  <strong style="color:#ea580c; font-size:1.02rem;">${fmt(finalP)}</strong>
                                  ${hasDiscount ? `<span style="text-decoration:line-through; color:#94a3b8; font-size:0.8rem;">${fmt(baseP)}</span><span style="background:#fee2e2; color:#dc2626; font-size:11px; font-weight:800; padding:1px 6px; border-radius:999px;">-${discountPct}%</span>` : ''}
                                </div>
                              </div>
                              <div style="font-size:0.79rem; color:#64748b; display:flex; gap:12px; flex-wrap:wrap; margin-bottom:6px;">
                                <span><strong>Mã SP:</strong> ${escapeHtml(prod.productCode || ('SP-' + prod.id))}</span>
                                <span><strong>Quán:</strong> ${escapeHtml(prod.restaurant || 'FASTFOOD Kitchen')}</span>
                                <span><strong>Chuẩn bị:</strong> ~${Number(prod.prepTime || 15)} phút</span>
                                <span><strong>Ngày tạo:</strong> ${escapeHtml(prod.createdAt ? formatVietnamDateTime(prod.createdAt) : (prod.createdAtFormatted || '—'))}</span>
                                <span><strong>Đánh giá:</strong> ${avgRating ? `★ ${avgRating}/5 (${prodReviews.length})` : 'Chưa có'}</span>
                              </div>
                              <p style="margin:0; font-size:0.83rem; color:#334155; line-height:1.48;">${escapeHtml(prod.description || 'Chưa có mô tả chi tiết cho món ăn này.')}</p>
                            </div>
                          </div>
                          ${(sizes.length || toppings.length || attributes.length) ? `
                            <div style="display:flex; flex-wrap:wrap; gap:6px; padding-top:8px; border-top:1px dashed #e2e8f0;">
                              ${sizes.map((s) => `<span style="padding:3px 9px; border-radius:999px; background:#fff7ed; border:1px solid #fed7aa; font-size:0.75rem; color:#9a3412; font-weight:600;">Size: ${escapeHtml(s.name || s.label || '')}${Number(s.price || 0) > 0 ? ` (+${fmt(s.price)})` : ''}</span>`).join('')}
                              ${toppings.map((t) => `<span style="padding:3px 9px; border-radius:999px; background:#f1f5f9; border:1px solid #cbd5e1; font-size:0.75rem; color:#334155; font-weight:600;">Topping: ${escapeHtml(t.name || t.label || '')}${Number(t.price || 0) > 0 ? ` (+${fmt(t.price)})` : ''}</span>`).join('')}
                              ${attributes.map((a) => `<span style="padding:3px 9px; border-radius:8px; background:#f8fafc; border:1px solid #e2e8f0; font-size:0.75rem; color:#475569;"><strong>${escapeHtml(a.name || a.key || '')}:</strong> ${escapeHtml(a.value || '')}</span>`).join('')}
                            </div>
                          ` : ''}
                          <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding-top:6px; border-top:1px solid #f1f5f9;">
                            <a href="../food-detail.php?id=${encodeURIComponent(prod.id || '')}" target="_blank" rel="noopener noreferrer" style="font-size:0.79rem; font-weight:700; color:#ea580c; text-decoration:none;">
                              Xem trang món trên web ↗
                            </a>
                            <button type="button" class="action-button js-detail-edit-product" data-prod-id="${escapeHtml(prod.id)}" style="padding:4px 10px; font-size:0.78rem;">
                              Sửa món
                            </button>
                          </div>
                        </div>
                      `;
                    }).join('')}
                  </div>`
              }
            </div>
          `;

          document.getElementById('detail-cat-product-search')?.addEventListener('input', (ev) => {
            const q = ev.target.value.trim().toLowerCase();
            bodyEl.querySelectorAll('.js-detail-view-product').forEach((rowEl) => {
              const name = rowEl.dataset.prodName || '';
              rowEl.style.display = (!q || name.includes(q)) ? 'flex' : 'none';
            });
          });

          bodyEl.querySelectorAll('.js-detail-edit-product').forEach((btnEl) => {
            btnEl.addEventListener('click', (ev) => {
              ev.stopPropagation();
              const prod = (data.products || []).find((p) => String(p.id) === String(btnEl.dataset.prodId));
              if (prod) {
                closeDetailDialog();
                activeSection = 'products';
                renderSection();
                openForm(prod);
              }
            });
          });

          const categoryInfoSection = bodyEl.children[0];
          const categoryImage = imgUrl && isSafeAdminMediaUrl(rawCatMedia) ? imgUrl : '';
          const categoryCount = productsInCat.length || record.itemCount || record.count || 0;
          categoryInfoSection.innerHTML = `
            <div style="display:flex; align-items:center; justify-content:space-between; gap:20px; flex-wrap:wrap; padding:16px; background:#fff; border:1px solid #e2e8f0; border-radius:14px; margin-bottom:14px;">
              <div style="display:flex; align-items:center; gap:14px; flex:1; min-width:260px;">
                ${categoryImage
                  ? `<img src="${escapeHtml(categoryImage)}" alt="${escapeHtml(record.name || '')}" style="width:56px; height:56px; border-radius:10px; object-fit:cover; flex-shrink:0;">`
                  : `<div style="width:56px; height:56px; border-radius:10px; background:#fff7e6; color:#b7791f; display:flex; align-items:center; justify-content:center; font-size:11px; text-align:center; flex-shrink:0;">Ảnh danh mục</div>`}
                <div style="min-width:0;">
                  <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:3px;">
                    <strong style="font-size:0.98rem; color:#0f172a;">${escapeHtml(record.name || '')}</strong>
                    <span class="status-pill ${statusClass}">${escapeHtml(record.status || 'Đang hoạt động')}</span>
                  </div>
                  <p style="margin:0; color:#64748b; font-size:0.8rem;">${escapeHtml(record.description || 'Chưa có mô tả cho danh mục này.')}</p>
                </div>
              </div>
              <div style="display:flex; gap:24px; flex-wrap:wrap;">
                <div style="min-width:58px;"><span style="display:block; color:#64748b; font-size:0.72rem;">Mã danh mục</span><strong style="color:#334155; font-size:0.82rem;">${escapeHtml(catId || '—')}</strong></div>
                <div style="min-width:44px;"><span style="display:block; color:#64748b; font-size:0.72rem;">Số món</span><strong style="color:#334155; font-size:0.82rem;">${escapeHtml(categoryCount)}</strong></div>
                <div><span style="display:block; color:#64748b; font-size:0.72rem;">Ngày tạo</span><strong style="color:#334155; font-size:0.82rem;">${escapeHtml(record.createdAt ? formatVietnamDateTime(record.createdAt) : (record.createdAtFormatted || '—'))}</strong></div>
              </div>
            </div>
          `;

          const productsSection = bodyEl.children[1];
          let productSearch = '';
          let productStatusFilter = '';
          let productPage = 1;
          const productPageSize = 5;

          productsSection.innerHTML = `
            <section style="border:1px solid #e2e8f0; border-radius:14px; overflow:hidden; background:#fff;">
              <div style="padding:16px 18px; border-bottom:1px solid #e2e8f0;">
                <div style="display:flex; align-items:flex-end; justify-content:space-between; gap:12px; flex-wrap:wrap;">
                  <h2 style="margin:0 0 5px; color:#0f172a; font-size:0.96rem;">Món ăn trong danh mục (${productsInCat.length})</h2>
                  <div style="display:flex; align-items:flex-end; gap:8px; flex-wrap:wrap;">
                    <label style="display:grid; gap:4px; color:#64748b; font-size:0.72rem; font-weight:600;">Tìm kiếm
                      <input type="search" id="detail-category-search" class="bs-input" placeholder="Nhập tên món..." style="height:34px; min-width:150px; padding:0 10px; border:1px solid #cbd5e1; border-radius:7px;">
                    </label>
                    <label style="display:grid; gap:4px; color:#64748b; font-size:0.72rem; font-weight:600;">Trạng thái
                      <select id="detail-category-status" class="bs-input" style="height:34px; min-width:112px; padding:0 9px; border:1px solid #cbd5e1; border-radius:7px;">
                        <option value="">Tất cả</option>
                        <option value="Đang bán">Đang bán</option>
                        <option value="Tạm hết">Tạm hết</option>
                      </select>
                    </label>
                  <button type="button" class="primary-button" id="detail-category-add-product" style="height:38px; padding:0 14px;">+ Thêm món</button>
                  </div>
                </div>
              </div>
              <div style="overflow-x:auto;">
                <table style="width:100%; min-width:760px; border-collapse:collapse; text-align:left;">
                  <thead>
                    <tr style="background:#f8fafc; color:#64748b; font-size:0.78rem;">
                      <th style="padding:11px 12px; width:42px;">STT</th>
                      <th style="padding:11px 12px; width:68px;">Ảnh</th>
                      <th style="padding:11px 12px;">Tên món</th>
                      <th style="padding:11px 12px;">Giá</th>
                      <th style="padding:11px 12px;">Trạng thái</th>
                      <th style="padding:11px 12px; text-align:right;">Thao tác</th>
                    </tr>
                  </thead>
                  <tbody id="detail-category-products"></tbody>
                </table>
              </div>
              <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; padding:12px 18px; border-top:1px solid #e2e8f0;">
                <span id="detail-category-results" style="font-size:0.8rem; color:#64748b;"></span>
                <div id="detail-category-pagination" style="display:flex; gap:5px;"></div>
              </div>
            </section>
          `;

          const renderCategoryProducts = () => {
            const filtered = productsInCat.filter((product) => {
              const matchesSearch = !productSearch || String(product.name || '').toLocaleLowerCase('vi').includes(productSearch);
              const matchesStatus = !productStatusFilter || (product.status || 'Đang bán') === productStatusFilter;
              return matchesSearch && matchesStatus;
            });
            const pageCount = Math.max(1, Math.ceil(filtered.length / productPageSize));
            productPage = Math.min(productPage, pageCount);
            const startIndex = (productPage - 1) * productPageSize;
            const pageProducts = filtered.slice(startIndex, startIndex + productPageSize);
            const productRows = pageProducts.length
              ? pageProducts.map((product, index) => {
                const rawImage = product.image || product.image_url || '';
                const imageUrl = rawImage && isSafeAdminMediaUrl(rawImage) ? resolveAdminMediaUrl(rawImage) : '';
                const status = product.status || 'Đang bán';
                const basePrice = Number(product.price || product.base_price || 0);
                const discountPrice = Number(product.discountPrice || product.discount_price || 0);
                const price = discountPrice > 0 && discountPrice < basePrice ? discountPrice : basePrice;
                return `
                  <tr style="border-top:1px solid #f1f5f9;">
                    <td style="padding:10px 12px; color:#64748b;">${startIndex + index + 1}</td>
                    <td style="padding:10px 12px;">
                      ${imageUrl
                        ? `<img src="${escapeHtml(imageUrl)}" alt="${escapeHtml(product.name || '')}" style="width:36px; height:36px; object-fit:cover; border-radius:8px;">`
                        : '<span style="width:36px;height:36px;display:grid;place-items:center;border-radius:8px;background:#fff7e6;color:#b7791f;font-size:10px;">Ảnh</span>'}
                    </td>
                    <td style="padding:10px 12px;">
                      <strong style="display:block; color:#0f172a; font-size:0.82rem;">${escapeHtml(product.name || 'Chưa đặt tên')}</strong>
                      <span style="color:#94a3b8; font-size:0.72rem;">Mã: ${escapeHtml(product.productCode || `SP-${product.id || ''}`)}</span>
                    </td>
                    <td style="padding:10px 12px; color:#334155; font-weight:700; font-size:0.8rem; white-space:nowrap;">${money(price)}</td>
                    <td style="padding:10px 12px;"><span class="status-pill ${status === 'Đang bán' ? 'status-active' : 'status-hidden'}">${escapeHtml(status)}</span></td>
                    <td style="padding:10px 12px; text-align:right; white-space:nowrap;">
                      <button type="button" class="action-button" data-category-product-action="view" data-product-id="${escapeHtml(product.id)}" style="padding:4px 8px; font-size:0.74rem;">Xem</button>
                      <button type="button" class="action-button" data-category-product-action="edit" data-product-id="${escapeHtml(product.id)}" style="padding:4px 8px; font-size:0.74rem;">Sửa</button>
                      <button type="button" class="action-button" data-category-product-action="toggle" data-product-id="${escapeHtml(product.id)}" style="padding:4px 8px; font-size:0.74rem;">${status === 'Đang bán' ? 'Ẩn' : 'Hiện'}</button>
                    </td>
                  </tr>
                `;
              }).join('')
              : '<tr><td colspan="6" style="padding:24px; text-align:center; color:#64748b;">Không tìm thấy món ăn phù hợp.</td></tr>';
            bodyEl.querySelector('#detail-category-products').innerHTML = productRows;
            const rangeStart = filtered.length ? startIndex + 1 : 0;
            const rangeEnd = Math.min(startIndex + productPageSize, filtered.length);
            bodyEl.querySelector('#detail-category-results').textContent = `Hiển thị ${rangeStart}–${rangeEnd} trên tổng số ${filtered.length} món`;

            const pagination = bodyEl.querySelector('#detail-category-pagination');
            const firstVisiblePage = Math.max(1, Math.min(productPage - 2, pageCount - 4));
            const visiblePages = Array.from({ length: Math.min(pageCount, 5) }, (_, index) => firstVisiblePage + index);
            pagination.innerHTML = pageCount > 1
              ? `<button type="button" class="action-button" data-category-page="${productPage - 1}" ${productPage === 1 ? 'disabled' : ''}>‹</button>
                ${visiblePages.map((page) => `<button type="button" class="action-button" data-category-page="${page}" style="${page === productPage ? 'background:#ea580c;color:#fff;' : ''}">${page}</button>`).join('')}
                <button type="button" class="action-button" data-category-page="${productPage + 1}" ${productPage === pageCount ? 'disabled' : ''}>›</button>`
              : '';
          };

          const categorySearch = bodyEl.querySelector('#detail-category-search');
          categorySearch.addEventListener('input', () => {
            productSearch = categorySearch.value.trim().toLocaleLowerCase('vi');
            productPage = 1;
            renderCategoryProducts();
          });
          bodyEl.querySelector('#detail-category-status').addEventListener('change', (event) => {
            productStatusFilter = event.target.value;
            productPage = 1;
            renderCategoryProducts();
          });
          bodyEl.querySelector('#detail-category-pagination').addEventListener('click', (event) => {
            const button = event.target.closest('[data-category-page]');
            if (!button || button.disabled) return;
            productPage = Number(button.dataset.categoryPage);
            renderCategoryProducts();
          });
          bodyEl.querySelector('#detail-category-add-product').addEventListener('click', () => {
            closeDetailDialog();
            activeSection = 'products';
            renderSection();
            openForm({ category: record.name || '', categoryId: Number(catId) || 1 });
          });
          bodyEl.querySelector('#detail-category-products').addEventListener('click', async (event) => {
            const button = event.target.closest('[data-category-product-action]');
            if (!button) return;
            const product = (data.products || []).find((item) => String(item.id) === String(button.dataset.productId));
            if (!product) return;
            const action = button.dataset.categoryProductAction;
            if (action === 'view') {
              openDetailModal('products', product, record);
            } else if (action === 'edit') {
              closeDetailDialog();
              activeSection = 'products';
              renderSection();
              openForm(product);
            } else if (action === 'toggle') {
              const previousStatus = product.status;
              product.status = previousStatus === 'Đang bán' ? 'Tạm hết' : 'Đang bán';
              if (!await persist('products', 'save', product)) {
                product.status = previousStatus;
                try {
                  localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
                } catch (error) {
                  console.warn('[Category products] Could not restore local data:', error);
                }
                renderCategoryProducts();
                return;
              }
              renderCategoryProducts();
              showToast(`Đã ${product.status === 'Đang bán' ? 'hiện' : 'ẩn'} món ${product.name || ''}.`);
            }
          });
          renderCategoryProducts();
        } else if (collection === 'products') {
          titleEl.textContent = 'Chi Tiết Sản Phẩm';
          subEl.textContent = record.name || '';
          const rawImg = record.image || record.image_url || '';
          const pImg = rawImg ? resolveAdminMediaUrl(rawImg) : 'https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=300&auto=format&fit=crop&q=80';
          const baseP = Number(record.price || record.base_price || 0);
          const discP = Number(record.discountPrice || record.discount_price || 0);
          const hasDiscount = discP > 0 && discP < baseP;
          const finalP = hasDiscount ? discP : baseP;
          const discountPct = hasDiscount ? Math.round(((baseP - discP) / baseP) * 100) : 0;
          const fmt = (n) => new Intl.NumberFormat('vi-VN').format(Number(n) || 0) + 'đ';
          const statusClass = record.status === 'Đang bán' ? 'status-active' : 'status-hidden';
          const sizes = Array.isArray(record.sizes) ? record.sizes : (record.options?.sizes || []);
          const toppings = Array.isArray(record.toppings) ? record.toppings : (record.options?.toppings || []);
          const attributes = Array.isArray(record.attributes) ? record.attributes : (record.options?.attributes || []);
          const gallery = Array.isArray(record.gallery) ? record.gallery : [];
          const prodReviews = ((window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.productReviews)) ? window.FASTFOOD_DATA.productReviews : [])
            .filter((rv) => String(rv.product_id || '') === String(record.id || ''));
          const avgRating = prodReviews.length
            ? (prodReviews.reduce((sum, rv) => sum + (Number(rv.rating) || 0), 0) / prodReviews.length).toFixed(1)
            : null;

          bodyEl.innerHTML = `
            ${backToCategory ? `
              <div style="margin-bottom:12px;">
                <button type="button" class="secondary-button" id="detail-back-to-cat-btn" style="min-height:34px; padding:0 12px; font-size:12.5px;">
                  ← Quay lại danh mục "${escapeHtml(backToCategory.name || '')}"
                </button>
              </div>
            ` : ''}
            <div class="dd-hero-card">
              <img id="detail-product-main-img" class="dd-hero-thumb" src="${escapeHtml(pImg)}" alt="${escapeHtml(record.name || '')}" onerror="this.onerror=null;this.src='https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=300&auto=format&fit=crop&q=80';">
              <div style="min-width:0;">
                <h3 class="dd-hero-title">${escapeHtml(record.name || '')}</h3>
                <div class="dd-hero-badges">
                  <span class="status-pill ${statusClass}">${escapeHtml(record.status || 'Đang bán')}</span>
                  ${record.isFeatured ? '<span style="background:#fef3c7; color:#b45309; font-size:11px; font-weight:800; padding:3px 9px; border-radius:999px;">★ Nổi bật</span>' : ''}
                </div>
                <div class="dd-price-row">
                  <strong class="dd-price-final">${fmt(finalP)}</strong>
                  ${hasDiscount ? `<span class="dd-price-old">${fmt(baseP)}</span><span class="dd-discount-tag">-${discountPct}%</span>` : ''}
                </div>
                <div class="dd-meta-grid">
                  <div class="dd-meta-item">
                    <span>Mã sản phẩm</span>
                    <strong>${escapeHtml(record.productCode || ('SP-' + record.id))}</strong>
                  </div>
                  <div class="dd-meta-item">
                    <span>Danh mục</span>
                    <strong>${escapeHtml(record.category || 'Khác')}</strong>
                  </div>
                  <div class="dd-meta-item">
                    <span>Chuẩn bị &amp; Đánh giá</span>
                    <strong>~${Number(record.prepTime || 15)} phút · ${avgRating ? `★ ${avgRating}/5 (${prodReviews.length})` : 'Chưa có đánh giá'}</strong>
                  </div>
                  <div class="dd-meta-item">
                    <span>Ngày giờ tạo</span>
                    <strong>${escapeHtml(record.createdAt ? formatVietnamDateTime(record.createdAt) : (record.createdAtFormatted || '—'))}</strong>
                  </div>
                  <div class="dd-meta-item is-full">
                    <span>Quán / Chi nhánh</span>
                    <strong>${escapeHtml(record.restaurant || 'FASTFOOD Kitchen')}${record.address ? ` (${escapeHtml(record.address)})` : ''}</strong>
                  </div>
                </div>
                <a class="dd-web-link" href="../food-detail.php?id=${encodeURIComponent(record.id || '')}" target="_blank" rel="noopener noreferrer">
                  Xem trang sản phẩm trên web ↗
                </a>
              </div>
            </div>
            ${gallery.length > 1 ? `
              <div class="dd-section">
                <div class="dd-section-label">
                  <span>Thư viện ảnh (${gallery.length})</span>
                  <small style="color:#94a3b8; font-weight:600;">Bấm để xem ảnh lớn</small>
                </div>
                <div class="dd-gallery-row">
                  ${gallery.map((g, gi) => `<img class="dd-gallery-thumb js-detail-gallery-thumb ${gi === 0 ? 'is-active' : ''}" src="${escapeHtml(resolveAdminMediaUrl(g))}" alt="">`).join('')}
                </div>
              </div>
            ` : ''}
            ${sizes.length ? `
              <div class="dd-section">
                <div class="dd-section-label"><span>Tùy chọn kích cỡ (Size)</span></div>
                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                  ${sizes.map((s) => `<span style="padding:4px 10px; border-radius:999px; background:#fff7ed; border:1px solid #fed7aa; font-size:0.8rem; color:#9a3412; font-weight:600;">${escapeHtml(s.name || s.label || '')}${Number(s.price || 0) > 0 ? ` (+${fmt(s.price)})` : ''}</span>`).join('')}
                </div>
              </div>
            ` : ''}
            ${toppings.length ? `
              <div class="dd-section">
                <div class="dd-section-label"><span>Topping thêm</span></div>
                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                  ${toppings.map((t) => `<span style="padding:4px 10px; border-radius:999px; background:#f1f5f9; border:1px solid #cbd5e1; font-size:0.8rem; color:#334155; font-weight:600;">${escapeHtml(t.name || t.label || '')}${Number(t.price || 0) > 0 ? ` (+${fmt(t.price)})` : ''}</span>`).join('')}
                </div>
              </div>
            ` : ''}
            ${attributes.length ? `
              <div class="dd-section">
                <div class="dd-section-label"><span>Thuộc tính món</span></div>
                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                  ${attributes.map((a) => `<span style="padding:4px 10px; border-radius:8px; background:#f8fafc; border:1px solid #e2e8f0; font-size:0.8rem; color:#334155;"><strong>${escapeHtml(a.name || a.key || '')}:</strong> ${escapeHtml(a.value || '')}</span>`).join('')}
                </div>
              </div>
            ` : ''}
            <div class="dd-section">
              <div class="dd-section-label"><span>Mô tả sản phẩm</span></div>
              <div class="dd-desc-box">${escapeHtml(record.description || 'Chưa có mô tả chi tiết cho món ăn này.')}</div>
            </div>
          `;

          bodyEl.querySelectorAll('.js-detail-gallery-thumb').forEach((thumb) => {
            thumb.addEventListener('click', () => {
              const mainImg = document.getElementById('detail-product-main-img');
              if (mainImg) mainImg.src = thumb.src;
              bodyEl.querySelectorAll('.js-detail-gallery-thumb').forEach((el) => el.classList.remove('is-active'));
              thumb.classList.add('is-active');
            });
          });

          if (backToCategory) {
            document.getElementById('detail-back-to-cat-btn')?.addEventListener('click', () => {
              openDetailModal('categories', backToCategory);
            });
          }
        } else if (collection === 'orders') {
          const cleanOrderCode = String(record.orderNo || record.id || '').replace(/^#/, '');
          const orderCreatedAt = record.createdAt ? formatVietnamDateTime(record.createdAt) : (record.date || '—');
          titleEl.textContent = 'Chi tiết đơn hàng';
          subEl.textContent = `Đặt lúc ${orderCreatedAt}`;
          if (breadcrumbEl) breadcrumbEl.textContent = `Đơn hàng / #${cleanOrderCode}`;
          const fmt = (n) => new Intl.NumberFormat('vi-VN').format(Number(n) || 0) + 'đ';
          const items = Array.isArray(record.items) ? record.items : [];
          const itemSubtotal = items.reduce((sum, item) => {
            const quantity = Number(item.quantity || item.qty || 1);
            const unitPrice = Number(item.price || item.unitPrice || item.unit_price || 0);
            return sum + (unitPrice * quantity);
          }, 0);
          const subtotal = Number(record.subtotal) || itemSubtotal;
          const shippingFee = Number(record.shippingFee) || 0;
          const discount = Number(record.discount) || 0;
          const pointsDiscount = Number(record.pointsDiscount) || 0;
          const total = Number(record.total) || Math.max(0, subtotal + shippingFee - discount - pointsDiscount);
          const customerNote = String(record.notes || record.customerNote || '').trim();
          const paymentStatus = String(record.paymentStatus || '').toLowerCase();
          const paymentStatusLabel = ['completed', 'paid', 'success'].includes(paymentStatus)
            ? 'Đã thu tiền'
            : ['failed', 'cancelled'].includes(paymentStatus) ? 'Thanh toán thất bại' : 'Chưa thu tiền';
          const isPendingOrder = record.status === 'Chờ xác nhận';
          const canCancelOrder = !['Đã hủy', 'Đã giao'].includes(record.status);
          const activeShippers = (data.users || []).filter((user) => Number(user.roleId) === 4 && user.status === 'Đang hoạt động');
          if (record.shipperId && !activeShippers.some((user) => Number(user.id) === Number(record.shipperId))) {
            activeShippers.unshift({ id: record.shipperId, name: record.shipperName || 'Tài xế không hoạt động' });
          }
          const driverOptions = activeShippers.map((user) => `
            <option value="${escapeHtml(user.id)}" ${Number(user.id) === Number(record.shipperId) ? 'selected' : ''}>
              ${escapeHtml(user.name || 'Tài xế')}
            </option>
          `).join('');
          const distanceKm = Number(record.deliveryDistanceKm);
          const distanceText = Number.isFinite(distanceKm) && distanceKm > 0 ? `${distanceKm.toFixed(1)} km` : 'Chưa có dữ liệu';
          const rateText = Number(record.shipperRatePerKm) > 0 ? `${fmt(record.shipperRatePerKm)}/km` : 'Chưa chốt';
          const earningText = record.shipperEarning !== null && record.shipperEarning !== undefined
            ? fmt(record.shipperEarning)
            : 'Chưa ghi nhận (chốt khi giao thành công)';
          const orderCardStyle = 'padding:14px; background:#fff; border:1px solid #e2e8f0; border-radius:12px;';
          const orderInfoRow = (label, value) => `
            <div style="padding:5px 0;">
              <span style="display:block; color:#94a3b8; font-size:0.72rem;">${label}</span>
              <strong style="display:block; color:#334155; font-size:0.8rem; font-weight:600; overflow-wrap:anywhere;">${escapeHtml(value || '—')}</strong>
            </div>
          `;
          bodyEl.innerHTML = `
            <style>
              .order-detail-grid { display:grid; grid-template-columns:minmax(0, 1.7fr) minmax(260px, 0.8fr); gap:12px; align-items:start; }
              .order-items-table { width:100%; min-width:470px; border-collapse:collapse; text-align:left; }
              @media (max-width: 760px) { .order-detail-grid { grid-template-columns:minmax(0, 1fr); } }
            </style>
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
              <strong style="font-size:1.04rem; color:#0f172a;">Đơn hàng #${escapeHtml(cleanOrderCode)}</strong>
              <span class="status-badge ${statusClass(record.status)}">${escapeHtml(record.status || 'Chờ xác nhận')}</span>
            </div>
            <div class="order-detail-grid">
              <div style="display:grid; gap:12px; min-width:0;">
                <section style="${orderCardStyle} padding:0; overflow:hidden;">
                  <h3 style="margin:0; padding:12px 14px; font-size:0.9rem; color:#334155; border-bottom:1px solid #f1f5f9;">Món trong đơn (${items.length})</h3>
                  <div style="overflow-x:auto;">
                    <table class="order-items-table">
                      <thead><tr style="background:#f8fafc; color:#64748b; font-size:0.72rem;">
                        <th style="padding:9px 10px;">STT</th><th style="padding:9px 10px;">MÓN</th>
                        <th style="padding:9px 10px; text-align:right;">ĐƠN GIÁ</th><th style="padding:9px 10px; text-align:center;">SL</th>
                        <th style="padding:9px 10px; text-align:right;">THÀNH TIỀN</th>
                      </tr></thead>
                      <tbody>
                        ${items.length
                          ? items.map((item, index) => {
                            const quantity = Number(item.quantity || item.qty || 1);
                            const unitPrice = Number(item.price || item.unitPrice || item.unit_price || 0);
                            const lineTotal = Number(item.subtotal || item.total || item.lineTotal) || unitPrice * quantity;
                            return `<tr style="border-top:1px solid #f1f5f9;">
                              <td style="padding:9px 10px; color:#64748b; font-size:0.78rem;">${index + 1}</td>
                              <td style="padding:9px 10px; color:#334155; font-size:0.78rem;">
                                <strong>${escapeHtml(item.name || item.productName || 'Món ăn')}</strong>
                                ${item.note || item.optionsText ? `<small style="display:block; color:#94a3b8;">${escapeHtml(item.note || item.optionsText)}</small>` : ''}
                              </td>
                              <td style="padding:9px 10px; text-align:right; white-space:nowrap; font-size:0.78rem;">${fmt(unitPrice)}</td>
                              <td style="padding:9px 10px; text-align:center; font-size:0.78rem;">${quantity}</td>
                              <td style="padding:9px 10px; text-align:right; white-space:nowrap; font-size:0.78rem;">${fmt(lineTotal)}</td>
                            </tr>`;
                          }).join('')
                          : '<tr><td colspan="5" style="padding:18px; text-align:center; color:#64748b;">Không có dữ liệu món ăn cho đơn hàng này.</td></tr>'}
                      </tbody>
                    </table>
                  </div>
                  <div style="display:grid; gap:6px; padding:10px 14px; border-top:1px solid #e2e8f0; font-size:0.78rem;">
                    <div style="display:flex; justify-content:space-between; gap:12px;"><span style="color:#64748b;">Tạm tính</span><strong>${fmt(subtotal)}</strong></div>
                    <div style="display:flex; justify-content:space-between; gap:12px;"><span style="color:#64748b;">Phí giao hàng</span><strong>${fmt(shippingFee)}</strong></div>
                    <div style="display:flex; justify-content:space-between; gap:12px;"><span style="color:#64748b;">Giảm giá (voucher)</span><strong>${discount > 0 ? '-' : ''}${fmt(discount)}</strong></div>
                    ${pointsDiscount > 0 ? `<div style="display:flex; justify-content:space-between; gap:12px;"><span style="color:#64748b;">Giảm giá điểm</span><strong>-${fmt(pointsDiscount)}</strong></div>` : ''}
                    <div style="display:flex; justify-content:space-between; gap:12px; padding-top:7px; border-top:1px solid #f1f5f9; font-size:0.92rem;"><strong>Tổng cộng</strong><strong style="color:#c2410c;">${fmt(total)}</strong></div>
                  </div>
                </section>
                <section style="${orderCardStyle}">
                  <h3 style="margin:0 0 5px; font-size:0.86rem; color:#334155;">Ghi chú của khách</h3>
                  <p style="margin:0; color:#64748b; font-size:0.78rem;">${escapeHtml(customerNote || 'Không có ghi chú.')}</p>
                </section>
                <section style="${orderCardStyle}">
                  <h3 style="margin:0 0 8px; font-size:0.86rem; color:#334155;">Lịch sử trạng thái</h3>
                  <div style="display:flex; gap:10px; align-items:flex-start; font-size:0.76rem; color:#64748b;">
                    <span style="width:7px; height:7px; margin-top:4px; background:#ea580c; border-radius:50%; flex-shrink:0;"></span>
                    <span>${escapeHtml(record.date || orderCreatedAt)} &nbsp; Đặt hàng - khách tạo đơn</span>
                  </div>
                </section>
              </div>
              <aside style="display:grid; gap:12px; min-width:0;">
                <section style="${orderCardStyle}">
                  <h3 style="margin:0 0 5px; font-size:0.88rem; color:#334155;">Xử lý đơn</h3>
                  <p style="margin:0 0 10px; color:#64748b; font-size:0.74rem;">
                    ${isPendingOrder ? 'Đơn đang chờ xác nhận. Xác nhận xong mới phát lệnh gửi tới nhà bếp.' : `Trạng thái hiện tại: ${escapeHtml(record.status || 'Chưa xác định')}.`}
                  </p>
                  <div style="display:flex; gap:7px; flex-wrap:wrap; margin-bottom:12px;">
                    ${isPendingOrder ? '<button type="button" class="primary-button" id="order-detail-confirm" style="height:34px; padding:0 12px; font-size:0.76rem;">Xác nhận đơn</button>' : ''}
                    ${canCancelOrder ? '<button type="button" class="secondary-button" id="order-detail-cancel" style="height:34px; padding:0 12px; font-size:0.76rem; color:#b91c1c;">Hủy đơn</button>' : ''}
                  </div>
                  <label for="order-detail-shipper" style="display:block; margin-bottom:5px; color:#64748b; font-size:0.72rem;">Phân công tài xế</label>
                  <select id="order-detail-shipper" style="width:100%; height:34px; padding:0 9px; border:1px solid #e2e8f0; border-radius:7px; background:#fff; font-size:0.76rem;" ${['Đã giao', 'Đã hủy'].includes(record.status) ? 'disabled' : ''}>
                    <option value="">Chưa phân công</option>
                    ${driverOptions}
                  </select>
                </section>
                <section style="${orderCardStyle}">
                  <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:6px;">
                    <h3 style="margin:0; font-size:0.88rem; color:#334155;">Giao hàng</h3>
                    <button type="button" class="secondary-button" id="order-detail-edit-recipient" style="height:30px; padding:0 10px; font-size:0.72rem;">Chỉnh sửa</button>
                  </div>
                  <div id="order-detail-recipient-summary">
                    ${orderInfoRow('Người nhận', record.customer)}
                    ${orderInfoRow('Số điện thoại', record.phone)}
                    ${orderInfoRow('Địa chỉ giao', record.address)}
                    ${orderInfoRow('Nhà hàng', record.restaurant || 'FASTFOOD Buôn Ma Thuột')}
                    ${orderInfoRow('Tài xế', record.shipperName || 'Chưa phân công')}
                    ${record.shipperPhone ? orderInfoRow('SĐT tài xế', record.shipperPhone) : ''}
                    ${orderInfoRow('Quãng đường', distanceText)}
                    ${orderInfoRow('Đơn giá tài xế', rateText)}
                    ${orderInfoRow('Thu nhập tài xế', earningText)}
                  </div>
                  <form id="order-detail-recipient-form" hidden style="display:grid; gap:9px; margin-top:8px;">
                    <label style="display:grid; gap:4px; color:#64748b; font-size:0.72rem;">Tên người nhận
                      <input name="name" type="text" required maxlength="150" value="${escapeHtml(record.customer || '')}" style="width:100%; height:34px; padding:0 9px; border:1px solid #cbd5e1; border-radius:7px; font-size:0.78rem;">
                    </label>
                    <label style="display:grid; gap:4px; color:#64748b; font-size:0.72rem;">Số điện thoại
                      <input name="phone" type="tel" required maxlength="20" value="${escapeHtml(record.phone || '')}" style="width:100%; height:34px; padding:0 9px; border:1px solid #cbd5e1; border-radius:7px; font-size:0.78rem;">
                    </label>
                    <label style="display:grid; gap:4px; color:#64748b; font-size:0.72rem;">Địa chỉ giao
                      <textarea name="address" required maxlength="500" rows="2" style="width:100%; padding:8px 9px; border:1px solid #cbd5e1; border-radius:7px; font-size:0.78rem; resize:vertical;">${escapeHtml(record.address || '')}</textarea>
                    </label>
                    <label style="display:grid; gap:4px; color:#64748b; font-size:0.72rem;">Ghi chú của khách
                      <textarea name="notes" maxlength="1000" rows="2" style="width:100%; padding:8px 9px; border:1px solid #cbd5e1; border-radius:7px; font-size:0.78rem; resize:vertical;">${escapeHtml(customerNote)}</textarea>
                    </label>
                    <div style="display:flex; justify-content:flex-end; gap:7px;">
                      <button type="button" class="secondary-button" id="order-detail-recipient-cancel" style="height:32px; padding:0 10px; font-size:0.72rem;">Hủy</button>
                      <button type="submit" class="primary-button" id="order-detail-recipient-save" style="height:32px; padding:0 10px; font-size:0.72rem;">Lưu thay đổi</button>
                    </div>
                  </form>
                </section>
                <section style="${orderCardStyle}">
                  <h3 style="margin:0 0 6px; font-size:0.88rem; color:#334155;">Thanh toán</h3>
                  ${orderInfoRow('Phương thức', record.paymentLabel || 'Tiền mặt (COD)')}
                  <div style="padding-top:4px;">
                    <span style="display:block; color:#94a3b8; font-size:0.72rem;">Trạng thái</span>
                    <span class="status-pill ${paymentStatusLabel === 'Đã thu tiền' ? 'status-active' : 'status-hidden'}">${paymentStatusLabel}</span>
                  </div>
                </section>
              </aside>
            </div>
          `;

          const saveOrderStatus = async (nextStatus) => {
            const previousStatus = record.status;
            record.status = nextStatus;
            if (!await persist('orders', 'save', record)) {
              record.status = previousStatus;
              try {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
              } catch (error) {
                console.warn('[Order detail] Could not restore local data:', error);
              }
              renderAll();
              openDetailModal('orders', record);
              return;
            }
            renderAll();
            openDetailModal('orders', record);
            showToast(`Đơn hàng #${cleanOrderCode} đã chuyển sang "${nextStatus}".`);
          };

          bodyEl.querySelector('#order-detail-confirm')?.addEventListener('click', () => saveOrderStatus('Đã xác nhận'));
          bodyEl.querySelector('#order-detail-cancel')?.addEventListener('click', () => {
            if (window.confirm(`Bạn có chắc muốn hủy đơn hàng #${cleanOrderCode} không?`)) {
              saveOrderStatus('Đã hủy');
            }
          });
          const recipientSummary = bodyEl.querySelector('#order-detail-recipient-summary');
          const recipientForm = bodyEl.querySelector('#order-detail-recipient-form');
          bodyEl.querySelector('#order-detail-edit-recipient')?.addEventListener('click', () => {
            recipientSummary.hidden = true;
            recipientForm.hidden = false;
          });
          bodyEl.querySelector('#order-detail-recipient-cancel')?.addEventListener('click', () => {
            recipientForm.reset();
            recipientSummary.hidden = false;
            recipientForm.hidden = true;
          });
          recipientForm?.addEventListener('submit', async (event) => {
            event.preventDefault();
            const saveButton = bodyEl.querySelector('#order-detail-recipient-save');
            const formValues = Object.fromEntries(new FormData(recipientForm).entries());
            saveButton.disabled = true;
            saveButton.textContent = 'Đang lưu...';
            try {
              const response = await fetch('api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                  action: 'update_order_recipient',
                  orderCode: cleanOrderCode,
                  name: formValues.name,
                  phone: formValues.phone,
                  address: formValues.address,
                  notes: formValues.notes
                })
              });
              const contentType = response.headers.get('content-type') || '';
              if (!contentType.includes('application/json')) {
                throw new Error(response.status === 401
                  ? 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'
                  : 'Máy chủ không trả về phản hồi JSON. Vui lòng tải lại trang hoặc kiểm tra nhật ký máy chủ.');
              }
              const result = await response.json();
              if (!response.ok || !result.success) throw new Error(result.message || 'Không thể cập nhật thông tin người nhận.');
              record.customer = result.data.name;
              record.phone = result.data.phone;
              record.address = result.data.address;
              record.notes = result.data.notes;
              record.recipient = {
                ...(record.recipient && typeof record.recipient === 'object' ? record.recipient : {}),
                name: record.customer,
                phone: record.phone,
                address: record.address
              };
              saveRealtimeSnapshot();
              try {
                const channel = new BroadcastChannel('fastfood_realtime');
                channel.postMessage({
                  type: 'order:updated',
                  data: {
                    id: cleanOrderCode,
                    orderCode: cleanOrderCode,
                    customerName: record.customer,
                    phone: record.phone,
                    address: record.address,
                    notes: record.notes,
                    recipient: record.recipient
                  }
                });
                channel.close();
              } catch (error) {
                console.warn('[Order recipient update broadcast]', error);
              }
              renderAll();
              openDetailModal('orders', record);
              showToast('Đã cập nhật thông tin người nhận.');
            } catch (error) {
              showToast(error.message || 'Không thể cập nhật thông tin người nhận.', true);
              saveButton.disabled = false;
              saveButton.textContent = 'Lưu thay đổi';
            }
          });
          bodyEl.querySelector('#order-detail-shipper')?.addEventListener('change', async (event) => {
            const select = event.currentTarget;
            const previousShipperId = record.shipperId ? String(record.shipperId) : '';
            const nextShipperId = select.value;
            if (nextShipperId === previousShipperId) return;
            select.disabled = true;
            try {
              const response = await fetch('api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                  action: 'assign_shipper',
                  orderCode: cleanOrderCode,
                  shipperId: nextShipperId ? Number(nextShipperId) : 0
                })
              });
              const contentType = response.headers.get('content-type') || '';
              if (!contentType.includes('application/json')) {
                throw new Error(response.status === 401
                  ? 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'
                  : 'Máy chủ không trả về phản hồi JSON. Vui lòng tải lại trang hoặc kiểm tra nhật ký máy chủ.');
              }
              const result = await response.json();
              if (!response.ok || !result.success) throw new Error(result.message || 'Không thể phân công tài xế.');
              record.shipperId = result.data.shipperId;
              record.shipperName = result.data.shipperName;
              record.shipperPhone = result.data.shipperPhone;
              renderAll();
              openDetailModal('orders', record);
              showToast(result.message || 'Đã cập nhật tài xế giao hàng.');
            } catch (error) {
              select.value = previousShipperId;
              showToast(error.message || 'Không thể phân công tài xế.', true);
            } finally {
              select.disabled = false;
            }
          });
        } else {
          const schema = schemas[collection];
          titleEl.textContent = `Chi tiết ${schema ? schema.singular : 'bản ghi'}`;
          subEl.textContent = record.name || record.orderNo || record.email || '';
          const rows = (schema ? schema.columns : []).map((col) => {
            let val = record[col.key] ?? '';
            if (col.key === 'price' || col.key === 'total') {
              val = new Intl.NumberFormat('vi-VN').format(Number(val) || 0) + 'đ';
            }
            return `
              <div style="display:grid; grid-template-columns:150px 1fr; gap:12px; padding:10px 0; border-bottom:1px solid #f1f5f9; font-size:0.88rem;">
                <strong style="color:#475569;">${escapeHtml(col.label)}</strong>
                <span style="color:#0f172a; word-break:break-word;">${escapeHtml(val || '—')}</span>
              </div>
            `;
          }).join('');
          const extraCreated = (record.createdAt || record.createdAtFormatted)
            ? `<div style="display:grid; grid-template-columns:150px 1fr; gap:12px; padding:10px 0; border-bottom:1px solid #f1f5f9; font-size:0.88rem;"><strong style="color:#475569;">Ngày giờ tạo</strong><span style="color:#0f172a;">${escapeHtml(record.createdAt ? formatVietnamDateTime(record.createdAt) : record.createdAtFormatted)}</span></div>`
            : '';
          const extraDesc = record.description
            ? `<div style="margin-top:12px; padding:12px; background:#f8fafc; border-radius:10px; font-size:0.86rem; color:#334155;"><strong>Mô tả:</strong><br>${escapeHtml(record.description)}</div>`
            : '';
          bodyEl.innerHTML = `${rows}${extraCreated}${extraDesc}`;
        }

        const actionBar = document.createElement('div');
        actionBar.style.cssText = 'display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:18px;padding-bottom:14px;border-bottom:1px solid #e2e8f0;';
        const detailActionButtonStyle = 'height:38px;width:120px;min-width:120px;display:inline-flex;align-items:center;justify-content:center;padding:0 12px;font-weight:700;box-sizing:border-box;';
        const backBtn = document.createElement('button');
        backBtn.type = 'button';
        backBtn.className = 'secondary-button';
        backBtn.style.cssText = detailActionButtonStyle;
        backBtn.textContent = '← Quay lại';
        backBtn.title = (collection === 'products' && backToCategory)
          ? `Quay lại danh mục "${backToCategory.name || ''}"`
          : 'Quay lại danh sách';
        backBtn.addEventListener('click', goBack);
        actionBar.appendChild(backBtn);
        if (canEdit && collection !== 'orders') {
          const editBtnTop = document.createElement('button');
          editBtnTop.type = 'button';
          editBtnTop.className = 'primary-button';
          editBtnTop.style.cssText = detailActionButtonStyle;
          editBtnTop.textContent = collection === 'orders'
            ? '✎ Cập nhật đơn'
            : collection === 'categories' ? '✎ Sửa danh mục' : '✎ Chỉnh sửa';
          editBtnTop.addEventListener('click', goEdit);
          actionBar.appendChild(editBtnTop);
        }
        bodyEl.prepend(actionBar);
        window.scrollTo({ top: 0, behavior: 'smooth' });
      }

      const sidebar = document.getElementById('sidebar');
      const backdrop = document.getElementById('mobile-backdrop');
      const mobileMenuButton = document.getElementById('mobile-menu');
      const sidebarCloseBtn = document.getElementById('sidebar-close-btn');

      function closeMobileMenu() {
        sidebar.classList.remove('open');
        backdrop.classList.remove('open');
        mobileMenuButton.setAttribute('aria-expanded', 'false');
      }
      mobileMenuButton.addEventListener('click', () => {
        const isOpen = sidebar.classList.toggle('open');
        backdrop.classList.toggle('open', isOpen);
        mobileMenuButton.setAttribute('aria-expanded', String(isOpen));
      });
      backdrop.addEventListener('click', closeMobileMenu);
      sidebarCloseBtn?.addEventListener('click', closeMobileMenu);

      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && sidebar.classList.contains('open')) {
          closeMobileMenu();
        }
      });

      window.addEventListener('resize', () => {
        if (window.innerWidth >= 768) {
          closeMobileMenu();
        }
      });

      // === Draggable Horizontal Sidebar Resizer ===
      const resizer = document.getElementById('sidebar-resizer');
      const mainContent = document.querySelector('.main');
      const DEFAULT_SIDEBAR_WIDTH = 260;
      const MIN_SIDEBAR_WIDTH = 200;
      const MAX_SIDEBAR_WIDTH = 460;

      function applySidebarWidth(width) {
        if (window.innerWidth < 768) {
          sidebar.style.width = '';
          if (mainContent) {
            mainContent.style.marginLeft = '';
            mainContent.style.width = '';
          }
          if (resizer) resizer.style.left = '';
          return;
        }
        sidebar.style.width = width + 'px';
        if (resizer) resizer.style.left = width + 'px';
        if (mainContent) {
          mainContent.style.marginLeft = width + 'px';
          mainContent.style.width = `calc(100% - ${width}px)`;
        }
      }

      // Restore saved width from localStorage on load
      const savedSidebarWidth = localStorage.getItem('fastfood_admin_sidebar_width');
      if (savedSidebarWidth && window.innerWidth >= 768) {
        const parsed = parseInt(savedSidebarWidth, 10);
        if (!isNaN(parsed) && parsed >= MIN_SIDEBAR_WIDTH && parsed <= MAX_SIDEBAR_WIDTH) {
          applySidebarWidth(parsed);
        }
      }

      if (resizer) {
        let isDragging = false;
        let startX = 0;
        let startWidth = 0;

        resizer.addEventListener('mousedown', (e) => {
          if (e.button !== 0) return;
          isDragging = true;
          startX = e.clientX;
          startWidth = sidebar.getBoundingClientRect().width;
          resizer.classList.add('is-dragging');
          document.body.classList.add('is-resizing-sidebar');
          e.preventDefault();
        });

        document.addEventListener('mousemove', (e) => {
          if (!isDragging) return;
          const deltaX = e.clientX - startX;
          let newWidth = Math.round(startWidth + deltaX);
          if (newWidth < MIN_SIDEBAR_WIDTH) newWidth = MIN_SIDEBAR_WIDTH;
          if (newWidth > MAX_SIDEBAR_WIDTH) newWidth = MAX_SIDEBAR_WIDTH;
          applySidebarWidth(newWidth);
        });

        document.addEventListener('mouseup', () => {
          if (!isDragging) return;
          isDragging = false;
          resizer.classList.remove('is-dragging');
          document.body.classList.remove('is-resizing-sidebar');
          const finalWidth = sidebar.getBoundingClientRect().width;
          localStorage.setItem('fastfood_admin_sidebar_width', Math.round(finalWidth));
        });

        resizer.addEventListener('dblclick', () => {
          applySidebarWidth(DEFAULT_SIDEBAR_WIDTH);
          localStorage.setItem('fastfood_admin_sidebar_width', DEFAULT_SIDEBAR_WIDTH);
        });
      }

      const urlParams = new URLSearchParams(window.location.search);
      const navEntry = performance.getEntriesByType?.('navigation')?.[0];
      const isReloadNav = navEntry ? navEntry.type === 'reload' : false;
      let savedTab = '';
      try { savedTab = isReloadNav ? (sessionStorage.getItem(ADMIN_SECTION_STORAGE_KEY) || '') : ''; } catch {}
      const hashSection = window.location.hash ? window.location.hash.replace(/^#/, '') : '';
      const initialSection = urlParams.get('section') || hashSection || savedTab;
      if (initialSection) {
        const safeSec = (window.CSS && typeof window.CSS.escape === 'function') ? window.CSS.escape(initialSection) : initialSection;
        const targetBtn = document.querySelector(`.nav-item[data-section="${safeSec}"]`);
        if (targetBtn) {
          activeSection = initialSection;
          persistAdminSection(activeSection);
          document.querySelectorAll('.nav-item').forEach((item) => {
            item.classList.toggle('active', item === targetBtn);
            if (item === targetBtn) item.setAttribute('aria-current', 'page');
            else item.removeAttribute('aria-current');
          });
        }
      }
      window.addEventListener('hashchange', () => {
        const nextSection = window.location.hash ? window.location.hash.replace(/^#/, '') : 'dashboard';
        const safeSec = (window.CSS && typeof window.CSS.escape === 'function') ? window.CSS.escape(nextSection) : nextSection;
        const targetBtn = document.querySelector(`.nav-item[data-section="${safeSec}"]`);
        if (targetBtn && nextSection !== activeSection) {
          activeSection = nextSection;
          try { sessionStorage.setItem(ADMIN_SECTION_STORAGE_KEY, activeSection); } catch {}
          document.querySelectorAll('.nav-item').forEach((item) => {
            item.classList.toggle('active', item === targetBtn);
            if (item === targetBtn) item.setAttribute('aria-current', 'page');
            else item.removeAttribute('aria-current');
          });
          renderSection();
        }
      });

      // === Trợ lý AI Co-pilot Chatbot Section Logic ===
      const aiBotMessages = document.getElementById('ai-bot-messages');
      const aiBotForm = document.getElementById('ai-bot-form');
      const aiBotInput = document.getElementById('ai-bot-input');
      const aiBotSendBtn = document.getElementById('ai-bot-send-btn');
      const btnClearAi = document.getElementById('btn-clear-ai-history');

      function formatAiMarkdown(text) {
        if (!text) return '';
        let escaped = escapeHtml(text);
        // Chuyển link Markdown [text](url) sang thẻ <a> an toàn
        escaped = escaped.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+|\/[^\s)]+|\.\.\/[^\s)]+|[a-zA-Z0-9_-]+\.php[^\s)]*)\)/g, function (_, label, url) {
          return `<a href="${url}" target="_blank" rel="noopener noreferrer" style="color:#ea580c; font-weight:700; text-decoration:underline;">${label}</a>`;
        });
        // Chuyển inline code `...` và **bold** và *italic*
        escaped = escaped.replace(/`([^`]+)`/g, '<code style="background:#f1f5f9;padding:1px 5px;border-radius:4px;font-size:11.5px;">$1</code>');
        escaped = escaped.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
        escaped = escaped.replace(/(^|[^*])\*([^*\n]+)\*/g, '$1<em>$2</em>');
        const lines = escaped.split('\n');
        const formatted = [];
        let inList = false;
        lines.forEach((line) => {
          const trimmed = line.trim();
          if (trimmed.startsWith('- ') || trimmed.startsWith('• ')) {
            if (!inList) {
              formatted.push('<ul>');
              inList = true;
            }
            formatted.push(`<li>${trimmed.replace(/^[-•]\s*/, '')}</li>`);
          } else if (trimmed.startsWith('&gt; ') || trimmed.startsWith('> ')) {
            if (inList) {
              formatted.push('</ul>');
              inList = false;
            }
            formatted.push(`<blockquote>${trimmed.replace(/^(&gt;|>)\s*/, '')}</blockquote>`);
          } else {
            if (inList) {
              formatted.push('</ul>');
              inList = false;
            }
            if (trimmed) {
              formatted.push(`<p>${trimmed}</p>`);
            }
          }
        });
        if (inList) formatted.push('</ul>');
        return formatted.join('');
      }

      const defaultAiWelcomeHtml = `
        <article class="ai-chat-bubble assistant">
          <div class="bubble-header">
            <span class="bubble-avatar" style="color:#ea580c;">${ffIcon('headset', 15)}</span>
            <strong>Trợ lý AI FASTFOOD</strong>
            <span class="bubble-time">Sẵn sàng</span>
          </div>
          <div class="bubble-body">
            <p>Xin chào <strong>Quản trị viên</strong>! Tôi là <strong>FASTFOOD AI Co-pilot</strong>, trợ lý ảo thông minh đồng hành cùng bạn trong việc quản lý và phát triển nền tảng đặt đồ ăn.</p>
            <p>Bạn có thể hỏi tôi bất kỳ nghiệp vụ nào:</p>
            <ul>
              <li><span style="display:inline-flex;align-items:center;color:#ea580c;vertical-align:middle;margin-right:4px;">${ffIcon('chart', 14)}</span> <strong>Doanh thu &amp; Vận hành:</strong> Phân tích giờ cao điểm, xu hướng đặt món của các quán Buôn Ma Thuột.</li>
              <li><span style="display:inline-flex;align-items:center;color:#2563eb;vertical-align:middle;margin-right:4px;">${ffIcon('clipboard', 14)}</span> <strong>Chính sách hệ thống:</strong> Quy tắc tăng 3% phí ship khi hủy đơn, điều kiện áp dụng mã giảm giá.</li>
              <li><span style="display:inline-flex;align-items:center;color:#7c3aed;vertical-align:middle;margin-right:4px;">${ffIcon('edit', 14)}</span> <strong>Soạn thảo nội dung:</strong> Viết tin nhắn CSKH, kịch bản giải quyết khiếu nại, thông báo ưu đãi.</li>
              <li><span style="display:inline-flex;align-items:center;color:#059669;vertical-align:middle;margin-right:4px;">${ffIcon('utensils', 14)}</span> <strong>Thực đơn &amp; Quán ăn:</strong> Quản lý danh sách 260 món ăn, giá tiền và tùy chọn topping.</li>
            </ul>
          </div>
          <div class="ai-prompt-suggestions">
            <button type="button" class="prompt-chip" data-prompt="Phân tích tình hình doanh thu và các giờ cao điểm đặt món">${ffIcon('trending', 13)}<span>Phân tích doanh thu &amp; Giờ cao điểm</span></button>
            <button type="button" class="prompt-chip" data-prompt="Chính sách phí giao hàng và quy tắc tăng 3% khi khách hủy đơn như thế nào?">${ffIcon('clipboard', 13)}<span>Chính sách phí ship &amp; Hủy đơn</span></button>
            <button type="button" class="prompt-chip" data-prompt="Soạn mẫu thông báo khuyến mãi giảm giá 50K cuối tuần cho khách">${ffIcon('edit', 13)}<span>Soạn tin nhắn khuyến mãi cuối tuần</span></button>
            <button type="button" class="prompt-chip" data-prompt="Hướng dẫn quy trình chuẩn xử lý khi khách hàng đánh giá 1 sao vì đồ ăn giao trễ">${ffIcon('shield', 13)}<span>Cách xử lý khiếu nại khách hàng 1 sao</span></button>
          </div>
        </article>
      `;

      btnClearAi?.addEventListener('click', () => {
        if (!aiBotMessages) return;
        aiBotMessages.innerHTML = defaultAiWelcomeHtml;
        showToast('Đã bắt đầu phiên làm việc mới với Trợ lý AI.');
      });

      aiBotMessages?.addEventListener('click', (event) => {
        const chip = event.target.closest('.prompt-chip');
        if (!chip) return;
        const promptText = chip.dataset.prompt;
        if (promptText && aiBotInput && aiBotForm) {
          aiBotInput.value = promptText;
          aiBotForm.dispatchEvent(new Event('submit', { cancelable: true }));
        }
      });

      aiBotForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const prompt = aiBotInput?.value.trim();
        if (!prompt || !aiBotMessages) return;

        const nowStr = new Intl.DateTimeFormat('vi-VN', { hour: '2-digit', minute: '2-digit' }).format(new Date());

        // Render user message
        const userBubble = document.createElement('article');
        userBubble.className = 'ai-chat-bubble user';
        userBubble.innerHTML = `
          <div class="bubble-header">
            <span class="bubble-avatar">${ffIcon('user', 14)}</span>
            <strong>Bạn (Admin)</strong>
            <span class="bubble-time">${nowStr}</span>
          </div>
          <div class="bubble-body">
            <p>${escapeHtml(prompt)}</p>
          </div>
        `;
        aiBotMessages.appendChild(userBubble);
        aiBotInput.value = '';
        aiBotMessages.scrollTop = aiBotMessages.scrollHeight;

        // Render thinking indicator
        const thinkingBubble = document.createElement('article');
        thinkingBubble.className = 'ai-chat-bubble assistant';
        thinkingBubble.innerHTML = `
          <div class="bubble-header">
            <span class="bubble-avatar" style="color:#ea580c;">${ffIcon('headset', 15)}</span>
            <strong>Trợ lý AI FASTFOOD</strong>
            <span class="bubble-time">Đang suy nghĩ...</span>
          </div>
          <div class="bubble-body">
            <p style="display:inline-flex;align-items:center;gap:6px;">${ffIcon('sparkles', 14)}<em>Đang phân tích dữ liệu và soạn câu trả lời chuyên sâu...</em></p>
          </div>
        `;
        aiBotMessages.appendChild(thinkingBubble);
        aiBotMessages.scrollTop = aiBotMessages.scrollHeight;
        if (aiBotSendBtn) aiBotSendBtn.disabled = true;

        try {
          const response = await fetch('api.php?action=admin_ai_copilot', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'admin_ai_copilot', prompt }),
          });
          const result = await response.json();
          thinkingBubble.remove();
          if (!response.ok || !result.success) {
            throw new Error(result.message || 'Không thể nhận phản hồi từ Trợ lý AI.');
          }

          const replyHtml = formatAiMarkdown(result.data?.reply || 'Tôi đã ghi nhận yêu cầu của bạn.');
          const suggestions = Array.isArray(result.data?.suggestions) ? result.data.suggestions : [];
          const sugHtml = suggestions.length
            ? `<div class="ai-prompt-suggestions">${suggestions.map((s) => `<button type="button" class="prompt-chip" data-prompt="${escapeHtml(s)}">${escapeHtml(s)}</button>`).join('')}</div>`
            : '';
          const replyBubble = document.createElement('article');
          replyBubble.className = 'ai-chat-bubble assistant';
          replyBubble.innerHTML = `
            <div class="bubble-header">
              <span class="bubble-avatar" style="color:#ea580c;">${ffIcon('headset', 15)}</span>
              <strong>Trợ lý AI FASTFOOD</strong>
              <span class="bubble-time">${new Intl.DateTimeFormat('vi-VN', { hour: '2-digit', minute: '2-digit' }).format(new Date())}</span>
            </div>
            <div class="bubble-body">
              ${replyHtml}
            </div>
            ${sugHtml}
          `;
          aiBotMessages.appendChild(replyBubble);
          aiBotMessages.scrollTop = aiBotMessages.scrollHeight;
        } catch (err) {
          thinkingBubble.remove();
          const errBubble = document.createElement('article');
          errBubble.className = 'ai-chat-bubble assistant';
          errBubble.innerHTML = `
            <div class="bubble-header">
              <span class="bubble-avatar" style="color:#e11d48;">${ffIcon('alert', 15)}</span>
              <strong style="color:#e11d48;">Lỗi Trợ lý AI</strong>
            </div>
            <div class="bubble-body">
              <p style="color:#e11d48;">Rất tiếc: ${escapeHtml(err.message)}</p>
            </div>
          `;
          aiBotMessages.appendChild(errBubble);
          aiBotMessages.scrollTop = aiBotMessages.scrollHeight;
        } finally {
          if (aiBotSendBtn) aiBotSendBtn.disabled = false;
          aiBotInput?.focus();
        }
      });

      // === Best Seller & Flash Deal Management Logic ===
      const bsTitleInput = document.getElementById('bs-cfg-title');
      const bsSubtitleInput = document.getElementById('bs-cfg-subtitle');
      const bsBadgeInput = document.getElementById('bs-cfg-badge');
      const bsTimerEnabled = document.getElementById('bs-cfg-timer-enabled');
      const bsEndTimeInput = document.getElementById('bs-cfg-endtime');
      const bsEndDatePart = document.getElementById('bs-cfg-enddate');
      const bsEndTimePart = document.getElementById('bs-cfg-endtime-part');
      const bsEndTimeGroup = document.getElementById('bs-endtime-group');
      const bsSearchInput = document.getElementById('bs-search-product');

      const prevTitle = document.getElementById('preview-bs-title');
      const prevSubtitle = document.getElementById('preview-bs-subtitle');
      const prevBadge = document.getElementById('preview-bs-badge');
      const prevTimer = document.getElementById('preview-bs-timer');
      const prevDays = document.getElementById('preview-bs-days');
      const prevHours = document.getElementById('preview-bs-hours');
      const prevMinutes = document.getElementById('preview-bs-minutes');
      const prevSeconds = document.getElementById('preview-bs-seconds');
      const prevProductsEl = document.getElementById('preview-bs-products');
      const prevCount = document.getElementById('preview-selected-count');
      const filterSelectedCount = document.getElementById('bs-filter-selected-count');
      let bsActiveFilter = 'all';

      function syncHiddenEndTimeFromParts() {
        if (!bsEndTimeInput) return;
        const d = bsEndDatePart?.value || '';
        const t = bsEndTimePart?.value || '23:59';
        bsEndTimeInput.value = d ? `${d}T${t}` : '';
        updatePreviewCountdown();
      }

      function updatePreviewCountdown() {
        if (!prevHours || !prevMinutes || !prevSeconds) return;
        const raw = bsEndTimeInput?.value || '';
        if (!raw) {
          if (prevDays) prevDays.textContent = '00';
          prevHours.textContent = '00';
          prevMinutes.textContent = '00';
          prevSeconds.textContent = '00';
          return;
        }
        const targetMs = new Date(raw.replace('T', ' ').replace(/-/g, '/') + ':00').getTime();
        let diff = Number.isFinite(targetMs) ? Math.max(0, Math.floor((targetMs - Date.now()) / 1000)) : 0;
        const days = Math.floor(diff / 86400);
        diff %= 86400;
        const hrs = Math.floor(diff / 3600);
        diff %= 3600;
        const mins = Math.floor(diff / 60);
        const secs = diff % 60;
        if (prevDays) prevDays.textContent = String(days).padStart(2, '0');
        prevHours.textContent = String(hrs).padStart(2, '0');
        prevMinutes.textContent = String(mins).padStart(2, '0');
        prevSeconds.textContent = String(secs).padStart(2, '0');
      }

      function syncTimerVisibility() {
        const isEnabled = Boolean(bsTimerEnabled?.checked);
        if (bsEndTimeGroup) bsEndTimeGroup.style.display = isEnabled ? 'block' : 'none';
        if (prevTimer) prevTimer.style.display = isEnabled ? 'inline-flex' : 'none';
      }

      function createConfigAutosave(saveConfig, statusId) {
        const status = document.getElementById(statusId);
        let timer = null;
        let saveQueue = Promise.resolve();
        let revision = 0;

        return () => {
          const currentRevision = ++revision;
          window.clearTimeout(timer);
          if (status) status.textContent = 'Đang chờ lưu...';
          timer = window.setTimeout(() => {
            if (status) status.textContent = 'Đang lưu...';
            saveQueue = saveQueue
              .catch(() => {})
              .then(saveConfig)
              .then(() => {
                if (status && currentRevision === revision) status.textContent = 'Đã tự lưu';
              })
              .catch((error) => {
                if (status && currentRevision === revision) status.textContent = 'Lưu thất bại';
                showToast('Không thể tự lưu: ' + (error.message || 'Lỗi không xác định.'), true);
              });
          }, 500);
        };
      }

      function renderPreviewProducts() {
        const checkedBoxes = Array.from(document.querySelectorAll('.bs-prod-checkbox:checked'));
        if (prevCount) prevCount.textContent = checkedBoxes.length;
        if (filterSelectedCount) filterSelectedCount.textContent = checkedBoxes.length;
        if (!prevProductsEl) return;

        if (checkedBoxes.length === 0) {
          prevProductsEl.innerHTML = '<div style="grid-column:1 / -1; background:rgba(255,255,255,0.16); border:1px dashed rgba(255,255,255,0.4); border-radius:10px; padding:14px; text-align:center; font-size:12px; color:#fff;">Chưa chọn món nào — hãy tick chọn món ăn ở mục 3 bên dưới.</div>';
          return;
        }

        const previewItems = checkedBoxes.slice(0, 4).map((cb) => {
          const card = cb.closest('.bs-prod-card');
          const title = card?.dataset.title || '';
          const price = card?.dataset.price || '';
          const oldPrice = card?.dataset.oldPrice || '';
          const discPct = Number(card?.dataset.discountPct || 0);
          const img = card?.dataset.img || '';
          const oldHtml = oldPrice ? ` <del style="color:#94a3b8;font-weight:500;font-size:10px;">${escapeHtml(oldPrice)}</del>` : '';
          const pctHtml = discPct > 0 ? ` <span class="cell-discount-badge">-${discPct}%</span>` : '';
          return `
            <div class="bs-preview-mini-card">
              <img src="${escapeHtml(img)}" alt="${escapeHtml(title)}">
              <div class="bs-preview-mini-info">
                <strong class="bs-preview-mini-name">${escapeHtml(title)}</strong>
                <span class="bs-preview-mini-price">${escapeHtml(price)}${oldHtml}${pctHtml}</span>
              </div>
            </div>
          `;
        }).join('');

        const extraNote = checkedBoxes.length > 4
          ? `<div style="grid-column:1 / -1; text-align:right; font-size:11px; color:rgba(255,255,255,0.92); font-weight:600;">+ ${checkedBoxes.length - 4} món khác sẽ hiển thị cùng trên Trang Chủ</div>`
          : '';
        prevProductsEl.innerHTML = previewItems + extraNote;
      }

      function applyProductFilter() {
        const term = (bsSearchInput?.value || '').trim().toLowerCase();
        document.querySelectorAll('.bs-prod-card').forEach(card => {
          const name = card.dataset.name || '';
          const cb = card.querySelector('.bs-prod-checkbox');
          const matchesTerm = !term || name.includes(term);
          const matchesTab = bsActiveFilter !== 'selected' || Boolean(cb?.checked);
          card.style.display = (matchesTerm && matchesTab) ? 'flex' : 'none';
        });
      }

      // Bind input to live preview
      bsTitleInput?.addEventListener('input', () => {
        if (prevTitle) prevTitle.textContent = bsTitleInput.value.trim() || 'Món Ăn Bán Chạy Nhất';
        scheduleBestsellerAutosave();
      });
      bsSubtitleInput?.addEventListener('input', () => {
        if (prevSubtitle) prevSubtitle.textContent = bsSubtitleInput.value.trim() || '';
        scheduleBestsellerAutosave();
      });
      bsBadgeInput?.addEventListener('input', () => {
        const val = bsBadgeInput.value.trim();
        if (prevBadge) {
          prevBadge.textContent = val;
          prevBadge.style.display = val ? 'inline-flex' : 'none';
        }
        scheduleBestsellerAutosave();
      });
      bsTimerEnabled?.addEventListener('change', () => {
        syncTimerVisibility();
        scheduleBestsellerAutosave();
      });
      bsEndDatePart?.addEventListener('change', () => {
        document.querySelectorAll('#bs-endtime-group .bs-preset-btn').forEach(b => b.classList.remove('is-active'));
        syncHiddenEndTimeFromParts();
        scheduleBestsellerAutosave();
      });
      bsEndTimePart?.addEventListener('change', () => {
        document.querySelectorAll('#bs-endtime-group .bs-preset-btn').forEach(b => b.classList.remove('is-active'));
        syncHiddenEndTimeFromParts();
        scheduleBestsellerAutosave();
      });

      // Preset buttons (+6h, +12h, etc.) scoped to Best Seller
      document.querySelectorAll('#bs-endtime-group .bs-preset-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          const hours = parseInt(btn.dataset.hours || '24');
          const target = new Date(Date.now() + hours * 3600 * 1000);
          const yyyy = target.getFullYear();
          const mm = String(target.getMonth() + 1).padStart(2, '0');
          const dd = String(target.getDate()).padStart(2, '0');
          const hh = String(target.getHours()).padStart(2, '0');
          const mi = String(target.getMinutes()).padStart(2, '0');
          if (bsEndDatePart) bsEndDatePart.value = `${yyyy}-${mm}-${dd}`;
          if (bsEndTimePart) bsEndTimePart.value = `${hh}:${mi}`;
          if (bsEndTimeInput) bsEndTimeInput.value = `${yyyy}-${mm}-${dd}T${hh}:${mi}`;
          document.querySelectorAll('#bs-endtime-group .bs-preset-btn').forEach(b => b.classList.remove('is-active'));
          btn.classList.add('is-active');
          updatePreviewCountdown();
          scheduleBestsellerAutosave();
          showToast(`Đã chỉnh thời gian kết thúc: +${hours} tiếng`, false);
        });
      });

      // Product selection checkboxes
      document.querySelectorAll('.bs-prod-checkbox').forEach(cb => {
        cb.addEventListener('change', () => {
          const card = cb.closest('.bs-prod-card');
          if (card) card.classList.toggle('is-selected', cb.checked);
          renderPreviewProducts();
          applyProductFilter();
        });
      });

      // Filter tabs (Tất cả / Đã chọn)
      document.querySelectorAll('.bs-filter-tab').forEach(tab => {
        tab.addEventListener('click', () => {
          bsActiveFilter = tab.dataset.bsFilter || 'all';
          document.querySelectorAll('.bs-filter-tab').forEach(t => t.classList.toggle('is-active', t === tab));
          applyProductFilter();
        });
      });

      const monthlyTopProductIds = <?= $monthlyTopIdsJson ?? '[]' ?>;

      // Search in product selection grid
      bsSearchInput?.addEventListener('input', applyProductFilter);

      // Initialize preview state & live ticker
      syncTimerVisibility();
      renderPreviewProducts();
      updatePreviewCountdown();
      setInterval(updatePreviewCountdown, 1000);

      // Toggle bulk original-price discount bar on Products section
      document.getElementById('toggle-bulk-discount-btn')?.addEventListener('click', () => {
        const bar = document.getElementById('products-bulk-discount-bar');
        if (bar) bar.hidden = !bar.hidden;
      });

      function syncUpdatedProductPrices(updatedList) {
        if (!Array.isArray(updatedList) || !updatedList.length) return;
        const mapById = new Map(updatedList.map(item => [Number(item.id), item]));
        data.products = data.products.map((prod) => {
          const u = mapById.get(Number(prod.id));
          if (!u) return prod;
          return { ...prod, price: Number(u.base_price), discountPrice: Number(u.discount_price) };
        });
        document.querySelectorAll('.bs-prod-card, .fs-prod-card').forEach((card) => {
          const pid = Number(card.dataset.id || card.querySelector('.bs-prod-checkbox, .fs-prod-checkbox')?.value || 0);
          const u = mapById.get(pid);
          if (!u) return;
          const baseP = Number(u.base_price);
          const discP = Number(u.discount_price);
          const hasDisc = discP > 0 && discP < baseP;
          const sellP = hasDisc ? discP : baseP;
          const pct = hasDisc ? Math.round(((baseP - discP) / baseP) * 100) : 0;
          const sellStr = money(sellP);
          const oldStr = hasDisc ? money(baseP) : '';
          card.dataset.price = sellStr;
          card.dataset.oldPrice = oldStr;
          card.dataset.discountPct = String(pct);
          const priceEl = card.querySelector('.bs-prod-price');
          if (priceEl) {
            priceEl.innerHTML = hasDisc
              ? `${escapeHtml(sellStr)} <del style="color:#94a3b8;font-weight:500;font-size:11px;">${escapeHtml(oldStr)}</del> <span class="cell-discount-badge">-${pct}%</span>`
              : escapeHtml(sellStr);
          }
        });
        renderPreviewProducts();
        if (typeof renderTable === 'function' && sections[activeSection]?.collection === 'products') {
          renderTable();
        }
      }

      async function applyBulkOriginalDiscount({ scope, mode, percent, button }) {
        let productIds = [];
        if (scope === 'bestseller') {
          productIds = Array.from(document.querySelectorAll('.bs-prod-checkbox:checked'))
            .map(cb => Number(cb.value))
            .filter(v => v > 0);
          if (!productIds.length) {
            showToast('Vui lòng chọn ít nhất 1 món Best Seller trước khi áp dụng.', true);
            return;
          }
        } else if (scope === 'flash_sale') {
          productIds = Array.from(document.querySelectorAll('.fs-prod-checkbox:checked'))
            .map(cb => Number(cb.value))
            .filter(v => v > 0);
          if (!productIds.length) {
            showToast('Vui lòng chọn ít nhất 1 món cho Flash Sale.', true);
            return;
          }
        }
        const origHtml = button ? button.innerHTML : '';
        if (button) {
          button.disabled = true;
          button.innerHTML = '<span>Đang áp dụng...</span>';
        }
        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              action: 'apply_bulk_discount',
              scope,
              mode,
              percent,
              productIds
            })
          });
          const json = await res.json();
          if (!res.ok || !json.success) {
            throw new Error(json?.message || 'Không thể cập nhật giảm giá gốc hàng loạt.');
          }
          syncUpdatedProductPrices(json.data?.products || []);
          showToast(json.message || 'Đã cập nhật giảm giá gốc thành công!');
        } catch (err) {
          showToast(err.message || 'Lỗi khi cập nhật giá ưu đãi.', true);
        } finally {
          if (button) {
            button.disabled = false;
            button.innerHTML = origHtml;
          }
        }
      }

      function setupBulkDiscountBar(barId, { pctInputId, modeSelectId, scopeSelectId, applyBtnId, clearBtnId }) {
        const bar = document.getElementById(barId);
        if (!bar) return;
        const pctInput = document.getElementById(pctInputId);
        const modeSelect = document.getElementById(modeSelectId);
        const scopeSelect = scopeSelectId ? document.getElementById(scopeSelectId) : null;
        const applyBtn = document.getElementById(applyBtnId);
        const clearBtn = document.getElementById(clearBtnId);

        bar.querySelectorAll('.bulk-preset-pill').forEach((pill) => {
          pill.addEventListener('click', () => {
            const pct = Number(pill.dataset.pct || 20);
            if (pctInput) pctInput.value = String(pct);
            bar.querySelectorAll('.bulk-preset-pill').forEach(p => p.classList.toggle('is-active', p === pill));
          });
        });

        pctInput?.addEventListener('input', () => {
          const cur = Number(pctInput.value || 0);
          bar.querySelectorAll('.bulk-preset-pill').forEach(p => p.classList.toggle('is-active', Number(p.dataset.pct) === cur));
        });

        applyBtn?.addEventListener('click', () => {
          const pct = Math.max(1, Math.min(70, Math.round(Number(pctInput?.value || 20))));
          if (pctInput) pctInput.value = String(pct);
          const scope = scopeSelect ? scopeSelect.value : (bar.dataset.defaultScope || 'all');
          const mode = modeSelect ? modeSelect.value : 'markup';
          applyBulkOriginalDiscount({ scope, mode, percent: pct, button: applyBtn });
        });

        clearBtn?.addEventListener('click', () => {
          const scope = scopeSelect ? scopeSelect.value : (bar.dataset.defaultScope || 'all');
          applyBulkOriginalDiscount({ scope, mode: 'markup', percent: 0, button: clearBtn });
        });
      }

      setupBulkDiscountBar('products-bulk-discount-bar', {
        pctInputId: 'prod-bulk-pct',
        modeSelectId: 'prod-bulk-mode',
        scopeSelectId: null,
        applyBtnId: 'prod-bulk-apply-btn',
        clearBtnId: 'prod-bulk-clear-btn'
      });

      setupBulkDiscountBar('bs-bulk-discount-bar', {
        pctInputId: 'bs-bulk-pct',
        modeSelectId: 'bs-bulk-mode',
        scopeSelectId: 'bs-bulk-scope',
        applyBtnId: 'bs-bulk-apply-btn',
        clearBtnId: 'bs-bulk-clear-btn'
      });

      document.querySelectorAll('.fs-prod-checkbox').forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
          if (checkbox.checked && document.querySelectorAll('.fs-prod-checkbox:checked').length > 5) {
            checkbox.checked = false;
            showToast('Flash Sale chỉ hiển thị tối đa 5 món.', true);
            return;
          }
          checkbox.closest('.fs-prod-card')?.classList.toggle('is-selected', checkbox.checked);
          scheduleFlashSaleAutosave();
        });
      });
      document.getElementById('flash-search-product')?.addEventListener('input', (event) => {
        const term = String(event.target.value || '').trim().toLowerCase();
        document.querySelectorAll('.fs-prod-card').forEach((card) => {
          card.style.display = !term || (card.dataset.name || '').includes(term) ? 'flex' : 'none';
        });
      });
      setupBulkDiscountBar('flash-bulk-discount-bar', {
        pctInputId: 'flash-bulk-pct',
        modeSelectId: 'flash-bulk-mode',
        scopeSelectId: null,
        applyBtnId: 'flash-bulk-apply-btn',
        clearBtnId: 'flash-bulk-clear-btn'
      });

      async function parseJsonSafe(res) {
        const rawText = await res.text();
        try {
          return JSON.parse(rawText);
        } catch (err) {
          throw new Error(`Máy chủ trả về phản hồi không hợp lệ (HTTP ${res.status}).`);
        }
      }

      async function saveBestsellerConfig() {
        const rawEnd = bsEndTimeInput?.value || '';
        const res = await fetch('<?= BASE_URL ?>/api/v1/realtime/content/bestseller', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Authorization': 'Bearer ' + (sessionStorage.getItem('fastfood_auth_token') || serverToken)
          },
          body: JSON.stringify({
            records: {
              title: bsTitleInput?.value.trim() || 'Món Ăn Bán Chạy Nhất (Best Sellers)',
              subtitle: bsSubtitleInput?.value.trim() || '',
              badge: bsBadgeInput?.value.trim() || '',
              timer_enabled: bsTimerEnabled?.checked ? 1 : 0,
              end_time: rawEnd ? rawEnd.replace('T', ' ') + ':00' : '',
              product_ids: monthlyTopProductIds
            }
          })
        });
        const result = await parseJsonSafe(res);
        if (!res.ok || !result.success) {
          throw new Error(result.message || 'Không thể tự lưu cấu hình Best Seller.');
        }
        try {
          new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'bestseller' });
        } catch (error) {}
      }

      const flashTimerEnabled = document.getElementById('flash-cfg-timer-enabled');
      const flashEndTimeGroup = document.getElementById('flash-endtime-group');
      const flashEndTimeHidden = document.getElementById('flash-cfg-endtime');
      const flashEndDatePart = document.getElementById('flash-cfg-enddate');
      const flashEndTimePart = document.getElementById('flash-cfg-endtime-part');
      const flashAutoRotate = document.getElementById('flash-cfg-auto-rotate');
      const flashCycleSelect = document.getElementById('flash-cfg-cycle');
      const flashForceRotateBtn = document.getElementById('flash-force-rotate-btn');
      const flashLiveCountdown = document.getElementById('flash-admin-live-countdown');
      let isAdminFlashRotating = false;

      function formatSqlDateTime(d) {
        const yyyy = d.getFullYear();
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        const dd = String(d.getDate()).padStart(2, '0');
        const hh = String(d.getHours()).padStart(2, '0');
        const mi = String(d.getMinutes()).padStart(2, '0');
        const ss = String(d.getSeconds()).padStart(2, '0');
        return `${yyyy}-${mm}-${dd} ${hh}:${mi}:${ss}`;
      }

      function setFlashEndTimeInputs(sqlStr) {
        if (!sqlStr) return;
        const norm = String(sqlStr).trim().replace('T', ' ');
        const [dPart, tPartRaw] = norm.split(/\s+/);
        if (dPart && flashEndDatePart) flashEndDatePart.value = dPart;
        if (tPartRaw && flashEndTimePart) flashEndTimePart.value = tPartRaw.slice(0, 5);
        if (flashEndTimeHidden) {
          flashEndTimeHidden.value = tPartRaw && tPartRaw.length === 5 ? `${dPart} ${tPartRaw}:00` : norm;
        }
      }

      function syncFlashEndTimeFromParts() {
        const dVal = flashEndDatePart?.value || '';
        const tVal = flashEndTimePart?.value || '23:59';
        if (dVal && flashEndTimeHidden) {
          flashEndTimeHidden.value = `${dVal} ${tVal.length === 5 ? tVal + ':00' : tVal}`;
        }
      }

      function applyRotatedFlashSaleToAdminUI(cfg, updatedProducts) {
        if (Array.isArray(updatedProducts) && updatedProducts.length) {
          syncUpdatedProductPrices(updatedProducts);
        }
        if (cfg && Array.isArray(cfg.product_ids)) {
          const selectedSet = new Set(cfg.product_ids.map(Number));
          document.querySelectorAll('.fs-prod-checkbox').forEach((cb) => {
            const isSel = selectedSet.has(Number(cb.value));
            cb.checked = isSel;
            cb.closest('.fs-prod-card')?.classList.toggle('is-selected', isSel);
          });
        }
        if (cfg && cfg.end_time) {
          setFlashEndTimeInputs(cfg.end_time);
        }
        try {
          new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'flash_sale' });
        } catch (error) {}
      }

      async function saveFlashSaleConfig() {
        const productIds = Array.from(document.querySelectorAll('.fs-prod-checkbox:checked'))
          .map((checkbox) => Number(checkbox.value))
          .filter((id) => id > 0);
        const endVal = flashEndTimeHidden?.value?.trim() || '';
        const res = await fetch('<?= BASE_URL ?>/api/v1/realtime/content/flash_sale', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Authorization': 'Bearer ' + (sessionStorage.getItem('fastfood_auth_token') || serverToken)
          },
          body: JSON.stringify({
            records: {
              title: document.getElementById('flash-cfg-title')?.value.trim() || 'Flash Sale - Món ngon giá tốt',
              subtitle: document.getElementById('flash-cfg-subtitle')?.value.trim() || '',
              badge: document.getElementById('flash-cfg-badge')?.value.trim() || '',
              timer_enabled: flashTimerEnabled?.checked ? 1 : 0,
              end_time: endVal,
              auto_rotate: flashAutoRotate?.checked ? 1 : 0,
              cycle_minutes: Math.max(1, Number(flashCycleSelect?.value || 120)),
              discount_percent: Math.max(5, Math.min(70, Number(document.getElementById('flash-bulk-pct')?.value || 20))),
              discount_mode: document.getElementById('flash-bulk-mode')?.value || 'discount',
              product_ids: productIds
            }
          })
        });
        const result = await parseJsonSafe(res);
        if (!res.ok || !result.success) {
          throw new Error(result.message || 'Không thể tự lưu cấu hình Flash Sale.');
        }
        try {
          new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'flash_sale' });
        } catch (error) {}
      }

      const scheduleBestsellerAutosave = createConfigAutosave(saveBestsellerConfig, 'bs-autosave-status');
      const scheduleFlashSaleAutosave = createConfigAutosave(saveFlashSaleConfig, 'flash-autosave-status');

      ['flash-cfg-title', 'flash-cfg-subtitle', 'flash-cfg-badge', 'flash-bulk-pct'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', scheduleFlashSaleAutosave);
      });
      ['flash-cfg-auto-rotate', 'flash-cfg-cycle', 'flash-bulk-mode'].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', scheduleFlashSaleAutosave);
      });
      flashTimerEnabled?.addEventListener('change', () => {
        if (flashEndTimeGroup) flashEndTimeGroup.style.display = flashTimerEnabled.checked ? '' : 'none';
        scheduleFlashSaleAutosave();
      });
      flashEndDatePart?.addEventListener('change', () => {
        document.querySelectorAll('#flash-endtime-group .fs-preset-btn').forEach(b => b.classList.remove('is-active'));
        syncFlashEndTimeFromParts();
        updateFlashAdminCountdown();
        scheduleFlashSaleAutosave();
      });
      flashEndTimePart?.addEventListener('change', () => {
        document.querySelectorAll('#flash-endtime-group .fs-preset-btn').forEach(b => b.classList.remove('is-active'));
        syncFlashEndTimeFromParts();
        updateFlashAdminCountdown();
        scheduleFlashSaleAutosave();
      });
      document.querySelectorAll('#flash-endtime-group .fs-preset-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          const mins = Math.max(1, parseInt(btn.dataset.minutes || '120', 10));
          const target = new Date(Date.now() + mins * 60 * 1000);
          setFlashEndTimeInputs(formatSqlDateTime(target));
          document.querySelectorAll('#flash-endtime-group .fs-preset-btn').forEach(b => b.classList.remove('is-active'));
          btn.classList.add('is-active');
          updateFlashAdminCountdown();
          scheduleFlashSaleAutosave();
          const label = mins >= 60 ? `+${Math.round(mins / 60)} tiếng` : `+${mins} phút`;
          showToast(`Đã đặt thời gian kết thúc Flash Sale: ${label}`, false);
        });
      });

      flashForceRotateBtn?.addEventListener('click', async () => {
        if (isAdminFlashRotating) return;
        isAdminFlashRotating = true;
        const origText = flashForceRotateBtn.innerHTML;
        flashForceRotateBtn.disabled = true;
        flashForceRotateBtn.innerHTML = 'Đang đổi món...';
        try {
          const res = await fetch('<?= BASE_URL ?>/api/flash-sale.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({
              action: 'force_rotate',
              title: document.getElementById('flash-cfg-title')?.value.trim() || 'Flash Sale - Món ngon giá tốt',
              subtitle: document.getElementById('flash-cfg-subtitle')?.value.trim() || '',
              badge: document.getElementById('flash-cfg-badge')?.value.trim() || '',
              timer_enabled: flashTimerEnabled?.checked ? 1 : 0,
              auto_rotate: flashAutoRotate?.checked ? 1 : 0,
              cycle_minutes: Math.max(1, Number(flashCycleSelect?.value || 120)),
              discount_percent: Math.max(5, Math.min(70, Number(document.getElementById('flash-bulk-pct')?.value || 20))),
              discount_mode: document.getElementById('flash-bulk-mode')?.value || 'discount'
            })
          });
          const result = await parseJsonSafe(res);
          if (!res.ok || !result.success) {
            throw new Error(result.message || 'Không thể đổi đợt món Flash Sale.');
          }
          applyRotatedFlashSaleToAdminUI(result.data?.config, result.data?.updated_products);
          updateFlashAdminCountdown();
          showToast('Đã tự động đổi sang 5 món Flash Sale mới!', false);
        } catch (err) {
          showToast(err.message || 'Lỗi khi đổi món Flash Sale.', true);
        } finally {
          isAdminFlashRotating = false;
          flashForceRotateBtn.disabled = false;
          flashForceRotateBtn.innerHTML = origText;
        }
      });

      async function triggerAdminAutoRotateCheck() {
        if (isAdminFlashRotating) return;
        isAdminFlashRotating = true;
        try {
          const res = await fetch('<?= BASE_URL ?>/api/flash-sale.php?action=status', {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
          });
          const result = await parseJsonSafe(res);
          if (res.ok && result.success && result.data?.config) {
            applyRotatedFlashSaleToAdminUI(result.data.config, result.data.updated_products);
            if (result.data.rotated) {
              showToast('Hết giờ Flash Sale: Đã tự động đổi sang 5 món mới!', false);
            }
          }
        } catch (err) {
        } finally {
          isAdminFlashRotating = false;
        }
      }

      function updateFlashAdminCountdown() {
        if (!flashLiveCountdown) return;
        const raw = (flashEndTimeHidden?.value || '').trim().replace(' ', 'T');
        const targetMs = raw ? new Date(raw).getTime() : 0;
        const diff = Number.isFinite(targetMs) ? Math.max(0, Math.floor((targetMs - Date.now()) / 1000)) : 0;
        const d = Math.floor(diff / 86400);
        const h = String(Math.floor((diff % 86400) / 3600)).padStart(2, '0');
        const m = String(Math.floor((diff % 3600) / 60)).padStart(2, '0');
        const s = String(diff % 60).padStart(2, '0');
        flashLiveCountdown.textContent = d > 0 ? `Còn lại: ${d} ngày ${h}:${m}:${s}` : `Còn lại: ${h}:${m}:${s}`;
        if (diff === 0 && flashTimerEnabled?.checked && flashAutoRotate?.checked && !isAdminFlashRotating) {
          triggerAdminAutoRotateCheck();
        }
      }
      updateFlashAdminCountdown();
      setInterval(updateFlashAdminCountdown, 1000);

      // === CÀI ĐẶT THÔNG TIN CHÂN TRANG (FOOTER SETTINGS) LOGIC ===
      function updateFooterLivePreview() {
        const desc = document.getElementById('ft-cfg-brand-desc')?.value || '';
        const hotline = document.getElementById('ft-cfg-hotline')?.value || '';
        const hours = document.getElementById('ft-cfg-working-hours')?.value || '';
        const addr = document.getElementById('ft-cfg-address')?.value || '';

        const prevDesc = document.getElementById('prev-ft-desc');
        const prevHotline = document.getElementById('prev-ft-hotline');
        const prevHours = document.getElementById('prev-ft-hours');
        const prevAddr = document.getElementById('prev-ft-addr');

        if (prevDesc) prevDesc.textContent = (desc.length > 70 ? desc.substring(0, 70) + '...' : desc);
        if (prevHotline) prevHotline.textContent = hotline;
        if (prevHours) prevHours.textContent = hours;
        if (prevAddr) prevAddr.textContent = (addr.length > 30 ? addr.substring(0, 30) + '...' : addr);
      }

      ['ft-cfg-brand-desc', 'ft-cfg-hotline', 'ft-cfg-working-hours', 'ft-cfg-address'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', updateFooterLivePreview);
      });

      document.getElementById('btn-save-footer')?.addEventListener('click', async () => {
        const saveBtn = document.getElementById('btn-save-footer');
        const brandDesc = document.getElementById('ft-cfg-brand-desc')?.value.trim() || '';
        const hotline = document.getElementById('ft-cfg-hotline')?.value.trim() || '';
        const email = document.getElementById('ft-cfg-email')?.value.trim() || '';
        const workingHours = document.getElementById('ft-cfg-working-hours')?.value.trim() || '';
        const address = document.getElementById('ft-cfg-address')?.value.trim() || '';
        const mapUrl = document.getElementById('ft-cfg-map-url')?.value.trim() || '';
        const copyright = document.getElementById('ft-cfg-copyright')?.value.trim() || '';

        // Parse explore links
        const rawExplore = document.getElementById('ft-cfg-explore-links')?.value || '';
        const exploreLinks = rawExplore.split('\n').map((l) => l.trim()).filter(Boolean).map((line) => {
          const parts = line.split('|');
          return { label: parts[0]?.trim() || '', url: parts[1]?.trim() || '#' };
        });

        // Parse policy links
        const rawPolicy = document.getElementById('ft-cfg-policy-links')?.value || '';
        const policyLinks = rawPolicy.split('\n').map((l) => l.trim()).filter(Boolean).map((line) => {
          const parts = line.split('|');
          return { label: parts[0]?.trim() || '', url: parts[1]?.trim() || '#' };
        });

        const payload = {
          records: {
            brand_desc: brandDesc,
            hotline: hotline,
            email: email,
            working_hours: workingHours,
            address: address,
            map_url: mapUrl,
            copyright: copyright,
            explore_links: exploreLinks,
            policy_links: policyLinks
          }
        };

        saveBtn.disabled = true;
        saveBtn.innerHTML = `${ffIcon('clock', 15)}<span>Đang lưu...</span>`;

        try {
          const res = await fetch('<?= BASE_URL ?>/api/v1/realtime/content/footer_settings', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'Authorization': 'Bearer ' + (sessionStorage.getItem('fastfood_auth_token') || serverToken)
            },
            body: JSON.stringify(payload)
          });

          const result = await parseJsonSafe(res);
          if (!res.ok || result.success === false) {
            throw new Error(result.message || 'Không thể lưu cài đặt chân trang.');
          }

          showToast('Đã lưu cài đặt thông tin Chân Trang (Footer) thành công!');

          // Đồng bộ BroadcastChannel nếu có
          try {
            const channel = new BroadcastChannel('fastfood_realtime');
            channel.postMessage({ type: 'content:updated', collection: 'footer_settings' });
          } catch(e) {}
        } catch (err) {
          showToast('Lỗi: ' + err.message, true);
        } finally {
          saveBtn.disabled = false;
          saveBtn.innerHTML = `${ffIcon('save', 15)}<span>Lưu Cài Đặt Chân Trang</span>`;
        }
      });

      // === QUẢN LÝ BANNER & HERO SLIDER LOGIC ===
      let adminBanners = [];
      let adminBannerInterval = 1800;
      let activeBannerTab = 'list';

      function getBannerRuntimeStatus(b) {
        if (b.active === false) return 'hidden';
        const now = Date.now();
        const startMs = b.startAt ? new Date(b.startAt).getTime() : NaN;
        const endMs = b.endAt ? new Date(b.endAt).getTime() : NaN;
        if (!Number.isNaN(startMs) && startMs > now) return 'scheduled';
        if (!Number.isNaN(endMs) && endMs < now) return 'expired';
        return 'showing';
      }

      function getBannerStatusMeta(statusKey) {
        const map = {
          showing:   { label: 'Đang hiển thị', bg: '#10b981', text: '#fff', softBg: '#ecfdf5', softText: '#065f46' },
          scheduled: { label: 'Chờ hiển thị',  bg: '#3b82f6', text: '#fff', softBg: '#eff6ff', softText: '#1e40af' },
          expired:   { label: 'Đã hết hạn',    bg: '#f59e0b', text: '#fff', softBg: '#fffbeb', softText: '#92400e' },
          hidden:    { label: 'Đang tắt / Ẩn', bg: '#64748b', text: '#fff', softBg: '#f1f5f9', softText: '#475569' }
        };
        return map[statusKey] || map.hidden;
      }

      function formatBannerDateTime(val) {
        if (!val) return 'Không giới hạn';
        const d = new Date(val);
        if (Number.isNaN(d.getTime())) return escapeHtml(val);
        return d.toLocaleString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
      }

      function getFilteredBanners() {
        const kw = (document.getElementById('banner-search-input')?.value || '').trim().toLocaleLowerCase('vi');
        const stFilter = document.getElementById('banner-filter-status')?.value || 'all';
        const fromVal = document.getElementById('banner-filter-from')?.value || '';
        const toVal = document.getElementById('banner-filter-to')?.value || '';
        const fromMs = fromVal ? new Date(fromVal + 'T00:00:00').getTime() : NaN;
        const toMs = toVal ? new Date(toVal + 'T23:59:59').getTime() : NaN;

        return adminBanners.filter((b) => {
          const st = getBannerRuntimeStatus(b);
          if (stFilter !== 'all' && st !== stFilter) return false;
          if (kw) {
            const hay = `${b.title || ''} ${b.subtitle || ''} ${b.badge || ''} ${b.link || ''}`.toLocaleLowerCase('vi');
            if (!hay.includes(kw)) return false;
          }
          if (!Number.isNaN(fromMs) || !Number.isNaN(toMs)) {
            const bStart = b.startAt ? new Date(b.startAt).getTime() : -Infinity;
            const bEnd = b.endAt ? new Date(b.endAt).getTime() : Infinity;
            if (!Number.isNaN(fromMs) && bEnd < fromMs) return false;
            if (!Number.isNaN(toMs) && bStart > toMs) return false;
          }
          return true;
        });
      }

      function getBannerIntervalMs() {
        const rawSec = parseFloat(document.getElementById('banner-slide-interval')?.value || '1.8');
        if (Number.isNaN(rawSec)) return 1800;
        const ms = Math.round(rawSec * 1000);
        return Math.max(500, Math.min(60000, ms));
      }

      async function persistBannersRealtime(silentToast = false) {
        const interval = getBannerIntervalMs();
        adminBannerInterval = interval;
        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              action: 'save_banners',
              interval: interval,
              banners: adminBanners
            })
          });
          const result = await res.json();
          if (result.success) {
            try {
              new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'banners' });
            } catch (e) {}
            if (!silentToast) {
              showToast('Đã tự động lưu & đồng bộ Banner realtime!');
            }
            return true;
          }
          showToast(result.message || 'Lỗi khi lưu banners.', true);
          return false;
        } catch (err) {
          showToast('Lỗi kết nối: ' + err.message, true);
          return false;
        }
      }

      async function loadAdminBanners() {
        try {
          const res = await fetch('api.php?action=get_banners');
          const result = await res.json();
          if (result.success && result.data) {
            adminBanners = Array.isArray(result.data.banners) ? result.data.banners : [];
            adminBannerInterval = result.data.interval || 1800;
            const intervalInp = document.getElementById('banner-slide-interval');
            if (intervalInp) intervalInp.value = String((adminBannerInterval / 1000).toFixed(1)).replace(/\.0$/, '');
            renderAdminBanners();
          }
        } catch (err) {
          console.error('Lỗi khi tải banners:', err);
        }
      }

      function renderAdminBanners() {
        adminBanners.sort((a, b) => (Number(a.order) || 0) - (Number(b.order) || 0));
        const filtered = getFilteredBanners();

        const countEl = document.getElementById('banner-filter-count');
        if (countEl) {
          countEl.textContent = `Hiển thị ${filtered.length} / ${adminBanners.length} banner`;
        }

        // 1. Render Tab Danh Sách (Bảng)
        const tbody = document.getElementById('admin-banners-tbody');
        if (tbody) {
          if (filtered.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="bn-empty-cell">Không có banner nào khớp với bộ lọc hiện tại.</td></tr>';
          } else {
            tbody.innerHTML = filtered.map((b, idx) => {
              const st = getBannerRuntimeStatus(b);
              const meta = getBannerStatusMeta(st);
              const isActive = b.active !== false;
              const resolvedBannerImg = resolveAdminMediaUrl(b.image || '');
              return `
                <tr class="bn-row">
                  <td class="bn-cell-order">#${b.order || (idx + 1)}</td>
                  <td>
                    <img class="bn-thumb" src="${escapeHtml(resolvedBannerImg)}" alt="${escapeHtml(b.title || '')}" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=300&auto=format&fit=crop&q=80';">
                  </td>
                  <td>
                    <div class="bn-cell-title">${escapeHtml(b.title || 'Chưa đặt tiêu đề')}</div>
                    <div class="bn-cell-sub">${escapeHtml(b.subtitle || '')}</div>
                    ${b.badge ? `<span class="bn-cell-badge">${escapeHtml(b.badge)}</span>` : ''}
                  </td>
                  <td class="bn-cell-schedule">
                    <div><strong>Hiện:</strong> ${b.startAt ? formatBannerDateTime(b.startAt) : 'Ngay lập tức'}</div>
                    <div><strong>Ẩn:</strong> ${b.endAt ? formatBannerDateTime(b.endAt) : 'Không giới hạn'}</div>
                  </td>
                  <td>
                    <span class="bn-status-pill" style="background:${meta.softBg}; color:${meta.softText};">● ${meta.label}</span>
                  </td>
                  <td class="bn-cell-actions">
                    <div class="bn-action-group">
                      <button type="button" class="secondary-button bn-btn-toggle" onclick="window.toggleAdminBannerStatus('${b.id}')" title="${isActive ? 'Đang hiển thị — Nhấp để ẩn' : 'Đang ẩn — Nhấp để hiển thị'}" style="display:inline-flex; align-items:center; gap:5px;">
                        ${isActive
                          ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><span>Hiện</span>'
                          : '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg><span>Ẩn</span>'}
                      </button>
                      <button type="button" class="secondary-button bn-btn-edit" onclick="window.openEditAdminBanner('${b.id}')">
                        ${ffIcon('edit', 13)}<span>Sửa</span>
                      </button>
                      <button type="button" class="secondary-button bn-btn-del" onclick="window.deleteAdminBanner('${b.id}')">
                        ${ffIcon('trash', 13)}<span>Xóa</span>
                      </button>
                    </div>
                  </td>
                </tr>
              `;
            }).join('');
          }
        }

        // 2. Render Tab Giao Diện Thẻ (Grid)
        const container = document.getElementById('admin-banners-grid');
        if (container) {
          if (filtered.length === 0) {
            container.innerHTML = '<div class="bn-empty-grid">Không có banner nào khớp với bộ lọc hiện tại.</div>';
          } else {
            container.innerHTML = filtered.map((b, idx) => {
              const st = getBannerRuntimeStatus(b);
              const meta = getBannerStatusMeta(st);
              const isActive = b.active !== false;
              const resolvedBannerImg = resolveAdminMediaUrl(b.image || '');
              return `
                <div class="bs-panel-card bn-grid-card${isActive ? '' : ' is-inactive'}">
                  <div>
                    <div class="bn-card-media">
                      <img src="${escapeHtml(resolvedBannerImg)}" alt="${escapeHtml(b.title || '')}" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=600&auto=format&fit=crop&q=80';">
                      <div class="bn-card-order">#${b.order || (idx + 1)}</div>
                      <div class="bn-card-status">
                        <span style="background:${meta.bg}; color:${meta.text};">● ${meta.label}</span>
                      </div>
                      ${b.badge ? `<div class="bn-card-badge">${escapeHtml(b.badge)}</div>` : ''}
                    </div>
                    <div class="bn-card-body">
                      <h4 class="bn-card-title">${escapeHtml(b.title || 'Chưa đặt tiêu đề')}</h4>
                      <p class="bn-card-sub">${escapeHtml(b.subtitle || 'Không có mô tả phụ')}</p>
                      <div class="bn-card-schedule">
                        ${ffIcon('clock', 13)}<span>${b.startAt ? formatBannerDateTime(b.startAt) : 'Ngay lập tức'} → ${b.endAt ? formatBannerDateTime(b.endAt) : 'Không giới hạn'}</span>
                      </div>
                      <div class="bn-card-link" title="${escapeHtml(b.link || 'foods.php')}">
                        <span style="display:inline-flex;">${ffIcon('link', 13)}</span> <span>${escapeHtml(b.link || 'foods.php')}</span>
                      </div>
                    </div>
                  </div>
                  <div class="bn-card-foot">
                    <button type="button" class="secondary-button bn-btn-toggle" onclick="window.toggleAdminBannerStatus('${b.id}')" title="${isActive ? 'Đang hiển thị — Nhấp để ẩn' : 'Đang ẩn — Nhấp để hiển thị'}" style="display:inline-flex; align-items:center; gap:5px;">
                      ${isActive
                        ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><span>Hiển thị</span>'
                        : '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg><span>Đang ẩn</span>'}
                    </button>
                    <div class="bn-action-group">
                      <button type="button" class="secondary-button bn-btn-edit" onclick="window.openEditAdminBanner('${b.id}')">
                        ${ffIcon('edit', 13)}<span>Sửa</span>
                      </button>
                      <button type="button" class="secondary-button bn-btn-del" onclick="window.deleteAdminBanner('${b.id}')">
                        ${ffIcon('trash', 13)}<span>Xóa</span>
                      </button>
                    </div>
                  </div>
                </div>
              `;
            }).join('');
          }
        }
      }

      // Chuyển tab trong Quản lý Banner (Danh Sách / Giao Diện Thẻ)
      document.querySelectorAll('.banner-tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          activeBannerTab = btn.dataset.bannerTab || 'list';
          document.querySelectorAll('.banner-tab-btn').forEach((b) => {
            const isSel = b === btn;
            b.className = `banner-tab-btn ${isSel ? 'primary-button' : 'secondary-button'}`;
          });
          document.getElementById('banner-tab-list').hidden = activeBannerTab !== 'list';
          document.getElementById('banner-tab-grid').hidden = activeBannerTab !== 'grid';
        });
      });

      // Tự động lưu khi chỉnh thời gian chuyển slide bất kỳ
      document.getElementById('banner-slide-interval')?.addEventListener('change', async () => {
        await persistBannersRealtime(false);
      });
      document.querySelectorAll('.banner-interval-preset').forEach((chip) => {
        chip.addEventListener('click', async () => {
          const inp = document.getElementById('banner-slide-interval');
          if (inp) inp.value = chip.dataset.sec || '1.8';
          await persistBannersRealtime(false);
        });
      });

      ['banner-search-input', 'banner-filter-status', 'banner-filter-from', 'banner-filter-to'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', renderAdminBanners);
        document.getElementById(id)?.addEventListener('change', renderAdminBanners);
      });
      document.getElementById('btn-reset-banner-filter')?.addEventListener('click', () => {
        document.getElementById('banner-search-input').value = '';
        document.getElementById('banner-filter-status').value = 'all';
        document.getElementById('banner-filter-from').value = '';
        document.getElementById('banner-filter-to').value = '';
        renderAdminBanners();
      });

      window.openEditAdminBanner = function(id) {
        const banner = adminBanners.find(b => b.id === id);
        if (!banner) return;
        document.getElementById('banner-dialog-title').textContent = 'Chỉnh Sửa Banner';
        document.getElementById('banner-edit-id').value = banner.id;
        document.getElementById('banner-title').value = banner.title || '';
        document.getElementById('banner-subtitle').value = banner.subtitle || '';
        document.getElementById('banner-badge').value = banner.badge || '';
        document.getElementById('banner-order').value = banner.order || 1;
        document.getElementById('banner-image').value = banner.image || '';
        document.getElementById('banner-link').value = banner.link || 'foods.php';
        document.getElementById('banner-start-at').value = banner.startAt || '';
        document.getElementById('banner-end-at').value = banner.endAt || '';
        document.getElementById('banner-active').value = (banner.active !== false) ? '1' : '0';
        const fileInp = document.getElementById('banner-image-file');
        if (fileInp) fileInp.value = '';
        const upStatus = document.getElementById('banner-upload-status');
        if (upStatus) upStatus.textContent = 'Hỗ trợ JPG, PNG, WebP (tối đa 5MB)';

        const previewImg = document.getElementById('banner-image-preview');
        if (banner.image) {
          previewImg.src = banner.image;
          previewImg.style.display = 'block';
        } else {
          previewImg.style.display = 'none';
        }

        document.getElementById('banner-dialog').showModal();
      };

      window.deleteAdminBanner = async function(id) {
        if (!confirm('Bạn có chắc muốn xóa banner này khỏi trình chiếu không?')) return;
        adminBanners = adminBanners.filter(b => b.id !== id);
        renderAdminBanners();
        await persistBannersRealtime(true);
        showToast('Đã xóa banner và đồng bộ realtime!');
      };

      window.toggleAdminBannerStatus = async function(id) {
        const banner = adminBanners.find(b => b.id === id);
        if (!banner) return;
        banner.active = banner.active === false ? true : false;
        renderAdminBanners();
        await persistBannersRealtime(true);
        showToast(banner.active ? 'Đã bật hiển thị banner (Realtime)!' : 'Đã tắt banner (Realtime)!');
      };

      document.getElementById('btn-add-banner')?.addEventListener('click', () => {
        document.getElementById('banner-dialog-title').textContent = 'Thêm Banner Mới';
        document.getElementById('banner-edit-id').value = '';
        document.getElementById('banner-form').reset();
        document.getElementById('banner-order').value = adminBanners.length + 1;
        document.getElementById('banner-active').value = '1';
        document.getElementById('banner-start-at').value = '';
        document.getElementById('banner-end-at').value = '';
        document.getElementById('banner-image-preview').style.display = 'none';
        const upStatus = document.getElementById('banner-upload-status');
        if (upStatus) upStatus.textContent = 'Hỗ trợ JPG, PNG, WebP (tối đa 5MB)';
        document.getElementById('banner-dialog').showModal();
      });

      document.getElementById('banner-dialog-close')?.addEventListener('click', () => {
        document.getElementById('banner-dialog').close();
      });
      document.getElementById('banner-dialog-cancel')?.addEventListener('click', () => {
        document.getElementById('banner-dialog').close();
      });

      document.getElementById('banner-image')?.addEventListener('input', (e) => {
        const val = e.target.value.trim();
        const preview = document.getElementById('banner-image-preview');
        if (val) {
          preview.src = val;
          preview.style.display = 'block';
        } else {
          preview.style.display = 'none';
        }
      });

      document.getElementById('banner-image-file')?.addEventListener('change', async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const upStatus = document.getElementById('banner-upload-status');
        if (file.size > 5 * 1024 * 1024) {
          alert('Ảnh vượt quá dung lượng tối đa 5 MB.');
          e.target.value = '';
          return;
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
          alert('Vui lòng chọn ảnh JPG, PNG hoặc WebP.');
          e.target.value = '';
          return;
        }
        if (upStatus) upStatus.innerHTML = `<span style="display:inline-flex;align-items:center;gap:5px;">${ffIcon('clock', 13)}<span>Đang tải ảnh lên...</span></span>`;
        try {
          const fd = new FormData();
          fd.append('action', 'upload_image');
          fd.append('image', file);
          const upRes = await fetch('api.php', { method: 'POST', body: fd });
          const upJson = await upRes.json();
          if (!upRes.ok || !upJson.success || !upJson.data?.url) {
            throw new Error(upJson.message || 'Tải ảnh thất bại.');
          }
          document.getElementById('banner-image').value = upJson.data.url;
          const preview = document.getElementById('banner-image-preview');
          preview.src = upJson.data.url;
          preview.style.display = 'block';
          if (upStatus) upStatus.innerHTML = `<span style="display:inline-flex;align-items:center;gap:5px;color:#16a34a;">${ffIcon('check', 13)}<span>Đã tải ảnh lên thành công!</span></span>`;
        } catch (err) {
          if (upStatus) upStatus.innerHTML = `<span style="display:inline-flex;align-items:center;gap:5px;color:#dc2626;">${ffIcon('x-circle', 13)}<span>Lỗi: ${escapeHtml(err.message)}</span></span>`;
          alert('Không thể tải ảnh lên: ' + err.message);
        }
      });

      document.getElementById('banner-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const editId = document.getElementById('banner-edit-id').value.trim();
        const title = document.getElementById('banner-title').value.trim();
        const subtitle = document.getElementById('banner-subtitle').value.trim();
        const badge = document.getElementById('banner-badge').value.trim();
        const order = parseInt(document.getElementById('banner-order').value, 10) || 1;
        const image = document.getElementById('banner-image').value.trim();
        const link = document.getElementById('banner-link').value.trim() || 'foods.php';
        const startAt = document.getElementById('banner-start-at').value.trim();
        const endAt = document.getElementById('banner-end-at').value.trim();
        const active = document.getElementById('banner-active').value === '1';

        if (!title || !image) {
          alert('Vui lòng nhập tiêu đề và tải lên hoặc dán đường dẫn hình ảnh cho banner.');
          return;
        }
        if (startAt && endAt && new Date(startAt).getTime() >= new Date(endAt).getTime()) {
          alert('Thời gian kết thúc (ẩn) phải sau thời gian bắt đầu hiển thị.');
          return;
        }

        if (editId) {
          const banner = adminBanners.find(b => b.id === editId);
          if (banner) {
            banner.title = title;
            banner.subtitle = subtitle;
            banner.badge = badge;
            banner.order = order;
            banner.image = image;
            banner.link = link;
            banner.startAt = startAt;
            banner.endAt = endAt;
            banner.active = active;
          }
        } else {
          adminBanners.push({
            id: 'banner-' + Date.now(),
            title,
            subtitle,
            badge,
            order,
            image,
            link,
            startAt,
            endAt,
            active
          });
        }

        renderAdminBanners();
        document.getElementById('banner-dialog').close();
        await persistBannersRealtime(false);
      });

      // === QUẢN LÝ POP-UP QUẢNG CÁO SẢN PHẨM ===
      let adminAdPopups = [];
      let adminAdPopupFrequency = 'session';
      let adminAdPopupDelayMs = 1200;

      function populateAdPopupProductsDropdown(selectedId = 0) {
        const selectEl = document.getElementById('ad-popup-product-id');
        if (!selectEl) return;
        const products = (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.products)) ? window.FASTFOOD_DATA.products : [];
        let html = '<option value="0">🎲 Chọn ngẫu nhiên sản phẩm bất kỳ đang bán</option>';
        products.forEach((p) => {
          const pid = Number(p.id || 0);
          if (!pid) return;
          const price = Number(p.discount_price > 0 && p.discount_price < p.base_price ? p.discount_price : p.base_price) || 0;
          const priceText = price > 0 ? ` — ${new Intl.NumberFormat('vi-VN').format(price)}đ` : '';
          html += `<option value="${pid}">${escapeHtml(p.name || 'Món ăn')}${priceText}</option>`;
        });
        selectEl.innerHTML = html;
        selectEl.value = String(selectedId || 0);
      }

      function getAdPopupProductInfo(productId) {
        const pid = Number(productId || 0);
        if (!pid) return null;
        const products = (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.products)) ? window.FASTFOOD_DATA.products : [];
        return products.find(p => Number(p.id) === pid) || null;
      }

      async function persistAdPopups(silentToast = false) {
        const freqEl = document.getElementById('ad-popup-frequency');
        const delayEl = document.getElementById('ad-popup-delay');
        adminAdPopupFrequency = freqEl ? freqEl.value : 'session';
        const rawSec = parseFloat(delayEl ? delayEl.value : '1.2');
        adminAdPopupDelayMs = Number.isNaN(rawSec) ? 1200 : Math.max(300, Math.min(30000, Math.round(rawSec * 1000)));

        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              action: 'save_ad_popups',
              frequency: adminAdPopupFrequency,
              delay_ms: adminAdPopupDelayMs,
              popups: adminAdPopups
            })
          });
          const result = await res.json();
          if (result.success) {
            if (!silentToast) showToast('Đã lưu cấu hình Pop-up Quảng Cáo!');
            return true;
          }
          showToast(result.message || 'Lỗi khi lưu pop-up quảng cáo.', true);
          return false;
        } catch (err) {
          showToast('Lỗi kết nối: ' + err.message, true);
          return false;
        }
      }

      function renderAdminAdPopups() {
        adminAdPopups.sort((a, b) => (Number(a.order) || 0) - (Number(b.order) || 0));
        const tbody = document.getElementById('admin-ad-popups-tbody');
        if (!tbody) return;

        if (adminAdPopups.length === 0) {
          tbody.innerHTML = '<tr><td colspan="6" class="bn-empty-cell">Chưa có pop-up quảng cáo nào. Nhấn "Thêm Pop-up Mới" để tạo.</td></tr>';
          return;
        }

        tbody.innerHTML = adminAdPopups.map((p, idx) => {
          const st = getBannerRuntimeStatus(p);
          const meta = getBannerStatusMeta(st);
          const isActive = p.active !== false;
          const linkedProd = getAdPopupProductInfo(p.product_id);
          const rawImg = (p.image || '').trim() || (linkedProd ? (linkedProd.image_url || '') : '');
          const resolvedImg = rawImg
            ? resolveAdminMediaUrl(rawImg)
            : 'https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=300&auto=format&fit=crop&q=80';
          const prodLabel = linkedProd
            ? `🍔 ${escapeHtml(linkedProd.name)}`
            : '🎲 Ngẫu nhiên sản phẩm bất kỳ đang bán';

          return `
            <tr class="bn-row">
              <td class="bn-cell-order">#${p.order || (idx + 1)}</td>
              <td>
                <img class="bn-thumb" src="${escapeHtml(resolvedImg)}" alt="${escapeHtml(p.title || '')}" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=300&auto=format&fit=crop&q=80';">
              </td>
              <td>
                <div class="bn-cell-title">${escapeHtml(p.title || 'Chưa đặt tiêu đề')}</div>
                <div class="bn-cell-sub" style="color:#ea580c; font-weight:600;">${prodLabel}</div>
                ${p.badge ? `<span class="bn-cell-badge">${escapeHtml(p.badge)}</span>` : ''}
              </td>
              <td class="bn-cell-schedule">
                <div><strong>Hiện:</strong> ${p.startAt ? formatBannerDateTime(p.startAt) : 'Ngay lập tức'}</div>
                <div><strong>Ẩn:</strong> ${p.endAt ? formatBannerDateTime(p.endAt) : 'Không giới hạn'}</div>
              </td>
              <td>
                <span class="bn-status-pill" style="background:${meta.softBg}; color:${meta.softText};">● ${meta.label}</span>
              </td>
              <td class="bn-cell-actions">
                <div class="bn-action-group">
                  <button type="button" class="secondary-button bn-btn-toggle" onclick="window.toggleAdminAdPopupStatus('${escapeHtml(p.id)}')" title="${isActive ? 'Đang bật — Nhấp để tắt' : 'Đang tắt — Nhấp để bật'}">
                    <span>${isActive ? 'Đang bật' : 'Đã tắt'}</span>
                  </button>
                  <button type="button" class="secondary-button bn-btn-edit" onclick="window.openEditAdminAdPopup('${escapeHtml(p.id)}')">
                    ${ffIcon('edit', 13)}<span>Sửa</span>
                  </button>
                  <button type="button" class="secondary-button bn-btn-del" onclick="window.deleteAdminAdPopup('${escapeHtml(p.id)}')">
                    ${ffIcon('trash', 13)}<span>Xóa</span>
                  </button>
                </div>
              </td>
            </tr>
          `;
        }).join('');
      }

      async function loadAdminAdPopups() {
        try {
          const res = await fetch('api.php?action=get_ad_popups');
          const result = await res.json();
          if (result.success && result.data) {
            adminAdPopups = Array.isArray(result.data.popups) ? result.data.popups : [];
            adminAdPopupFrequency = result.data.frequency || 'session';
            adminAdPopupDelayMs = result.data.delay_ms || 1200;

            const freqEl = document.getElementById('ad-popup-frequency');
            if (freqEl) freqEl.value = adminAdPopupFrequency;
            const delayEl = document.getElementById('ad-popup-delay');
            if (delayEl) delayEl.value = String((adminAdPopupDelayMs / 1000).toFixed(1)).replace(/\.0$/, '');

            renderAdminAdPopups();
          }
        } catch (err) {
          console.error('Lỗi khi tải ad popups:', err);
        }
      }

      window.openEditAdminAdPopup = function(id) {
        const p = adminAdPopups.find(item => item.id === id);
        if (!p) return;
        document.getElementById('ad-popup-dialog-title').textContent = 'Chỉnh Sửa Pop-up Quảng Cáo';
        document.getElementById('ad-popup-edit-id').value = p.id;
        document.getElementById('ad-popup-title').value = p.title || '';
        document.getElementById('ad-popup-subtitle').value = p.subtitle || '';
        document.getElementById('ad-popup-badge').value = p.badge || '';
        document.getElementById('ad-popup-order').value = p.order || 1;
        populateAdPopupProductsDropdown(p.product_id || 0);
        document.getElementById('ad-popup-image').value = p.image || '';
        document.getElementById('ad-popup-cta-text').value = p.cta_text || 'Đặt Món Ngay';
        document.getElementById('ad-popup-cta-link').value = p.cta_link || '';
        document.getElementById('ad-popup-start-at').value = p.startAt || '';
        document.getElementById('ad-popup-end-at').value = p.endAt || '';
        document.getElementById('ad-popup-active').value = p.active !== false ? '1' : '0';
        document.getElementById('ad-popup-upload-status').textContent = 'Hỗ trợ JPG, PNG, WebP (tối đa 5MB)';
        document.getElementById('ad-popup-dialog').showModal();
      };

      window.toggleAdminAdPopupStatus = async function(id) {
        const p = adminAdPopups.find(item => item.id === id);
        if (!p) return;
        p.active = p.active === false ? true : false;
        renderAdminAdPopups();
        await persistAdPopups(false);
      };

      window.deleteAdminAdPopup = async function(id) {
        if (!confirm('Bạn có chắc chắn muốn xóa pop-up quảng cáo này không?')) return;
        adminAdPopups = adminAdPopups.filter(item => item.id !== id);
        renderAdminAdPopups();
        await persistAdPopups(false);
      };

      document.getElementById('btn-add-ad-popup')?.addEventListener('click', () => {
        document.getElementById('ad-popup-form').reset();
        document.getElementById('ad-popup-dialog-title').textContent = 'Thêm Pop-up Quảng Cáo Mới';
        document.getElementById('ad-popup-edit-id').value = '';
        document.getElementById('ad-popup-order').value = adminAdPopups.length + 1;
        populateAdPopupProductsDropdown(0);
        document.getElementById('ad-popup-cta-text').value = 'Đặt Món Ngay';
        document.getElementById('ad-popup-active').value = '1';
        document.getElementById('ad-popup-upload-status').textContent = 'Hỗ trợ JPG, PNG, WebP (tối đa 5MB)';
        document.getElementById('ad-popup-dialog').showModal();
      });

      document.getElementById('btn-save-ad-popup-settings')?.addEventListener('click', () => {
        persistAdPopups(false);
      });

      document.getElementById('ad-popup-dialog-close')?.addEventListener('click', () => document.getElementById('ad-popup-dialog').close());
      document.getElementById('ad-popup-dialog-cancel')?.addEventListener('click', () => document.getElementById('ad-popup-dialog').close());

      document.getElementById('ad-popup-image-file')?.addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (!file) return;
        const statusEl = document.getElementById('ad-popup-upload-status');
        statusEl.textContent = 'Đang tải ảnh lên...';
        const formData = new FormData();
        formData.append('action', 'upload_image');
        formData.append('image', file);
        try {
          const res = await fetch('api.php', { method: 'POST', body: formData });
          const result = await res.json();
          if (result.success && result.data) {
            document.getElementById('ad-popup-image').value = result.data.relative_url || result.data.url;
            statusEl.textContent = 'Đã tải ảnh lên thành công!';
          } else {
            statusEl.textContent = result.message || 'Lỗi tải ảnh.';
          }
        } catch (err) {
          statusEl.textContent = 'Lỗi tải ảnh: ' + err.message;
        }
      });

      document.getElementById('ad-popup-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const editId = document.getElementById('ad-popup-edit-id').value.trim();
        const title = document.getElementById('ad-popup-title').value.trim();
        const subtitle = document.getElementById('ad-popup-subtitle').value.trim();
        const badge = document.getElementById('ad-popup-badge').value.trim();
        const order = parseInt(document.getElementById('ad-popup-order').value, 10) || 1;
        const product_id = parseInt(document.getElementById('ad-popup-product-id').value, 10) || 0;
        const image = document.getElementById('ad-popup-image').value.trim();
        const cta_text = document.getElementById('ad-popup-cta-text').value.trim() || 'Đặt Món Ngay';
        const cta_link = document.getElementById('ad-popup-cta-link').value.trim();
        const startAt = document.getElementById('ad-popup-start-at').value.trim();
        const endAt = document.getElementById('ad-popup-end-at').value.trim();
        const active = document.getElementById('ad-popup-active').value === '1';

        if (!title) {
          alert('Vui lòng nhập tiêu đề cho pop-up quảng cáo.');
          return;
        }
        if (startAt && endAt && new Date(startAt).getTime() >= new Date(endAt).getTime()) {
          alert('Thời gian kết thúc (ẩn) phải sau thời gian bắt đầu hiển thị.');
          return;
        }

        if (editId) {
          const item = adminAdPopups.find(p => p.id === editId);
          if (item) {
            item.title = title;
            item.subtitle = subtitle;
            item.badge = badge;
            item.order = order;
            item.product_id = product_id;
            item.image = image;
            item.cta_text = cta_text;
            item.cta_link = cta_link;
            item.startAt = startAt;
            item.endAt = endAt;
            item.active = active;
          }
        } else {
          adminAdPopups.push({
            id: 'ad-popup-' + Date.now(),
            title,
            subtitle,
            badge,
            order,
            product_id,
            image,
            cta_text,
            cta_link,
            startAt,
            endAt,
            active
          });
        }

        renderAdminAdPopups();
        document.getElementById('ad-popup-dialog').close();
        await persistAdPopups(false);
      });

      // === THỐNG KÊ WEBSITE (MÓN ĂN & DOANH THU / TIỀN) ===
      let lastStatsExportRows = [];
      let lifetimeOrderStats = window.FASTFOOD_DATA?.lifetimeOrderStats || null;

      function renderLifetimeOrderStats() {
        const lifetimeKpiWrap = document.getElementById('web-stats-lifetime-kpis');
        if (!lifetimeKpiWrap || !lifetimeOrderStats) return;

        const stats = lifetimeOrderStats;
        lifetimeKpiWrap.innerHTML = `
          <div class="st-kpi-card">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Tổng Doanh Thu (Hợp Lệ)</div>
              <div class="st-kpi-icon is-emerald">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
              </div>
            </div>
            <div class="st-kpi-value" style="color:#059669;">${money(stats.totalRevenue)}</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill">${stats.validOrders} đơn</span>
              <span>trên tổng ${stats.totalOrders} đơn</span>
            </div>
          </div>

          <div class="st-kpi-card is-blue">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Tiền Đã Hoàn Thành Giao</div>
              <div class="st-kpi-icon is-blue">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
              </div>
            </div>
            <div class="st-kpi-value" style="color:#1d4ed8;">${money(stats.completedRevenue)}</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill is-blue">${stats.completeRate}%</span>
              <span>hoàn thành (${stats.completedOrders} đơn)</span>
            </div>
          </div>

          <div class="st-kpi-card is-orange">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Tổng Món Ăn Đã Bán</div>
              <div class="st-kpi-icon is-orange">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
              </div>
            </div>
            <div class="st-kpi-value" style="color:#ea580c;">${new Intl.NumberFormat('vi-VN').format(stats.totalItemsSold)} phần</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill is-orange">${stats.validOrders} đơn</span>
              <span>không bao gồm đơn hủy</span>
            </div>
          </div>

          <div class="st-kpi-card is-slate">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Giá Trị Đơn Trung Bình</div>
              <div class="st-kpi-icon is-indigo">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
              </div>
            </div>
            <div class="st-kpi-value">${money(stats.avgOrderValue)}</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill is-red">Hủy ${stats.cancelRate}%</span>
              <span>(${stats.cancelledOrders} đơn hủy)</span>
            </div>
          </div>
        `;
      }

      async function refreshLifetimeOrderStats() {
        try {
          const response = await fetch('api.php?action=get_lifetime_order_stats');
          const result = await response.json();
          if (!response.ok || !result.success || !result.data) {
            throw new Error(result.message || 'Không thể tải thống kê đơn hàng toàn thời gian.');
          }
          lifetimeOrderStats = result.data;
          renderLifetimeOrderStats();
        } catch (error) {
          console.warn('[refreshLifetimeOrderStats]', error);
          showToast('Không thể cập nhật thống kê toàn thời gian. Vui lòng tải lại trang.', true);
        }
      }

      function renderWebStats() {
        const kpiWrap = document.getElementById('web-stats-kpis');
        const topFoodsTbody = document.getElementById('stats-top-foods-tbody');
        const catListWrap = document.getElementById('stats-categories-list');
        const payWrap = document.getElementById('stats-payment-methods');
        const dailyChartWrap = document.getElementById('stats-daily-chart');
        const statusBreakWrap = document.getElementById('stats-order-status-breakdown');
        const topCustWrap = document.getElementById('stats-top-customers');
        if (!kpiWrap) return;
        renderLifetimeOrderStats();

        const range = document.getElementById('stats-range-filter')?.value || 'all';
        const fromDate = document.getElementById('stats-date-from')?.value || '';
        const toDate = document.getElementById('stats-date-to')?.value || '';
        const todayKey = vietnamDateKey(new Date());
        let minKey = '';
        let maxKey = '';

        if (range === 'custom' || fromDate || toDate) {
          minKey = fromDate;
          maxKey = toDate;
        } else if (range === 'today') {
          minKey = todayKey;
          maxKey = todayKey;
        } else if (range === '7d') {
          const [y, m, d] = todayKey.split('-').map(Number);
          minKey = new Date(Date.UTC(y, m - 1, d) - 6 * 86400000).toISOString().slice(0, 10);
          maxKey = todayKey;
        } else if (range === '30d') {
          const [y, m, d] = todayKey.split('-').map(Number);
          minKey = new Date(Date.UTC(y, m - 1, d) - 29 * 86400000).toISOString().slice(0, 10);
          maxKey = todayKey;
        } else if (range === 'month') {
          minKey = todayKey.slice(0, 8) + '01';
          maxKey = todayKey;
        }

        const filteredOrders = (data.orders || []).filter((o) => {
          if (!minKey && !maxKey) return true;
          const dk = orderDateKey(o);
          if (!dk) return false;
          if (minKey && dk < minKey) return false;
          if (maxKey && dk > maxKey) return false;
          return true;
        });

        const validOrders = filteredOrders.filter((o) => !isCancelledOrder(o));
        const cancelledOrders = filteredOrders.filter((o) => isCancelledOrder(o));
        const completedOrders = validOrders.filter((o) => {
          const s = String(o.status || '').toLowerCase();
          return s.includes('đã giao') || s === 'delivered' || s === 'completed';
        });
        const totalRevenue = validOrders.reduce((s, o) => s + (Number(o.total) || 0), 0);
        const completedRevenue = completedOrders.reduce((s, o) => s + (Number(o.total) || 0), 0);
        const avgOrderVal = validOrders.length > 0 ? Math.round(totalRevenue / validOrders.length) : 0;
        const cancelRate = filteredOrders.length > 0 ? Math.round((cancelledOrders.length / filteredOrders.length) * 100) : 0;
        const completeRate = filteredOrders.length > 0 ? Math.round((completedOrders.length / filteredOrders.length) * 100) : 0;

        const foodStatsMap = new Map();
        const catStatsMap = new Map();
        const dailyRevMap = new Map();
        const custStatsMap = new Map();
        const productLookup = new Map();
        (data.products || []).forEach((p) => {
          productLookup.set(String(p.id), p);
          productLookup.set(String(p.name || '').toLowerCase(), p);
        });

        let totalItemsSold = 0;
        validOrders.forEach((o) => {
          const dk = orderDateKey(o) || new Date(o.createdAt || Date.now()).toISOString().slice(0, 10);
          const dPrev = dailyRevMap.get(dk) || { date: dk, revenue: 0, count: 0 };
          dPrev.revenue += Number(o.total) || 0;
          dPrev.count += 1;
          dailyRevMap.set(dk, dPrev);

          const custName = o.customer || o.recipient?.name || 'Khách vãng lai';
          const cUser = custStatsMap.get(custName) || { name: custName, orders: 0, spent: 0 };
          cUser.orders += 1;
          cUser.spent += Number(o.total) || 0;
          custStatsMap.set(custName, cUser);

          const items = Array.isArray(o.items) ? o.items : [];
          items.forEach((it) => {
            const qty = Number(it.qty || it.quantity || 1);
            const name = it.name || it.product_name || 'Món ăn';
            const price = Number(it.price || it.unit_price || 0);
            const lineTotal = Number(it.subtotal || (price * qty)) || 0;
            totalItemsSold += qty;

            const prev = foodStatsMap.get(name) || { name, qty: 0, revenue: 0, category: 'Khác' };
            const cleanName = String(name).replace(/\s*\([^)]*\)\s*/g, ' ').trim().toLowerCase();
            let prod = productLookup.get(String(it.id || it.product_id || '')) || productLookup.get(name.toLowerCase()) || productLookup.get(cleanName);
            if (!prod && cleanName) {
              prod = (data.products || []).find((p) => {
                const pn = String(p.name || '').toLowerCase();
                return pn && (cleanName.includes(pn) || pn.includes(cleanName));
              });
            }
            if (it.category || it.category_name) {
              prev.category = it.category || it.category_name;
            } else if (prod && prod.category) {
              prev.category = prod.category;
            } else if (prev.category === 'Khác') {
              const nm = cleanName || name.toLowerCase();
              if (/burger|gà|wing|nugget|khoai tây/.test(nm)) prev.category = 'Burger & Gà Rán';
              else if (/cơm|phở|bún|hủ tiếu|cháo|xôi|canh/.test(nm)) prev.category = 'Cơm & Món Việt';
              else if (/pizza|mì ý|spaghetti|nui|lasagna/.test(nm)) prev.category = 'Pizza & Mỳ Ý';
              else if (/trà|cà phê|nước|sinh tố|sữa|pepsi|coca/.test(nm)) prev.category = 'Trà Sữa & Đồ Uống';
              else if (/sushi|sashimi|udon|ramen|nigiri|gyudon|unadon/.test(nm)) prev.category = 'Sushi & Món Nhật';
              else if (/salad|poke|detox|ức gà/.test(nm)) prev.category = 'Salad & Healthy';
              else if (/bánh|tiramisu|macaron|tàu hũ|nem|bắp|phô mai que/.test(nm)) prev.category = 'Ăn Vặt & Bánh';
            }
            prev.qty += qty;
            prev.revenue += lineTotal;
            foodStatsMap.set(name, prev);

            const catName = prev.category || 'Khác';
            const cPrev = catStatsMap.get(catName) || { name: catName, qty: 0, revenue: 0 };
            cPrev.qty += qty;
            cPrev.revenue += lineTotal;
            catStatsMap.set(catName, cPrev);
          });
        });

        const activeFoodsCount = (data.products || []).filter((p) => p.status === 'Đang bán').length;
        const totalFoodsCount = (data.products || []).length;

        kpiWrap.innerHTML = `
          <div class="st-kpi-card">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Tổng Doanh Thu (Hợp Lệ)</div>
              <div class="st-kpi-icon is-emerald">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
              </div>
            </div>
            <div class="st-kpi-value" style="color:#059669;">${money(totalRevenue)}</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill">${validOrders.length} đơn</span>
              <span>trên tổng ${filteredOrders.length} đơn</span>
            </div>
          </div>

          <div class="st-kpi-card is-blue">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Tiền Đã Hoàn Thành Giao</div>
              <div class="st-kpi-icon is-blue">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
              </div>
            </div>
            <div class="st-kpi-value" style="color:#1d4ed8;">${money(completedRevenue)}</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill is-blue">${completeRate}%</span>
              <span>hoàn thành (${completedOrders.length} đơn)</span>
            </div>
          </div>

          <div class="st-kpi-card is-orange">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Tổng Món Ăn Đã Bán</div>
              <div class="st-kpi-icon is-orange">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
              </div>
            </div>
            <div class="st-kpi-value" style="color:#ea580c;">${new Intl.NumberFormat('vi-VN').format(totalItemsSold)} phần</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill is-orange">${activeFoodsCount}/${totalFoodsCount} món</span>
              <span>đang mở bán</span>
            </div>
          </div>

          <div class="st-kpi-card is-slate">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Giá Trị Đơn Trung Bình</div>
              <div class="st-kpi-icon is-indigo">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
              </div>
            </div>
            <div class="st-kpi-value">${money(avgOrderVal)}</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill is-red">Hủy ${cancelRate}%</span>
              <span>(${cancelledOrders.length} đơn hủy)</span>
            </div>
          </div>
        `;

        // Biểu đồ xu hướng doanh thu theo ngày
        if (dailyChartWrap) {
          const daysArr = [...dailyRevMap.values()].sort((a, b) => a.date.localeCompare(b.date)).slice(-31);
          const subEl = document.getElementById('stats-chart-subtitle');
          if (subEl) subEl.textContent = daysArr.length ? `${daysArr.length} ngày có phát sinh đơn` : 'Chưa có đơn';
          if (!daysArr.length) {
            dailyChartWrap.innerHTML = '<p style="color:#64748b; font-size:13px; margin:auto;">Chưa có dữ liệu doanh thu theo ngày trong khoảng lọc.</p>';
          } else {
            const maxDayRev = Math.max(...daysArr.map((d) => d.revenue), 1);
            dailyChartWrap.innerHTML = daysArr.map((d) => {
              const h = Math.max(12, Math.round((d.revenue / maxDayRev) * 150));
              const shortDate = d.date.slice(5).split('-').reverse().join('/');
              return `
                <div class="st-bar-col" title="${d.date}: ${money(d.revenue)} (${d.count} đơn)">
                  <span class="st-bar-val">${d.revenue >= 1000000 ? (d.revenue / 1000000).toFixed(1) + 'M' : Math.round(d.revenue / 1000) + 'k'}</span>
                  <div class="st-bar-fill" style="height:${h}px;"></div>
                  <span class="st-bar-date">${shortDate}</span>
                </div>
              `;
            }).join('');
          }
        }

        // Phân bổ trạng thái đơn hàng
        if (statusBreakWrap) {
          const stBuckets = [
            { label: 'Chờ xác nhận / Thanh toán', color: '#f59e0b', count: 0, revenue: 0 },
            { label: 'Đang chuẩn bị', color: '#3b82f6', count: 0, revenue: 0 },
            { label: 'Đang giao hàng', color: '#8b5cf6', count: 0, revenue: 0 },
            { label: 'Giao thành công', color: '#10b981', count: 0, revenue: 0 },
            { label: 'Đã hủy', color: '#ef4444', count: 0, revenue: 0 }
          ];
          filteredOrders.forEach((o) => {
            const s = String(o.status || '').toLowerCase();
            const amt = Number(o.total) || 0;
            let idx = 0;
            if (s.includes('hủy') || s === 'cancelled') idx = 4;
            else if (s.includes('đã giao') || s === 'delivered' || s === 'completed') idx = 3;
            else if (s.includes('đang giao') || s === 'delivering') idx = 2;
            else if (s.includes('chuẩn bị') || s === 'preparing') idx = 1;
            stBuckets[idx].count++;
            stBuckets[idx].revenue += amt;
          });
          const tot = Math.max(filteredOrders.length, 1);
          const summaryHtml = `
            <div style="display:flex; justify-content:space-between; align-items:center; font-size:12.5px; color:#475569; margin-bottom:8px; background:#f8fafc; padding:7px 10px; border-radius:8px; border:1px solid #e2e8f0;">
              <span>Tổng số đơn trong kỳ:</span>
              <strong style="color:#0f172a; font-size:13px;">${filteredOrders.length} đơn hàng</strong>
            </div>
          `;
          statusBreakWrap.innerHTML = summaryHtml + (filteredOrders.length ? '' : '<p style="color:#64748b; font-size:13px; margin:8px 0 12px;">Chưa có đơn hàng nào trong khoảng thời gian này.</p>') + stBuckets.map((b) => {
            const pct = Math.round((b.count / tot) * 100);
            return `
              <div class="st-status-row" style="margin-bottom:10px;">
                <div class="st-status-meta" style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                  <span class="st-status-name" style="font-weight:600; color:#1e293b;">
                    <span class="st-status-dot" style="background:${b.color};"></span>
                    ${b.label}
                  </span>
                  <span style="text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap;">
                    <strong style="color:#0f172a;">${b.count} đơn</strong>
                    <span style="color:#64748b; font-weight:600; font-size:12px;">(${pct}%)</span>
                    <span style="color:#059669; font-weight:700; font-size:12px; margin-left:6px;">${money(b.revenue)}</span>
                  </span>
                </div>
                <div class="st-progress-track">
                  <div style="width:${pct}%; height:100%; background:${b.color}; border-radius:999px; transition:width 0.3s ease;"></div>
                </div>
              </div>
            `;
          }).join('');
        }

        const topFoods = [...foodStatsMap.values()].sort((a, b) => b.revenue - a.revenue || b.qty - a.qty).slice(0, 12);
        lastStatsExportRows = topFoods;
        const totalFoodRev = topFoods.reduce((s, f) => s + f.revenue, 0) || 1;
        if (topFoodsTbody) {
          topFoodsTbody.innerHTML = topFoods.length
            ? topFoods.map((f, i) => {
              const share = Math.round((f.revenue / totalFoodRev) * 100);
              const rankCls = i === 0 ? 'rank-1' : (i === 1 ? 'rank-2' : (i === 2 ? 'rank-3' : ''));
              return `
                <tr>
                  <td><span class="st-rank-badge ${rankCls}">${i + 1}</span></td>
                  <td>
                    <div style="font-weight:700; color:#0f172a;">${escapeHtml(f.name)}</div>
                    <div style="font-size:11.5px; color:#64748b; margin-top:2px;">${escapeHtml(f.category)}</div>
                  </td>
                  <td style="text-align:right; font-weight:700; color:#334155;">${f.qty}</td>
                  <td style="text-align:right; font-weight:800; color:#059669;">${money(f.revenue)}</td>
                  <td style="text-align:right; min-width:86px;">
                    <div style="font-weight:700; color:#475569; font-size:12px;">${share}%</div>
                    <div class="st-progress-track" style="height:4px; margin-top:4px;">
                      <div style="width:${share}%; height:100%; background:#10b981; border-radius:999px;"></div>
                    </div>
                  </td>
                </tr>
              `;
            }).join('')
            : '<tr><td colspan="5" style="text-align:center; padding:1.75rem; color:#64748b;">Chưa có dữ liệu món ăn trong khoảng thời gian này.</td></tr>';
        }

        const catArr = [...catStatsMap.values()].sort((a, b) => b.revenue - a.revenue);
        const catTotalRev = Math.max(catArr.reduce((s, c) => s + c.revenue, 0), 1);
        const catTotalQty = catArr.reduce((s, c) => s + c.qty, 0);
        const catColors = ['#f97316', '#3b82f6', '#10b981', '#8b5cf6', '#ec4899', '#f59e0b', '#06b6d4', '#64748b'];
        if (catListWrap) {
          if (!catArr.length) {
            catListWrap.innerHTML = '<p style="color:#64748b; font-size:13px; margin:0;">Chưa có dữ liệu danh mục trong khoảng thời gian này.</p>';
          } else {
            const catSummary = `
              <div style="display:flex; justify-content:space-between; align-items:center; font-size:12.5px; color:#475569; margin-bottom:8px; background:#f8fafc; padding:7px 10px; border-radius:8px; border:1px solid #e2e8f0;">
                <span>Tổng doanh thu theo món (${catTotalQty} phần):</span>
                <strong style="color:#0f172a; font-size:13px;">${money(catArr.reduce((s, c) => s + c.revenue, 0))}</strong>
              </div>
            `;
            catListWrap.innerHTML = catSummary + catArr.map((c, idx) => {
              const pct = Math.round((c.revenue / catTotalRev) * 100);
              const col = catColors[idx % catColors.length];
              return `
                <div class="st-status-row" style="margin-bottom:10px;">
                  <div class="st-status-meta" style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                    <span class="st-status-name" style="font-weight:700; color:#1e293b;">
                      <span class="st-status-dot" style="background:${col};"></span>
                      ${escapeHtml(c.name)} <span style="color:#64748b; font-weight:500; font-size:12px;">(${c.qty} phần)</span>
                    </span>
                    <span style="text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap;">
                      <strong style="color:#0f172a;">${money(c.revenue)}</strong>
                      <span style="color:#64748b; font-weight:600; font-size:12px;">(${pct}%)</span>
                    </span>
                  </div>
                  <div class="st-progress-track" style="height:8px;">
                    <div style="width:${Math.max(pct, 2)}%; height:100%; background:${col}; border-radius:999px; transition:width 0.3s ease;"></div>
                  </div>
                </div>
              `;
            }).join('');
          }
        }

        if (payWrap) {
          let codTotal = 0, codCount = 0, bankTotal = 0, bankCount = 0;
          validOrders.forEach((o) => {
            const m = String(o.paymentMethod || 'cod').toLowerCase();
            if (m === 'banking' || m === 'momo' || m === 'qr') {
              bankTotal += Number(o.total) || 0;
              bankCount++;
            } else {
              codTotal += Number(o.total) || 0;
              codCount++;
            }
          });
          const payTotal = Math.max(codTotal + bankTotal, 1);
          const codPct = Math.round((codTotal / payTotal) * 100);
          const bankPct = Math.round((bankTotal / payTotal) * 100);
          payWrap.innerHTML = `
            <div class="st-pay-grid">
              <div class="st-pay-card">
                <div style="display:flex; justify-content:space-between; align-items:center; font-size:11.5px; font-weight:700; color:#475569;">
                  <span>TIỀN MẶT (COD)</span>
                  <span style="color:#64748b;">${codPct}%</span>
                </div>
                <div style="font-size:1.18rem; font-weight:800; color:#0f172a; margin:5px 0 3px; font-variant-numeric:tabular-nums;">${money(codTotal)}</div>
                <div style="font-size:12px; color:#64748b;">${codCount} đơn hàng</div>
              </div>
              <div class="st-pay-card is-bank">
                <div style="display:flex; justify-content:space-between; align-items:center; font-size:11.5px; font-weight:700; color:#15803d;">
                  <span>CHUYỂN KHOẢN / QR</span>
                  <span>${bankPct}%</span>
                </div>
                <div style="font-size:1.18rem; font-weight:800; color:#166534; margin:5px 0 3px; font-variant-numeric:tabular-nums;">${money(bankTotal)}</div>
                <div style="font-size:12px; color:#15803d;">${bankCount} đơn hàng</div>
              </div>
            </div>
          `;
        }

        if (topCustWrap) {
          const topCusts = [...custStatsMap.values()].sort((a, b) => b.spent - a.spent).slice(0, 5);
          topCustWrap.innerHTML = topCusts.length
            ? topCusts.map((c, idx) => {
              const ini = (c.name || 'K').trim().charAt(0).toUpperCase();
              return `
                <div class="st-cust-row">
                  <div class="st-cust-left">
                    <div class="st-cust-avatar">${escapeHtml(ini)}</div>
                    <div style="min-width:0;">
                      <div style="font-weight:700; color:#0f172a; font-size:13px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${idx + 1}. ${escapeHtml(c.name)}</div>
                      <div style="font-size:11.5px; color:#64748b;">${c.orders} đơn hàng</div>
                    </div>
                  </div>
                  <strong style="color:#059669; font-size:13px; font-variant-numeric:tabular-nums; white-space:nowrap;">${money(c.spent)}</strong>
                </div>
              `;
            }).join('')
            : '<p style="color:#64748b; font-size:13px; margin:0;">Chưa có dữ liệu khách hàng.</p>';
        }
      }

      document.getElementById('btn-stats-export-csv')?.addEventListener('click', () => {
        const rows = [['STT', 'Mon An', 'Danh Muc', 'So Luong Ban', 'Doanh Thu (VND)']];
        lastStatsExportRows.forEach((r, idx) => {
          rows.push([idx + 1, `"${String(r.name).replace(/"/g, '""')}"`, `"${String(r.category).replace(/"/g, '""')}"`, r.qty, r.revenue]);
        });
        const csvContent = '\uFEFF' + rows.map((r) => r.join(',')).join('\n');
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `thong-ke-fastfood-${new Date().toISOString().slice(0, 10)}.csv`;
        a.click();
        URL.revokeObjectURL(url);
        showToast('Đã xuất báo cáo thống kê CSV!');
      });

      document.getElementById('stats-range-filter')?.addEventListener('change', (e) => {
        const val = e.target.value;
        const fromEl = document.getElementById('stats-date-from');
        const toEl = document.getElementById('stats-date-to');
        const todayKey = vietnamDateKey(new Date());
        const [y, m, d] = todayKey.split('-').map(Number);
        if (val === 'all') {
          if (fromEl) fromEl.value = '';
          if (toEl) toEl.value = '';
        } else if (val === 'today') {
          if (fromEl) fromEl.value = todayKey;
          if (toEl) toEl.value = todayKey;
        } else if (val === '7d') {
          if (fromEl) fromEl.value = new Date(Date.UTC(y, m - 1, d) - 6 * 86400000).toISOString().slice(0, 10);
          if (toEl) toEl.value = todayKey;
        } else if (val === '30d') {
          if (fromEl) fromEl.value = new Date(Date.UTC(y, m - 1, d) - 29 * 86400000).toISOString().slice(0, 10);
          if (toEl) toEl.value = todayKey;
        } else if (val === 'month') {
          if (fromEl) fromEl.value = todayKey.slice(0, 8) + '01';
          if (toEl) toEl.value = todayKey;
        }
        renderWebStats();
      });

      ['stats-date-from', 'stats-date-to'].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', () => {
          const rangeEl = document.getElementById('stats-range-filter');
          if (rangeEl) rangeEl.value = 'custom';
          renderWebStats();
        });
      });

      document.getElementById('btn-stats-reset')?.addEventListener('click', () => {
        document.getElementById('stats-range-filter').value = 'all';
        document.getElementById('stats-date-from').value = '';
        document.getElementById('stats-date-to').value = '';
        renderWebStats();
      });

      // === Milestone 4: Membership Management & Dynamic Configuration Logic ===
      const membershipSection = document.getElementById('membership-section');
      let membershipLoaded = false;
      let membershipPage = 1;
      let membershipSearchTerm = '';
      let membershipTierFilter = '';
      let membershipMembers = [];
      let loyaltyConfigLoaded = false;

      function getTierBadgeHtml(tierCode) {
        const code = String(tierCode || 'BRONZE').toUpperCase();
        const map = {
          BRONZE:  { label: 'Đồng', cls: 'tier-badge-bronze' },
          SILVER:  { label: 'Bạc', cls: 'tier-badge-silver' },
          GOLD:    { label: 'Vàng', cls: 'tier-badge-gold' },
          DIAMOND: { label: 'Kim Cương', cls: 'tier-badge-diamond' }
        };
        const resolvedCode = map[code] ? code : 'BRONZE';
        const t = map[resolvedCode];
        return `<span class="tier-badge ${t.cls}">${ffTierSvg(resolvedCode, 14)}<span>${t.label}</span></span>`;
      }

      window.loadMembershipData = async function(page = 1) {
        membershipPage = page;
        const tbody = document.getElementById('membership-table-body');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="7" class="empty-state">Đang tải dữ liệu thành viên...</td></tr>';

        try {
          const params = new URLSearchParams({
            action: 'get_loyalty_members',
            page: String(membershipPage),
            tier: membershipTierFilter,
            search: membershipSearchTerm
          });
          const res = await fetch(`api.php?${params.toString()}`);
          const result = await res.json();

          if (result.success && result.data) {
            membershipMembers = result.data.members || [];
            const pagination = result.data.pagination || { page: 1, limit: 10, total: 0, totalPages: 1 };
            const summary = result.data.summary || { totalMembers: 0, totalPoints: 0, vipCount: 0 };

            // Update header summary pills
            const totalEl = document.getElementById('mem-stat-total');
            const ptsEl = document.getElementById('mem-stat-points');
            const vipEl = document.getElementById('mem-stat-vip');
            if (totalEl) totalEl.textContent = new Intl.NumberFormat('vi-VN').format(summary.totalMembers || 0);
            if (ptsEl) ptsEl.innerHTML = `<span>${new Intl.NumberFormat('vi-VN').format(summary.totalPoints || 0)}</span> ${ffIcon('coin', 16)}`;
            if (vipEl) vipEl.textContent = new Intl.NumberFormat('vi-VN').format(summary.vipCount || 0);

            renderMembershipTable(membershipMembers);
            renderMembershipPagination(pagination);
            membershipLoaded = true;
          } else {
            tbody.innerHTML = `<tr><td colspan="7" class="empty-state">${escapeHtml(result.message || 'Không thể tải danh sách thành viên.')}</td></tr>`;
          }
        } catch (err) {
          tbody.innerHTML = `<tr><td colspan="7" class="empty-state">Lỗi kết nối: ${escapeHtml(err.message)}</td></tr>`;
        }
      };

      function renderMembershipTable(members) {
        const tbody = document.getElementById('membership-table-body');
        if (!tbody) return;

        if (!members.length) {
          tbody.innerHTML = '<tr><td colspan="7" class="empty-state">Không tìm thấy thành viên nào phù hợp với bộ lọc.</td></tr>';
          return;
        }

        tbody.innerHTML = members.map((m) => {
          const initial = (m.full_name || 'U').trim().charAt(0).toUpperCase();
          return `
            <tr>
              <td style="font-weight:700; color:#64748b;">#${escapeHtml(m.id)}</td>
              <td>
                <div class="mem-cell-user">
                  <div class="mem-avatar">${escapeHtml(initial)}</div>
                  <div class="mem-details">
                    <strong>${escapeHtml(m.full_name || 'Chưa đặt tên')}</strong>
                    <small>${escapeHtml(m.phone || 'Chưa có SĐT')} • ${escapeHtml(m.email || '')}</small>
                  </div>
                </div>
              </td>
              <td style="text-align: center;">${getTierBadgeHtml(m.member_tier)}</td>
              <td style="text-align: right;"><strong style="color:#ea580c; font-size:13px; display:inline-flex; align-items:center; gap:4px;"><span>${new Intl.NumberFormat('vi-VN').format(m.points_balance || 0)}</span> ${ffIcon('coin', 14)}</strong></td>
              <td style="text-align: right;"><strong style="color:#0f172a; font-size:13px;">${money(m.total_spent || 0)}</strong></td>
              <td style="text-align: center; color:#64748b; font-size:12px; white-space:nowrap;">${m.created_at ? formatVietnamDateTime(m.created_at) : '—'}</td>
              <td style="text-align: right;">
                <div class="row-actions" style="justify-content: flex-end;">
                  ${isAdminUser ? `
                    <button type="button" class="action-button edit-tier" onclick="window.openEditMemberLoyaltyModal(${m.id})" title="Sửa thông tin &amp; Thăng hạng thành viên">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11z"/></svg>Sửa
                    </button>
                  ` : ''}
                  <button type="button" class="action-button" onclick="window.openPointsHistoryModal(${m.id})">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 8v4l3 3m6-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0z"/></svg>Lịch sử điểm
                  </button>
                </div>
              </td>
            </tr>
          `;
        }).join('');
      }

      function renderMembershipPagination(pagination) {
        const resCount = document.getElementById('member-result-count');
        const container = document.getElementById('member-pagination');
        if (!resCount || !container) return;

        const total = Number(pagination.total) || 0;
        const page = Number(pagination.page) || 1;
        const limit = Number(pagination.limit) || 10;
        const totalPages = Number(pagination.totalPages || pagination.total_pages) || 1;

        const from = total > 0 ? (page - 1) * limit + 1 : 0;
        const to = Math.min(page * limit, total);
        resCount.textContent = `Hiển thị ${from}–${to} trong tổng số ${total} thành viên`;

        const buttons = [
          `<button class="page-button" type="button" ${page <= 1 ? 'disabled' : ''} onclick="window.loadMembershipData(${page - 1})">‹</button>`
        ];

        for (let p = 1; p <= totalPages; p++) {
          if (totalPages > 5 && p > 2 && p < totalPages - 1 && Math.abs(p - page) > 1) {
            if (p === 3 || p === totalPages - 2) buttons.push('<span class="pagination-ellipsis">…</span>');
            continue;
          }
          buttons.push(`<button class="page-button${p === page ? ' current' : ''}" type="button" onclick="window.loadMembershipData(${p})">${p}</button>`);
        }

        buttons.push(`<button class="page-button" type="button" ${page >= totalPages ? 'disabled' : ''} onclick="window.loadMembershipData(${page + 1})">›</button>`);
        container.innerHTML = buttons.join('');
      }

      window.openPointsHistoryModal = async function(userId) {
        const dialog = document.getElementById('points-history-dialog');
        const tbody = document.getElementById('points-history-table-body');
        if (!dialog || !tbody) return;

        dialog.showModal();
        tbody.innerHTML = '<tr><td colspan="5" class="empty-state">Đang tải lịch sử giao dịch...</td></tr>';

        try {
          const res = await fetch(`api.php?action=get_member_loyalty_history&user_id=${userId}`);
          const result = await res.json();

          if (result.success && result.data) {
            const u = result.data.user || {};
            const txs = result.data.history || result.data.transactions || [];

            document.getElementById('points-dialog-title').innerHTML = `<span style="color:#ea580c;display:inline-flex;">${ffIcon('history', 18)}</span><span>Lịch Sử Điểm Thưởng - ${escapeHtml(u.name || u.full_name || 'Thành viên')}</span>`;
            document.getElementById('pts-avatar').textContent = (u.name || u.full_name || 'U').trim().charAt(0).toUpperCase();
            document.getElementById('pts-name').textContent = u.name || u.full_name || 'Chưa đặt tên';
            document.getElementById('pts-email').textContent = `${u.phone || ''} • ${u.email || ''}`;
            const tierBadgeEl = document.getElementById('pts-tier-badge');
            if (tierBadgeEl) tierBadgeEl.outerHTML = `<span id="pts-tier-badge">${getTierBadgeHtml(u.tier || u.member_tier)}</span>`;
            document.getElementById('pts-balance').innerHTML = `<span>${new Intl.NumberFormat('vi-VN').format(u.points || u.points_balance || 0)}</span> ${ffIcon('coin', 14)}`;
            document.getElementById('pts-spent').textContent = money(u.total_spent || 0);

            if (!txs.length) {
              tbody.innerHTML = '<tr><td colspan="5" class="empty-state">Thành viên chưa có giao dịch điểm nào.</td></tr>';
              return;
            }

            const txTypeMap = {
              EARN: { label: 'Tích điểm đơn', cls: 'tx-type-earn' },
              REDEEM_CHECKOUT: { label: 'Giảm giá đơn', cls: 'tx-type-redeem' },
              REDEEM_VOUCHER: { label: 'Đổi voucher', cls: 'tx-type-voucher' },
              REFUND_RESTORE: { label: 'Hoàn điểm hủy', cls: 'tx-type-restore' },
              REFUND_REVOKE: { label: 'Thu hồi điểm', cls: 'tx-type-revoke' },
              ADMIN_ADJUST: { label: 'Điều chỉnh', cls: 'tx-type-adjust' }
            };

            tbody.innerHTML = txs.map((tx) => {
              const typeInfo = txTypeMap[tx.transaction_type] || { label: tx.transaction_type, cls: 'tx-type-adjust' };
              const pts = Number(tx.points) || 0;
              const ptsDisplay = pts > 0
                ? `<span class="pts-positive">+${pts}</span>`
                : (pts < 0 ? `<span class="pts-negative">${pts}</span>` : `<span style="color:#64748b; font-weight:700;">0</span>`);

              return `
                <tr>
                  <td style="color:#64748b;">${tx.created_at ? formatVietnamDateTime(tx.created_at) : '—'}</td>
                  <td><span class="tx-type-tag ${typeInfo.cls}">${typeInfo.label}</span></td>
                  <td>${ptsDisplay}</td>
                  <td>${escapeHtml(tx.description || (tx.order_code ? `Đơn hàng #${tx.order_code}` : 'Giao dịch điểm'))}</td>
                  <td style="text-align: right; font-weight:700;"><span style="display:inline-flex;align-items:center;gap:4px;"><span>${new Intl.NumberFormat('vi-VN').format(tx.balance_after)}</span> ${ffIcon('coin', 13)}</span></td>
                </tr>
              `;
            }).join('');
          } else {
            tbody.innerHTML = `<tr><td colspan="5" class="empty-state">${escapeHtml(result.message || 'Lỗi khi tải lịch sử điểm.')}</td></tr>`;
          }
        } catch (err) {
          tbody.innerHTML = `<tr><td colspan="5" class="empty-state">Lỗi kết nối: ${escapeHtml(err.message)}</td></tr>`;
        }
      };

      async function loadLoyaltyConfig() {
        try {
          const res = await fetch('api.php?action=get_loyalty_config');
          const result = await res.json();
          if (result.success && result.data) {
            const tiers = result.data.tiers || {};
            const settings = result.data.settings || {};

            // Populate thresholds
            if (tiers.SILVER && document.getElementById('cfg-silver-min-spent')) {
              document.getElementById('cfg-silver-min-spent').value = tiers.SILVER.min_spent || 1000000;
            }
            if (tiers.GOLD && document.getElementById('cfg-gold-min-spent')) {
              document.getElementById('cfg-gold-min-spent').value = tiers.GOLD.min_spent || 3000000;
            }
            if (tiers.DIAMOND && document.getElementById('cfg-diamond-min-spent')) {
              document.getElementById('cfg-diamond-min-spent').value = tiers.DIAMOND.min_spent || 5000000;
            }

            // Populate ratios
            if (tiers.BRONZE && document.getElementById('cfg-bronze-ratio')) {
              document.getElementById('cfg-bronze-ratio').value = tiers.BRONZE.point_ratio ?? tiers.BRONZE.points_ratio ?? 1.0;
            }
            if (tiers.SILVER && document.getElementById('cfg-silver-ratio')) {
              document.getElementById('cfg-silver-ratio').value = tiers.SILVER.point_ratio ?? tiers.SILVER.points_ratio ?? 1.5;
            }
            if (tiers.GOLD && document.getElementById('cfg-gold-ratio')) {
              document.getElementById('cfg-gold-ratio').value = tiers.GOLD.point_ratio ?? tiers.GOLD.points_ratio ?? 2.0;
            }
            if (tiers.DIAMOND && document.getElementById('cfg-diamond-ratio')) {
              document.getElementById('cfg-diamond-ratio').value = tiers.DIAMOND.point_ratio ?? tiers.DIAMOND.points_ratio ?? 3.0;
            }

            // Populate settings
            if (document.getElementById('cfg-point-to-vnd')) {
              document.getElementById('cfg-point-to-vnd').value = settings.point_to_vnd_rate || 100;
            }
            if (document.getElementById('cfg-spending-step')) {
              document.getElementById('cfg-spending-step').value = settings.spending_step_vnd || 10000;
            }
            if (document.getElementById('cfg-min-redeem-points')) {
              document.getElementById('cfg-min-redeem-points').value = settings.min_redeem_points || 100;
            }

            // RBAC UI Enforcement
            const noticeContainer = document.getElementById('loyalty-role-notice-container');
            const saveBtn = document.getElementById('btn-save-loyalty-config');
            if (!isAdminUser) {
              // Staff view-only mode
              document.querySelectorAll('.loyalty-cfg-input').forEach((input) => input.disabled = true);
              if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.style.opacity = '0.5';
                saveBtn.style.cursor = 'not-allowed';
                saveBtn.title = 'Chỉ Quản trị viên mới có quyền cập nhật cấu hình';
              }
              if (noticeContainer) {
                noticeContainer.innerHTML = `
                  <div class="loyalty-role-notice">
                    <span style="display:inline-flex;color:#ea580c;">${ffIcon('shield', 20)}</span>
                    <div>
                      <strong>Chế độ Xem (Nhân viên hỗ trợ - Staff)</strong>
                      <p>Bạn có quyền xem thông tin cấp bậc và tỷ lệ tích điểm. Chỉ Quản Trị Viên (Admin) mới có quyền thay đổi cấu hình hệ thống.</p>
                    </div>
                  </div>
                `;
              }
            }
            loyaltyConfigLoaded = true;
          }
        } catch (err) {
          console.error('Lỗi khi tải cấu hình loyalty:', err);
        }
      }

      async function saveLoyaltyConfig() {
        if (!isAdminUser) {
          showToast('Từ chối quyền: Chỉ Quản trị viên mới có thể cập nhật cấu hình.', true);
          return;
        }

        const saveBtn = document.getElementById('btn-save-loyalty-config');
        const alertBanner = document.getElementById('loyalty-config-alert');
        saveBtn.disabled = true;
        saveBtn.innerHTML = `${ffIcon('clock', 15)}<span>Đang lưu...</span>`;

        const payload = {
          action: 'save_loyalty_config',
          thresholds: {
            SILVER: parseFloat(document.getElementById('cfg-silver-min-spent').value) || 1000000,
            GOLD: parseFloat(document.getElementById('cfg-gold-min-spent').value) || 3000000,
            DIAMOND: parseFloat(document.getElementById('cfg-diamond-min-spent').value) || 5000000
          },
          ratios: {
            BRONZE: parseFloat(document.getElementById('cfg-bronze-ratio').value) || 1.0,
            SILVER: parseFloat(document.getElementById('cfg-silver-ratio').value) || 1.5,
            GOLD: parseFloat(document.getElementById('cfg-gold-ratio').value) || 2.0,
            DIAMOND: parseFloat(document.getElementById('cfg-diamond-ratio').value) || 3.0
          },
          settings: {
            point_to_vnd_rate: parseFloat(document.getElementById('cfg-point-to-vnd').value) || 100,
            spending_step_vnd: parseFloat(document.getElementById('cfg-spending-step').value) || 10000,
            min_redeem_points: parseInt(document.getElementById('cfg-min-redeem-points').value, 10) || 100
          }
        };

        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
          });
          const result = await res.json();

          if (result.success) {
            showToast('Đã lưu cấu hình Hạng & Điểm thưởng thành công!');
            try {
              new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'loyalty' });
            } catch (e) {}
            if (alertBanner) {
              alertBanner.className = 'loyalty-alert-banner success';
              alertBanner.innerHTML = `<span style="display:inline-flex;">${ffIcon('check', 15)}</span> <strong>Thành công!</strong> Cấu hình đã được lưu vào hệ thống và áp dụng ngay lập tức.`;
              alertBanner.hidden = false;
            }
          } else {
            showToast(result.message || 'Lỗi khi lưu cấu hình.', true);
            if (alertBanner) {
              alertBanner.className = 'loyalty-alert-banner error';
              alertBanner.innerHTML = `<span style="display:inline-flex;">${ffIcon('alert', 15)}</span> <strong>Lỗi:</strong> ${escapeHtml(result.message || 'Không thể lưu.')}`;
              alertBanner.hidden = false;
            }
          }
        } catch (err) {
          showToast('Lỗi kết nối: ' + err.message, true);
        } finally {
          saveBtn.disabled = false;
          saveBtn.innerHTML = `${ffIcon('save', 15)}<span>Lưu Cấu Hình</span>`;
        }
      }

      // Membership Tab switching
      document.getElementById('tab-btn-members')?.addEventListener('click', () => {
        document.getElementById('tab-btn-members').classList.add('active');
        document.getElementById('tab-btn-config').classList.remove('active');
        document.getElementById('membership-tab-ledger').hidden = false;
        document.getElementById('membership-tab-config').hidden = true;
      });
      document.getElementById('tab-btn-config')?.addEventListener('click', () => {
        document.getElementById('tab-btn-config').classList.add('active');
        document.getElementById('tab-btn-members').classList.remove('active');
        document.getElementById('membership-tab-config').hidden = false;
        document.getElementById('membership-tab-ledger').hidden = true;
        if (!loyaltyConfigLoaded) loadLoyaltyConfig();
      });

      // Member Search & Tier Filter
      let memberSearchTimeout = null;
      document.getElementById('member-search-input')?.addEventListener('input', (e) => {
        clearTimeout(memberSearchTimeout);
        memberSearchTimeout = setTimeout(() => {
          membershipSearchTerm = e.target.value.trim().toLocaleLowerCase('vi');
          loadMembershipData(1);
        }, 300);
      });
      document.getElementById('member-tier-filter')?.addEventListener('change', (e) => {
        membershipTierFilter = e.target.value;
        loadMembershipData(1);
      });
      document.getElementById('btn-refresh-members')?.addEventListener('click', () => {
        loadMembershipData(1);
      });

      // Modal Dialog close events
      const ptsDialog = document.getElementById('points-history-dialog');
      document.getElementById('btn-close-points-dialog')?.addEventListener('click', () => ptsDialog?.close());
      document.getElementById('btn-cancel-points-dialog')?.addEventListener('click', () => ptsDialog?.close());
      ptsDialog?.addEventListener('click', (e) => { if (e.target === ptsDialog) ptsDialog.close(); });

      // Member Edit / Tier Promotion Modal Logic
      const editMemDialog = document.getElementById('member-loyalty-edit-dialog');
      const editMemForm = document.getElementById('form-edit-member-loyalty');
      let currentEditingMember = null;

      function selectEditMemberTier(tierCode) {
        const code = String(tierCode || 'BRONZE').toUpperCase();
        const hiddenInput = document.getElementById('edit-mem-tier-value');
        if (hiddenInput) hiddenInput.value = code;

        const cards = document.querySelectorAll('#edit-mem-tier-grid .tier-select-card');
        let matchedMinSpent = 0;
        cards.forEach((btn) => {
          const isMatch = (btn.dataset.tier || '').toUpperCase() === code;
          btn.classList.toggle('is-selected', isMatch);
          if (isMatch) {
            matchedMinSpent = Number(btn.dataset.minSpent || 0);
          }
        });

        const syncChk = document.getElementById('edit-mem-sync-spent');
        const spentInput = document.getElementById('edit-mem-spent');
        const hintEl = document.getElementById('edit-mem-spent-hint');
        if (hintEl) {
          hintEl.textContent = `Mốc chuẩn của hạng ${code}: ${money(matchedMinSpent)}`;
        }
        if (syncChk?.checked && spentInput) {
          const baseSpent = Number(currentEditingMember?.total_spent || 0);
          spentInput.value = String(Math.max(baseSpent, matchedMinSpent));
        }
      }

      document.querySelectorAll('#edit-mem-tier-grid .tier-select-card').forEach((btn) => {
        btn.addEventListener('click', () => {
          selectEditMemberTier(btn.dataset.tier);
        });
      });

      document.getElementById('edit-mem-sync-spent')?.addEventListener('change', (e) => {
        const tierCode = document.getElementById('edit-mem-tier-value')?.value || 'BRONZE';
        const activeCard = document.querySelector(`#edit-mem-tier-grid .tier-select-card[data-tier="${tierCode}"]`);
        const minSpent = Number(activeCard?.dataset.minSpent || 0);
        const spentInput = document.getElementById('edit-mem-spent');
        if (spentInput) {
          const baseSpent = Number(currentEditingMember?.total_spent || 0);
          if (e.target.checked) {
            spentInput.value = String(Math.max(baseSpent, minSpent));
          } else {
            spentInput.value = String(Math.round(baseSpent));
          }
        }
      });

      document.querySelectorAll('#member-loyalty-edit-dialog .quick-pts-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          const add = Number(btn.dataset.addPts || 0);
          const ptsInput = document.getElementById('edit-mem-points');
          if (ptsInput) {
            ptsInput.value = String(Math.max(0, (Number(ptsInput.value) || 0) + add));
          }
        });
      });

      window.openEditMemberLoyaltyModal = async function(userId) {
        if (!editMemDialog) return;
        const member = membershipMembers.find((m) => Number(m.id) === Number(userId));
        if (!member) {
          showToast('Không tìm thấy dữ liệu thành viên.', true);
          return;
        }
        currentEditingMember = member;

        // Cập nhật mốc min_spent từ cấu hình hiện tại (nếu có)
        try {
          const cfgRes = await fetch('api.php?action=get_loyalty_config');
          const cfgJson = await cfgRes.json();
          if (cfgJson.success && cfgJson.data?.tiers) {
            const tiers = cfgJson.data.tiers;
            document.querySelectorAll('#edit-mem-tier-grid .tier-select-card').forEach((btn) => {
              const tc = (btn.dataset.tier || '').toUpperCase();
              if (tiers[tc]) {
                const ms = Number(tiers[tc].min_spent || 0);
                const ratio = Number(tiers[tc].point_ratio || 1);
                btn.dataset.minSpent = String(ms);
                const metaEl = btn.querySelector('.tier-select-meta');
                if (metaEl) {
                  metaEl.textContent = `x${ratio} điểm • ${ms >= 1000000 ? (ms / 1000000) + 'Tr' : money(ms)}`;
                }
              }
            });
          }
        } catch (e) {}

        document.getElementById('edit-mem-user-id').value = String(member.id);
        document.getElementById('edit-mem-avatar').textContent = (member.full_name || 'U').trim().charAt(0).toUpperCase();
        document.getElementById('edit-mem-name').textContent = member.full_name || 'Chưa đặt tên';
        document.getElementById('edit-mem-email').textContent = `${member.phone || 'Chưa có SĐT'} • ${member.email || ''}`;
        const curBadge = document.getElementById('edit-mem-current-tier-badge');
        if (curBadge) curBadge.outerHTML = `<span id="edit-mem-current-tier-badge">${getTierBadgeHtml(member.member_tier)}</span>`;

        document.getElementById('edit-mem-sync-spent').checked = false;
        document.getElementById('edit-mem-points').value = String(member.points_balance || 0);
        document.getElementById('edit-mem-spent').value = String(Math.round(Number(member.total_spent || 0)));
        document.getElementById('edit-mem-reason').value = '';

        selectEditMemberTier(member.member_tier || 'BRONZE');
        editMemDialog.showModal();
      };

      document.getElementById('btn-close-edit-member-dialog')?.addEventListener('click', () => editMemDialog?.close());
      document.getElementById('btn-cancel-edit-member-dialog')?.addEventListener('click', () => editMemDialog?.close());
      editMemDialog?.addEventListener('click', (e) => { if (e.target === editMemDialog) editMemDialog.close(); });

      editMemForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const saveBtn = document.getElementById('btn-save-edit-member');
        const userId = Number(document.getElementById('edit-mem-user-id')?.value || 0);
        const memberTier = document.getElementById('edit-mem-tier-value')?.value || 'BRONZE';
        const pointsBalance = Number(document.getElementById('edit-mem-points')?.value || 0);
        const totalSpent = Number(document.getElementById('edit-mem-spent')?.value || 0);
        const syncMinSpent = !!document.getElementById('edit-mem-sync-spent')?.checked;
        const reason = document.getElementById('edit-mem-reason')?.value.trim() || '';

        if (!userId) return;
        if (saveBtn) {
          saveBtn.disabled = true;
          saveBtn.innerHTML = `${ffIcon('clock', 15)}<span>Đang lưu...</span>`;
        }

        try {
          const res = await fetch('api.php?action=update_member_loyalty', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              action: 'update_member_loyalty',
              user_id: userId,
              member_tier: memberTier,
              points_balance: pointsBalance,
              total_spent: totalSpent,
              sync_min_spent: syncMinSpent,
              reason
            })
          });
          const result = await res.json();

          if (result.success) {
            showToast(result.message || 'Cập nhật hạng thành viên thành công!');
            editMemDialog?.close();
            await window.loadMembershipData(membershipPage);
            try {
              const ch = new BroadcastChannel('fastfood_realtime');
              ch.postMessage({ type: 'content:updated', collection: 'loyalty', userId });
              ch.postMessage({ type: 'content:updated', collection: 'vouchers', userId });
            } catch (err) {}
          } else {
            showToast(result.message || 'Không thể cập nhật thông tin thành viên.', true);
          }
        } catch (err) {
          showToast('Lỗi kết nối: ' + err.message, true);
        } finally {
          if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.innerHTML = `${ffIcon('save', 15)}<span>Lưu Thay Đổi</span>`;
          }
        }
      });

      // Save loyalty config button
      document.getElementById('btn-save-loyalty-config')?.addEventListener('click', saveLoyaltyConfig);

      // === Voucher Management (Voucher Shop & Sinh Nhật) Logic ===
      let vouchersLoaded = false;
      let adminVouchersList = [];
      const vcDialog = document.getElementById('voucher-admin-dialog');

      window.loadAdminVouchers = async function() {
        const tbody = document.getElementById('vouchers-table-body');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="7" class="empty-state">Đang tải danh sách voucher...</td></tr>';

        const searchVal = document.getElementById('vc-search-input')?.value.trim() || '';
        const typeVal = document.getElementById('vc-filter-type')?.value || '';
        const scopeVal = document.getElementById('vc-filter-scope')?.value || '';
        const tierVal = document.getElementById('vc-filter-tier')?.value || '';
        const statusVal = document.getElementById('vc-filter-status')?.value || '';

        const scSelect = document.getElementById('vc-filter-scope');
        const tierSelect = document.getElementById('vc-filter-tier');
        const stSelect = document.getElementById('vc-filter-status');
        const resetBtn = document.getElementById('vc-btn-reset-filters');
        const clearBtn = document.getElementById('vc-search-clear');

        if (clearBtn) clearBtn.style.display = searchVal ? 'flex' : 'none';
        if (scSelect) scSelect.classList.toggle('is-active-filter', Boolean(scopeVal));
        if (tierSelect) tierSelect.classList.toggle('is-active-filter', Boolean(tierVal));
        if (stSelect) stSelect.classList.toggle('is-active-filter', Boolean(statusVal));

        document.querySelectorAll('#vc-quick-tabs .vc-quick-tab').forEach(btn => {
          const bt = btn.getAttribute('data-quick-type') || '';
          const bs = btn.getAttribute('data-quick-scope') || '';
          btn.classList.toggle('active', bt === typeVal && bs === scopeVal);
        });

        const hasActiveFilter = Boolean(searchVal || typeVal || scopeVal || tierVal || statusVal);
        if (resetBtn) resetBtn.style.display = hasActiveFilter ? 'inline-flex' : 'none';

        try {
          const params = new URLSearchParams({
            action: 'get_admin_vouchers',
            search: searchVal,
            voucher_type: typeVal,
            min_member_tier: tierVal,
            is_active: statusVal
          });
          const res = await fetch(`api.php?${params.toString()}`);
          const result = await res.json();

          if (result.success && result.data) {
            adminVouchersList = result.data.vouchers || [];
            const stats = result.data.stats || {};

            const filteredRows = adminVouchersList.filter(v => {
              if (!scopeVal) return true;
              const vScope = v.applicable_scope === 'specific' ? 'specific' : 'all';
              return vScope === scopeVal;
            });

            const tEl = document.getElementById('vc-stat-total');
            const aEl = document.getElementById('vc-stat-active');
            const aSubEl = document.getElementById('vc-stat-active-sub');
            const uEl = document.getElementById('vc-stat-usages');
            const dEl = document.getElementById('vc-stat-discount');
            const bEl = document.getElementById('vc-stat-birthday');
            const navBadge = document.getElementById('vouchers-nav-badge');
            const resLbl = document.getElementById('vc-table-result-label');

            if (tEl) tEl.textContent = stats.total_vouchers || 0;
            if (aEl) aEl.textContent = stats.active_vouchers || 0;
            if (aSubEl) aSubEl.textContent = stats.active_vouchers || 0;
            if (uEl) uEl.textContent = stats.total_usages || 0;
            if (dEl) dEl.textContent = money(stats.total_discount || 0);
            if (bEl) bEl.textContent = stats.birthday_gifted || 0;
            if (navBadge) navBadge.textContent = stats.active_vouchers || stats.total_vouchers || 0;
            if (resLbl) resLbl.textContent = `Hiển thị ${filteredRows.length} / ${stats.total_vouchers || adminVouchersList.length} voucher`;

            renderAdminVouchersTable(filteredRows);
            vouchersLoaded = true;
          } else {
            tbody.innerHTML = `<tr><td colspan="7" class="empty-state">${escapeHtml(result.message || 'Không thể tải voucher.')}</td></tr>`;
          }
        } catch (err) {
          tbody.innerHTML = `<tr><td colspan="7" class="empty-state">Lỗi kết nối: ${escapeHtml(err.message)}</td></tr>`;
        }
      };

      window.copyVoucherCodeAdmin = function(code) {
        if (!code) return;
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(code).then(() => {
            showToast('Đã sao chép mã: ' + code);
          }).catch(() => {
            showToast('Mã voucher: ' + code);
          });
        } else {
          showToast('Mã voucher: ' + code);
        }
      };

      function renderAdminVouchersTable(vouchers) {
        const tbody = document.getElementById('vouchers-table-body');
        if (!tbody) return;

        if (!vouchers.length) {
          tbody.innerHTML = '<tr><td colspan="7" class="empty-state">Không tìm thấy voucher nào phù hợp với bộ lọc.</td></tr>';
          return;
        }

        tbody.innerHTML = vouchers.map(v => {
          const typeBadge = {
            percentage: `<span class="badge" style="background:#fff7ed; color:#ea580c; border:1px solid #fed7aa; font-weight:800; font-size:11px; display:inline-flex; align-items:center; gap:4px;">${ffIcon('percent', 12)} Giảm %</span>`,
            fixed: `<span class="badge" style="background:#fef3c7; color:#b45309; border:1px solid #fde68a; font-weight:800; font-size:11px; display:inline-flex; align-items:center; gap:4px;">${ffIcon('banknote', 12)} Giảm VND</span>`,
            free_shipping: `<span class="badge" style="background:#dcfce7; color:#15803d; border:1px solid #bbf7d0; font-weight:800; font-size:11px; display:inline-flex; align-items:center; gap:4px;">${ffIcon('truck', 12)} Freeship</span>`,
            bogo: `<span class="badge" style="background:#fce7f3; color:#be185d; border:1px solid #fbcfe8; font-weight:800; font-size:11px; display:inline-flex; align-items:center; gap:4px;">${ffIcon('gift', 12)} Mua 1 Tặng 1</span>`
          }[v.voucher_type] || '<span class="badge">Ưu đãi</span>';

          const discText = v.voucher_type === 'percentage'
            ? `<strong style="color:#ea580c; font-size:13.5px;">Giảm ${parseFloat(v.discount_value)}%</strong>`
            : (v.voucher_type === 'free_shipping'
              ? `<strong style="color:#15803d; font-size:13px;">Tối đa ${money(v.discount_value)}</strong>`
              : `<strong style="color:#ea580c; font-size:13.5px;">Giảm ${money(v.discount_value)}</strong>`);

          const minOrderNum = parseFloat(v.min_order_value || 0);
          const maxDiscNum = parseFloat(v.max_discount_amount || 0);
          const condParts = [];
          condParts.push(minOrderNum > 0 ? `Đơn từ ${money(minOrderNum)}` : 'Mọi đơn hàng');
          if (v.voucher_type === 'percentage' && maxDiscNum > 0) {
            condParts.push(`Tối đa ${money(maxDiscNum)}`);
          }

          const tierConfig = {
            DIAMOND: { color: '#0284c7', bg: '#e0f2fe', border: '#bae6fd', label: 'Diamond', code: 'DIAMOND' },
            GOLD:    { color: '#b45309', bg: '#fef3c7', border: '#fde68a', label: 'Gold',    code: 'GOLD' },
            SILVER:  { color: '#475569', bg: '#f1f5f9', border: '#cbd5e1', label: 'Silver',  code: 'SILVER' },
            BRONZE:  { color: '#9a3412', bg: '#fff7ed', border: '#ffedd5', label: 'Bronze',  code: 'BRONZE' },
          };
          const tInfo = tierConfig[v.min_member_tier];
          const reqTier = tInfo
            ? `<span style="display:inline-flex; align-items:center; gap:4px; background:${tInfo.bg}; color:${tInfo.color}; border:1px solid ${tInfo.border}; font-weight:800; font-size:11px; padding:2px 7px; border-radius:6px; white-space:nowrap;">${ffTierSvg(tInfo.code, 12)} ${tInfo.label}+</span>`
            : '<span style="display:inline-block; color:#64748b; font-size:11px; font-weight:700; background:#f8fafc; padding:2px 7px; border-radius:6px; border:1px solid #e2e8f0; white-space:nowrap;">Mọi hạng</span>';

          const isActive = parseInt(v.is_active, 10) === 1;
          const statusBadge = isActive
            ? '<span class="vc-status-pill is-active"><span class="status-pulse-dot dot-active"></span>Hoạt động</span>'
            : '<span class="vc-status-pill is-locked"><span class="status-pulse-dot dot-locked"></span>Đã khóa</span>';

          const used = Math.max(parseInt(v.actual_usages || 0, 10), parseInt(v.usage_count || 0, 10));
          const limit = parseInt(v.usage_limit, 10);
          const pctRaw = limit > 0 ? Math.min(100, (used / limit) * 100) : null;
          let pctText = '0';
          if (pctRaw !== null && used > 0) {
            if (pctRaw >= 1) {
              pctText = String(Math.round(pctRaw * 10) / 10);
            } else {
              const oneDec = Math.round(pctRaw * 10) / 10;
              pctText = oneDec >= 0.1 ? String(oneDec) : String(Math.max(0.01, Math.round(pctRaw * 100) / 100));
            }
          }
          const barWidth = pctRaw !== null && used > 0 ? Math.min(100, Math.max(4, pctRaw)) : 0;
          const perUserLim = v.min_member_tier && v.min_member_tier !== 'ALL' ? 1 : (parseInt(v.user_limit || 1, 10) || 1);
          const usageDisplay = limit > 0 ? `
            <div style="min-width:115px;">
              <div style="display:flex; justify-content:space-between; font-size:11.5px; font-weight:750; margin-bottom:4px;">
                <span>${used}/${limit}</span>
                <span style="color:${pctRaw >= 100 ? '#dc2626' : '#64748b'}; font-weight:800;">${pctText}%</span>
              </div>
              <div style="background:#e2e8f0; height:6px; border-radius:99px; overflow:hidden;">
                <div style="background:${pctRaw >= 100 ? '#ef4444' : (pctRaw >= 80 ? '#f59e0b' : '#16a34a')}; width:${barWidth}%; height:100%; border-radius:99px;"></div>
              </div>
              <div style="font-size:10.5px; color:#94a3b8; margin-top:3px;">Giới hạn: ${perUserLim} lần/khách</div>
            </div>
          ` : `<div><strong style="color:#0f172a;">${used}</strong> / ∞<div style="font-size:10.5px; color:#94a3b8; margin-top:2px;">${perUserLim} lần/khách</div></div>`;

          const endDateText = v.end_date ? formatVietnamDateTime(v.end_date) : 'Vô hạn';
          const sourceTag = parseInt(v.is_birthday_voucher, 10) === 1
            ? `<span style="display:inline-flex; align-items:center; gap:4px; margin-top:4px; font-size:10.5px; color:#b45309; font-weight:700;">${ffIcon('cake', 12)} Sinh Nhật</span>`
            : (String(v.code || '').startsWith('UP-')
              ? `<span style="display:inline-flex; align-items:center; gap:4px; margin-top:4px; font-size:10.5px; color:#7c3aed; font-weight:700;">${ffIcon('crown', 12)} Thăng hạng</span>`
              : (parseInt(v.is_public, 10) === 1
                ? '<span style="display:inline-block; margin-top:4px; font-size:10.5px; color:#16a34a; font-weight:650;">● Công khai</span>'
                : '<span style="display:inline-block; margin-top:4px; font-size:10.5px; color:#64748b; font-weight:650;">○ Riêng tư</span>'));

          const scopeBadge = v.applicable_scope === 'specific' && v.applicable_label
            ? `<span class="vc-scope-chip is-specific">${ffIcon('utensils', 12)} ${escapeHtml(v.applicable_label)}</span>`
            : `<span class="vc-scope-chip is-all">${ffIcon('globe', 12)} Toàn thực đơn</span>`;

          return `
            <tr>
              <td style="white-space:nowrap;">
                <span class="vc-copy-pill" onclick="window.copyVoucherCodeAdmin('${escapeHtml(v.code)}')" title="Click để sao chép mã">
                  ${escapeHtml(v.code)}
                </span>
                <div>${sourceTag}</div>
              </td>
              <td>
                <div class="vc-cell-title-wrap">
                  <span class="vc-cell-title">${escapeHtml(v.title)}</span>
                  <span class="vc-cell-desc">${escapeHtml(v.description || '')}</span>
                  ${scopeBadge}
                </div>
              </td>
              <td style="white-space:nowrap;">
                <div style="margin-bottom:4px;">${typeBadge}</div>
                <div>${discText}</div>
                <div style="font-size:11px; color:#64748b; margin-top:2px;">${condParts.join(' • ')}</div>
              </td>
              <td>${usageDisplay}</td>
              <td style="white-space:nowrap;">
                <div>${reqTier}</div>
                <div style="font-size:11px; color:#64748b; margin-top:5px;">HSD: ${endDateText}</div>
              </td>
              <td style="white-space:nowrap;">${statusBadge}</td>
              <td style="text-align:right; white-space:nowrap;">
                <div class="row-actions" style="justify-content:flex-end;">
                  <button type="button" class="action-button" onclick="window.openEditVoucherModal(${v.id})" title="Chỉnh sửa voucher">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11z"/></svg>Sửa
                  </button>
                  <button type="button" class="action-button" onclick="window.toggleVoucherStatus(${v.id})" title="${isActive ? 'Khóa voucher' : 'Kích hoạt voucher'}">
                    ${isActive ? `${ffIcon('lock', 13)} Khóa` : `${ffIcon('unlock', 13)} Mở`}
                  </button>
                  <button type="button" class="action-button delete" onclick="window.deleteVoucher(${v.id})" title="Xóa voucher">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 14h12l1-14M9 7V4h6v3"/></svg>
                  </button>
                </div>
              </td>
            </tr>
          `;
        }).join('');
      }

      window.selectVoucherTypeModal = function(type) {
        const select = document.getElementById('v-field-type');
        if (select) {
          select.value = type;
        }
        document.querySelectorAll('#vc-modal-type-selector .vc-type-card').forEach(card => {
          card.classList.toggle('active', card.getAttribute('data-type') === type);
        });
        updateVoucherFormTypeLabels();
        updateLiveVoucherPreview();
      };

      window.updateLiveVoucherPreview = function() {
        const type = document.getElementById('v-field-type')?.value || 'percentage';
        const discVal = parseFloat(document.getElementById('v-field-disc-val')?.value) || 0;
        const code = (document.getElementById('v-field-code')?.value || 'FASTCODE').trim().toUpperCase();
        const title = (document.getElementById('v-field-title')?.value || 'Tiêu đề voucher').trim();
        const minOrder = parseFloat(document.getElementById('v-field-min-order')?.value) || 0;
        const maxDisc = parseFloat(document.getElementById('v-field-max-disc')?.value) || 0;
        const tier = document.getElementById('v-field-tier')?.value || 'ALL';
        const scope = document.getElementById('v-field-scope')?.value || 'all';
        const scopeLabel = (document.getElementById('v-field-scope-label')?.value || '').trim();
        const kwText = (document.getElementById('v-field-keywords')?.value || '').trim();
        const isActive = document.getElementById('v-field-active')?.checked ?? true;

        const iconEl = document.getElementById('vc-prev-icon');
        const discEl = document.getElementById('vc-prev-discount');
        const subEl = document.getElementById('vc-prev-stub-label');
        const titleEl = document.getElementById('vc-prev-title');
        const codeEl = document.getElementById('vc-prev-code');
        const condEl = document.getElementById('vc-prev-cond');
        const tierEl = document.getElementById('vc-prev-tier');
        const scopeEl = document.getElementById('vc-prev-scope');
        const statusEl = document.getElementById('vc-prev-status');
        const stubEl = document.getElementById('vc-prev-stub');

        if (codeEl) codeEl.textContent = code;
        if (titleEl) titleEl.textContent = title;
        if (tierEl) {
          tierEl.innerHTML = `${ffIcon('crown', 12)} <span>${tier === 'ALL' ? 'Tất cả thành viên' : `Từ Hạng ${escapeHtml(tier)}+`}</span>`;
        }
        if (scopeEl) {
          if (type !== 'free_shipping' && scope === 'specific') {
            const catNames = Array.from(document.querySelectorAll('.v-scope-cat-cb:checked')).map(cb => cb.parentElement.textContent.trim());
            const previewLbl = scopeLabel || (catNames.length ? catNames.join(', ') : (kwText || 'Nhóm món chỉ định'));
            scopeEl.innerHTML = `${ffIcon('utensils', 12)} <span>${escapeHtml(previewLbl)}</span>`;
            scopeEl.style.display = 'inline-flex';
          } else {
            scopeEl.style.display = 'none';
          }
        }
        if (statusEl) {
          statusEl.style.color = isActive ? '#16a34a' : '#dc2626';
          statusEl.textContent = isActive ? '● Hoạt động' : '● Đã khóa';
        }

        let condText = minOrder > 0 ? `Đơn tối thiểu ${money(minOrder)}` : 'Áp dụng mọi đơn hàng';
        if (type === 'percentage' && maxDisc > 0) {
          condText += ` (Tối đa ${money(maxDisc)})`;
        }
        if (condEl) condEl.textContent = condText;

        if (type === 'percentage') {
          if (iconEl) iconEl.innerHTML = ffIcon('percent', 22);
          if (discEl) discEl.textContent = `${discVal}%`;
          if (subEl) subEl.textContent = 'GIẢM GIÁ';
          if (stubEl) stubEl.style.background = 'linear-gradient(135deg, #f97316, #ea580c)';
        } else if (type === 'fixed') {
          if (iconEl) iconEl.innerHTML = ffIcon('banknote', 22);
          if (discEl) discEl.textContent = discVal >= 1000 ? `${Math.round(discVal / 1000)}k` : `${discVal}đ`;
          if (subEl) subEl.textContent = 'TIỀN MẶT';
          if (stubEl) stubEl.style.background = 'linear-gradient(135deg, #f59e0b, #d97706)';
        } else if (type === 'free_shipping') {
          if (iconEl) iconEl.innerHTML = ffIcon('truck', 22);
          if (discEl) discEl.textContent = '0đ';
          if (subEl) subEl.textContent = 'FREESHIP';
          if (stubEl) stubEl.style.background = 'linear-gradient(135deg, #10b981, #059669)';
        } else if (type === 'bogo') {
          if (iconEl) iconEl.innerHTML = ffIcon('gift', 22);
          if (discEl) discEl.textContent = '1+1';
          if (subEl) subEl.textContent = 'TẶNG MÓN';
          if (stubEl) stubEl.style.background = 'linear-gradient(135deg, #ec4899, #db2777)';
        }
      };

      window.syncTierUserLimitRule = function() {
        const tierSelect = document.getElementById('v-field-tier');
        const userLimitInput = document.getElementById('v-field-user-limit');
        const hint = document.getElementById('v-field-user-limit-hint');
        if (!tierSelect || !userLimitInput) return;
        const isTierRestricted = tierSelect.value && tierSelect.value !== 'ALL';
        if (isTierRestricted) {
          userLimitInput.value = 1;
          userLimitInput.readOnly = true;
          userLimitInput.style.background = '#f8fafc';
          if (hint) hint.style.display = 'block';
        } else {
          userLimitInput.readOnly = false;
          userLimitInput.style.background = '';
          if (hint) hint.style.display = 'none';
        }
      };

      window.toggleVoucherScopeFields = function() {
        const typeEl = document.getElementById('v-field-type');
        const scopeEl = document.getElementById('v-field-scope');
        const wrap = document.getElementById('v-scope-specific-wrap');
        if (!scopeEl || !wrap) return;
        if (typeEl && typeEl.value === 'free_shipping') {
          scopeEl.value = 'all';
          scopeEl.disabled = true;
        } else {
          scopeEl.disabled = false;
        }
        wrap.style.display = scopeEl.value === 'specific' ? 'flex' : 'none';
      };

      window.openCreateVoucherModal = function() {
        document.getElementById('voucher-dialog-title').textContent = 'Tạo Voucher Mới';
        document.getElementById('voucher-admin-form').reset();
        document.getElementById('v-field-id').value = '';
        document.getElementById('v-field-scope').value = 'all';
        document.querySelectorAll('.v-scope-cat-cb').forEach(cb => cb.checked = false);
        document.getElementById('v-field-keywords').value = '';
        document.getElementById('v-field-scope-label').value = '';
        generateRandomVoucherCode();
        selectVoucherTypeModal('percentage');
        
        const nowStr = new Date().toISOString().slice(0, 16);
        document.getElementById('v-field-start').value = nowStr;

        syncTierUserLimitRule();
        toggleVoucherScopeFields();
        updateLiveVoucherPreview();
        vcDialog?.showModal();
      };

      window.openEditVoucherModal = function(id) {
        const v = adminVouchersList.find(item => parseInt(item.id, 10) === parseInt(id, 10));
        if (!v) return;

        document.getElementById('voucher-dialog-title').textContent = `Chỉnh Sửa Voucher #${v.id} (${v.code})`;
        document.getElementById('v-field-id').value = v.id;
        document.getElementById('v-field-code').value = v.code;
        document.getElementById('v-field-title').value = v.title || '';
        document.getElementById('v-field-desc').value = v.description || '';
        document.getElementById('v-field-disc-val').value = v.discount_value || 0;
        document.getElementById('v-field-min-order').value = v.min_order_value || 0;
        document.getElementById('v-field-max-disc').value = v.max_discount_amount || '';
        document.getElementById('v-field-usage-limit').value = v.usage_limit || 0;
        document.getElementById('v-field-user-limit').value = v.user_limit || 1;
        document.getElementById('v-field-tier').value = v.min_member_tier || 'ALL';
        document.getElementById('v-field-public').checked = parseInt(v.is_public, 10) === 1;
        document.getElementById('v-field-active').checked = parseInt(v.is_active, 10) === 1;

        const scopeVal = v.applicable_scope === 'specific' ? 'specific' : 'all';
        document.getElementById('v-field-scope').value = scopeVal;
        const selectedCats = String(v.applicable_category_ids || '').split(',').map(s => s.trim()).filter(Boolean);
        document.querySelectorAll('.v-scope-cat-cb').forEach(cb => {
          cb.checked = selectedCats.includes(String(cb.value));
        });
        document.getElementById('v-field-keywords').value = v.applicable_keywords || '';
        document.getElementById('v-field-scope-label').value = v.applicable_label || '';

        if (v.start_date) {
          document.getElementById('v-field-start').value = v.start_date.replace(' ', 'T').slice(0, 16);
        }
        if (v.end_date) {
          document.getElementById('v-field-end').value = v.end_date.replace(' ', 'T').slice(0, 16);
        } else {
          document.getElementById('v-field-end').value = '';
        }

        syncTierUserLimitRule();
        selectVoucherTypeModal(v.voucher_type || 'percentage');
        toggleVoucherScopeFields();
        updateLiveVoucherPreview();
        vcDialog?.showModal();
      };

      window.closeVoucherAdminModal = function() {
        vcDialog?.close();
      };

      window.generateRandomVoucherCode = function() {
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        let code = 'FAST';
        for (let i = 0; i < 4; i++) {
          code += chars.charAt(Math.floor(Math.random() * chars.length));
        }
        document.getElementById('v-field-code').value = code;
        updateLiveVoucherPreview();
      };

      window.updateVoucherFormTypeLabels = function() {
        const type = document.getElementById('v-field-type')?.value;
        const lbl = document.getElementById('lbl-discount-val');
        const input = document.getElementById('v-field-disc-val');
        if (!lbl || !input) return;

        if (type === 'percentage') {
          lbl.textContent = 'Mức giảm (%) *';
          input.placeholder = 'VD: 15 (nghĩa là giảm 15%)';
        } else if (type === 'free_shipping') {
          lbl.textContent = 'Mức giảm phí ship tối đa (VNĐ) *';
          input.placeholder = 'VD: 18000';
          if (!input.value || input.value === '0') input.value = '18000';
        } else if (type === 'bogo') {
          lbl.textContent = 'Giá trị món tặng quy đổi (VNĐ) *';
          input.placeholder = 'VD: 35000';
        } else {
          lbl.textContent = 'Số tiền giảm cố định (VNĐ) *';
          input.placeholder = 'VD: 20000';
        }
        if (typeof window.toggleVoucherScopeFields === 'function') {
          window.toggleVoucherScopeFields();
        }
      };

      window.saveVoucherAdminForm = async function(e) {
        e.preventDefault();
        const submitBtn = document.getElementById('btn-save-voucher-submit');
        submitBtn.disabled = true;
        submitBtn.innerHTML = `${ffIcon('clock', 15)}<span>Đang lưu...</span>`;

        const scopeVal = document.getElementById('v-field-scope')?.value || 'all';
        const checkedCats = Array.from(document.querySelectorAll('.v-scope-cat-cb:checked')).map(cb => cb.value);

        const voucherData = {
          id: document.getElementById('v-field-id').value || null,
          code: document.getElementById('v-field-code').value.trim().toUpperCase(),
          title: document.getElementById('v-field-title').value.trim(),
          description: document.getElementById('v-field-desc').value.trim(),
          voucher_type: document.getElementById('v-field-type').value,
          discount_value: parseFloat(document.getElementById('v-field-disc-val').value) || 0,
          min_order_value: parseFloat(document.getElementById('v-field-min-order').value) || 0,
          max_discount_amount: document.getElementById('v-field-max-disc').value ? parseFloat(document.getElementById('v-field-max-disc').value) : null,
          usage_limit: parseInt(document.getElementById('v-field-usage-limit').value, 10) || 0,
          user_limit: parseInt(document.getElementById('v-field-user-limit').value, 10) || 1,
          min_member_tier: document.getElementById('v-field-tier').value,
          applicable_scope: scopeVal,
          applicable_category_ids: checkedCats,
          applicable_keywords: document.getElementById('v-field-keywords')?.value.trim() || '',
          applicable_label: document.getElementById('v-field-scope-label')?.value.trim() || '',
          is_public: document.getElementById('v-field-public').checked ? 1 : 0,
          is_active: document.getElementById('v-field-active').checked ? 1 : 0,
          start_date: document.getElementById('v-field-start').value || null,
          end_date: document.getElementById('v-field-end').value || null,
        };

        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'save_admin_voucher', voucher: voucherData })
          });
          const result = await res.json();

          if (result.success) {
            closeVoucherAdminModal();
            showToast(result.message || 'Lưu voucher thành công!');
            loadAdminVouchers();
            try { new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'vouchers' }); } catch (e) {}
          } else {
            alert(result.message || 'Lưu voucher thất bại.');
          }
        } catch (err) {
          alert('Lỗi kết nối máy chủ: ' + err.message);
        } finally {
          submitBtn.disabled = false;
          submitBtn.innerHTML = `${ffIcon('save', 15)}<span>Lưu Voucher</span>`;
        }
      };

      window.toggleVoucherStatus = async function(id) {
        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'toggle_voucher_status', id: id })
          });
          const result = await res.json();
          if (result.success) {
            showToast(result.message);
            loadAdminVouchers();
            try { new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'vouchers' }); } catch (e) {}
          } else {
            alert(result.message || 'Không thể đổi trạng thái.');
          }
        } catch (err) {
          alert('Lỗi kết nối: ' + err.message);
        }
      };

      window.deleteVoucher = async function(id) {
        if (!confirm('Bạn có chắc chắn muốn xóa voucher này? Nếu voucher đã phát sinh đơn hàng, hệ thống sẽ tự động chuyển sang trạng thái KHÓA để bảo toàn lịch sử hóa đơn.')) return;

        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete_admin_voucher', id: id })
          });
          const result = await res.json();
          if (result.success) {
            showToast(result.message);
            loadAdminVouchers();
            try { new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'vouchers' }); } catch (e) {}
          } else {
            alert(result.message || 'Không thể xóa voucher.');
          }
        } catch (err) {
          alert('Lỗi kết nối: ' + err.message);
        }
      };

      window.triggerBirthdayCronAdmin = async function() {
        const btn = document.getElementById('btn-trigger-bday-cron');
        if (btn) btn.disabled = true;

        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'trigger_birthday_cron' })
          });
          const result = await res.json();
          if (result.success) {
            alert(result.message);
            loadAdminVouchers();
          } else {
            alert(result.message || 'Lỗi khi quét sinh nhật.');
          }
        } catch (err) {
          alert('Lỗi kết nối: ' + err.message);
        } finally {
          if (btn) btn.disabled = false;
        }
      };

      // Voucher Toolbar & Live Preview Event Bindings
      document.getElementById('btn-open-create-voucher')?.addEventListener('click', openCreateVoucherModal);
      document.getElementById('btn-trigger-bday-cron')?.addEventListener('click', triggerBirthdayCronAdmin);

      let vcSearchTimeout = null;
      document.getElementById('vc-search-input')?.addEventListener('input', (e) => {
        clearTimeout(vcSearchTimeout);
        const clearBtn = document.getElementById('vc-search-clear');
        if (clearBtn) clearBtn.style.display = e.target.value.trim() ? 'flex' : 'none';
        vcSearchTimeout = setTimeout(loadAdminVouchers, 300);
      });
      document.getElementById('vc-search-clear')?.addEventListener('click', () => {
        const sInput = document.getElementById('vc-search-input');
        if (sInput) sInput.value = '';
        document.getElementById('vc-search-clear')?.style.setProperty('display', 'none');
        loadAdminVouchers();
      });
      document.querySelectorAll('#vc-quick-tabs .vc-quick-tab').forEach(tabBtn => {
        tabBtn.addEventListener('click', () => {
          const tSelect = document.getElementById('vc-filter-type');
          const scSelect = document.getElementById('vc-filter-scope');
          if (tSelect) tSelect.value = tabBtn.getAttribute('data-quick-type') || '';
          if (scSelect) scSelect.value = tabBtn.getAttribute('data-quick-scope') || '';
          loadAdminVouchers();
        });
      });

      document.getElementById('vc-filter-type')?.addEventListener('change', loadAdminVouchers);
      document.getElementById('vc-filter-scope')?.addEventListener('change', loadAdminVouchers);
      document.getElementById('vc-filter-tier')?.addEventListener('change', loadAdminVouchers);
      document.getElementById('vc-filter-status')?.addEventListener('change', loadAdminVouchers);

      document.getElementById('vc-btn-reset-filters')?.addEventListener('click', () => {
        const sInput = document.getElementById('vc-search-input');
        const tSelect = document.getElementById('vc-filter-type');
        const scSelect = document.getElementById('vc-filter-scope');
        const tierSelect = document.getElementById('vc-filter-tier');
        const stSelect = document.getElementById('vc-filter-status');
        if (sInput) sInput.value = '';
        if (tSelect) tSelect.value = '';
        if (scSelect) scSelect.value = '';
        if (tierSelect) tierSelect.value = '';
        if (stSelect) stSelect.value = '';
        document.getElementById('vc-search-clear')?.style.setProperty('display', 'none');
        document.getElementById('vc-btn-reset-filters')?.style.setProperty('display', 'none');
        [scSelect, tierSelect, stSelect].forEach(el => el?.classList.remove('is-active-filter'));
        loadAdminVouchers();
      });

      ['v-field-code', 'v-field-title', 'v-field-disc-val', 'v-field-min-order', 'v-field-max-disc', 'v-field-tier', 'v-field-scope', 'v-field-keywords', 'v-field-scope-label'].forEach(fId => {
        const el = document.getElementById(fId);
        el?.addEventListener('input', updateLiveVoucherPreview);
        el?.addEventListener('change', updateLiveVoucherPreview);
      });
      document.querySelectorAll('.v-scope-cat-cb').forEach(cb => {
        cb.addEventListener('change', updateLiveVoucherPreview);
      });

      document.getElementById('today-label').textContent = new Intl.DateTimeFormat('vi-VN', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' }).format(new Date());
      renderAll();
      loadShipperEarningsSettings();
      loadOrderReviews({ silent: true });
      loadAdminNotifications();
      dashboardReady = true;
      pendingOrderEvents.forEach((event) => {
        if (event.type === 'new') handleNewOrder(event.order);
        else handleOrderUpdate(event.update);
      });
      pendingPaymentEvents.forEach(handlePaymentUpdate);
    })();
  </script>

  <!-- Admin Chat Lightbox Modal for Image Zoom -->
  <div class="admin-chat-lightbox-modal" id="admin-chat-lightbox-modal" hidden role="dialog" aria-modal="true" aria-label="Xem ảnh phóng to">
    <div class="admin-lightbox-backdrop" id="admin-lightbox-backdrop"></div>
    <div class="admin-lightbox-container">
      <img id="admin-lightbox-image" src="" alt="Ảnh phóng to" />
      <button type="button" class="admin-lightbox-close" id="admin-lightbox-close" aria-label="Đóng (Esc)">✕</button>
    </div>
  </div>
  <div id="toast-container"></div>
</body>

</html>