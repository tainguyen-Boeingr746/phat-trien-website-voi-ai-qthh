<?php
/**
 * FASTFOOD - Chi tiết món ăn (Food Detail)
 * Hỗ trợ đầy đủ biến thể: Kích cỡ (Size), Toppings, Khẩu vị & Ghi chú
 */
require_once __DIR__ . '/config/config.php';
require_once ROOT_PATH . '/helpers/reviews.php';
require_once ROOT_PATH . '/helpers/voucher.php';
require_once ROOT_PATH . '/helpers/shipping.php';

$db = getDB();
ensureProductReviewsSchema($db);

$id = trim($_GET['id'] ?? '');

$product = null;
if ($id) {
    $stmt = $db->prepare("SELECT p.*, r.name AS restaurant_name, r.address AS restaurant_address, 
                                 r.rating_avg AS restaurant_rating_avg, r.rating_count AS restaurant_rating_count, c.name AS category_name
                          FROM products p
                          LEFT JOIN restaurants r ON p.restaurant_id = r.id
                          LEFT JOIN categories c ON p.category_id = c.id
                          WHERE p.id = ? OR p.product_code = ? LIMIT 1");
    $stmt->execute([$id, $id]);
    $product = $stmt->fetch();

    if (!$product && is_numeric($id)) {
        $stmt = $db->prepare("SELECT p.*, r.name AS restaurant_name, r.address AS restaurant_address, 
                                     r.rating_avg AS restaurant_rating_avg, r.rating_count AS restaurant_rating_count, c.name AS category_name
                              FROM products p
                              LEFT JOIN restaurants r ON p.restaurant_id = r.id
                              LEFT JOIN categories c ON p.category_id = c.id
                              WHERE p.id = ? LIMIT 1");
        $stmt->execute([(int)$id]);
        $product = $stmt->fetch();
    }
}

if (!$product) {
    header('Location: ' . getUrl('foods.php'));
    exit;
}

$pageTitle = $product['name'] . ' - FASTFOOD';
$activeNav = 'foods';
$extraCss  = ['css/pages.css'];

$hasDiscount = !empty($product['discount_price']) && (float)$product['discount_price'] > 0 && (float)$product['discount_price'] < (float)$product['base_price'];
$currentPrice = $hasDiscount ? (float)$product['discount_price'] : (float)$product['base_price'];

// 1. Phân tích biến thể & tùy chọn (Options: sizes, toppings, attributes)
$productOptions = [];
if (!empty($product['options'])) {
    $productOptions = is_array($product['options']) ? $product['options'] : json_decode($product['options'], true);
}

// Fallback thông minh nếu sản phẩm chưa có options
if (empty($productOptions) || !is_array($productOptions)) {
    $catName = mb_strtolower($product['category_name'] ?? '', 'UTF-8');
    $pNameLow = mb_strtolower($product['name'] ?? '', 'UTF-8');
    $isBeverageCat = (
        strpos($catName, 'trà sữa') !== false ||
        strpos($catName, 'uống') !== false ||
        strpos($catName, 'cà phê') !== false ||
        strpos($catName, 'trà') !== false
    );
    if ($isBeverageCat) {
        $isCoffeeDrink = (strpos($pNameLow, 'cà phê') !== false || strpos($pNameLow, 'americano') !== false || strpos($pNameLow, 'latte') !== false);
        $isPureJuiceOrSoda = (strpos($pNameLow, 'nước ép') !== false || strpos($pNameLow, 'nước cam') !== false || strpos($pNameLow, 'nước ngọt') !== false || strpos($pNameLow, 'nước khoáng') !== false || strpos($pNameLow, 'nước mát') !== false || strpos($pNameLow, 'sinh tố') !== false || strpos($pNameLow, 'sữa bắp') !== false || strpos($pNameLow, 'sữa đậu') !== false || strpos($pNameLow, 'sữa hạt') !== false);
        if ($isCoffeeDrink) {
            $drinkToppings = [
                ['name' => 'Thêm lớp kem muối béo mặn', 'price' => 8000],
                ['name' => 'Thêm 1 shot Espresso đậm vị', 'price' => 10000],
                ['name' => 'Thêm cốt dừa béo thơm', 'price' => 7000],
                ['name' => 'Thạch cà phê giòn thơm', 'price' => 6000]
            ];
        } elseif ($isPureJuiceOrSoda) {
            $drinkToppings = [
                ['name' => 'Hạt chia hữu cơ thanh mát', 'price' => 5000],
                ['name' => 'Thạch nha đam tươi giòn', 'price' => 5000],
                ['name' => 'Thêm mật ong rừng nguyên chất', 'price' => 6000]
            ];
        } else {
            $drinkToppings = [
                ['name' => 'Trân châu đường đen dẻo', 'price' => 6000],
                ['name' => 'Kem cheese mặn béo ngậy', 'price' => 10000],
                ['name' => 'Thạch nha đam thanh mát', 'price' => 5000],
                ['name' => 'Pudding trứng mịn màng', 'price' => 7000]
            ];
        }
        $productOptions = [
            'sizes' => [
                ['name' => 'Size M (500ml)', 'price' => 0, 'is_default' => true],
                ['name' => 'Size L (700ml)', 'price' => 8000, 'is_default' => false]
            ],
            'toppings' => $drinkToppings,
            'attributes' => [
                ['name' => 'Lượng đường', 'options' => ['100% đường (Chuẩn)', '70% đường', '50% đường', '30% đường', 'Không đường']],
                ['name' => 'Lượng đá', 'options' => ['100% đá (Chuẩn)', '50% đá (Ít đá)', 'Không đá']]
            ]
        ];
    } elseif (strpos($catName, 'burger') !== false || strpos($catName, 'gà') !== false) {
        $productOptions = [
            'sizes' => [
                ['name' => 'Cỡ Vừa (Regular)', 'price' => 0, 'is_default' => true],
                ['name' => 'Cỡ Lớn (Up-size)', 'price' => 15000, 'is_default' => false],
                ['name' => 'Double Nhân Đôi (Siêu To)', 'price' => 25000, 'is_default' => false]
            ],
            'toppings' => [
                ['name' => 'Thêm phô mai lát Cheddar', 'price' => 10000],
                ['name' => 'Thịt ba chỉ xông khói Bacon', 'price' => 15000],
                ['name' => 'Khoai tây chiên nhỏ đi kèm', 'price' => 15000]
            ],
            'attributes' => [
                ['name' => 'Hương vị', 'options' => ['Giòn truyền thống', 'Sốt cay Hàn Quốc', 'Lắc phô mai (+0đ)']]
            ]
        ];
    } elseif (strpos($catName, 'pizza') !== false || strpos($catName, 'mỳ') !== false || strpos($catName, 'mì') !== false) {
        $isPastaItem = (strpos($pNameLow, 'mì') !== false || strpos($pNameLow, 'spaghetti') !== false || strpos($pNameLow, 'nui') !== false || strpos($pNameLow, 'lasagna') !== false || strpos($pNameLow, 'ravioli') !== false || strpos($pNameLow, 'fettuccine') !== false);
        $productOptions = $isPastaItem ? [
            'sizes' => [
                ['name' => 'Phần Tiêu Chuẩn', 'price' => 0, 'is_default' => true],
                ['name' => 'Phần Lớn (Gấp rưỡi Mì & Sốt)', 'price' => 18000, 'is_default' => false]
            ],
            'toppings' => [
                ['name' => 'Gấp đôi phô mai Parmesan', 'price' => 12000],
                ['name' => 'Thêm phô mai Mozzarella đút lò', 'price' => 15000],
                ['name' => 'Thêm bánh mì bơ tỏi ăn kèm', 'price' => 15000]
            ],
            'attributes' => [
                ['name' => 'Khẩu vị sốt', 'options' => ['Truyền thống Ý', 'Nhiều sốt kem béo', 'Cay nhẹ ớt bột']]
            ]
        ] : [
            'sizes' => [
                ['name' => 'Cỡ Nhỏ (6 inch)', 'price' => 0, 'is_default' => true],
                ['name' => 'Cỡ Vừa (9 inch)', 'price' => 35000, 'is_default' => false],
                ['name' => 'Cỡ Lớn (12 inch)', 'price' => 70000, 'is_default' => false]
            ],
            'toppings' => [
                ['name' => 'Gấp đôi phô mai Mozzarella', 'price' => 15000],
                ['name' => 'Thêm xúc xích Pepperoni cay', 'price' => 18000],
                ['name' => 'Viền xúc xích phô mai', 'price' => 25000]
            ],
            'attributes' => [
                ['name' => 'Đế bánh Pizza', 'options' => ['Đế vừa truyền thống', 'Đế mỏng giòn rụm', 'Đế dày xốp mềm']]
            ]
        ];
    } elseif (strpos($catName, 'sushi') !== false || strpos($catName, 'nhật') !== false) {
        $productOptions = [
            'sizes' => [
                ['name' => 'Phần Tiêu Chuẩn', 'price' => 0, 'is_default' => true],
                ['name' => 'Phần Đặc Biệt (Gấp rưỡi)', 'price' => 25000, 'is_default' => false]
            ],
            'toppings' => [
                ['name' => 'Thêm trứng cá hồi Tobiko', 'price' => 20000],
                ['name' => 'Súp Miso rong biển nóng', 'price' => 12000],
                ['name' => 'Gừng hồng chua ngọt Nhật', 'price' => 6000]
            ],
            'attributes' => [
                ['name' => 'Wasabi & Nước tương', 'options' => ['Wasabi vừa (Chuẩn)', 'Nhiều Wasabi', 'Không lấy Wasabi']]
            ]
        ];
    } elseif (strpos($catName, 'salad') !== false || strpos($catName, 'healthy') !== false) {
        $productOptions = [
            'sizes' => [
                ['name' => 'Phần Tiêu Chuẩn', 'price' => 0, 'is_default' => true],
                ['name' => 'Phần Lớn (Tăng Protein)', 'price' => 20000, 'is_default' => false]
            ],
            'toppings' => [
                ['name' => 'Thêm trứng gà luộc lòng đào', 'price' => 8000],
                ['name' => 'Thêm sốt mè rang Nhật Bản', 'price' => 6000],
                ['name' => 'Thêm hạt hạnh nhân / granola giòn', 'price' => 10000]
            ],
            'attributes' => [
                ['name' => 'Sốt trộn Salad', 'options' => ['Sốt mè rang', 'Sốt dầu giấm Balsamic', 'Để riêng nước sốt']]
            ]
        ];
    } elseif (strpos($catName, 'ăn vặt') !== false || strpos($catName, 'bánh') !== false) {
        $productOptions = [
            'sizes' => [
                ['name' => 'Phần Vừa', 'price' => 0, 'is_default' => true],
                ['name' => 'Phần Lớn (+ Thêm phần)', 'price' => 12000, 'is_default' => false]
            ],
            'toppings' => [
                ['name' => 'Thêm phô mai lắc / sốt phô mai', 'price' => 8000],
                ['name' => 'Thêm sốt chấm đặc biệt FASTFOOD', 'price' => 5000]
            ],
            'attributes' => [
                ['name' => 'Khẩu vị', 'options' => ['Chuẩn vị nguyên bản', 'Cay nhẹ', 'Để riêng nước sốt']]
            ]
        ];
    } else {
        $productOptions = [
            'sizes' => [
                ['name' => 'Hộp Tiêu Chuẩn', 'price' => 0, 'is_default' => true],
                ['name' => 'Suất Lớn (+ Cơm & Thịt)', 'price' => 10000, 'is_default' => false],
                ['name' => 'Suất Đặc Biệt Siêu No', 'price' => 20000, 'is_default' => false]
            ],
            'toppings' => [
                ['name' => 'Trứng ốp la lòng đào', 'price' => 8000],
                ['name' => 'Chả trứng / Chả lụa thơm', 'price' => 10000],
                ['name' => 'Canh rong biển súp ấm', 'price' => 12000],
                ['name' => 'Thêm cơm trắng dẻo thơm', 'price' => 5000]
            ],
            'attributes' => [
                ['name' => 'Mức độ cay', 'options' => ['Không cay', 'Cay vừa', 'Cay nhiều']],
                ['name' => 'Ghi chú chế biến', 'options' => ['Đầy đủ mỡ hành', 'Ít mỡ hành', 'Không hành lá']]
            ]
        ];
    }
}

$sizes = $productOptions['sizes'] ?? [];
$toppings = $productOptions['toppings'] ?? [];
$attributes = $productOptions['attributes'] ?? [];

// Món ăn liên quan
$relatedStmt = $db->prepare("SELECT p.*, r.name AS restaurant_name, c.name AS category_name 
                             FROM products p 
                             LEFT JOIN restaurants r ON p.restaurant_id = r.id 
                             LEFT JOIN categories c ON p.category_id = c.id 
                             WHERE p.id != ? AND (p.category_id = ? OR p.restaurant_id = ?) AND p.is_available = 1 
                             ORDER BY p.id DESC LIMIT 4");
$relatedStmt->execute([$product['id'], $product['category_id'] ?? 0, $product['restaurant_id'] ?? 0]);
$relatedFoods = $relatedStmt->fetchAll();

$currentUser     = currentUser();
$isManager       = isAdmin();
$isStaffOrAdmin  = isAdminOrStaff();
$voterKey        = getReviewVoterKey($currentUser);
$productIdInt    = (int)$product['id'];
$reviewSummary   = getProductReviewsSummary($db, $productIdInt);
$initialLimit    = 8;
$initialReviews  = getProductReviewsList($db, $productIdInt, [
    'limit'          => $initialLimit,
    'offset'         => 0,
    'include_hidden' => $isStaffOrAdmin,
], $voterKey);

$totalVisibleQuery = $db->prepare('SELECT COUNT(*) FROM product_reviews WHERE product_id = ?' . ($isStaffOrAdmin ? '' : ' AND is_approved = 1'));
$totalVisibleQuery->execute([$productIdInt]);
$initialFilteredTotal = (int)$totalVisibleQuery->fetchColumn();
$initialHasMore = count($initialReviews) < $initialFilteredTotal;

$myReview = null;
$purchaseInfo = ['purchased' => false, 'order_id' => null, 'variant_info' => null];
if (!empty($currentUser['id'])) {
    $uid = (int)$currentUser['id'];
    $myStmt = $db->prepare('SELECT id, rating, comment, variant_info FROM product_reviews WHERE product_id = ? AND user_id = ? ORDER BY id DESC LIMIT 1');
    $myStmt->execute([$productIdInt, $uid]);
    $myRow = $myStmt->fetch(PDO::FETCH_ASSOC);
    if ($myRow) {
        $myReview = [
            'id'           => (int)$myRow['id'],
            'rating'       => (int)$myRow['rating'],
            'comment'      => $myRow['comment'] ?? '',
            'variant_info' => $myRow['variant_info'] ?? '',
        ];
    }
    $purchaseInfo = hasUserPurchasedProduct($db, $uid, $productIdInt);
}

$productVoucherRec = getRecommendedVouchersForProduct(
    $product,
    !empty($currentUser['id']) ? (int)$currentUser['id'] : null,
    $db
);
$galleryImages = getProductGalleryImages($db, $productIdInt, $product['image_url'] ?? '');

$savedDeliveryLoc = getSavedDeliveryLocation($currentUser);
$deliveryEst = computeOrderShipping(
    $db,
    [['productId' => $productIdInt]],
    $savedDeliveryLoc['lat'],
    $savedDeliveryLoc['lng'],
    $savedDeliveryLoc['address']
);
$etaMinutes = (int)($deliveryEst['eta_minutes'] ?? 20);
$distanceKm = $deliveryEst['distance_km'] ?? null;

require_once ROOT_PATH . '/includes/header.php';
?>

<!-- Scoped Styles for Food Variants -->
<style>
/* --- Sắp xếp bố cục 2 cột gọn gàng, cân đối --- */
.food-detail-grid {
  align-items: start;
  gap: 2.25rem;
  padding: 2rem;
}
.fd-left-col {
  display: flex;
  flex-direction: column;
  gap: 1.05rem;
  position: sticky;
  top: 86px;
  min-width: 0;
  max-width: 100%;
}
.fd-right-col {
  min-width: 0;
  max-width: 100%;
}
.fd-meta-bar {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.45rem 0.75rem;
  margin-bottom: 0.55rem;
}
.fd-meta-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  font-size: 0.82rem;
  color: var(--text-muted);
  font-weight: 500;
}
.fd-restaurant-card {
  display: flex;
  align-items: flex-start;
  gap: 0.65rem;
  margin: 0 0 1rem;
  padding: 0.75rem 0.85rem;
  border: 1px solid #fed7aa;
  border-radius: 12px;
  background: #fffaf5;
  color: #c2410c;
}
.fd-restaurant-card > svg {
  margin-top: 2px;
}
.fd-restaurant-info {
  display: flex;
  flex-direction: column;
  gap: 0.12rem;
  min-width: 0;
}
.fd-restaurant-info strong {
  color: #7c2d12;
  font-size: 0.88rem;
}
.fd-restaurant-info small {
  color: #78716c;
  font-size: 0.78rem;
  line-height: 1.4;
}
.fd-eta-chip {
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  border-radius: 999px;
  padding: 3px 10px;
  cursor: pointer;
  color: #334155;
  font-weight: 650;
  transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease, transform 0.12s ease;
}
.fd-eta-chip.is-located {
  background: #ecfdf5;
  border-color: #a7f3d0;
  color: #047857;
}
.fd-eta-chip:hover {
  background: #fff7ed;
  border-color: #fdba74;
  color: #ea580c;
  transform: translateY(-1px);
}
.fd-eta-chip:active {
  background: #ffedd5;
  border-color: #ea580c;
  color: #9a3412;
  transform: scale(0.97);
}
@media (max-width: 960px) {
  .food-detail-grid {
    grid-template-columns: minmax(0, 1fr);
    gap: 1.5rem;
    padding: 1.35rem;
  }
  .fd-left-col,
  .fd-right-col {
    position: static;
    display: contents;
  }
  .fd-gallery-wrap {
    order: 1;
    min-width: 0;
    max-width: 100%;
  }
  .fd-info-header-group {
    order: 2;
    min-width: 0;
    max-width: 100%;
  }
  .fd-voucher-rec-box {
    order: 3;
    min-width: 0;
    max-width: 100%;
  }
  .fd-buy-action-group {
    order: 4;
    min-width: 0;
    max-width: 100%;
  }
}
@media (max-width: 640px) {
  .food-detail-grid {
    padding: 0.95rem;
    gap: 1.15rem;
  }
  .fd-gallery-wrap .food-gallery-main {
    height: 250px;
    border-radius: 12px;
  }
  .fd-gallery-thumbs {
    grid-template-columns: repeat(auto-fill, minmax(60px, 1fr));
    gap: 0.45rem;
  }
  .fd-gallery-thumb {
    height: 56px;
  }
}

.fd-gallery-wrap {
  display: flex;
  flex-direction: column;
  gap: 0.65rem;
}
.fd-gallery-wrap .food-gallery-main {
  position: relative;
  height: 350px;
  border-radius: 16px;
  overflow: hidden;
  border: 1px solid #f1f5f9;
  box-shadow: 0 10px 26px -14px rgba(15, 23, 42, 0.2);
  cursor: zoom-in;
}
.fd-gallery-wrap .food-gallery-img {
  transition: opacity 0.22s ease, transform 0.38s cubic-bezier(0.16, 1, 0.3, 1);
}
.fd-gallery-wrap .food-gallery-main:hover .food-gallery-img {
  transform: scale(1.03);
}
.fd-gallery-nav-btn {
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
  width: 38px;
  height: 38px;
  border-radius: 50%;
  border: 1px solid rgba(255, 255, 255, 0.5);
  background: rgba(15, 23, 42, 0.58);
  backdrop-filter: blur(6px);
  color: #ffffff;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  z-index: 2;
  transition: all 0.18s ease;
}
.fd-gallery-nav-btn:hover {
  background: #ea580c;
  border-color: #ea580c;
  transform: translateY(-50%) scale(1.08);
}
.fd-gallery-nav-btn.prev { left: 12px; }
.fd-gallery-nav-btn.next { right: 12px; }
.fd-gallery-counter {
  position: absolute;
  right: 12px;
  bottom: 12px;
  padding: 0.26rem 0.65rem;
  border-radius: 999px;
  background: rgba(15, 23, 42, 0.68);
  backdrop-filter: blur(6px);
  color: #ffffff;
  font-size: 0.75rem;
  font-weight: 700;
  letter-spacing: 0.3px;
  z-index: 2;
}
.fd-gallery-thumbs {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(76px, 1fr));
  gap: 0.6rem;
}
.fd-gallery-thumb {
  position: relative;
  height: 68px;
  padding: 0;
  border-radius: 12px;
  border: 2px solid #e2e8f0;
  background: #f8fafc;
  overflow: hidden;
  cursor: pointer;
  transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
}
.fd-gallery-thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
  transition: transform 0.25s ease;
}
.fd-gallery-thumb:hover {
  transform: translateY(-2px);
  border-color: #fb923c;
}
.fd-gallery-thumb:hover img {
  transform: scale(1.06);
}
.fd-gallery-thumb.active {
  border-color: #ea580c;
  box-shadow: 0 6px 14px -6px rgba(234, 88, 12, 0.45);
}
.fd-gallery-thumb.active::after {
  content: "";
  position: absolute;
  inset: 0;
  border-radius: 10px;
  box-shadow: inset 0 0 0 2px rgba(255, 255, 255, 0.7);
  pointer-events: none;
}
.fd-gallery-lightbox {
  position: fixed;
  inset: 0;
  z-index: 99999;
  background: rgba(15, 23, 42, 0.86);
  backdrop-filter: blur(6px);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1.5rem;
}
.fd-gallery-lightbox[hidden] {
  display: none !important;
}
.fd-gallery-lightbox-inner {
  position: relative;
  max-width: min(92vw, 820px);
  max-height: 86vh;
  display: flex;
  align-items: center;
  justify-content: center;
}
.fd-gallery-lightbox-inner img {
  max-width: 100%;
  max-height: 84vh;
  border-radius: 16px;
  box-shadow: 0 25px 60px rgba(0, 0, 0, 0.5);
  object-fit: contain;
}
.fd-gallery-lb-close {
  position: absolute;
  top: -14px;
  right: -14px;
  width: 38px;
  height: 38px;
  border-radius: 50%;
  border: none;
  background: #ffffff;
  color: #0f172a;
  font-size: 1.1rem;
  font-weight: 800;
  cursor: pointer;
  box-shadow: 0 6px 16px rgba(0, 0, 0, 0.28);
}
.fd-gallery-lb-close:hover {
  background: #fee2e2;
  color: #dc2626;
}
.fd-voucher-rec-box {
  background: linear-gradient(145deg, #fff9f2 0%, #ffffff 60%, #fff5eb 100%);
  border: 1px solid #fed7aa;
  border-radius: 14px;
  padding: 0.85rem 0.95rem;
  margin-bottom: 0;
  box-shadow: 0 8px 22px -12px rgba(234, 88, 12, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.9);
}
.fd-voucher-rec-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  flex-wrap: wrap;
  margin-bottom: 0.65rem;
  padding-bottom: 0.55rem;
  border-bottom: 1px dashed rgba(251, 146, 60, 0.35);
}
.fd-voucher-rec-title {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.86rem;
  font-weight: 800;
  color: #9a3412;
}
.fd-voucher-rec-icon-pill {
  width: 28px;
  height: 28px;
  border-radius: 8px;
  background: linear-gradient(135deg, #f97316, #ea580c);
  color: #ffffff;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 4px 10px -2px rgba(234, 88, 12, 0.38);
  flex-shrink: 0;
}
.fd-voucher-rec-all {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  padding: 0.28rem 0.72rem;
  border-radius: 999px;
  background: #ffffff;
  border: 1px solid #fed7aa;
  font-size: 0.76rem;
  font-weight: 700;
  color: #ea580c;
  text-decoration: none;
  transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
}
.fd-voucher-rec-all:hover {
  background: #ea580c;
  border-color: #ea580c;
  color: #ffffff;
  transform: translateX(2px);
  box-shadow: 0 4px 12px -2px rgba(234, 88, 12, 0.35);
}
.fd-voucher-rec-list {
  display: flex;
  flex-direction: column;
  gap: 0.55rem;
}
.fd-voucher-rec-row {
  position: relative;
  display: flex;
  align-items: stretch;
  justify-content: space-between;
  gap: 0.75rem;
  background: #ffffff;
  border: 1.5px solid #ffedd5;
  border-radius: 12px;
  overflow: hidden;
  box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03);
  transition: transform 0.22s cubic-bezier(0.16, 1, 0.3, 1),
              border-color 0.22s ease,
              background 0.22s ease,
              box-shadow 0.22s ease;
}
.fd-voucher-rec-row:hover {
  transform: translateY(-2px);
  border-color: #fb923c;
  background: linear-gradient(135deg, #fffdf9 0%, #fff7ed 100%);
  box-shadow: 0 8px 20px -8px rgba(234, 88, 12, 0.26);
}
.fd-voucher-rec-row.is-ship-row {
  border-color: #e0f2fe;
}
.fd-voucher-rec-row.is-ship-row:hover {
  border-color: #38bdf8;
  background: linear-gradient(135deg, #fbfdff 0%, #f0f9ff 100%);
  box-shadow: 0 8px 20px -8px rgba(2, 132, 199, 0.22);
}
.fd-voucher-rec-row.is-saved {
  border-color: #86efac;
  background: linear-gradient(135deg, #f0fdf4 0%, #ffffff 100%);
  box-shadow: 0 4px 14px -6px rgba(22, 163, 74, 0.22);
}
.fd-voucher-rec-row.is-saved:hover {
  border-color: #4ade80;
  background: linear-gradient(135deg, #ecfdf5 0%, #f0fdf4 100%);
}
.fd-voucher-rec-row.is-just-claimed {
  animation: fdVoucherClaimPop 0.42s cubic-bezier(0.16, 1, 0.3, 1);
}
@keyframes fdVoucherClaimPop {
  0%   { transform: scale(0.98); }
  45%  { transform: scale(1.018); }
  100% { transform: scale(1); }
}
.fd-voucher-rec-left {
  display: flex;
  align-items: stretch;
  min-width: 0;
  flex: 1;
}
.fd-voucher-chip-tag {
  position: relative;
  display: inline-flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  min-width: 86px;
  padding: 0.45rem 0.5rem;
  font-size: 0.71rem;
  font-weight: 900;
  letter-spacing: -0.2px;
  white-space: nowrap;
  flex-shrink: 0;
  background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%);
  color: #ea580c;
  border-right: 1.5px dashed #fdba74;
  transition: background 0.22s ease, color 0.22s ease, border-color 0.22s ease;
}
.fd-voucher-chip-tag::before,
.fd-voucher-chip-tag::after {
  content: "";
  position: absolute;
  right: -6px;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: #fff9f2;
  border: 1.5px solid #ffedd5;
  transition: border-color 0.22s ease;
}
.fd-voucher-chip-tag::before { top: -6px; }
.fd-voucher-chip-tag::after { bottom: -6px; }
.fd-voucher-rec-row:hover .fd-voucher-chip-tag {
  background: linear-gradient(135deg, #ffedd5 0%, #fed7aa 100%);
  color: #c2410c;
  border-right-color: #fb923c;
}
.fd-voucher-rec-row:hover .fd-voucher-chip-tag::before,
.fd-voucher-rec-row:hover .fd-voucher-chip-tag::after {
  border-color: #fb923c;
}
.fd-voucher-chip-tag.is-ship {
  background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
  color: #0284c7;
  border-right-color: #7dd3fc;
}
.fd-voucher-rec-row.is-ship-row:hover .fd-voucher-chip-tag.is-ship {
  background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
  color: #0369a1;
  border-right-color: #38bdf8;
}
.fd-voucher-rec-row.is-ship-row:hover .fd-voucher-chip-tag.is-ship::before,
.fd-voucher-rec-row.is-ship-row:hover .fd-voucher-chip-tag.is-ship::after {
  border-color: #38bdf8;
}
.fd-voucher-rec-row.is-saved .fd-voucher-chip-tag {
  background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%);
  color: #15803d;
  border-right-color: #86efac;
}
.fd-voucher-rec-row.is-saved .fd-voucher-chip-tag::before,
.fd-voucher-rec-row.is-saved .fd-voucher-chip-tag::after {
  border-color: #86efac;
}
.fd-voucher-rec-desc {
  display: flex;
  flex-direction: column;
  justify-content: center;
  padding: 0.52rem 0.25rem 0.52rem 0.85rem;
  min-width: 0;
  gap: 0.14rem;
}
.fd-voucher-rec-top {
  display: flex;
  align-items: center;
  gap: 0.42rem;
  min-width: 0;
  flex-wrap: wrap;
}
.fd-voucher-code-pill {
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 0.7rem;
  font-weight: 800;
  padding: 0.12rem 0.42rem;
  border-radius: 5px;
  background: #fff7ed;
  color: #c2410c;
  border: 1px solid #fed7aa;
  letter-spacing: 0.3px;
  flex-shrink: 0;
  transition: all 0.2s ease;
}
.fd-voucher-rec-row.is-ship-row .fd-voucher-code-pill {
  background: #f0f9ff;
  color: #0369a1;
  border-color: #bae6fd;
}
.fd-voucher-rec-row.is-saved .fd-voucher-code-pill {
  background: #ecfdf5;
  color: #15803d;
  border-color: #a7f3d0;
}
.fd-voucher-rec-desc strong {
  font-size: 0.81rem;
  font-weight: 800;
  color: #0f172a;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.fd-voucher-rec-desc small {
  font-size: 0.72rem;
  color: #64748b;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.fd-voucher-rec-action {
  display: flex;
  align-items: center;
  padding: 0.5rem 0.75rem 0.5rem 0;
  flex-shrink: 0;
}
.fd-voucher-claim-btn {
  position: relative;
  overflow: hidden;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.35rem;
  padding: 0.4rem 0.85rem;
  border-radius: 999px;
  border: none;
  background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
  color: #ffffff;
  font-size: 0.75rem;
  font-weight: 800;
  cursor: pointer;
  white-space: nowrap;
  text-decoration: none;
  box-shadow: 0 4px 12px -3px rgba(234, 88, 12, 0.45);
  transition: transform 0.2s cubic-bezier(0.16, 1, 0.3, 1),
              background 0.22s ease,
              box-shadow 0.22s ease,
              color 0.22s ease;
}
.fd-voucher-claim-btn::after {
  content: "";
  position: absolute;
  inset: 0;
  background: linear-gradient(105deg, transparent 25%, rgba(255, 255, 255, 0.42) 50%, transparent 75%);
  transform: translateX(-120%);
  transition: transform 0.55s cubic-bezier(0.22, 1, 0.36, 1);
}
.fd-voucher-claim-btn:hover:not(:disabled)::after {
  transform: translateX(120%);
}
.fd-voucher-claim-btn:hover:not(:disabled) {
  background: linear-gradient(135deg, #ea580c 0%, #c2410c 100%);
  color: #ffffff;
  transform: translateY(-1px) scale(1.04);
  box-shadow: 0 7px 16px -3px rgba(194, 65, 12, 0.55);
}
.fd-voucher-claim-btn:active:not(:disabled) {
  transform: translateY(0) scale(0.98);
}
.fd-voucher-claim-btn.is-ship-btn {
  background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
  box-shadow: 0 4px 12px -3px rgba(2, 132, 199, 0.42);
}
.fd-voucher-claim-btn.is-ship-btn:hover:not(:disabled) {
  background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
  box-shadow: 0 7px 16px -3px rgba(3, 105, 161, 0.52);
}
.fd-voucher-claim-btn.is-saved,
.fd-voucher-claim-btn:disabled {
  background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
  border: 1px solid #86efac;
  color: #15803d;
  box-shadow: none;
  cursor: default;
  transform: none;
}
.fd-voucher-claim-btn.is-saved::after {
  display: none;
}
.fd-voucher-rec-head-actions {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  flex-shrink: 0;
}
.fd-voucher-rec-nav {
  display: none;
}
.fd-voucher-rec-row {
  min-height: 64px;
  align-items: center;
}
.fd-voucher-chip-tag {
  min-width: 96px;
  text-align: center;
  line-height: 1.15;
}
@media (max-width: 640px) {
  .fd-voucher-rec-box {
    padding: 0.65rem 0.72rem;
    border-radius: 14px;
  }
  .fd-voucher-rec-head {
    flex-wrap: nowrap;
    gap: 0.45rem;
    margin-bottom: 0.52rem;
    padding-bottom: 0.45rem;
  }
  .fd-voucher-rec-title {
    min-width: 0;
    font-size: 0.77rem;
    gap: 0.32rem;
  }
  .fd-voucher-rec-title > span:last-child {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .fd-voucher-rec-icon-pill {
    width: 22px;
    height: 22px;
    border-radius: 7px;
  }
  .fd-voucher-rec-head-actions {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    flex-shrink: 0;
  }
  .fd-voucher-rec-all {
    padding: 0.2rem 0.5rem;
    font-size: 0.69rem;
    white-space: nowrap;
  }
  .fd-voucher-rec-nav {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
  }
  .fd-voucher-rec-nav-btn {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    border: 1px solid #fed7aa;
    background: #ffffff;
    color: #ea580c;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    padding: 0;
  }
  .fd-voucher-rec-nav-btn:disabled {
    opacity: 0.4;
    cursor: default;
  }
  .fd-voucher-rec-list {
    flex-direction: row;
    flex-wrap: nowrap;
    overflow-x: auto;
    scroll-snap-type: x mandatory;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
    gap: 0.5rem;
    padding-bottom: 2px;
  }
  .fd-voucher-rec-list::-webkit-scrollbar {
    display: none;
  }
  .fd-voucher-rec-row {
    flex: 0 0 226px;
    width: 226px;
    min-height: 0;
    scroll-snap-align: start;
    flex-direction: column;
    align-items: stretch;
    justify-content: flex-start;
    padding: 0.52rem 0.62rem;
    gap: 0;
    border-radius: 12px;
  }
  .fd-voucher-rec-left {
    flex-direction: column;
    align-items: stretch;
    gap: 0.32rem;
  }
  .fd-voucher-chip-tag {
    width: auto;
    min-width: 0;
    align-self: flex-start;
    flex-direction: row;
    padding: 0.16rem 0.48rem;
    font-size: 0.66rem;
    border-right: none;
    border-radius: 6px;
    line-height: 1.2;
  }
  .fd-voucher-chip-tag::before,
  .fd-voucher-chip-tag::after {
    display: none;
  }
  .fd-voucher-rec-desc {
    padding: 0;
    gap: 0.14rem;
  }
  .fd-voucher-rec-top {
    flex-wrap: nowrap;
    gap: 0.32rem;
  }
  .fd-voucher-code-pill {
    font-size: 0.66rem;
    padding: 0.08rem 0.34rem;
  }
  .fd-voucher-rec-desc strong {
    font-size: 0.76rem;
  }
  .fd-voucher-rec-desc small {
    font-size: 0.69rem;
  }
  .fd-voucher-rec-action {
    position: absolute;
    top: 0.45rem;
    right: 0.5rem;
    padding: 0;
  }
  .fd-voucher-claim-btn {
    padding: 0.22rem 0.58rem;
    font-size: 0.68rem;
    gap: 0.22rem;
  }
}
.fd-variant-card {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  padding: 1.15rem 1.25rem;
  margin-bottom: 1.25rem;
  box-shadow: 0 1px 3px rgba(0,0,0,0.02);
}
.fd-variant-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.65rem;
  margin-bottom: 0.85rem;
}
.fd-variant-title {
  font-size: 0.96rem;
  font-weight: 800;
  color: #1e293b;
  display: flex;
  align-items: center;
  gap: 0.45rem;
  min-width: 0;
  flex: 1;
}
.fd-variant-title svg {
  flex-shrink: 0;
}
.fd-variant-badge {
  font-size: 0.75rem;
  font-weight: 700;
  padding: 0.2rem 0.58rem;
  border-radius: 999px;
  background: #f1f5f9;
  color: #64748b;
  white-space: nowrap;
  flex-shrink: 0;
}
.fd-variant-badge.required {
  background: #fee2e2;
  color: #ef4444;
}
.fd-variant-badge.optional {
  background: #ecfdf5;
  color: #059669;
}
.fd-size-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.7rem;
}
.fd-size-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.65rem;
  min-height: 52px;
  padding: 0.7rem 0.9rem;
  border: 1.5px solid #e2e8f0;
  border-radius: 12px;
  background: #fff;
  cursor: pointer;
  transition: all 0.18s ease;
  user-select: none;
}
.fd-size-item:hover {
  border-color: #fdba74;
  background: #fffaf5;
  transform: translateY(-1px);
  box-shadow: 0 4px 12px rgba(234, 88, 12, 0.08);
}
.fd-size-item.selected {
  border-color: #ea580c;
  background: #fff7ed;
  box-shadow: 0 0 0 2px rgba(234, 88, 12, 0.12);
}
.fd-size-info {
  display: flex;
  align-items: center;
  gap: 0.55rem;
  min-width: 0;
  flex: 1;
}
.fd-size-radio {
  width: 17px;
  height: 17px;
  flex-shrink: 0;
  accent-color: #ea580c;
  cursor: pointer;
}
.fd-size-name {
  font-size: 0.87rem;
  font-weight: 700;
  color: #1e293b;
  line-height: 1.3;
}
.fd-size-price {
  font-size: 0.84rem;
  font-weight: 800;
  color: #ea580c;
  white-space: nowrap;
  flex-shrink: 0;
  font-variant-numeric: tabular-nums;
}

.fd-toppings-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.7rem;
}
.fd-topping-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.65rem;
  min-height: 52px;
  padding: 0.7rem 0.9rem;
  border: 1.5px solid #e2e8f0;
  border-radius: 12px;
  background: #fff;
  cursor: pointer;
  transition: all 0.18s ease;
  user-select: none;
}
.fd-topping-item:hover {
  border-color: #fdba74;
  background: #fffaf5;
  transform: translateY(-1px);
  box-shadow: 0 4px 12px rgba(234, 88, 12, 0.08);
}
.fd-topping-item.selected {
  border-color: #ea580c;
  background: #fff7ed;
  box-shadow: 0 0 0 2px rgba(234, 88, 12, 0.1);
}
.fd-topping-left {
  display: flex;
  align-items: center;
  gap: 0.55rem;
  min-width: 0;
  flex: 1;
}
.fd-topping-cb {
  width: 17px;
  height: 17px;
  flex-shrink: 0;
  accent-color: #ea580c;
  cursor: pointer;
}
.fd-topping-name {
  font-size: 0.87rem;
  font-weight: 600;
  color: #334155;
  line-height: 1.3;
}
.fd-topping-price {
  font-size: 0.84rem;
  font-weight: 800;
  color: #ea580c;
  white-space: nowrap;
  flex-shrink: 0;
  font-variant-numeric: tabular-nums;
}

.fd-cta-bar {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) minmax(0, 1fr);
  align-items: center;
  gap: 0.85rem;
  margin-top: 1.35rem;
}
.fd-cta-bar .quantity-control {
  display: inline-flex;
  align-items: stretch;
  height: 52px;
  flex-shrink: 0;
  background: #ffffff;
  border: 1.5px solid var(--border-color);
  border-radius: var(--radius-md);
  overflow: hidden;
  padding: 0;
}
.fd-cta-bar .quantity-control .qty-btn {
  width: 48px;
  height: auto;
  border: none;
  border-radius: 0;
  padding: 0;
  margin: 0;
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  line-height: 1;
  background: var(--bg-surface);
  color: var(--text-main);
  font-size: 1.3rem;
  font-weight: 800;
  cursor: pointer;
  transition: background 0.2s ease, color 0.2s ease, border-color 0.2s ease;
}
.fd-cta-bar .quantity-control .qty-btn:first-child {
  border-right: 1px solid var(--border-color);
}
.fd-cta-bar .quantity-control .qty-btn:last-child {
  border-left: 1px solid var(--border-color);
}
.fd-cta-bar .quantity-control .qty-btn:hover {
  background: var(--primary-color);
  border-color: var(--primary-color);
  color: #ffffff;
}
.fd-cta-bar .quantity-control .qty-input {
  width: 56px;
  height: auto;
  background: #ffffff;
  border: none;
  outline: none;
  text-align: center;
  color: var(--text-main);
  font-weight: 800;
  font-size: 1rem;
  padding: 0;
}
.fd-cta-bar .quantity-control .qty-input::-webkit-inner-spin-button,
.fd-cta-bar .quantity-control .qty-input::-webkit-outer-spin-button {
  -webkit-appearance: none;
  margin: 0;
}
.fd-cta-bar .btn {
  width: 100%;
  height: 48px;
  padding: 0 1rem;
  justify-content: center;
  white-space: nowrap;
  font-size: 0.92rem;
}
@media (max-width: 640px) {
  .fd-variant-card {
    padding: 0.78rem 0.85rem;
    margin-bottom: 0.85rem;
    border-radius: 12px;
  }
  .fd-variant-head {
    gap: 0.45rem;
    margin-bottom: 0.58rem;
  }
  .fd-variant-title {
    font-size: 0.84rem;
    line-height: 1.3;
    gap: 0.35rem;
  }
  .fd-variant-badge {
    font-size: 0.69rem;
    padding: 0.16rem 0.52rem;
  }
  .fd-size-grid,
  .fd-toppings-list {
    gap: 0.45rem;
  }
  .fd-size-item,
  .fd-topping-item {
    min-height: 42px;
    padding: 0.5rem 0.72rem;
    border-radius: 10px;
    gap: 0.45rem;
  }
  .fd-size-info,
  .fd-topping-left {
    gap: 0.45rem;
  }
  .fd-size-name,
  .fd-topping-name {
    font-size: 0.81rem;
    line-height: 1.28;
  }
  .fd-size-price,
  .fd-topping-price {
    font-size: 0.79rem;
  }
  .fd-summary-strip {
    padding: 0.6rem 0.8rem;
    margin-bottom: 0;
    font-size: 0.8rem;
  }
}

@media (max-width: 560px) {
  .fd-size-grid,
  .fd-toppings-list {
    grid-template-columns: 1fr;
  }
  .fd-cta-bar {
    grid-template-columns: auto minmax(0, 1fr);
    gap: 0.55rem;
    margin-top: 0.75rem;
  }
  .fd-cta-bar .quantity-control {
    grid-column: auto;
    justify-self: stretch;
    height: 44px;
    border-radius: 11px;
  }
  .fd-cta-bar .quantity-control .qty-btn {
    width: 38px;
    font-size: 1.15rem;
  }
  .fd-cta-bar .quantity-control .qty-input {
    width: 38px;
    font-size: 0.94rem;
  }
  .fd-cta-bar .btn {
    white-space: nowrap;
    height: 44px;
    min-height: 44px;
    padding: 0 0.72rem;
    font-size: 0.85rem;
    line-height: 1;
    border-radius: 11px;
  }
  .fd-cta-bar #btn-buy-now {
    grid-column: 1 / -1;
    height: 46px;
    font-size: 0.92rem;
    font-weight: 800;
  }
}

.fd-attr-group {
  margin-bottom: 0.85rem;
}
.fd-attr-group:last-child {
  margin-bottom: 0;
}
.fd-attr-name {
  font-size: 0.85rem;
  font-weight: 750;
  color: #475569;
  margin-bottom: 0.45rem;
}
.fd-attr-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.45rem;
}
.fd-chip-btn {
  padding: 0.4rem 0.8rem;
  border-radius: 999px;
  border: 1.5px solid #e2e8f0;
  background: #fff;
  color: #475569;
  font-size: 0.82rem;
  font-weight: 650;
  cursor: pointer;
  transition: all 0.15s ease;
}
.fd-chip-btn:hover {
  border-color: #cbd5e1;
  background: #f8fafc;
}
.fd-chip-btn.active {
  border-color: #ea580c;
  background: #ea580c;
  color: #ffffff;
}
.fd-note-input {
  width: 100%;
  padding: 0.65rem 0.85rem;
  border: 1.5px solid #e2e8f0;
  border-radius: 10px;
  font-size: 0.88rem;
  color: #334155;
  outline: none;
  font-family: inherit;
  transition: border-color 0.16s ease;
}
.fd-note-input:focus {
  border-color: #ea580c;
  box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.1);
}
.fd-summary-strip {
  background: #f8fafc;
  border: 1px dashed #cbd5e1;
  border-radius: 10px;
  padding: 0.75rem 1rem;
  margin-bottom: 1.25rem;
  font-size: 0.86rem;
  color: #475569;
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.5rem;
}

/* Mobile Pop-up Trigger & Bottom-Sheet Customization */
.fd-customize-trigger,
.fd-options-backdrop,
.fd-options-sheet-header,
.fd-options-sheet-footer {
  display: none;
}
.fd-options-modal,
.fd-options-sheet,
.fd-options-sheet-body {
  display: contents;
}

@keyframes fdSheetSlideUp {
  from {
    opacity: 0;
    transform: translateY(28px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@media (max-width: 768px) {
  .fd-customize-trigger {
    display: block;
    background: #fffdfb;
    border: 1.5px solid #fed7aa;
    border-radius: 14px;
    padding: 0.82rem 0.92rem;
    margin-bottom: 0;
    cursor: pointer;
    box-shadow: 0 4px 14px -8px rgba(234, 88, 12, 0.22);
    transition: border-color 0.16s ease, background-color 0.16s ease, transform 0.12s ease;
  }
  .fd-customize-trigger:active {
    transform: scale(0.99);
    background: #fff7ed;
  }
  .fd-ct-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-bottom: 0.48rem;
  }
  .fd-ct-title {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    font-size: 0.9rem;
    font-weight: 800;
    color: #0f172a;
  }
  .fd-ct-title svg {
    color: #ea580c;
    flex-shrink: 0;
  }
  .fd-ct-cta {
    display: inline-flex;
    align-items: center;
    padding: 0.22rem 0.62rem;
    border-radius: 999px;
    background: #fff7ed;
    border: 1px solid #fdba74;
    color: #ea580c;
    font-size: 0.74rem;
    font-weight: 800;
    white-space: nowrap;
    flex-shrink: 0;
  }
  .fd-ct-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.36rem;
  }
  .fd-ct-chip {
    display: inline-flex;
    align-items: center;
    max-width: 100%;
    padding: 0.22rem 0.56rem;
    border-radius: 8px;
    background: #f1f5f9;
    color: #334155;
    font-size: 0.75rem;
    font-weight: 600;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .fd-ct-chip.is-accent {
    background: #fff7ed;
    color: #c2410c;
    font-weight: 700;
  }

  .fd-options-modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 1200;
    align-items: flex-end;
    justify-content: center;
  }
  .fd-options-modal.is-open {
    display: flex;
  }
  .fd-options-backdrop {
    display: block;
    position: absolute;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(2px);
  }
  .fd-options-sheet {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    width: 100%;
    max-width: 560px;
    max-height: 86dvh;
    background: #ffffff;
    border-radius: 20px 20px 0 0;
    overflow: hidden;
    box-shadow: 0 -12px 36px rgba(15, 23, 42, 0.24);
    animation: fdSheetSlideUp 0.22s cubic-bezier(0.16, 1, 0.3, 1);
  }
  .fd-options-sheet-header {
    display: block;
    flex-shrink: 0;
    background: #ffffff;
    border-bottom: 1px solid #f1f5f9;
    padding: 0.45rem 1rem 0.75rem;
  }
  .fd-options-drag-pill {
    width: 38px;
    height: 4px;
    border-radius: 999px;
    background: #cbd5e1;
    margin: 0 auto 0.55rem;
  }
  .fd-options-header-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
  }
  .fd-options-modal-title {
    margin: 0;
    font-size: 1rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.25;
  }
  .fd-options-modal-sub {
    margin: 0.14rem 0 0;
    font-size: 0.76rem;
    color: #64748b;
    font-weight: 500;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: calc(100vw - 92px);
  }
  .fd-options-close-btn {
    width: 32px;
    height: 32px;
    border-radius: 999px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    color: #475569;
    font-size: 0.92rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    cursor: pointer;
  }
  .fd-options-sheet-body {
    display: block;
    flex: 1 1 auto;
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    padding: 0.85rem;
    background: #f8fafc;
  }
  .fd-options-sheet-body .fd-variant-card:last-child {
    margin-bottom: 0;
  }
  .fd-options-sheet-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-shrink: 0;
    background: #ffffff;
    border-top: 1px solid #e2e8f0;
    padding: 0.75rem 1rem calc(0.75rem + env(safe-area-inset-bottom, 0px));
  }
  .fd-options-foot-total {
    display: flex;
    flex-direction: column;
    min-width: 0;
  }
  .fd-options-foot-total span {
    font-size: 0.72rem;
    color: #64748b;
    font-weight: 600;
  }
  .fd-options-foot-total strong {
    font-size: 1.08rem;
    color: #ea580c;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
  }
  .fd-options-confirm-btn {
    flex: 1;
    height: 44px;
    border-radius: 12px;
    font-size: 0.9rem;
    font-weight: 800;
    justify-content: center;
    white-space: nowrap;
  }
}

/* --- PRODUCT REVIEWS SECTION --- */
.pr-section {
  margin-top: 2.75rem;
  margin-bottom: 3.5rem;
  background: #ffffff;
  border: 1px solid var(--border-color);
  border-radius: var(--radius-xl);
  padding: 2rem 2.25rem;
  box-shadow: var(--shadow-sm);
}
.pr-header-top {
  display: flex;
  justify-content: space-between;
  align-items: flex-end;
  gap: 1rem;
  margin-bottom: 1.5rem;
  flex-wrap: wrap;
}
.pr-section-title {
  font-size: 1.45rem;
  font-weight: 800;
  color: var(--text-main);
  margin: 0 0 0.25rem;
}
.pr-section-sub {
  margin: 0;
  color: var(--text-muted);
  font-size: 0.9rem;
}
.pr-overview-box {
  display: grid;
  grid-template-columns: 220px 1fr 260px;
  gap: 1.75rem;
  align-items: center;
  background: linear-gradient(135deg, #fffaf5 0%, #fff7ed 100%);
  border: 1px solid #fed7aa;
  border-radius: 16px;
  padding: 1.5rem;
  margin-bottom: 1.5rem;
}
.pr-score-col {
  text-align: center;
  border-right: 1px solid #fed7aa;
  padding-right: 1.25rem;
}
.pr-score-num {
  font-size: 2.75rem;
  font-weight: 900;
  color: #ea580c;
  line-height: 1.05;
}
.pr-score-max {
  font-size: 1rem;
  font-weight: 700;
  color: #9a3412;
}
.pr-score-stars {
  color: var(--accent-gold);
  font-size: 1.25rem;
  letter-spacing: 2px;
  margin: 0.35rem 0;
}
.pr-score-count {
  font-size: 0.85rem;
  color: #7c2d12;
  font-weight: 600;
}
.pr-bars-col {
  display: flex;
  flex-direction: column;
  gap: 0.45rem;
}
.pr-bar-row {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  cursor: pointer;
  padding: 0.15rem 0.4rem;
  border-radius: 8px;
  transition: background 0.15s;
}
.pr-bar-row:hover {
  background: rgba(234, 88, 12, 0.08);
}
.pr-bar-label {
  font-size: 0.82rem;
  font-weight: 700;
  color: #334155;
  min-width: 44px;
}
.pr-bar-track {
  flex: 1;
  height: 9px;
  background: #fde68a;
  background: rgba(251, 146, 60, 0.18);
  border-radius: 999px;
  overflow: hidden;
}
.pr-bar-fill {
  height: 100%;
  background: linear-gradient(90deg, #f59e0b, #ea580c);
  border-radius: 999px;
  transition: width 0.35s ease;
}
.pr-bar-pct {
  font-size: 0.78rem;
  font-weight: 600;
  color: #64748b;
  min-width: 68px;
  text-align: right;
}
.pr-cta-col {
  text-align: center;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.6rem;
}
.pr-verified-note {
  font-size: 0.78rem;
  font-weight: 700;
  color: #059669;
  background: #ecfdf5;
  border: 1px solid #a7f3d0;
  padding: 0.25rem 0.7rem;
  border-radius: 999px;
}
.pr-form-card {
  background: #f8fafc;
  border: 1.5px solid #e2e8f0;
  border-radius: 16px;
  padding: 1.5rem;
  margin-bottom: 1.75rem;
  animation: fadeIn 0.2s ease;
}
.pr-form-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1rem;
}
.pr-star-picker {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  font-size: 2rem;
  cursor: pointer;
  user-select: none;
}
.pr-star-btn {
  background: none;
  border: none;
  padding: 0 2px;
  font-size: 2rem;
  line-height: 1;
  cursor: pointer;
  color: #cbd5e1;
  transition: transform 0.14s ease, color 0.14s ease;
}
.pr-star-btn:hover {
  transform: scale(1.16);
}
.pr-star-btn.active {
  color: #f59e0b;
}
.pr-quick-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 0.45rem;
  margin: 0.75rem 0 1rem;
}
.pr-quick-chip {
  font-size: 0.78rem;
  font-weight: 600;
  padding: 0.32rem 0.75rem;
  border-radius: 999px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #475569;
  cursor: pointer;
  transition: all 0.15s ease;
}
.pr-quick-chip:hover {
  border-color: #ea580c;
  color: #ea580c;
  background: #fff7ed;
}
.pr-textarea {
  width: 100%;
  min-height: 96px;
  padding: 0.8rem 1rem;
  border: 1.5px solid #cbd5e1;
  border-radius: 12px;
  font-family: inherit;
  font-size: 0.92rem;
  color: #1e293b;
  resize: vertical;
  outline: none;
  background: #ffffff;
}
.pr-textarea:focus {
  border-color: #ea580c;
  box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.12);
}
.pr-toolbar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  flex-wrap: wrap;
  margin-bottom: 1.25rem;
  padding-bottom: 1rem;
  border-bottom: 1px solid #f1f5f9;
}
.pr-filter-pills {
  display: flex;
  flex-wrap: wrap;
  gap: 0.45rem;
}
.pr-filter-btn {
  padding: 0.4rem 0.9rem;
  border-radius: 999px;
  border: 1.5px solid #e2e8f0;
  background: #ffffff;
  color: #475569;
  font-size: 0.82rem;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.15s ease;
}
.pr-filter-btn:hover {
  border-color: #fdba74;
  color: #ea580c;
}
.pr-filter-btn.active {
  background: #ea580c;
  border-color: #ea580c;
  color: #ffffff;
}
.pr-sort-select {
  padding: 0.45rem 0.85rem;
  border-radius: 10px;
  border: 1.5px solid #e2e8f0;
  background: #ffffff;
  color: #334155;
  font-size: 0.84rem;
  font-weight: 600;
  outline: none;
  cursor: pointer;
}
.pr-list {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}
.pr-card {
  border: 1px solid #f1f5f9;
  background: #ffffff;
  border-radius: 14px;
  padding: 1.25rem;
  transition: box-shadow 0.18s ease, border-color 0.18s ease;
}
.pr-card:hover {
  border-color: #fed7aa;
  box-shadow: 0 4px 16px rgba(234, 88, 12, 0.06);
}
.pr-card.is-hidden-review {
  opacity: 0.62;
  background: #f8fafc;
  border-style: dashed;
}
.pr-card-top {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 0.85rem;
  margin-bottom: 0.6rem;
}
.pr-user-wrap {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}
.pr-avatar {
  width: 42px;
  height: 42px;
  border-radius: 50%;
  object-fit: cover;
  flex-shrink: 0;
  border: 2px solid #ffedd5;
}
.pr-avatar-fallback {
  width: 42px;
  height: 42px;
  border-radius: 50%;
  background: linear-gradient(135deg, #f97316, #ea580c);
  color: #ffffff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 800;
  font-size: 1rem;
  flex-shrink: 0;
}
.pr-user-name-row {
  display: flex;
  align-items: center;
  gap: 0.45rem;
  flex-wrap: wrap;
}
.pr-user-name {
  font-weight: 800;
  font-size: 0.95rem;
  color: #0f172a;
}
.pr-verified-badge {
  font-size: 0.72rem;
  font-weight: 700;
  color: #059669;
  background: #ecfdf5;
  padding: 0.12rem 0.5rem;
  border-radius: 999px;
  border: 1px solid #a7f3d0;
}
.pr-mine-badge {
  font-size: 0.72rem;
  font-weight: 700;
  color: #c2410c;
  background: #ffedd5;
  padding: 0.12rem 0.5rem;
  border-radius: 999px;
}
.pr-meta-sub {
  display: flex;
  align-items: center;
  gap: 0.55rem;
  font-size: 0.78rem;
  color: #64748b;
  margin-top: 0.2rem;
  flex-wrap: wrap;
}
.pr-card-stars {
  color: #f59e0b;
  font-size: 0.95rem;
  letter-spacing: 1px;
}
.pr-variant-chip {
  display: inline-block;
  margin: 0.25rem 0 0.5rem;
  font-size: 0.78rem;
  color: #475569;
  background: #f1f5f9;
  padding: 0.22rem 0.65rem;
  border-radius: 8px;
}
.pr-comment-body {
  margin: 0.35rem 0 0.75rem;
  font-size: 0.94rem;
  line-height: 1.6;
  color: #1e293b;
  white-space: pre-line;
}
.pr-reply-box {
  background: #fff7ed;
  border-left: 3px solid #ea580c;
  border-radius: 0 10px 10px 0;
  padding: 0.75rem 1rem;
  margin: 0.65rem 0 0.75rem;
}
.pr-reply-head {
  font-size: 0.8rem;
  font-weight: 800;
  color: #c2410c;
  margin-bottom: 0.25rem;
  display: flex;
  justify-content: space-between;
  gap: 0.5rem;
}
.pr-reply-text {
  margin: 0;
  font-size: 0.88rem;
  color: #431407;
  line-height: 1.5;
}
.pr-card-actions {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.65rem;
  flex-wrap: wrap;
}
.pr-helpful-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.32rem 0.75rem;
  border-radius: 999px;
  border: 1px solid #e2e8f0;
  background: #ffffff;
  color: #475569;
  font-size: 0.79rem;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.15s ease;
}
.pr-helpful-btn:hover,
.pr-helpful-btn.active {
  border-color: #ea580c;
  background: #fff7ed;
  color: #ea580c;
}
.pr-owner-actions {
  display: flex;
  gap: 0.5rem;
  align-items: center;
  flex-wrap: wrap;
}
.pr-mini-btn {
  padding: 0.28rem 0.65rem;
  border-radius: 8px;
  border: 1px solid #e2e8f0;
  background: #f8fafc;
  color: #334155;
  font-size: 0.78rem;
  font-weight: 700;
  cursor: pointer;
}
.pr-mini-btn:hover {
  background: #f1f5f9;
}
.pr-mini-btn.danger:hover {
  background: #fee2e2;
  border-color: #fecaca;
  color: #dc2626;
}
.pr-inline-reply-form {
  margin-top: 0.75rem;
  padding-top: 0.75rem;
  border-top: 1px dashed #e2e8f0;
  display: flex;
  gap: 0.5rem;
}
.pr-empty-state {
  text-align: center;
  padding: 2.75rem 1rem;
  background: #f8fafc;
  border-radius: 14px;
  border: 1px dashed #cbd5e1;
  color: #64748b;
}
@media (max-width: 900px) {
  .pr-overview-box {
    grid-template-columns: 1fr;
    text-align: center;
  }
  .pr-score-col {
    border-right: none;
    border-bottom: 1px solid #fed7aa;
    padding-right: 0;
    padding-bottom: 1rem;
  }
  .pr-section {
    padding: 1.25rem;
  }
}

@media (max-width: 640px) {
  .pr-section {
    margin-top: 1.2rem;
    margin-bottom: 1.75rem;
    padding: 0.92rem 0.85rem;
    border-radius: 16px;
  }
  .pr-header-top {
    margin-bottom: 0.82rem;
    gap: 0.35rem;
  }
  .pr-section-title {
    font-size: 1.06rem;
    margin-bottom: 0.15rem;
  }
  .pr-section-sub {
    font-size: 0.79rem;
    line-height: 1.38;
  }
  .pr-overview-box {
    grid-template-columns: 102px minmax(0, 1fr);
    gap: 0.72rem 0.8rem;
    text-align: left;
    padding: 0.82rem;
    border-radius: 13px;
    margin-bottom: 0.95rem;
    align-items: center;
  }
  .pr-score-col {
    border-right: 1px solid #fed7aa;
    border-bottom: none;
    padding-right: 0.65rem;
    padding-bottom: 0;
    text-align: center;
  }
  .pr-score-num {
    font-size: 1.85rem;
  }
  .pr-score-max {
    font-size: 0.82rem;
  }
  .pr-score-stars {
    font-size: 0.9rem;
    letter-spacing: 1px;
    margin: 0.18rem 0;
  }
  .pr-score-count {
    font-size: 0.72rem;
    line-height: 1.25;
  }
  .pr-bars-col {
    gap: 0.22rem;
    min-width: 0;
  }
  .pr-bar-row {
    gap: 0.38rem;
    padding: 0.06rem 0.12rem;
  }
  .pr-bar-label {
    font-size: 0.72rem;
    min-width: 26px;
  }
  .pr-bar-track {
    height: 6px;
  }
  .pr-bar-pct {
    font-size: 0.7rem;
    min-width: 48px;
  }
  .pr-cta-col {
    grid-column: 1 / -1;
    padding-top: 0.68rem;
    border-top: 1px solid #fed7aa;
    gap: 0.35rem;
  }
  .pr-cta-col .btn {
    height: 40px;
    font-size: 0.84rem;
    padding: 0 0.85rem;
    border-radius: 10px !important;
  }
  .pr-verified-note {
    font-size: 0.72rem;
    padding: 0.18rem 0.56rem;
  }
  .pr-toolbar {
    flex-direction: column;
    align-items: stretch;
    gap: 0.55rem;
    margin-bottom: 0.85rem;
    padding-bottom: 0.72rem;
  }
  .pr-filter-pills {
    flex-wrap: nowrap;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
    gap: 0.36rem;
    padding-bottom: 2px;
  }
  .pr-filter-pills::-webkit-scrollbar {
    display: none;
  }
  .pr-filter-btn {
    flex-shrink: 0;
    white-space: nowrap;
    padding: 0.28rem 0.68rem;
    font-size: 0.75rem;
  }
  .pr-sort-select {
    align-self: flex-end;
    padding: 0.34rem 0.68rem;
    font-size: 0.78rem;
    border-radius: 9px;
  }
  .pr-list {
    gap: 0.65rem;
  }
  .pr-card {
    padding: 0.82rem 0.88rem;
    border-radius: 12px;
  }
  .pr-card-top {
    gap: 0.55rem;
    margin-bottom: 0.42rem;
  }
  .pr-user-wrap {
    gap: 0.55rem;
    min-width: 0;
    flex: 1;
  }
  .pr-avatar,
  .pr-avatar-fallback {
    width: 34px;
    height: 34px;
    font-size: 0.86rem;
  }
  .pr-user-name {
    font-size: 0.86rem;
  }
  .pr-verified-badge,
  .pr-mine-badge {
    font-size: 0.66rem;
    padding: 0.08rem 0.42rem;
  }
  .pr-meta-sub {
    font-size: 0.71rem;
    gap: 0.4rem;
    margin-top: 0.12rem;
  }
  .pr-card-stars {
    font-size: 0.82rem;
    flex-shrink: 0;
  }
  .pr-variant-chip {
    font-size: 0.72rem;
    padding: 0.16rem 0.5rem;
    margin: 0.18rem 0 0.38rem;
  }
  .pr-comment-body {
    font-size: 0.85rem;
    line-height: 1.5;
    margin: 0.25rem 0 0.55rem;
  }
  .pr-reply-box {
    padding: 0.55rem 0.72rem;
    margin: 0.45rem 0 0.55rem;
  }
  .pr-reply-head {
    font-size: 0.74rem;
  }
  .pr-reply-text {
    font-size: 0.8rem;
  }
  .pr-helpful-btn,
  .pr-mini-btn {
    padding: 0.24rem 0.58rem;
    font-size: 0.73rem;
  }
  .pr-form-card {
    padding: 0.92rem;
    border-radius: 13px;
    margin-bottom: 1rem;
  }
  .pr-star-picker,
  .pr-star-btn {
    font-size: 1.6rem;
  }
}
</style>

<!-- Page Header Bar -->
<div class="page-header-bar">
  <div class="container">
    <div class="breadcrumb">
      <a href="<?= getUrl('index.php') ?>">Trang chủ</a> <span>/</span> 
      <a href="<?= getUrl('foods.php') ?>">Món ăn</a> <span>/</span> 
      <span><?= escapeHtml($product['name']) ?></span>
    </div>
    <h1 class="page-title">Thông Tin Món Ăn</h1>
  </div>
</div>

<main class="container">
  <div id="food-detail-container" style="margin-top: 2rem;">
    <div class="food-detail-grid">
      <!-- CỘT TRÁI: Bộ sưu tập ảnh & Voucher gợi ý theo mức giá -->
      <div class="fd-left-col">
        <div class="fd-gallery-wrap">
          <div class="food-gallery-main" onclick="fdOpenGalleryLightbox()">
            <img id="fd-gallery-main-img"
                 src="<?= escapeHtml($galleryImages[0]['url'] ?? getFoodImageUrl($product['image_url'] ?? '')) ?>"
                 alt="<?= escapeHtml($product['name']) ?>" class="food-gallery-img"
                 referrerpolicy="no-referrer"
                 onerror="this.onerror=null; this.src='<?= BASE_URL ?>/assets/images/foods/banh-mi-chao.jpg';">
            <?php if (count($galleryImages) > 1): ?>
              <button type="button" class="fd-gallery-nav-btn prev" onclick="event.stopPropagation(); fdStepGallery(-1);" aria-label="Ảnh trước">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
              </button>
              <button type="button" class="fd-gallery-nav-btn next" onclick="event.stopPropagation(); fdStepGallery(1);" aria-label="Ảnh tiếp theo">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
              </button>
              <span class="fd-gallery-counter" id="fd-gallery-counter">1 / <?= count($galleryImages) ?></span>
            <?php endif; ?>
          </div>

          <?php if (count($galleryImages) > 1): ?>
            <div class="fd-gallery-thumbs" id="fd-gallery-thumbs">
              <?php foreach ($galleryImages as $gIdx => $gItem): ?>
                <button type="button"
                        class="fd-gallery-thumb <?= $gIdx === 0 ? 'active' : '' ?>"
                        onclick="fdSelectGalleryImage(<?= (int)$gIdx ?>)"
                        aria-label="Xem ảnh <?= (int)$gIdx + 1 ?>">
                  <img src="<?= escapeHtml($gItem['url']) ?>"
                       alt="<?= escapeHtml($product['name']) ?> - ảnh <?= (int)$gIdx + 1 ?>"
                       loading="lazy"
                       referrerpolicy="no-referrer"
                       onerror="this.onerror=null; this.src='<?= BASE_URL ?>/assets/images/foods/banh-mi-chao.jpg';">
                </button>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <?php
          $recDiscounts = array_slice($productVoucherRec['discount_vouchers'] ?? [], 0, 2);
          $recShips = array_slice($productVoucherRec['freeship_vouchers'] ?? [], 0, 2);
          $allRecVouchers = array_merge($recDiscounts, $recShips);
        ?>
        <?php if (!empty($allRecVouchers)): ?>
          <div class="fd-voucher-rec-box">
            <div class="fd-voucher-rec-head">
              <span class="fd-voucher-rec-title">
                <span class="fd-voucher-rec-icon-pill"><?= ffIcon('ticket', 14) ?></span>
                <span><?= escapeHtml($productVoucherRec['tier_label'] ?? 'Voucher gợi ý cho món này') ?></span>
              </span>
              <div class="fd-voucher-rec-head-actions">
                <div class="fd-voucher-rec-nav" aria-label="Chuyển voucher">
                  <button type="button" class="fd-voucher-rec-nav-btn" data-dir="-1" aria-label="Voucher trước" onclick="fdScrollVoucherStrip(-1)">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
                  </button>
                  <button type="button" class="fd-voucher-rec-nav-btn" data-dir="1" aria-label="Voucher tiếp" onclick="fdScrollVoucherStrip(1)">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                  </button>
                </div>
                <a href="<?= getUrl('vouchers.php') ?>" class="fd-voucher-rec-all">
                  <span>Kho Voucher</span>
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                </a>
              </div>
            </div>
            <div class="fd-voucher-rec-list" id="fd-voucher-rec-list">
              <?php foreach ($allRecVouchers as $rv):
                $rvType = strtolower((string)($rv['voucher_type'] ?? 'fixed'));
                $isShip = ($rvType === 'free_shipping');
                $rvSaving = (float)($rv['estimated_saving'] ?? 0);
                $rvMin = (float)($rv['min_order_value'] ?? 0);
                $rvSaved = !empty($rv['is_saved']);
                $rvInstant = !empty($rv['is_instant_eligible']);
                $savingLabel = $isShip
                  ? 'Giảm ship ' . number_format($rvSaving, 0, ',', '.') . 'đ'
                  : ($rvInstant
                      ? 'Giảm ' . number_format($rvSaving, 0, ',', '.') . 'đ cho món này'
                      : 'Giảm ' . number_format($rvSaving, 0, ',', '.') . 'đ (đơn từ ' . number_format($rvMin, 0, ',', '.') . 'đ)');
              ?>
                <div class="fd-voucher-rec-row <?= $isShip ? 'is-ship-row' : '' ?> <?= $rvSaved ? 'is-saved' : '' ?>">
                  <div class="fd-voucher-rec-left">
                    <span class="fd-voucher-chip-tag <?= $isShip ? 'is-ship' : '' ?>">
                      <?= escapeHtml($rv['discount_display'] ?? $rv['code']) ?>
                    </span>
                    <div class="fd-voucher-rec-desc">
                      <div class="fd-voucher-rec-top">
                        <span class="fd-voucher-code-pill"><?= escapeHtml($rv['code']) ?></span>
                        <strong title="<?= escapeHtml($rv['title']) ?>"><?= escapeHtml($savingLabel) ?></strong>
                      </div>
                      <small title="<?= escapeHtml($rv['title']) ?>"><?= escapeHtml($rv['title']) ?></small>
                    </div>
                  </div>
                  <div class="fd-voucher-rec-action">
                    <?php if (!empty($currentUser['id'])): ?>
                      <button type="button"
                              class="fd-voucher-claim-btn <?= $isShip ? 'is-ship-btn' : '' ?> <?= $rvSaved ? 'is-saved' : '' ?>"
                              <?= $rvSaved ? 'disabled' : 'onclick="fdClaimVoucher(' . (int)$rv['id'] . ', this)"' ?>>
                        <?php if ($rvSaved): ?>
                          <?= ffIcon('check', 13) ?><span>Đã nhận</span>
                        <?php else: ?>
                          <?= ffIcon('plus', 13) ?><span>Nhận mã</span>
                        <?php endif; ?>
                      </button>
                    <?php else: ?>
                      <a href="<?= getUrl('login.php?redirect=' . urlencode('food-detail.php?id=' . (int)$product['id'])) ?>" class="fd-voucher-claim-btn <?= $isShip ? 'is-ship-btn' : '' ?>">
                        <?= ffIcon('plus', 13) ?><span>Nhận mã</span>
                      </a>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <!-- CỘT PHẢI: Thông tin, giá, biến thể & đặt món -->
      <div class="fd-right-col">
        <div class="fd-info-header-group">
        <div class="fd-meta-bar">
          <span class="badge badge-primary">FASTFOOD Chính Hãng</span>
          <a href="#product-reviews-section" id="fd-top-rating-link" style="color:var(--accent-gold); font-weight:700; font-size:0.86rem; text-decoration:none;">
            <?php if ($reviewSummary['total'] > 0): ?>
              ★ <?= number_format($reviewSummary['avg'], 1) ?> (<?= (int)$reviewSummary['total'] ?> đánh giá)
            <?php else: ?>
              ★ Chưa có đánh giá
            <?php endif; ?>
          </a>
          <span class="fd-meta-chip">• <?= ffIcon('clock', 14) ?> <?= (int)($product['prep_time_minutes'] ?: 15) ?> phút chuẩn bị</span>
          <button type="button" id="fd-delivery-eta-btn" class="fd-meta-chip fd-eta-chip<?= $distanceKm !== null ? ' is-located' : '' ?>" title="Nhấn để định vị vị trí của bạn và tính thời gian giao dự kiến">
            <?= ffIcon('truck', 14) ?>
            <span id="fd-delivery-eta-text">
              <?php if ($distanceKm !== null): ?>
                Giao nhanh ~<?= $etaMinutes ?> phút (<?= number_format((float)$distanceKm, 1) ?> km)
              <?php else: ?>
                Giao dự kiến ~<?= $etaMinutes ?> phút • Định vị
              <?php endif; ?>
            </span>
          </button>
        </div>

        <h1 style="font-size:1.82rem; font-weight:800; color:var(--text-main); line-height:1.25; margin-bottom:0.45rem;">
          <?= escapeHtml($product['name']) ?>
        </h1>
        
        <div class="detail-price-box" style="margin:0.5rem 0 0.9rem;">
          <span id="detail-total-price" class="detail-current-price"><?= formatVND($currentPrice) ?></span>
          <?php if ($hasDiscount): ?>
            <span class="detail-old-price"><?= formatVND($product['base_price']) ?></span>
          <?php endif; ?>
        </div>

        <p style="color:var(--text-secondary); line-height:1.65; font-size:0.93rem; margin-bottom:1.15rem;">
          <?= nl2br(escapeHtml($product['description'] ?: 'Món ăn thơm ngon, nóng hổi, chuẩn vị chế biến từ nguyên liệu tươi sạch hàng ngày.')) ?>
        </p>

        <div class="fd-restaurant-card">
          <?= ffIcon('store', 17) ?>
          <div class="fd-restaurant-info">
            <span style="font-size:0.72rem; font-weight:700;">Cửa hàng</span>
            <strong><?= escapeHtml($product['restaurant_name'] ?: 'FASTFOOD') ?></strong>
            <?php if (!empty($product['restaurant_address'])): ?>
              <small><?= escapeHtml($product['restaurant_address']) ?></small>
            <?php endif; ?>
          </div>
        </div>

        <!-- Tóm tắt mở Pop-up tùy chọn trên Mobile -->
        <div class="fd-customize-trigger" id="fd-customize-trigger" role="button" tabindex="0"
             onclick="fdOpenOptionsPopup()"
             onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();fdOpenOptionsPopup();}">
          <div class="fd-ct-head">
            <span class="fd-ct-title"><?= ffIcon('sliders', 15) ?> <span>Tùy chỉnh phần ăn</span></span>
            <span class="fd-ct-cta">Chọn / Sửa ›</span>
          </div>
          <div class="fd-ct-chips" id="fd-ct-chips"></div>
        </div>

        <!-- Khối tùy chọn món (Inline trên Desktop, Pop-up Bottom-Sheet trên Mobile) -->
        <div class="fd-options-modal" id="fd-options-modal" role="dialog" aria-modal="true" aria-labelledby="fd-options-modal-title">
          <div class="fd-options-backdrop" onclick="fdCloseOptionsPopup()"></div>
          <div class="fd-options-sheet">
            <div class="fd-options-sheet-header">
              <div class="fd-options-drag-pill" aria-hidden="true"></div>
              <div class="fd-options-header-row">
                <div>
                  <h3 id="fd-options-modal-title" class="fd-options-modal-title">Tùy chọn món ăn</h3>
                  <p class="fd-options-modal-sub"><?= escapeHtml($product['name']) ?></p>
                </div>
                <button type="button" class="fd-options-close-btn" onclick="fdCloseOptionsPopup()" aria-label="Đóng tùy chọn">✕</button>
              </div>
            </div>
            <div class="fd-options-sheet-body">
        <!-- ========================================== -->
        <!-- 1. BIẾN THỂ KÍCH CỠ / SIZE (Chọn 1)       -->
        <!-- ========================================== -->
        <?php if (!empty($sizes)): ?>
          <div class="fd-variant-card">
            <div class="fd-variant-head">
              <span class="fd-variant-title" style="display:inline-flex; align-items:center; gap:6px;"><?= ffIcon('ruler', 15) ?> 1. Chọn kích cỡ / Khẩu phần:</span>
              <span class="fd-variant-badge required">Bắt buộc</span>
            </div>
            <div class="fd-size-grid">
              <?php foreach ($sizes as $idx => $s): 
                $isDef = !empty($s['is_default']) || $idx === 0;
                $sPrice = (float)($s['price'] ?? 0);
              ?>
                <label class="fd-size-item <?= $isDef ? 'selected' : '' ?>" id="fd-size-item-<?= $idx ?>" 
                       onclick="selectSize(<?= $idx ?>, '<?= escapeHtml($s['name']) ?>', <?= $sPrice ?>)">
                  <div class="fd-size-info">
                    <input type="radio" name="product_size" class="fd-size-radio" value="<?= escapeHtml($s['name']) ?>" 
                           <?= $isDef ? 'checked' : '' ?> data-price="<?= $sPrice ?>" data-name="<?= escapeHtml($s['name']) ?>">
                    <span class="fd-size-name"><?= escapeHtml($s['name']) ?></span>
                  </div>
                  <span class="fd-size-price">
                    <?= $sPrice > 0 ? '+' . formatVND($sPrice) : 'Gốc' ?>
                  </span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- 2. TÙY CHỌN TOPPING & MÓN KÈM (Chọn nhiều) -->
        <!-- ========================================== -->
        <?php if (!empty($toppings)): ?>
          <div class="fd-variant-card">
            <div class="fd-variant-head">
              <span class="fd-variant-title" style="display:inline-flex; align-items:center; gap:6px;"><?= ffIcon('sparkles', 15) ?> 2. Món ăn kèm / Toppings:</span>
              <span class="fd-variant-badge optional">Tùy chọn (<?= count($toppings) ?> món)</span>
            </div>
            <div class="fd-toppings-list">
              <?php foreach ($toppings as $tIdx => $t): 
                $tPrice = (float)($t['price'] ?? 0);
              ?>
                <label class="fd-topping-item" id="fd-topping-item-<?= $tIdx ?>">
                  <span class="fd-topping-left">
                    <input type="checkbox" class="fd-topping-cb" data-name="<?= escapeHtml($t['name']) ?>" 
                           data-price="<?= $tPrice ?>" onchange="toggleTopping(this, 'fd-topping-item-<?= $tIdx ?>')">
                    <span class="fd-topping-name"><?= escapeHtml($t['name']) ?></span>
                  </span>
                  <span class="fd-topping-price">+<?= formatVND($tPrice) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- 3. TÙY CHỌN KHẨU VỊ / THUỘC TÍNH (Chọn 1) -->
        <!-- ========================================== -->
        <?php if (!empty($attributes)): ?>
          <div class="fd-variant-card">
            <div class="fd-variant-head">
              <span class="fd-variant-title" style="display:inline-flex; align-items:center; gap:6px;"><?= ffIcon('sliders', 15) ?> 3. Khẩu vị &amp; Cách chế biến:</span>
              <span class="fd-variant-badge optional">Tùy chọn</span>
            </div>
            <?php foreach ($attributes as $aIdx => $attr): 
              $attrName = $attr['name'] ?? 'Tùy chọn';
              $attrOpts = $attr['options'] ?? [];
            ?>
              <div class="fd-attr-group">
                <div class="fd-attr-name"><?= escapeHtml($attrName) ?>:</div>
                <div class="fd-attr-chips" data-attr-name="<?= escapeHtml($attrName) ?>">
                  <?php foreach ($attrOpts as $oIdx => $optVal): ?>
                    <button type="button" class="fd-chip-btn <?= $oIdx === 0 ? 'active' : '' ?>" 
                            data-attr="<?= escapeHtml($attrName) ?>" data-val="<?= escapeHtml($optVal) ?>"
                            onclick="selectAttributeChip(this)">
                      <?= escapeHtml($optVal) ?>
                    </button>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- 4. GHI CHÚ CHO BẾP                         -->
        <!-- ========================================== -->
        <div class="fd-variant-card">
          <div class="fd-variant-head">
            <span class="fd-variant-title" style="display:inline-flex; align-items:center; gap:6px;"><?= ffIcon('note', 15) ?> Ghi chú cho quán (nếu có):</span>
          </div>
          <input type="text" id="fd-order-note" class="fd-note-input" 
                 placeholder="Ví dụ: Để riêng sốt, không hành, làm cay ít..."
                 oninput="fdSyncOptionsSummary()">
        </div>
            </div>
            <div class="fd-options-sheet-footer">
              <div class="fd-options-foot-total">
                <span>Tạm tính</span>
                <strong id="fd-popup-total-price"><?= formatVND($currentPrice) ?></strong>
              </div>
              <button type="button" class="btn btn-primary fd-options-confirm-btn" onclick="fdCloseOptionsPopup()">
                Xác nhận lựa chọn
              </button>
            </div>
          </div>
        </div>
        </div>

        <div class="fd-buy-action-group">
        <!-- Tóm tắt chi tiết giá lựa chọn -->
        <div class="fd-summary-strip" id="fd-summary-strip">
          <span>Đơn giá phần ăn: <b id="fd-unit-calc"><?= formatVND($currentPrice) ?></b></span>
          <span>Số lượng: <b id="fd-qty-calc">1</b></span>
        </div>

        <!-- Thao tác mua hàng & Số lượng -->
        <div class="fd-cta-bar">
          <?php if ($isManager): ?>
            <div style="grid-column: 1 / -1; padding:1rem 1.25rem; background:#fff7ed; color:#c2410c; border:1px solid #fed7aa; border-radius:var(--radius-md); font-weight:700; font-size:0.95rem; display:flex; align-items:center; gap:8px;">
              <?= ffIcon('shield', 18) ?> <span>Tài khoản Quản trị viên (Admin) chỉ dùng để quản trị hệ thống.</span>
            </div>
          <?php else: ?>
            <div class="quantity-control">
              <button type="button" class="qty-btn" id="btn-qty-minus" onclick="updateQty(-1)">-</button>
              <input type="text" id="detail-qty-input" class="qty-input" value="1" inputmode="numeric" pattern="[0-9]*" maxlength="3" autocomplete="off" oninput="onQtyManualInput(this)" onblur="onQtyManualBlur(this)" onkeydown="if(event.key==='Enter'){event.preventDefault();this.blur();}" aria-label="Số lượng phần ăn">
              <button type="button" class="qty-btn" id="btn-qty-plus" onclick="updateQty(1)">+</button>
            </div>

            <button type="button" class="btn btn-outline btn-lg" id="btn-add-to-cart" onclick="handleAddToCart(false)" style="display:inline-flex; align-items:center; justify-content:center; gap:7px;">
              <?= ffIcon('cart', 18) ?> Thêm Vào Giỏ Hàng
            </button>

            <button type="button" class="btn btn-primary btn-lg" id="btn-buy-now" onclick="handleAddToCart(true)" style="display:inline-flex; align-items:center; justify-content:center; gap:7px;">
              <?= ffIcon('bolt', 18) ?> Mua Ngay
            </button>
          <?php endif; ?>
        </div>
        </div>
      </div>
    </div>
  </div>

  <!-- ======================================================== -->
  <!-- ĐÁNH GIÁ KHÁCH HÀNG CHO MÓN ĂN NÀY                      -->
  <!-- ======================================================== -->
  <section id="product-reviews-section" class="pr-section" aria-label="Đánh giá khách hàng">
    <div class="pr-header-top">
      <div>
        <h2 class="pr-section-title" style="display:flex; align-items:center; gap:8px;"><?= ffIcon('star', 20) ?> Đánh Giá Từ Khách Hàng</h2>
        <p class="pr-section-sub">Cảm nhận thực tế từ khách hàng đã thưởng thức <strong><?= escapeHtml($product['name']) ?></strong></p>
      </div>
    </div>

    <!-- Tổng quan điểm đánh giá & phân bổ sao -->
    <div class="pr-overview-box">
      <div class="pr-score-col">
        <div>
          <span class="pr-score-num" id="pr-avg-score"><?= $reviewSummary['total'] > 0 ? number_format($reviewSummary['avg'], 1) : '0.0' ?></span>
          <span class="pr-score-max">/ 5</span>
        </div>
        <div class="pr-score-stars" id="pr-avg-stars">
          <?php
            $fullStars = (int)round($reviewSummary['avg']);
            echo str_repeat('★', $fullStars) . str_repeat('☆', max(0, 5 - $fullStars));
          ?>
        </div>
        <div class="pr-score-count" id="pr-total-count">
          <?= $reviewSummary['total'] > 0 ? ($reviewSummary['total'] . ' lượt đánh giá') : 'Chưa có đánh giá nào' ?>
        </div>
        <div style="font-size:0.78rem; color:#059669; font-weight:700; margin-top:0.25rem;" id="pr-verified-count">
          <?= $reviewSummary['verified_count'] > 0 ? ('✓ ' . $reviewSummary['verified_count'] . ' đã mua hàng') : '' ?>
        </div>
      </div>

      <div class="pr-bars-col" id="pr-breakdown-bars">
        <?php foreach ($reviewSummary['breakdown'] as $b): ?>
          <div class="pr-bar-row" onclick="prSetRatingFilter(<?= (int)$b['star'] ?>)" title="Lọc theo <?= (int)$b['star'] ?> sao">
            <span class="pr-bar-label"><?= (int)$b['star'] ?> ★</span>
            <div class="pr-bar-track">
              <div class="pr-bar-fill" style="width: <?= (int)$b['percent'] ?>%;"></div>
            </div>
            <span class="pr-bar-pct"><?= (int)$b['percent'] ?>% (<?= (int)$b['count'] ?>)</span>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="pr-cta-col">
        <?php if ($isStaffOrAdmin): ?>
          <div style="font-size:0.86rem; color:#9a3412; font-weight:700; line-height:1.5;">
            <span style="display:inline-flex; align-items:center; gap:5px;"><?= ffIcon('shield', 15) ?> Bạn đang xem với vai trò Quản trị viên / Nhân viên.</span><br>
            <span style="font-weight:500; color:#7c2d12;">Bạn có thể phản hồi hoặc ẩn/hiện đánh giá trực tiếp ở danh sách bên dưới.</span>
          </div>
        <?php elseif (!empty($currentUser['id'])): ?>
          <?php if ($purchaseInfo['purchased']): ?>
            <span class="pr-verified-note">✓ Bạn đã mua món ăn này</span>
          <?php endif; ?>
          <button type="button" class="btn btn-primary" id="btn-toggle-pr-form" onclick="prToggleForm()" style="width:100%; font-weight:800; border-radius:12px; display:inline-flex; align-items:center; justify-content:center; gap:6px;">
            <?= ffIcon('edit', 15) ?> <span><?= $myReview ? 'Chỉnh Sửa Đánh Giá' : 'Viết Đánh Giá Ngay' ?></span>
          </button>
          <span style="font-size:0.78rem; color:#7c2d12;">Chia sẻ trải nghiệm giúp thực khách khác dễ lựa chọn</span>
        <?php else: ?>
          <p style="margin:0; font-size:0.86rem; color:#7c2d12; font-weight:600;">Bạn đã thưởng thức món này?</p>
          <a href="<?= getUrl('login.php?redirect=' . urlencode(getUrl('food-detail.php?id=' . $productIdInt . '#product-reviews-section'))) ?>" class="btn btn-primary" style="width:100%; font-weight:800; border-radius:12px; text-decoration:none; display:inline-flex; align-items:center; justify-content:center; gap:6px;">
            <?= ffIcon('key', 15) ?> <span>Đăng Nhập Để Đánh Giá</span>
          </a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Form viết / sửa đánh giá -->
    <?php if (!empty($currentUser['id']) && !$isStaffOrAdmin): ?>
      <div class="pr-form-card" id="pr-form-card" style="display:none;">
        <div class="pr-form-header">
          <h3 style="margin:0; font-size:1.1rem; font-weight:800; color:#0f172a;" id="pr-form-heading">
            <?= $myReview ? 'Cập nhật đánh giá của bạn' : 'Đánh giá món: ' . escapeHtml($product['name']) ?>
          </h3>
          <button type="button" onclick="prToggleForm(false)" style="background:none; border:none; font-size:1.25rem; color:#64748b; cursor:pointer;" aria-label="Đóng">✕</button>
        </div>

        <form id="pr-submit-form" onsubmit="prHandleSubmit(event)">
          <div style="margin-bottom:0.85rem;">
            <label style="display:block; font-size:0.85rem; font-weight:700; color:#334155; margin-bottom:0.35rem;">Chọn mức độ hài lòng của bạn:</label>
            <div style="display:flex; align-items:center; gap:0.85rem; flex-wrap:wrap;">
              <div class="pr-star-picker" id="pr-star-picker">
                <?php $initStar = $myReview ? (int)$myReview['rating'] : 5; ?>
                <?php for ($s = 1; $s <= 5; $s++): ?>
                  <button type="button" class="pr-star-btn <?= $s <= $initStar ? 'active' : '' ?>" data-star="<?= $s ?>" onclick="prSelectStar(<?= $s ?>)" onmouseover="prHoverStar(<?= $s ?>)" onmouseout="prHoverStar(0)">★</button>
                <?php endfor; ?>
              </div>
              <span id="pr-star-label" style="font-size:0.9rem; font-weight:800; color:#ea580c;">Tuyệt vời (5/5 sao)</span>
            </div>
            <input type="hidden" id="pr-rating-val" value="<?= $initStar ?>">
          </div>

          <div class="pr-quick-tags">
            <button type="button" class="pr-quick-chip" onclick="prAppendQuickTag('Món ăn nóng hổi, rất ngon!')" style="display:inline-flex; align-items:center; gap:5px;"><?= ffIcon('flame', 13) ?> Nóng hổi, rất ngon</button>
            <button type="button" class="pr-quick-chip" onclick="prAppendQuickTag('Giao hàng siêu nhanh, đóng gói cẩn thận.')" style="display:inline-flex; align-items:center; gap:5px;"><?= ffIcon('truck', 13) ?> Giao nhanh, gói kỹ</button>
            <button type="button" class="pr-quick-chip" onclick="prAppendQuickTag('Khẩu phần đầy đặn, vừa miệng.')" style="display:inline-flex; align-items:center; gap:5px;"><?= ffIcon('utensils', 13) ?> Đầy đặn, vừa miệng</button>
            <button type="button" class="pr-quick-chip" onclick="prAppendQuickTag('Giá cả hợp lý, sẽ tiếp tục ủng hộ!')" style="display:inline-flex; align-items:center; gap:5px;"><?= ffIcon('check', 13) ?> Đáng tiền, sẽ ủng hộ</button>
          </div>

          <div style="margin-bottom:0.85rem;">
            <label for="pr-variant-input" style="display:block; font-size:0.82rem; font-weight:700; color:#475569; margin-bottom:0.3rem;">Khẩu vị / Kích cỡ đã dùng (tùy chọn):</label>
            <input type="text" id="pr-variant-input" class="fd-note-input" maxlength="250"
                   value="<?= escapeHtml($myReview['variant_info'] ?? ($purchaseInfo['variant_info'] ?? '')) ?>"
                   placeholder="Ví dụ: Cỡ Lớn, thêm phô mai, ít cay...">
          </div>

          <div style="margin-bottom:1rem;">
            <label for="pr-comment-input" style="display:block; font-size:0.85rem; font-weight:700; color:#334155; margin-bottom:0.35rem;">Nhận xét chi tiết:</label>
            <textarea id="pr-comment-input" class="pr-textarea" maxlength="2000" placeholder="Chia sẻ hương vị món ăn, chất lượng đóng gói, thái độ giao hàng..."><?= escapeHtml($myReview['comment'] ?? '') ?></textarea>
          </div>

          <div style="display:flex; justify-content:flex-end; gap:0.65rem;">
            <button type="button" class="btn btn-outline btn-sm" onclick="prToggleForm(false)">Hủy bỏ</button>
            <button type="submit" class="btn btn-primary btn-sm" id="pr-submit-btn" style="display:inline-flex; align-items:center; gap:6px;">
              <?= $myReview ? ffIcon('save', 14) . ' Lưu Cập Nhật' : ffIcon('send', 14) . ' Gửi Đánh Giá' ?>
            </button>
          </div>
        </form>
      </div>
    <?php endif; ?>

    <!-- Thanh lọc & sắp xếp -->
    <div class="pr-toolbar">
      <div class="pr-filter-pills" id="pr-filter-pills">
        <button type="button" class="pr-filter-btn active" data-filter="all" onclick="prChangeFilter('all', this)">Tất cả (<span id="pr-cnt-all"><?= (int)$reviewSummary['total'] ?></span>)</button>
        <button type="button" class="pr-filter-btn" data-filter="has_comment" onclick="prChangeFilter('has_comment', this)">Có bình luận (<span id="pr-cnt-comment"><?= (int)$reviewSummary['with_comment_count'] ?></span>)</button>
        <button type="button" class="pr-filter-btn" data-filter="verified" onclick="prChangeFilter('verified', this)">✓ Đã mua (<span id="pr-cnt-verified"><?= (int)$reviewSummary['verified_count'] ?></span>)</button>
        <button type="button" class="pr-filter-btn" data-filter="5" onclick="prChangeFilter('5', this)">5 ★</button>
        <button type="button" class="pr-filter-btn" data-filter="4" onclick="prChangeFilter('4', this)">4 ★</button>
        <button type="button" class="pr-filter-btn" data-filter="3" onclick="prChangeFilter('3', this)">3 ★</button>
        <button type="button" class="pr-filter-btn" data-filter="2" onclick="prChangeFilter('2', this)">2 ★</button>
        <button type="button" class="pr-filter-btn" data-filter="1" onclick="prChangeFilter('1', this)">1 ★</button>
      </div>

      <select id="pr-sort-select" class="pr-sort-select" onchange="prChangeSort(this.value)" aria-label="Sắp xếp đánh giá">
        <option value="newest">Mới nhất</option>
        <option value="helpful">Hữu ích nhất</option>
        <option value="highest">Sao cao đến thấp</option>
        <option value="lowest">Sao thấp đến cao</option>
      </select>
    </div>

    <!-- Danh sách nhận xét -->
    <div class="pr-list" id="pr-reviews-list"></div>

    <div id="pr-load-more-wrap" style="text-align:center; margin-top:1.25rem; <?= $initialHasMore ? '' : 'display:none;' ?>">
      <button type="button" class="btn btn-outline btn-sm" id="pr-load-more-btn" onclick="prLoadMore()">Xem thêm đánh giá ▾</button>
    </div>
  </section>

  <!-- Món ăn liên quan -->
  <?php if (!empty($relatedFoods)): ?>
  <section style="margin-top:4rem; margin-bottom:4rem;">
    <h3 style="font-size:1.35rem; font-weight:800; color:var(--text-main); margin-bottom:1.5rem;">
      Món Ăn Liên Quan Được Yêu Thích
    </h3>
    <div class="grid grid-cols-4" id="related-foods-container">
      <?php foreach ($relatedFoods as $rf): ?>
        <?= renderProductCard($rf) ?>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
</main>

<script>
let qty = 1;
const basePrice = <?= (float)$currentPrice ?>;
const productId = <?= (int)$product['id'] ?>;

// Trạng thái biến thể đã chọn
let selectedSize = null;
<?php if (!empty($sizes)): ?>
  // Khởi tạo size mặc định
  <?php 
    $defSize = $sizes[0];
    foreach ($sizes as $s) {
      if (!empty($s['is_default'])) { $defSize = $s; break; }
    }
  ?>
  selectedSize = {
    name: <?= json_encode($defSize['name']) ?>,
    price: <?= (float)($defSize['price'] ?? 0) ?>
  };
<?php endif; ?>

function selectSize(idx, name, price) {
  selectedSize = { name, price: parseFloat(price) || 0 };
  
  // Update UI classes
  document.querySelectorAll('.fd-size-item').forEach((el, i) => {
    el.classList.toggle('selected', i === idx);
    const radio = el.querySelector('.fd-size-radio');
    if (radio) radio.checked = (i === idx);
  });

  calculateDetailTotal();
}

function toggleTopping(checkbox, itemId) {
  const itemEl = document.getElementById(itemId);
  if (itemEl) {
    itemEl.classList.toggle('selected', checkbox.checked);
  }
  calculateDetailTotal();
}

function selectAttributeChip(btn) {
  const container = btn.closest('.fd-attr-chips');
  if (container) {
    container.querySelectorAll('.fd-chip-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
  }
  fdSyncOptionsSummary();
}

function fdOpenOptionsPopup() {
  const modal = document.getElementById('fd-options-modal');
  if (!modal) return;
  modal.classList.add('is-open');
  document.body.style.overflow = 'hidden';
}

function fdCloseOptionsPopup() {
  const modal = document.getElementById('fd-options-modal');
  if (!modal) return;
  modal.classList.remove('is-open');
  document.body.style.overflow = '';
  fdSyncOptionsSummary();
}

document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    const modal = document.getElementById('fd-options-modal');
    if (modal && modal.classList.contains('is-open')) {
      fdCloseOptionsPopup();
    }
  }
});

function fdSyncOptionsSummary() {
  const chipsWrap = document.getElementById('fd-ct-chips');
  if (!chipsWrap) return;
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, ch => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[ch]));
  const chips = [];
  if (selectedSize && selectedSize.name) {
    chips.push(`<span class="fd-ct-chip is-accent">${esc(selectedSize.name)}</span>`);
  }
  const checkedToppings = Array.from(document.querySelectorAll('.fd-topping-cb:checked'));
  if (checkedToppings.length > 0) {
    chips.push(`<span class="fd-ct-chip is-accent">+${checkedToppings.length} topping</span>`);
  } else if (document.querySelectorAll('.fd-topping-cb').length > 0) {
    chips.push('<span class="fd-ct-chip">Chưa chọn topping</span>');
  }
  document.querySelectorAll('.fd-attr-chips').forEach(group => {
    const act = group.querySelector('.fd-chip-btn.active');
    if (act && act.dataset.val) {
      chips.push(`<span class="fd-ct-chip">${esc(act.dataset.val)}</span>`);
    }
  });
  const noteVal = document.getElementById('fd-order-note')?.value.trim();
  if (noteVal) {
    chips.push(`<span class="fd-ct-chip">Ghi chú: ${esc(noteVal)}</span>`);
  }
  if (chips.length === 0) {
    chips.push('<span class="fd-ct-chip">Thêm ghi chú cho quán</span>');
  }
  chipsWrap.innerHTML = chips.join('');
}

function updateQty(delta) {
  qty = Math.max(1, qty + delta);
  document.getElementById('detail-qty-input').value = qty;
  calculateDetailTotal();
}

// Nhập số lượng từ bàn phím (chỉ cho phép số, tối thiểu 1)
function onQtyManualInput(el) {
  el.value = el.value.replace(/[^0-9]/g, '');
  const v = el.value.trim();
  if (v === '') return; // Đang nhập, chờ blur để áp dụng
  qty = Math.max(1, parseInt(v, 10) || 1);
  calculateDetailTotal();
}

function onQtyManualBlur(el) {
  let v = parseInt(el.value, 10) || 1;
  if (v < 1) v = 1;
  qty = v;
  el.value = qty;
  calculateDetailTotal();
}

// Phím mũi lên/xuống điều chỉnh số lượng
document.getElementById('detail-qty-input').addEventListener('keydown', function(e) {
  if (e.key === 'ArrowUp') {
    e.preventDefault();
    updateQty(1);
  } else if (e.key === 'ArrowDown') {
    e.preventDefault();
    updateQty(-1);
  }
});

function calculateDetailTotal() {
  const sizeExtra = selectedSize ? (selectedSize.price || 0) : 0;
  
  let toppingsTotal = 0;
  document.querySelectorAll('.fd-topping-cb:checked').forEach(cb => {
    toppingsTotal += (parseFloat(cb.dataset.price) || 0);
  });

  const unitPrice = basePrice + sizeExtra + toppingsTotal;
  const grandTotal = unitPrice * qty;

  const display = document.getElementById('detail-total-price');
  if (display) {
    display.textContent = grandTotal.toLocaleString('vi-VN') + ' đ';
  }

  const unitCalc = document.getElementById('fd-unit-calc');
  if (unitCalc) {
    let breakdown = unitPrice.toLocaleString('vi-VN') + ' đ';
    if (sizeExtra > 0 || toppingsTotal > 0) {
      breakdown += ` (${basePrice.toLocaleString('vi-VN')}đ`;
      if (sizeExtra > 0) breakdown += ` + Cỡ ${sizeExtra.toLocaleString('vi-VN')}đ`;
      if (toppingsTotal > 0) breakdown += ` + Topping ${toppingsTotal.toLocaleString('vi-VN')}đ`;
      breakdown += ')';
    }
    unitCalc.textContent = breakdown;
  }

  const qtyCalc = document.getElementById('fd-qty-calc');
  if (qtyCalc) {
    qtyCalc.textContent = qty;
  }

  const popupTotal = document.getElementById('fd-popup-total-price');
  if (popupTotal) {
    popupTotal.textContent = grandTotal.toLocaleString('vi-VN') + ' đ';
  }
  fdSyncOptionsSummary();
}

async function handleAddToCart(isBuyNow = false) {
  if (window.UIComponents && !window.UIComponents.requireCustomerAuth('Vui lòng đăng nhập hoặc đăng ký tài khoản để mua hàng.')) {
    return;
  }
  try {
    // 1. Toppings
    const selectedToppings = [];
    document.querySelectorAll('.fd-topping-cb:checked').forEach(cb => {
      selectedToppings.push({
        name: cb.dataset.name,
        price: parseFloat(cb.dataset.price) || 0
      });
    });

    // 2. Attributes (Khẩu vị, đường, đá, v.v.)
    const selectedAttributes = [];
    document.querySelectorAll('.fd-attr-chips').forEach(group => {
      const activeBtn = group.querySelector('.fd-chip-btn.active');
      if (activeBtn) {
        selectedAttributes.push({
          name: activeBtn.dataset.attr,
          value: activeBtn.dataset.val
        });
      }
    });

    // 3. Ghi chú
    const note = document.getElementById('fd-order-note')?.value.trim() || '';

    const payload = {
      action: 'add',
      productId: productId,
      qty: qty,
      size: selectedSize,
      toppings: selectedToppings,
      attributes: selectedAttributes,
      note: note
    };

    const res = await fetch('<?= getUrl('api/cart.php') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const result = await res.json();
    if (res.status === 401) {
      if (window.UIComponents?.requireCustomerAuth) {
        window.UIComponents.requireCustomerAuth(result.message || 'Vui lòng đăng nhập hoặc đăng ký tài khoản để mua hàng.');
      } else {
        window.location.href = '<?= getUrl('login.php?redirect=') ?>' + encodeURIComponent(window.location.pathname + window.location.search);
      }
      return;
    }
    if (result.success) {
      if (isBuyNow) {
        window.location.href = '<?= getUrl('cart.php') ?>';
      } else {
        let topText = '';
        if (selectedSize && selectedSize.price > 0) topText += ` (Cỡ ${selectedSize.name})`;
        if (selectedToppings.length) topText += ` + ${selectedToppings.length} topping`;

        if (window.UIComponents?.showToast) {
          window.UIComponents.showToast(`Đã thêm ${qty} phần ${topText} vào giỏ hàng!`, 'success');
        } else {
          alert(`Đã thêm ${qty} phần ${topText} vào giỏ hàng!`);
        }

        const badge = document.getElementById('nav-cart-badge');
        if (badge) {
          badge.textContent = result.data.totalCount;
          badge.style.display = result.data.totalCount > 0 ? 'flex' : 'none';
        }
      }
    } else {
      alert(result.message || 'Không thể thêm vào giỏ hàng.');
    }
  } catch (err) {
    console.error(err);
    alert('Có lỗi xảy ra khi thêm vào giỏ hàng.');
  }
}

// Khởi chạy tính giá lần đầu
calculateDetailTotal();

// ==========================================================
// HỆ THỐNG ĐÁNH GIÁ KHÁCH HÀNG CHO MỖI SẢN PHẨM
// ==========================================================
const PR_API_URL = '<?= getUrl('api/product-reviews.php') ?>';
const PR_CURRENT_USER_ID = <?= (int)($currentUser['id'] ?? 0) ?>;
const PR_IS_ADMIN_OR_STAFF = <?= $isStaffOrAdmin ? 'true' : 'false' ?>;
const PR_STAR_LABELS = {
  1: 'Rất tệ (1/5 sao)',
  2: 'Không hài lòng (2/5 sao)',
  3: 'Bình thường (3/5 sao)',
  4: 'Hài lòng (4/5 sao)',
  5: 'Tuyệt vời (5/5 sao)'
};

let prReviewsData = <?= json_encode($initialReviews, JSON_UNESCAPED_UNICODE) ?>;
let prSummaryData = <?= json_encode($reviewSummary, JSON_UNESCAPED_UNICODE) ?>;
let prMyReview    = <?= json_encode($myReview, JSON_UNESCAPED_UNICODE) ?>;
let prFilter      = 'all';
let prSort        = 'newest';
let prOffset      = 0;
const prLimit     = <?= (int)$initialLimit ?>;

function prEsc(str) {
  return String(str ?? '').replace(/[&<>"']/g, c => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[c]);
}

function prNotify(msg, type = 'success') {
  if (window.UIComponents?.showToast) {
    window.UIComponents.showToast(msg, type);
  } else {
    alert(msg);
  }
}

function prUpdateSummaryUI(summary) {
  if (!summary) return;
  prSummaryData = summary;
  const total = Number(summary.total || 0);
  const avg = Number(summary.avg || 0);

  const avgEl = document.getElementById('pr-avg-score');
  if (avgEl) avgEl.textContent = total > 0 ? avg.toFixed(1) : '0.0';

  const starsEl = document.getElementById('pr-avg-stars');
  if (starsEl) {
    const rounded = Math.round(avg);
    starsEl.textContent = '★'.repeat(rounded) + '☆'.repeat(Math.max(0, 5 - rounded));
  }

  const countEl = document.getElementById('pr-total-count');
  if (countEl) countEl.textContent = total > 0 ? `${total} lượt đánh giá` : 'Chưa có đánh giá nào';

  const verEl = document.getElementById('pr-verified-count');
  if (verEl) verEl.textContent = summary.verified_count > 0 ? `✓ ${summary.verified_count} đã mua hàng` : '';

  const topLink = document.getElementById('fd-top-rating-link');
  if (topLink) {
    topLink.textContent = total > 0 ? `★ ${avg.toFixed(1)} (${total} đánh giá)` : '★ Chưa có đánh giá';
  }

  const cntAll = document.getElementById('pr-cnt-all');
  const cntComment = document.getElementById('pr-cnt-comment');
  const cntVerified = document.getElementById('pr-cnt-verified');
  if (cntAll) cntAll.textContent = total;
  if (cntComment) cntComment.textContent = summary.with_comment_count || 0;
  if (cntVerified) cntVerified.textContent = summary.verified_count || 0;

  const barsEl = document.getElementById('pr-breakdown-bars');
  if (barsEl && Array.isArray(summary.breakdown)) {
    barsEl.innerHTML = summary.breakdown.map(b => `
      <div class="pr-bar-row" onclick="prSetRatingFilter(${b.star})" title="Lọc theo ${b.star} sao">
        <span class="pr-bar-label">${b.star} ★</span>
        <div class="pr-bar-track">
          <div class="pr-bar-fill" style="width: ${Number(b.percent || 0)}%;"></div>
        </div>
        <span class="pr-bar-pct">${Number(b.percent || 0)}% (${Number(b.count || 0)})</span>
      </div>
    `).join('');
  }
}

function prRenderList(append = false) {
  const container = document.getElementById('pr-reviews-list');
  if (!container) return;

  if (!append && (!prReviewsData || prReviewsData.length === 0)) {
    container.innerHTML = `
      <div class="pr-empty-state">
        <div style="margin-bottom:0.5rem;color:#94a3b8;display:inline-flex;">${window.ffIcon ? window.ffIcon('message', 36) : ''}</div>
        <div style="font-weight:700; color:#334155; font-size:1rem; margin-bottom:0.25rem;">
          ${prFilter === 'all' ? 'Chưa có đánh giá nào cho món ăn này' : 'Không tìm thấy đánh giá phù hợp bộ lọc'}
        </div>
        <div style="font-size:0.86rem;">
          ${prFilter === 'all' ? 'Hãy thưởng thức và là người đầu tiên chia sẻ cảm nhận của bạn nhé!' : 'Thử chuyển sang bộ lọc "Tất cả" để xem các nhận xét khác.'}
        </div>
      </div>
    `;
    return;
  }

  const html = prReviewsData.map(r => {
    const initial = (r.user_name || 'K').trim().charAt(0).toUpperCase();
    const avatarHtml = r.user_avatar
      ? `<img src="${prEsc(r.user_avatar)}" alt="${prEsc(r.user_name)}" class="pr-avatar" onerror="this.style.display='none';">`
      : `<div class="pr-avatar-fallback">${prEsc(initial)}</div>`;

    const isMine = PR_CURRENT_USER_ID > 0 && Number(r.user_id) === PR_CURRENT_USER_ID;
    const canDelete = isMine || PR_IS_ADMIN_OR_STAFF;
    const starsStr = '★'.repeat(Math.max(1, Math.min(5, Number(r.rating || 5)))) + '☆'.repeat(Math.max(0, 5 - Number(r.rating || 5)));

    return `
      <article class="pr-card ${r.is_approved === false ? 'is-hidden-review' : ''}" id="pr-card-${r.id}">
        <div class="pr-card-top">
          <div class="pr-user-wrap">
            ${avatarHtml}
            <div>
              <div class="pr-user-name-row">
                <span class="pr-user-name">${prEsc(r.user_name)}</span>
                ${r.is_verified_purchase ? '<span class="pr-verified-badge">✓ Đã mua hàng</span>' : ''}
                ${isMine ? '<span class="pr-mine-badge">Đánh giá của bạn</span>' : ''}
                ${r.is_approved === false ? '<span class="pr-mine-badge" style="background:#fee2e2;color:#dc2626;">Đang ẩn</span>' : ''}
              </div>
              <div class="pr-meta-sub">
                <span class="pr-card-stars">${starsStr}</span>
                <span>•</span>
                <span>${prEsc(r.created_at_formatted || '')}</span>
              </div>
            </div>
          </div>
        </div>

        ${r.variant_info ? `<div class="pr-variant-chip" style="display:inline-flex;align-items:center;gap:5px;">${window.ffIcon ? window.ffIcon('utensils', 13) : ''}<span>Đã chọn: ${prEsc(r.variant_info)}</span></div>` : ''}

        <p class="pr-comment-body">${r.comment ? prEsc(r.comment) : '<em style="color:#94a3b8;">Khách hàng đã chấm sao mà không để lại bình luận.</em>'}</p>

        ${r.reply_content ? `
          <div class="pr-reply-box">
            <div class="pr-reply-head">
              <span style="display:inline-flex;align-items:center;gap:5px;">${window.ffIcon ? window.ffIcon('store', 14) : ''}<span>Phản hồi từ FASTFOOD</span></span>
              ${r.replied_at_formatted ? `<span style="font-weight:500; color:#9a3412;">${prEsc(r.replied_at_formatted)}</span>` : ''}
            </div>
            <p class="pr-reply-text">${prEsc(r.reply_content)}</p>
          </div>
        ` : ''}

        <div class="pr-card-actions">
          <button type="button" class="pr-helpful-btn ${r.is_helpful_by_me ? 'active' : ''}" onclick="prToggleHelpful(${r.id}, this)">
            <span style="display:inline-flex;">${window.ffIcon ? window.ffIcon('check', 13) : ''}</span>
            <span>Hữu ích (<span class="pr-helpful-num">${Number(r.helpful_count || 0)}</span>)</span>
          </button>

          <div class="pr-owner-actions">
            ${isMine && !PR_IS_ADMIN_OR_STAFF ? `
              <button type="button" class="pr-mini-btn" onclick="prOpenEditMyReview()" style="display:inline-flex;align-items:center;gap:4px;">${window.ffIcon ? window.ffIcon('edit', 12) : ''} Sửa</button>
            ` : ''}
            ${PR_IS_ADMIN_OR_STAFF ? `
              <button type="button" class="pr-mini-btn" onclick="prToggleReplyBox(${r.id})" style="display:inline-flex;align-items:center;gap:4px;">${window.ffIcon ? window.ffIcon('message', 12) : ''} Phản hồi</button>
              <button type="button" class="pr-mini-btn" onclick="prToggleApprove(${r.id})" style="display:inline-flex;align-items:center;gap:4px;">${r.is_approved === false ? `${window.ffIcon ? window.ffIcon('eye', 12) : ''} Hiện` : `${window.ffIcon ? window.ffIcon('eye-off', 12) : ''} Ẩn`}</button>
            ` : ''}
            ${canDelete ? `
              <button type="button" class="pr-mini-btn danger" onclick="prDeleteReview(${r.id})" style="display:inline-flex;align-items:center;gap:4px;">${window.ffIcon ? window.ffIcon('trash', 12) : ''} Xóa</button>
            ` : ''}
          </div>
        </div>

        ${PR_IS_ADMIN_OR_STAFF ? `
          <div class="pr-inline-reply-form" id="pr-reply-form-${r.id}" style="display:none;">
            <input type="text" class="fd-note-input" id="pr-reply-input-${r.id}" value="${prEsc(r.reply_content || '')}" placeholder="Nhập phản hồi của quán tới khách hàng...">
            <button type="button" class="btn btn-primary btn-sm" onclick="prSendReply(${r.id})">Gửi</button>
          </div>
        ` : ''}
      </article>
    `;
  }).join('');

  container.innerHTML = html;
}

async function prFetchReviews(append = false) {
  if (!append) prOffset = 0;
  const params = new URLSearchParams({
    product_id: String(productId),
    sort: prSort,
    limit: String(prLimit),
    offset: String(prOffset),
    include_hidden: PR_IS_ADMIN_OR_STAFF ? '1' : '0'
  });

  if (['1', '2', '3', '4', '5'].includes(prFilter)) {
    params.set('rating', prFilter);
  } else if (prFilter === 'verified') {
    params.set('verified', '1');
  } else if (prFilter === 'has_comment') {
    params.set('has_comment', '1');
  }

  try {
    const res = await fetch(`${PR_API_URL}?${params.toString()}`);
    const json = await res.json();
    if (!json.success || !json.data) return;

    if (append) {
      prReviewsData = prReviewsData.concat(json.data.reviews || []);
    } else {
      prReviewsData = json.data.reviews || [];
    }
    prMyReview = json.data.my_review || null;
    prUpdateSummaryUI(json.data.summary);
    prRenderList(false);

    const loadMoreWrap = document.getElementById('pr-load-more-wrap');
    if (loadMoreWrap) {
      loadMoreWrap.style.display = json.data.has_more ? 'block' : 'none';
    }
  } catch (err) {
    console.error('Lỗi tải đánh giá:', err);
  }
}

function prChangeFilter(filterVal, btnEl) {
  prFilter = filterVal;
  document.querySelectorAll('.pr-filter-btn').forEach(b => b.classList.remove('active'));
  if (btnEl) {
    btnEl.classList.add('active');
  } else {
    const targetBtn = document.querySelector(`.pr-filter-btn[data-filter="${filterVal}"]`);
    if (targetBtn) targetBtn.classList.add('active');
  }
  prFetchReviews(false);
}

function prSetRatingFilter(star) {
  prChangeFilter(String(star), null);
  document.getElementById('pr-filter-pills')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function prChangeSort(sortVal) {
  prSort = sortVal;
  prFetchReviews(false);
}

function prLoadMore() {
  prOffset += prLimit;
  prFetchReviews(true);
}

function prToggleForm(forceState) {
  const card = document.getElementById('pr-form-card');
  if (!card) return;
  const shouldOpen = typeof forceState === 'boolean' ? forceState : (card.style.display === 'none' || !card.style.display);
  card.style.display = shouldOpen ? 'block' : 'none';
  if (shouldOpen) {
    card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
}

function prOpenEditMyReview() {
  if (prMyReview) {
    prSelectStar(prMyReview.rating || 5);
    const commentEl = document.getElementById('pr-comment-input');
    const varEl = document.getElementById('pr-variant-input');
    if (commentEl) commentEl.value = prMyReview.comment || '';
    if (varEl && prMyReview.variant_info) varEl.value = prMyReview.variant_info;
  }
  prToggleForm(true);
}

function prSelectStar(star) {
  const val = Math.max(1, Math.min(5, Number(star) || 5));
  const input = document.getElementById('pr-rating-val');
  const label = document.getElementById('pr-star-label');
  if (input) input.value = String(val);
  if (label) label.textContent = PR_STAR_LABELS[val] || '';
  document.querySelectorAll('#pr-star-picker .pr-star-btn').forEach(btn => {
    btn.classList.toggle('active', Number(btn.dataset.star) <= val);
  });
}

function prHoverStar(star) {
  const activeVal = Number(document.getElementById('pr-rating-val')?.value || 5);
  const showVal = star > 0 ? star : activeVal;
  document.querySelectorAll('#pr-star-picker .pr-star-btn').forEach(btn => {
    btn.classList.toggle('active', Number(btn.dataset.star) <= showVal);
  });
}

function prAppendQuickTag(text) {
  const ta = document.getElementById('pr-comment-input');
  if (!ta) return;
  const cur = ta.value.trim();
  if (!cur) {
    ta.value = text;
  } else if (!cur.includes(text)) {
    ta.value = cur + ' ' + text;
  }
  ta.focus();
}

async function prHandleSubmit(e) {
  e.preventDefault();
  const btn = document.getElementById('pr-submit-btn');
  const rating = Number(document.getElementById('pr-rating-val')?.value || 5);
  const comment = document.getElementById('pr-comment-input')?.value.trim() || '';
  const variantInfo = document.getElementById('pr-variant-input')?.value.trim() || '';

  if (btn) {
    btn.disabled = true;
    btn.textContent = 'Đang gửi...';
  }

  try {
    const res = await fetch(PR_API_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action: 'submit',
        product_id: productId,
        rating,
        comment,
        variant_info: variantInfo
      })
    });
    const json = await res.json();
    if (json.success) {
      prNotify(json.message || 'Gửi đánh giá thành công!', 'success');
      prToggleForm(false);
      const toggleBtn = document.getElementById('btn-toggle-pr-form');
      if (toggleBtn) toggleBtn.innerHTML = `${window.ffIcon ? window.ffIcon('edit', 14) : ''}<span>Chỉnh Sửa Đánh Giá</span>`;
      const head = document.getElementById('pr-form-heading');
      if (head) head.textContent = 'Cập nhật đánh giá của bạn';
      if (btn) btn.innerHTML = `${window.ffIcon ? window.ffIcon('save', 14) : ''}<span>Lưu Cập Nhật</span>`;
      prChangeFilter('all');
    } else {
      prNotify(json.message || 'Không thể gửi đánh giá.', 'error');
    }
  } catch (err) {
    prNotify('Lỗi kết nối: ' + err.message, 'error');
  } finally {
    if (btn) {
      btn.disabled = false;
      if (btn.textContent.trim() === 'Đang gửi...') {
        btn.innerHTML = prMyReview
          ? `${window.ffIcon ? window.ffIcon('save', 14) : ''}<span>Lưu Cập Nhật</span>`
          : `${window.ffIcon ? window.ffIcon('send', 14) : ''}<span>Gửi Đánh Giá</span>`;
      }
    }
  }
}

async function prDeleteReview(reviewId) {
  if (!confirm('Bạn có chắc chắn muốn xóa đánh giá này không?')) return;
  try {
    const res = await fetch(PR_API_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'delete', review_id: reviewId })
    });
    const json = await res.json();
    if (json.success) {
      prNotify(json.message || 'Đã xóa đánh giá.', 'success');
      const toggleBtn = document.getElementById('btn-toggle-pr-form');
      if (toggleBtn && !PR_IS_ADMIN_OR_STAFF) toggleBtn.innerHTML = `${window.ffIcon ? window.ffIcon('edit', 14) : ''}<span>Viết Đánh Giá Ngay</span>`;
      prFetchReviews(false);
    } else {
      prNotify(json.message || 'Không thể xóa đánh giá.', 'error');
    }
  } catch (err) {
    prNotify('Lỗi kết nối: ' + err.message, 'error');
  }
}

async function prToggleHelpful(reviewId, btnEl) {
  try {
    const res = await fetch(PR_API_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'toggle_helpful', review_id: reviewId })
    });
    const json = await res.json();
    if (json.success && json.data && btnEl) {
      btnEl.classList.toggle('active', Boolean(json.data.is_helpful_by_me));
      const numEl = btnEl.querySelector('.pr-helpful-num');
      if (numEl) numEl.textContent = json.data.helpful_count;
    }
  } catch (err) {}
}

function prToggleReplyBox(reviewId) {
  const box = document.getElementById(`pr-reply-form-${reviewId}`);
  if (box) {
    box.style.display = (box.style.display === 'none' || !box.style.display) ? 'flex' : 'none';
  }
}

async function prSendReply(reviewId) {
  const input = document.getElementById(`pr-reply-input-${reviewId}`);
  const replyContent = input?.value.trim() || '';
  if (!replyContent) {
    prNotify('Vui lòng nhập nội dung phản hồi.', 'error');
    return;
  }
  try {
    const res = await fetch(PR_API_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'reply', review_id: reviewId, reply_content: replyContent })
    });
    const json = await res.json();
    if (json.success) {
      prNotify(json.message || 'Đã gửi phản hồi!', 'success');
      prFetchReviews(false);
    } else {
      prNotify(json.message || 'Không thể phản hồi.', 'error');
    }
  } catch (err) {
    prNotify('Lỗi kết nối: ' + err.message, 'error');
  }
}

async function prToggleApprove(reviewId) {
  try {
    const res = await fetch(PR_API_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'toggle_approve', review_id: reviewId })
    });
    const json = await res.json();
    if (json.success) {
      prNotify(json.message || 'Đã cập nhật hiển thị.', 'success');
      prFetchReviews(false);
    } else {
      prNotify(json.message || 'Không thể cập nhật.', 'error');
    }
  } catch (err) {
    prNotify('Lỗi kết nối: ' + err.message, 'error');
  }
}

// Render danh sách đánh giá ban đầu ngay khi tải trang
prRenderList(false);

// Gallery nhiều ảnh + Lightbox
const fdGalleryUrls = <?= json_encode(array_values(array_map(fn($g) => $g['url'], $galleryImages)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
let fdGalleryIndex = 0;

function fdSelectGalleryImage(index) {
  if (!fdGalleryUrls.length) return;
  fdGalleryIndex = ((index % fdGalleryUrls.length) + fdGalleryUrls.length) % fdGalleryUrls.length;
  const mainImg = document.getElementById('fd-gallery-main-img');
  const lbImg = document.getElementById('fd-gallery-lb-img');
  const counterEl = document.getElementById('fd-gallery-counter');
  const nextSrc = fdGalleryUrls[fdGalleryIndex];
  if (mainImg && nextSrc) {
    mainImg.style.opacity = '0.55';
    mainImg.src = nextSrc;
    window.setTimeout(() => { mainImg.style.opacity = '1'; }, 90);
  }
  if (lbImg && nextSrc) lbImg.src = nextSrc;
  if (counterEl) counterEl.textContent = `${fdGalleryIndex + 1} / ${fdGalleryUrls.length}`;
  document.querySelectorAll('#fd-gallery-thumbs .fd-gallery-thumb').forEach((btn, idx) => {
    btn.classList.toggle('active', idx === fdGalleryIndex);
  });
}

function fdStepGallery(delta) {
  fdSelectGalleryImage(fdGalleryIndex + delta);
}

function fdOpenGalleryLightbox() {
  const modal = document.getElementById('fd-gallery-lightbox');
  const lbImg = document.getElementById('fd-gallery-lb-img');
  if (!modal || !fdGalleryUrls.length) return;
  if (lbImg) lbImg.src = fdGalleryUrls[fdGalleryIndex];
  modal.hidden = false;
}

function fdCloseGalleryLightbox() {
  const modal = document.getElementById('fd-gallery-lightbox');
  if (modal) modal.hidden = true;
}

document.addEventListener('keydown', (e) => {
  const modal = document.getElementById('fd-gallery-lightbox');
  if (!modal || modal.hidden) return;
  if (e.key === 'Escape') fdCloseGalleryLightbox();
  else if (e.key === 'ArrowLeft') fdStepGallery(-1);
  else if (e.key === 'ArrowRight') fdStepGallery(1);
});

function fdScrollVoucherStrip(dir) {
  const list = document.getElementById('fd-voucher-rec-list');
  if (!list) return;
  const card = list.firstElementChild;
  const step = card ? (card.getBoundingClientRect().width + 8) : 234;
  list.scrollBy({ left: dir * step, behavior: 'smooth' });
}

(function initFdVoucherStripNav() {
  const list = document.getElementById('fd-voucher-rec-list');
  const prev = document.querySelector('.fd-voucher-rec-nav-btn[data-dir="-1"]');
  const next = document.querySelector('.fd-voucher-rec-nav-btn[data-dir="1"]');
  if (!list || !prev || !next) return;
  const sync = () => {
    const maxScroll = Math.max(0, list.scrollWidth - list.clientWidth);
    prev.disabled = list.scrollLeft <= 4;
    next.disabled = list.scrollLeft >= maxScroll - 4;
  };
  list.addEventListener('scroll', sync, { passive: true });
  window.addEventListener('resize', sync);
  setTimeout(sync, 80);
})();

async function fdClaimVoucher(voucherId, btnEl) {
  if (!btnEl || btnEl.disabled) return;
  const origHtml = btnEl.innerHTML;
  const rowEl = btnEl.closest('.fd-voucher-rec-row');
  btnEl.disabled = true;
  btnEl.textContent = 'Đang nhận...';
  try {
    const res = await fetch('<?= getUrl('api/vouchers.php') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'claim', voucher_id: voucherId })
    });
    const json = await res.json();
    if (json && json.success) {
      btnEl.classList.add('is-saved');
      btnEl.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg><span>Đã nhận</span>';
      if (rowEl) {
        rowEl.classList.add('is-saved', 'is-just-claimed');
      }
      if (typeof prNotify === 'function') {
        prNotify(json.message || 'Đã lưu voucher vào ví!', 'success');
      }
    } else {
      btnEl.disabled = false;
      btnEl.innerHTML = origHtml;
      if (typeof prNotify === 'function') {
        prNotify((json && json.message) || 'Không thể lưu voucher.', 'error');
      }
    }
  } catch (err) {
    btnEl.disabled = false;
    btnEl.innerHTML = origHtml;
    if (typeof prNotify === 'function') {
      prNotify('Lỗi kết nối: ' + err.message, 'error');
    }
  }
}

(function initFoodDetailEta() {
  const etaBtn = document.getElementById('fd-delivery-eta-btn');
  const etaText = document.getElementById('fd-delivery-eta-text');
  if (!etaBtn || !etaText) return;

  const productId = <?= (int)$productIdInt ?>;
  const shipApiUrl = '<?= getUrl('api/shipping.php') ?>';
  const hasServerDistance = <?= $distanceKm !== null ? 'true' : 'false' ?>;

  async function updateEtaFromCoords(lat, lng, showNotice = false) {
    try {
      const res = await fetch(shipApiUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ product_id: productId, lat, lng })
      });
      const json = await res.json();
      if (json && json.success && json.data) {
        const d = json.data;
        const eta = Number(d.eta_minutes || 20);
        const km = d.distance_km !== null && d.distance_km !== undefined ? Number(d.distance_km).toFixed(1) : null;
        etaText.textContent = km
          ? `Giao nhanh ~${eta} phút (${km} km)`
          : `Giao dự kiến ~${eta} phút • Định vị`;
        etaBtn.classList.toggle('is-located', Boolean(km));
        try {
          localStorage.setItem('ff_delivery_loc', JSON.stringify({ lat, lng, ts: Date.now() }));
        } catch (e) {}
        if (showNotice && typeof prNotify === 'function') {
          prNotify(`Đã định vị: cách quán ${km} km • dự kiến giao ~${eta} phút.`, 'success');
        }
      }
    } catch (e) {
      if (showNotice && typeof prNotify === 'function') {
        prNotify('Không thể tính khoảng cách giao hàng lúc này.', 'error');
      }
    }
  }

  function detectGpsAndUpdate(userTriggered = false) {
    if (!navigator.geolocation) {
      if (userTriggered && typeof prNotify === 'function') {
        prNotify('Trình duyệt của bạn chưa hỗ trợ định vị GPS.', 'error');
      }
      return;
    }
    const prevText = etaText.textContent;
    if (userTriggered) {
      etaBtn.disabled = true;
      etaText.textContent = 'Đang định vị vị trí...';
    }
    navigator.geolocation.getCurrentPosition(
      async (pos) => {
        const lat = Number(pos.coords.latitude.toFixed(6));
        const lng = Number(pos.coords.longitude.toFixed(6));
        await updateEtaFromCoords(lat, lng, userTriggered);
        etaBtn.disabled = false;
      },
      () => {
        etaBtn.disabled = false;
        if (userTriggered) {
          etaText.textContent = prevText;
          if (typeof prNotify === 'function') {
            prNotify('Bạn chưa cấp quyền vị trí, tạm giữ thời gian dự kiến mặc định.', 'error');
          }
        }
      },
      { enableHighAccuracy: true, timeout: 7000 }
    );
  }

  etaBtn.addEventListener('click', () => detectGpsAndUpdate(true));

  if (!hasServerDistance) {
    try {
      const raw = localStorage.getItem('ff_delivery_loc');
      if (raw) {
        const parsed = JSON.parse(raw);
        if (parsed && Number.isFinite(parsed.lat) && Number.isFinite(parsed.lng) && (Date.now() - (parsed.ts || 0)) < 30 * 60 * 1000) {
          updateEtaFromCoords(parsed.lat, parsed.lng, false);
          return;
        }
      }
    } catch (e) {}

    if (navigator.permissions && navigator.permissions.query) {
      navigator.permissions.query({ name: 'geolocation' }).then((status) => {
        if (status && status.state === 'granted') {
          detectGpsAndUpdate(false);
        }
      }).catch(() => {});
    }
  }
})();
</script>

<div id="fd-gallery-lightbox" class="fd-gallery-lightbox" hidden role="dialog" aria-modal="true" aria-label="Xem phóng to ảnh món ăn" onclick="if (event.target === this) fdCloseGalleryLightbox()">
  <div class="fd-gallery-lightbox-inner">
    <img id="fd-gallery-lb-img" src="" alt="<?= escapeHtml($product['name']) ?>">
    <?php if (count($galleryImages) > 1): ?>
      <button type="button" class="fd-gallery-nav-btn prev" onclick="fdStepGallery(-1)" aria-label="Ảnh trước">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
      </button>
      <button type="button" class="fd-gallery-nav-btn next" onclick="fdStepGallery(1)" aria-label="Ảnh tiếp theo">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
      </button>
    <?php endif; ?>
    <button type="button" class="fd-gallery-lb-close" onclick="fdCloseGalleryLightbox()" aria-label="Đóng">✕</button>
  </div>
</div>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
