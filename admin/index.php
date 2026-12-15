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
  <?php require __DIR__ . '/includes/admin-styles.php'; ?>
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
  <?php require __DIR__ . '/includes/admin-script.php'; ?>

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