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
    ORDER BY (c.id >= 30) DESC, c.display_order ASC, c.id ASC
")->fetchAll();
$hasModernCategories = false;
foreach ($categoriesRaw as $catRow) {
    if ((int)$catRow['id'] >= 30) {
        $hasModernCategories = true;
        break;
    }
}
$dedupedCategoriesRaw = [];
$seenAdminCatNames = [];
foreach ($categoriesRaw as $catRow) {
    $catIdNum = (int)$catRow['id'];
    $catCountNum = (int)($catRow['item_count'] ?? 0);
    if ($hasModernCategories && $catIdNum < 30 && $catCountNum === 0) {
        continue;
    }
    $cleanCatKey = mb_strtolower(trim((string)$catRow['name']), 'UTF-8');
    if (isset($seenAdminCatNames[$cleanCatKey])) {
        continue;
    }
    $seenAdminCatNames[$cleanCatKey] = true;
    $dedupedCategoriesRaw[] = $catRow;
}
usort($dedupedCategoriesRaw, static function ($a, $b) {
    $cmp = ((int)($a['display_order'] ?? 0)) <=> ((int)($b['display_order'] ?? 0));
    return $cmp !== 0 ? $cmp : (((int)$a['id']) <=> ((int)$b['id']));
});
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
}, $dedupedCategoriesRaw);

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
        'restaurantId' => (int)($p['restaurant_id'] ?? 1),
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
$rawUsers = $db->query("SELECT id, full_name AS name, email, phone, role_id, COALESCE(member_tier, 'BRONZE') AS member_tier, status, created_at FROM users ORDER BY id ASC")->fetchAll();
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
        'memberTier' => strtoupper((string)($u['member_tier'] ?? 'BRONZE')),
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
              <label style="display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:700;color:#9a3412;cursor:pointer;white-space:nowrap;" title="Đồng thời gửi Email thông báo ưu đãi này tới khách hàng">
                <input type="checkbox" class="bulk-send-email-cb" style="accent-color:#ea580c;">
                <span>✉ Gửi Email</span>
              </label>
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
                  <label style="display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:700;color:#9a3412;cursor:pointer;white-space:nowrap;" title="Đồng thời gửi Email thông báo ưu đãi Flash Sale tới khách hàng">
                    <input type="checkbox" class="bulk-send-email-cb" style="accent-color:#ea580c;">
                    <span>✉ Gửi Email</span>
                  </label>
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
                <button type="button" class="vc-btn-bday" id="btn-open-promo-email" title="Gửi thông báo chương trình ưu đãi hoặc tặng voucher qua Email" style="background:#fff7ed;border-color:#fdba74;color:#c2410c;">
                  <?= ffIcon('mail', 14) ?>
                  <span>Gửi Email Ưu Đãi</span>
                </button>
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
        <label style="display:flex; align-items:center; gap:6px; font-size:0.84rem; font-weight:700; color:#c2410c; cursor:pointer;">
          <input type="checkbox" id="v-field-send-email" style="accent-color:#ea580c;">
          ✉ Gửi Email thông báo tới khách hàng đủ hạng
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

  <!-- DIALOG TẶNG VOUCHER & GỬI THÔNG BÁO ƯU ĐÃI QUA EMAIL -->
  <dialog id="promo-voucher-email-dialog" class="record-dialog" aria-labelledby="pve-dialog-title" style="max-width:600px;width:calc(100vw - 28px);">
    <div class="vc-dialog-head">
      <div>
        <h2 id="pve-dialog-title" style="font-size:1.12rem; font-weight:850; color:#9a3412; margin:0;">Tặng Voucher &amp; Gửi Thông Báo Email</h2>
        <p id="pve-dialog-sub" style="font-size:0.8rem; color:#c2410c; margin:2px 0 0;">Gửi thông báo ưu đãi hoặc trao thẳng mã Voucher vào Ví &amp; Hộp thư Email của khách hàng.</p>
      </div>
      <button class="modal-close" type="button" onclick="window.closePromoVoucherEmailModal()" aria-label="Đóng" style="border-color:#fed7aa; border-radius:999px; color:#9a3412;">✕</button>
    </div>

    <form id="promo-voucher-email-form" onsubmit="window.submitPromoVoucherEmailForm(event)">
      <div class="vc-dialog-body" style="display:grid;gap:12px;">
        <input type="hidden" id="pve-mode" value="gift">

        <div id="pve-title-wrap" style="display:none;">
          <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Tiêu đề chương trình ưu đãi *</label>
          <input type="text" id="pve-title" class="form-control" placeholder="VD: Flash Sale Giờ Vàng - Giảm tới 30% thực đơn hôm nay!">
        </div>

        <div>
          <label id="pve-voucher-label" style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Mã Voucher gửi tặng *</label>
          <select id="pve-voucher-id" class="form-control" onchange="window.onPveVoucherChange()"></select>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <div>
            <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Đối tượng nhận</label>
            <select id="pve-target-mode" class="form-control" onchange="window.syncPveTargetMode()">
              <option value="users">Chọn khách hàng cụ thể</option>
              <option value="tier">Theo hạng thành viên</option>
              <option value="custom_only">Chỉ gửi tới Email nhập bên dưới</option>
            </select>
          </div>
          <div id="pve-tier-wrap" style="display:none;">
            <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Nhóm hạng thành viên</label>
            <select id="pve-tier" class="form-control">
              <option value="ALL">Tất cả khách hàng (ALL)</option>
              <option value="SILVER">Từ Hạng Bạc (Silver)+</option>
              <option value="GOLD">Từ Hạng Vàng (Gold)+</option>
              <option value="DIAMOND">Chỉ Hạng Kim Cương (Diamond)</option>
            </select>
          </div>
        </div>

        <div id="pve-users-picker-wrap" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:10px 12px;">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;flex-wrap:wrap;">
            <input type="text" id="pve-user-search" class="form-control" placeholder="Tìm tên hoặc email khách hàng..." style="flex:1;min-width:180px;height:34px;font-size:0.82rem;" oninput="window.renderPveCustomerChecklist()">
            <div style="display:flex;gap:6px;">
              <button type="button" class="vc-btn-outline" style="padding:5px 10px;font-size:0.76rem;" onclick="window.toggleAllPveCustomers(true)">Chọn tất cả</button>
              <button type="button" class="vc-btn-outline" style="padding:5px 10px;font-size:0.76rem;" onclick="window.toggleAllPveCustomers(false)">Bỏ chọn</button>
            </div>
          </div>
          <div id="pve-customer-list" style="max-height:155px;overflow-y:auto;display:grid;gap:5px;"></div>
        </div>

        <div>
          <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Nhập thêm Email nhận trực tiếp (tùy chọn)</label>
          <input type="text" id="pve-extra-emails" class="form-control" placeholder="VD: email_khach@gmail.com (nhập nhiều email cách nhau bằng dấu phẩy)">
        </div>

        <div>
          <label style="display:block; font-size:0.8rem; font-weight:750; color:#334155; margin-bottom:4px;">Lời nhắn gửi kèm trong Email &amp; Thông báo *</label>
          <textarea id="pve-message" class="form-control" rows="3" placeholder="Nhập lời nhắn chúc mừng hoặc thông tin chi tiết ưu đãi..." required></textarea>
        </div>

        <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap;background:#fff8f1;padding:10px 13px;border-radius:10px;border:1px solid #fed7aa;">
          <label id="pve-wallet-cb-wrap" style="display:flex;align-items:center;gap:6px;font-size:0.82rem;font-weight:700;color:#334155;cursor:pointer;">
            <input type="checkbox" id="pve-assign-wallet" checked style="accent-color:#ea580c;">
            Tặng thẳng vào Ví Voucher
          </label>
          <label style="display:flex;align-items:center;gap:6px;font-size:0.82rem;font-weight:700;color:#334155;cursor:pointer;">
            <input type="checkbox" id="pve-send-bell" checked style="accent-color:#ea580c;">
            Báo Chuông trên Web
          </label>
          <label id="pve-email-cb-wrap" style="display:flex;align-items:center;gap:6px;font-size:0.82rem;font-weight:700;color:#c2410c;cursor:pointer;">
            <input type="checkbox" id="pve-send-email" checked style="accent-color:#ea580c;">
            ✉ Gửi qua Email (SMTP)
          </label>
        </div>
      </div>

      <div class="vc-dialog-footer">
        <button type="button" class="vc-btn-outline" onclick="window.closePromoVoucherEmailModal()">Đóng</button>
        <button type="submit" id="pve-submit-btn" class="vc-btn-primary" style="display:inline-flex;align-items:center;gap:6px;">
          <?= ffIcon('mail', 15) ?><span>Xác Nhận Gửi Ngay</span>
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
    <form class="modal-form" id="record-form" autocomplete="off">
      <div class="form-fields" id="form-fields"></div>
      <div class="modal-actions">
        <button class="secondary-button" type="button" id="dialog-cancel">Hủy</button>
        <button class="primary-button" type="submit" id="save-button">Lưu thông tin</button>
      </div>
    </form>
    <div id="rd-floating-dropdown" class="rd-floating-dropdown" hidden></div>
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
... [truncated for diff preview]