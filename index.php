<?php
/**
 * FASTFOOD - Trang chủ (Home Page)
 */
require_once __DIR__ . '/config/config.php';

$pageTitle = 'FASTFOOD - Đặt Đồ Ăn Trực Tuyến Nhanh Chóng & Chuẩn Vị';
$activeNav = 'home';
$extraCss  = ['css/home.css'];

$db = getDB();

// 1. Lấy cấu hình Best Seller và xếp hạng theo doanh số 30 ngày gần nhất
$bsContent = $db->query("SELECT content FROM website_content WHERE collection_name = 'bestseller' LIMIT 1")->fetchColumn();
$bsConfig = $bsContent ? json_decode($bsContent, true) : null;
if (!$bsConfig) {
    $bsConfig = [
        'title'         => 'Món Ăn Bán Chạy Nhất (Best Sellers)',
        'subtitle'      => 'Được khách hàng đặt nhiều nhất trong 30 ngày gần đây',
        'badge'         => 'GIỜ VÀNG BEST SELLER',
        'timer_enabled' => 1,
        'end_time'      => date('Y-m-d H:i:s', strtotime('+1 hour')),
        'discount_text' => 'Ưu đãi có hạn',
        'product_ids'   => []
    ];
} elseif (str_contains(mb_strtolower((string)($bsConfig['subtitle'] ?? '')), 'trong ngày')) {
    $bsConfig['subtitle'] = 'Được khách hàng đặt nhiều nhất trong 30 ngày gần đây';
}

$monthlyBsResult = getMonthlyBestSellers($db, 5);
$bestSellers = $monthlyBsResult['products'];

$flashSaleContent = $db->query("SELECT content FROM website_content WHERE collection_name = 'flash_sale' LIMIT 1")->fetchColumn();
$flashSaleConfig = $flashSaleContent ? json_decode($flashSaleContent, true) : [
    'title' => 'Flash Sale - Món ngon giá tốt',
    'subtitle' => 'Ưu đãi hấp dẫn cho các món ăn đang giảm giá',
    'badge' => 'FLASH SALE'
];
if (!is_array($flashSaleConfig)) {
    $flashSaleConfig = [];
}
$flashSaleConfig = array_merge([
    'title' => 'Flash Sale - Món ngon giá tốt',
    'subtitle' => 'Ưu đãi hấp dẫn cho các món ăn đang giảm giá',
    'badge' => 'FLASH SALE'
], $flashSaleConfig);
$flashSaleHasSelection = is_array($flashSaleConfig) && array_key_exists('product_ids', $flashSaleConfig);
$flashSaleIds = $flashSaleHasSelection && is_array($flashSaleConfig['product_ids'])
    ? array_slice(array_values(array_unique(array_filter(array_map('intval', $flashSaleConfig['product_ids']), fn($id) => $id > 0))), 0, 5)
    : [];
$flashSaleProducts = [];
if (!$flashSaleHasSelection || !empty($flashSaleIds)) {
    $saleFilter = (!$flashSaleHasSelection)
        ? ''
        : ' AND p.id IN (' . implode(',', $flashSaleIds) . ')';
    $flashSaleProducts = $db->query("
        SELECT p.*, r.name AS restaurant_name, c.name AS category_name
        FROM products p
        LEFT JOIN restaurants r ON p.restaurant_id = r.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.is_available = 1
          AND p.discount_price > 0
          AND p.discount_price < p.base_price
          $saleFilter
        ORDER BY " . ($flashSaleHasSelection ? "FIELD(p.id, " . implode(',', $flashSaleIds) . "), " : '') . "p.id DESC
        LIMIT 5
    ")->fetchAll();
}
if (count($flashSaleProducts) < 5) {
    $haveFlashIds = array_column($flashSaleProducts, 'id');
    $notInFlash = !empty($haveFlashIds) ? ' AND p.id NOT IN (' . implode(',', array_map('intval', $haveFlashIds)) . ')' : '';
    $needMore = 5 - count($flashSaleProducts);
    $moreDiscount = $db->query("
        SELECT p.*, r.name AS restaurant_name, c.name AS category_name
        FROM products p
        LEFT JOIN restaurants r ON p.restaurant_id = r.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.is_available = 1
          AND p.discount_price > 0
          AND p.discount_price < p.base_price
          $notInFlash
        ORDER BY p.id DESC
        LIMIT $needMore
    ")->fetchAll();
    $flashSaleProducts = array_merge($flashSaleProducts, $moreDiscount);
}
if (count($flashSaleProducts) < 5) {
    $haveFlashIds = array_column($flashSaleProducts, 'id');
    $notInFlash = !empty($haveFlashIds) ? ' AND p.id NOT IN (' . implode(',', array_map('intval', $haveFlashIds)) . ')' : '';
    $needMore = 5 - count($flashSaleProducts);
    $moreAvailable = $db->query("
        SELECT p.*, r.name AS restaurant_name, c.name AS category_name
        FROM products p
        LEFT JOIN restaurants r ON p.restaurant_id = r.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.is_available = 1
          $notInFlash
        ORDER BY p.is_featured DESC, p.id DESC
        LIMIT $needMore
    ")->fetchAll();
    $flashSaleProducts = array_merge($flashSaleProducts, $moreAvailable);
}
$flashSaleEndTime = !empty($flashSaleConfig['end_time']) && strtotime((string)$flashSaleConfig['end_time']) > time()
    ? $flashSaleConfig['end_time']
    : (!empty($bsConfig['end_time']) && strtotime((string)$bsConfig['end_time']) > time()
        ? $bsConfig['end_time']
        : date('Y-m-d 23:59:59'));
$flashSaleTimerEnabled = !isset($flashSaleConfig['timer_enabled']) || !empty($flashSaleConfig['timer_enabled']);

// 3. Lấy danh sách 24 món ăn trong Menu (Khoảng 20-25 món, đúng tên & đúng hình ảnh chuẩn vị)
$menuCats = ['Burger & Gà Rán', 'Cơm & Món Việt', 'Pizza & Mỳ Ý', 'Sushi & Món Nhật', 'Trà Sữa & Đồ Uống', 'Cà Phê & Trà', 'Salad & Healthy', 'Ăn Vặt & Bánh'];
$menuProducts = [];
foreach ($menuCats as $mCat) {
    $items = $db->query("SELECT p.*, r.name AS restaurant_name, c.name AS category_name, c.slug AS category_slug 
                         FROM products p 
                         LEFT JOIN restaurants r ON p.restaurant_id = r.id 
                         LEFT JOIN categories c ON p.category_id = c.id 
                         WHERE c.name = " . $db->quote($mCat) . " AND p.is_available = 1 
                         ORDER BY p.is_featured DESC, p.id ASC LIMIT 3")->fetchAll();
    $menuProducts = array_merge($menuProducts, $items);
}
if (count($menuProducts) < 24) {
    $haveIds = array_column($menuProducts, 'id');
    $notIn = !empty($haveIds) ? "AND p.id NOT IN (" . implode(',', array_map('intval', $haveIds)) . ")" : "";
    $remain = 24 - count($menuProducts);
    $more = $db->query("SELECT p.*, r.name AS restaurant_name, c.name AS category_name, c.slug AS category_slug 
                        FROM products p 
                        LEFT JOIN restaurants r ON p.restaurant_id = r.id 
                        LEFT JOIN categories c ON p.category_id = c.id 
                        WHERE p.is_available = 1 $notIn 
                        ORDER BY p.is_featured DESC, p.id ASC LIMIT $remain")->fetchAll();
    $menuProducts = array_merge($menuProducts, $more);
}

// 4. Lấy danh sách Banner động từ website_content (hoặc fallback mặc định)
$bannerData = null;
try {
    $bannerRow = $db->query("SELECT content FROM website_content WHERE collection_name = 'banners' LIMIT 1")->fetchColumn();
    if ($bannerRow) {
        $bannerData = json_decode($bannerRow, true);
    }
} catch (Exception $e) {}

$slideInterval = (int)($bannerData['interval'] ?? 1800);
if ($slideInterval < 500) $slideInterval = 500;
if ($slideInterval > 60000) $slideInterval = 60000;

$rawBanners = !empty($bannerData['banners']) && is_array($bannerData['banners']) ? $bannerData['banners'] : [];
$banners = [];
$nowTs = time();
foreach ($rawBanners as $b) {
    if (isset($b['active']) && !$b['active']) continue;
    $startTs = !empty($b['startAt']) ? strtotime($b['startAt']) : false;
    $endTs   = !empty($b['endAt'])   ? strtotime($b['endAt'])   : false;
    if ($startTs !== false && $startTs > $nowTs) continue;
    if ($endTs !== false && $endTs < $nowTs) continue;
    $banners[] = $b;
}
usort($banners, function($a, $b) {
    return ((int)($a['order'] ?? 0)) <=> ((int)($b['order'] ?? 0));
});

if (empty($banners)) {
    $banners = [
        [
            'id' => 'banner-1',
            'title' => 'Burger Bò Nướng Phô Mai',
            'subtitle' => 'Burger King Station • Nóng hổi giao 15 phút',
            'badge' => 'ƯU ĐÃI GIẢM 50%',
            'image' => 'https://images.unsplash.com/photo-1550547660-d9450f859349?w=1600&auto=format&fit=crop&q=85',
            'fallback_image' => 'assets/images/foods/bo-xao.jpg',
            'link' => 'foods.php?search=Burger'
        ],
        [
            'id' => 'banner-2',
            'title' => 'Pizza Hải Sản Pesto Ý',
            'subtitle' => 'Pizza Hut Italia • Phô mai kéo sợi thơm lừng',
            'badge' => 'MUA 1 TẶNG 1 HÔM NAY',
            'image' => 'https://images.unsplash.com/photo-1513104890138-7c749659a591?w=1600&auto=format&fit=crop&q=85',
            'fallback_image' => 'assets/images/foods/calzone-pizza.jpg',
            'link' => 'foods.php?search=Pizza'
        ],
        [
            'id' => 'banner-3',
            'title' => 'Cơm Tấm Sườn Bì Chả',
            'subtitle' => 'Cơm Tấm Sài Gòn Xưa • Chuẩn vị truyền thống',
            'badge' => 'FREESHIP 0Đ ĐƠN TỪ 50K',
            'image' => 'assets/images/foods/com-tam-suon-bi-cha.jpg',
            'fallback_image' => 'assets/images/foods/com-tam-dac-biet.jpg',
            'link' => 'foods.php?search=Cơm'
        ],
        [
            'id' => 'banner-4',
            'title' => 'Trà Sữa Trân Châu Hoàng Gia',
            'subtitle' => 'GongCha Tea • Trân châu đường đen dẻo dai',
            'badge' => 'GIẢM 30K GIỜ VÀNG',
            'image' => 'assets/images/foods/tra-sua-duong-den.jpg',
            'fallback_image' => 'assets/images/foods/brown-sugar-boba.jpg',
            'link' => 'foods.php?search=Trà sữa'
        ]
    ];
}

// 5. Lấy đánh giá khách hàng & thống kê điểm sao thực tế
require_once __DIR__ . '/helpers/reviews.php';
ensureOrderReviewModerationSchema($db);
$reviews = $db->query("SELECT r.*, u.full_name, u.avatar_url 
                       FROM reviews r 
                       LEFT JOIN users u ON r.user_id = u.id 
                       WHERE r.is_approved = 1
                       ORDER BY r.id DESC LIMIT 12")->fetchAll();

$reviewStats = $db->query("SELECT COUNT(*) AS total_reviews, COALESCE(AVG(rating), 5) AS avg_rating FROM reviews WHERE is_approved = 1")->fetch();
$totalReviewsCount = (int)($reviewStats['total_reviews'] ?? 0);
$avgReviewRating = $totalReviewsCount > 0 ? round((float)$reviewStats['avg_rating'], 1) : 5.0;
$avgReviewRatingFormatted = number_format($avgReviewRating, 1);
$reviewSatisfactionPercent = (int)round(($avgReviewRating / 5) * 100);

require_once ROOT_PATH . '/includes/header.php';
?>

<main class="container">
  <!-- 1. HERO SLIDER & BANNER (TỰ ĐỘNG CHUYỂN ẢNH SAU 1-2S) -->
  <section class="hero-section">
    <div class="hero-slider-container" aria-label="Món ăn nổi bật">
      <div class="hero-slider-track" id="hero-slider-track">
        <?php foreach ($banners as $idx => $b): ?>
          <?php
            $bLink = !empty($b['link']) ? (strpos($b['link'], 'http') === 0 ? $b['link'] : getUrl($b['link'])) : getUrl('foods.php');
            $bImg = $b['image'] ?? '';
            if ($bImg && !preg_match('#^(https?://|//)#i', $bImg)) {
                $bImg = getAssetUrl($bImg);
            }
            $bFallback = !empty($b['fallback_image']) ? getAssetUrl($b['fallback_image']) : 'https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=1600&auto=format&fit=crop&q=85';
          ?>
          <div class="hero-slide" onclick="window.location.href='<?= escapeHtml($bLink) ?>'">
            <img src="<?= escapeHtml($bImg) ?>" alt="<?= escapeHtml($b['title'] ?? 'FASTFOOD') ?>" class="hero-slide-img" loading="<?= $idx === 0 ? 'eager' : 'lazy' ?>" onerror="this.onerror=null; this.src='<?= escapeHtml($bFallback) ?>';">
            <div class="hero-slide-overlay">
              <?php if (!empty($b['badge'])): ?>
                <span class="hero-slide-badge"><?= escapeHtml($b['badge']) ?></span>
              <?php endif; ?>
              <h3 class="hero-slide-title"><?= escapeHtml($b['title'] ?? '') ?></h3>
              <?php if (!empty($b['subtitle'])): ?>
                <p class="hero-slide-sub"><?= escapeHtml($b['subtitle']) ?></p>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <button type="button" class="hero-slider-btn prev" id="slider-prev-btn" aria-label="Slide trước">
      <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="15 18 9 12 15 6"></polyline>
      </svg>
    </button>
    <button type="button" class="hero-slider-btn next" id="slider-next-btn" aria-label="Slide tiếp">
      <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="9 18 15 12 9 6"></polyline>
      </svg>
    </button>
    <div class="hero-slider-dots" id="hero-slider-dots">
      <?php foreach ($banners as $idx => $b): ?>
        <span class="dot <?= $idx === 0 ? 'active' : '' ?>" data-index="<?= $idx ?>" aria-label="Slide <?= $idx + 1 ?>"></span>
      <?php endforeach; ?>
    </div>

    <div class="hero-grid">
      <div class="hero-copy">
        <span class="hero-badge-tag" style="display:inline-flex; align-items:center; gap:6px;"><?= ffIcon('truck', 15) ?> GIAO HÀNG HỎA TỐC 20 PHÚT</span>
        <h1 class="hero-title">Thèm Món Gì, <br><span>FASTFOOD</span> Giao Đó!</h1>
        <p class="hero-desc">Khám phá hàng ngàn món ăn nóng hổi từ các thương hiệu hàng đầu với ưu đãi freeship ngập tràn mỗi ngày.</p>
        <div class="hero-tags">
          <a href="<?= getUrl('foods.php?search=Burger') ?>" class="hero-tags-pill">Burger Bò</a>
          <a href="<?= getUrl('foods.php?search=Cơm tấm') ?>" class="hero-tags-pill">Cơm Tấm</a>
          <a href="<?= getUrl('foods.php?search=Trà sữa') ?>" class="hero-tags-pill">Trà Sữa</a>
          <a href="<?= getUrl('foods.php?search=Gà rán') ?>" class="hero-tags-pill">Gà Rán</a>
          <a href="<?= getUrl('foods.php?search=Pizza') ?>" class="hero-tags-pill">Pizza Ý</a>
        </div>
      </div>
    </div>
  </section>

  <!-- 2. MÓN ĂN BÁN CHẠY NHẤT (BẢNG CAM GIỜ VÀNG BEST SELLERS DUY NHẤT) -->
  <section id="best-sellers" class="bestseller-orange-board">
    <div class="bs-board-header">
      <div class="bs-board-heading">
        <div class="bs-board-title-row">
          <h2 class="bs-board-title" id="bs-display-title">
            <?= escapeHtml($bsConfig['title']) ?>
          </h2>
          <?php if (!empty($bsConfig['badge'])): ?>
            <span class="bs-board-pill" id="bs-display-badge">
              <?= escapeHtml($bsConfig['badge']) ?>
            </span>
          <?php endif; ?>
          <span class="bs-board-pill is-rank-date" style="display:inline-flex; align-items:center; gap:5px;">
            <?= ffIcon('trending', 14) ?>
            <span>Top bán chạy 30 ngày gần nhất</span>
          </span>
        </div>
        <p class="bs-board-subtitle" id="bs-display-subtitle">
          <?= escapeHtml($bsConfig['subtitle']) ?>
        </p>
      </div>

      <div class="bs-board-controls">
        <a href="<?= getUrl('foods.php?sort=popular') ?>" class="bs-cta-btn">
          <span>Xem thực đơn</span>
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
        </a>
      </div>
    </div>

    <div class="grid flash-deals-products" id="best-sellers-container">
      <?php if (!empty($bestSellers)): ?>
        <?php foreach ($bestSellers as $p): ?>
          <?= renderProductCard($p) ?>
        <?php endforeach; ?>
      <?php else: ?>
        <p style="grid-column:1/-1;color:#fff;text-align:center;padding:1.5rem;">Chưa có dữ liệu đơn hàng trong 30 ngày gần đây.</p>
      <?php endif; ?>
    </div>
    <?php if (!empty($bestSellers) && count($bestSellers) > 1): ?>
      <div class="mob-carousel-nav is-bottom" data-carousel-target="best-sellers-container" aria-label="Điều hướng món bán chạy">
        <button type="button" class="mob-carousel-btn" data-dir="-1" aria-label="Xem món trước">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
        </button>
        <div class="mob-carousel-dots" aria-hidden="true"></div>
        <button type="button" class="mob-carousel-btn" data-dir="1" aria-label="Xem món tiếp theo">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
        </button>
      </div>
    <?php endif; ?>
  </section>

  <section class="bestseller-orange-board flash-sale-section" id="flash-sale">
    <div class="bs-board-header">
      <div class="bs-board-heading">
        <div class="bs-board-title-row">
          <h2 class="bs-board-title"><?= escapeHtml($flashSaleConfig['title'] ?? 'Flash Sale - Món ngon giá tốt') ?></h2>
          <?php if (!empty($flashSaleConfig['badge'])): ?>
            <span class="bs-board-pill"><?= escapeHtml($flashSaleConfig['badge']) ?></span>
          <?php endif; ?>
        </div>
        <p class="bs-board-subtitle"><?= escapeHtml($flashSaleConfig['subtitle'] ?? 'Ưu đãi hấp dẫn cho các món ăn đang giảm giá') ?></p>
      </div>
      <div class="bs-board-controls">
        <?php if ($flashSaleTimerEnabled): ?>
          <div class="bestseller-timer-box">
            <span class="bs-timer-label" style="display:inline-flex; align-items:center; gap:5px;">
              <?= ffIcon('clock', 14) ?> Ưu đãi kết thúc:
            </span>
            <div class="bestseller-countdown" data-end="<?= escapeHtml($flashSaleEndTime) ?>">
              <span class="bs-day-group">
                <span class="bs-timer-unit bs-days">00</span>
                <span class="bs-timer-day-text">ngày</span>
              </span>
              <span class="bs-timer-unit bs-hours">00</span> :
              <span class="bs-timer-unit bs-minutes">00</span> :
              <span class="bs-timer-unit bs-seconds">00</span>
            </div>
          </div>
        <?php endif; ?>
        <a href="<?= getUrl('foods.php') ?>" class="bs-cta-btn">
          <span>Xem thực đơn</span>
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
        </a>
      </div>
    </div>
    <?php if (!empty($flashSaleProducts)): ?>
      <div class="grid flash-deals-products" id="flash-sale-container">
        <?php foreach ($flashSaleProducts as $p): ?>
          <?= renderProductCard($p) ?>
        <?php endforeach; ?>
      </div>
      <?php if (count($flashSaleProducts) > 1): ?>
        <div class="mob-carousel-nav is-bottom" data-carousel-target="flash-sale-container" aria-label="Điều hướng Flash Sale">
          <button type="button" class="mob-carousel-btn" data-dir="-1" aria-label="Xem món trước">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
          </button>
          <div class="mob-carousel-dots" aria-hidden="true"></div>
          <button type="button" class="mob-carousel-btn" data-dir="1" aria-label="Xem món tiếp theo">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
          </button>
        </div>
      <?php endif; ?>
    <?php else: ?>
      <p style="color:#fff;text-align:center;padding:1.5rem;">Hiện chưa có món ăn giảm giá trong Flash Sale.</p>
    <?php endif; ?>
  </section>

  <!-- 4. THỰC ĐƠN MÓN ĂN TRONG MENU (24 MÓN ĐÚNG TÊN & ĐÚNG HÌNH ẢNH) -->
  <section id="menu-section" style="margin-bottom: 4rem;">
    <div class="section-title-wrap" style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:1.25rem; margin-bottom:1.75rem;">
      <div>
        <span style="display:inline-flex; align-items:center; gap:6px; font-size:0.8rem; font-weight:800; color:var(--primary-color); text-transform:uppercase; letter-spacing:0.8px; margin-bottom:0.35rem; background:var(--primary-light); padding:0.25rem 0.75rem; border-radius:9999px;">
          <?= ffIcon('utensils', 14) ?> Thực đơn tuyển chọn
        </span>
        <h2 class="section-title" style="margin:0 0 0.4rem; font-size:1.85rem; font-weight:800;">
          Danh Sách Món Ăn Trong Menu
        </h2>
        <p class="section-subtitle" style="margin:0; color:var(--text-muted); font-size:0.95rem;">
          Khám phá <?= count($menuProducts) ?> món ăn thơm ngon chuẩn vị với hình ảnh sắc nét, đầy đủ thông tin để bạn dễ dàng lựa chọn
        </p>
      </div>
      <div>
        <a href="<?= getUrl('foods.php') ?>" class="section-link" style="display:inline-flex; align-items:center; gap:6px; font-weight:700; color:var(--primary-color); text-decoration:none; padding:0.55rem 1.25rem; border:1.5px solid var(--primary-color); border-radius:9999px; transition:all .2s;" onmouseover="this.style.background='var(--primary-color)'; this.style.color='#fff';" onmouseout="this.style.background='transparent'; this.style.color='var(--primary-color)';">
          Xem tất cả 260+ món ➔
        </a>
      </div>
    </div>

    <!-- Bộ lọc danh mục nhanh cho Menu -->
    <div class="menu-tabs-wrap">
      <button type="button" class="menu-tab-btn active" data-cat="all" onclick="filterMenuCat('all', this)">
        <span>Tất cả</span>
        <span style="font-size:0.75rem; opacity:0.85; background:rgba(0,0,0,0.1); padding:1px 6px; border-radius:9999px;"><?= count($menuProducts) ?></span>
      </button>
      <button type="button" class="menu-tab-btn" data-cat="Burger & Gà Rán" onclick="filterMenuCat('Burger & Gà Rán', this)">
        <?= ffIcon('burger', 16) ?> <span>Burger &amp; Gà Rán</span>
      </button>
      <button type="button" class="menu-tab-btn" data-cat="Cơm & Món Việt" onclick="filterMenuCat('Cơm & Món Việt', this)">
        <?= ffIcon('bowl', 16) ?> <span>Cơm &amp; Món Việt</span>
      </button>
      <button type="button" class="menu-tab-btn" data-cat="Pizza & Mỳ Ý" onclick="filterMenuCat('Pizza & Mỳ Ý', this)">
        <?= ffIcon('pizza', 16) ?> <span>Pizza &amp; Mỳ Ý</span>
      </button>
      <button type="button" class="menu-tab-btn" data-cat="Sushi & Món Nhật" onclick="filterMenuCat('Sushi & Món Nhật', this)">
        <?= ffIcon('fish', 16) ?> <span>Sushi &amp; Món Nhật</span>
      </button>
      <button type="button" class="menu-tab-btn" data-cat="Trà Sữa & Đồ Uống" onclick="filterMenuCat('Trà Sữa & Đồ Uống', this)">
        <?= ffIcon('cup', 16) ?> <span>Trà Sữa &amp; Đồ Uống</span>
      </button>
      <button type="button" class="menu-tab-btn" data-cat="Cà Phê & Trà" onclick="filterMenuCat('Cà Phê & Trà', this)">
        <?= ffIcon('coffee', 16) ?> <span>Cà Phê &amp; Trà</span>
      </button>
      <button type="button" class="menu-tab-btn" data-cat="Salad & Healthy" onclick="filterMenuCat('Salad & Healthy', this)">
        <?= ffIcon('salad', 16) ?> <span>Salad &amp; Healthy</span>
      </button>
      <button type="button" class="menu-tab-btn" data-cat="Ăn Vặt & Bánh" onclick="filterMenuCat('Ăn Vặt & Bánh', this)">
        <?= ffIcon('bakery', 16) ?> <span>Ăn Vặt &amp; Bánh</span>
      </button>
    </div>

    <!-- Lưới 24 món ăn với hình ảnh và thông tin chi tiết -->
    <div class="menu-products-grid" id="menu-products-grid">
      <?php foreach ($menuProducts as $p): ?>
        <?= renderProductCard($p) ?>
      <?php endforeach; ?>
    </div>

    <div class="menu-view-all-wrap" style="text-align:center; margin-top:2.75rem;">
      <a href="<?= getUrl('foods.php') ?>" class="btn btn-primary menu-view-all-btn" style="padding:0.85rem 2.25rem; font-size:1rem; font-weight:800; border-radius:9999px; box-shadow:0 8px 25px rgba(242,138,36,0.35); text-decoration:none; display:inline-flex; align-items:center; gap:8px;">
        <?= ffIcon('utensils', 18) ?>
        <span>Xem toàn bộ thực đơn (260+ món)</span>
        <span>➔</span>
      </a>
    </div>
  </section>

  <script>
    // =====================================================================
    // 1. ĐỒNG HỒ ĐẾM NGƯỢC GIỜ VÀNG BEST SELLER (ĐỒNG BỘ THEO CẤU HÌNH ADMIN)
    // =====================================================================
    (function() {
      function parseEndTimeMs(raw) {
        if (!raw) return NaN;
        let normalized = String(raw).trim().replace('T', ' ').replace(/-/g, '/');
        if (/^\d{4}\/\d{2}\/\d{2}\s+\d{2}:\d{2}$/.test(normalized)) {
          normalized += ':00';
        }
        return new Date(normalized).getTime();
      }

      function updateRealtimeTimer() {
        const now = Date.now();

        document.querySelectorAll('.bestseller-countdown').forEach((box) => {
          const rawEnd = box.getAttribute('data-end') || '';
          const targetMs = parseEndTimeMs(rawEnd);
          const diff = Number.isFinite(targetMs)
            ? Math.max(0, Math.floor((targetMs - now) / 1000))
            : 0;

          const days = Math.floor(diff / 86400);
          const hours = Math.floor((diff % 86400) / 3600);
          const minutes = Math.floor((diff % 3600) / 60);
          const seconds = diff % 60;

          const strD = String(days).padStart(2, '0');
          const strH = String(hours).padStart(2, '0');
          const strM = String(minutes).padStart(2, '0');
          const strS = String(seconds).padStart(2, '0');

          const bD = box.querySelector('.bs-days');
          const bH = box.querySelector('.bs-hours');
          const bM = box.querySelector('.bs-minutes');
          const bS = box.querySelector('.bs-seconds');
          if (bD) bD.textContent = strD;
          if (bH) bH.textContent = strH;
          if (bM) bM.textContent = strM;
          if (bS) bS.textContent = strS;
        });
      }

      updateRealtimeTimer();
      setInterval(updateRealtimeTimer, 1000);
    })();

    // =====================================================================
    // 2. BỘ LỌC DANH MỤC THỰC ĐƠN MENU (CHUYỂN TAB TỨC THÌ)
    // =====================================================================
    function filterMenuCat(catName, btn) {
      document.querySelectorAll('.menu-tab-btn').forEach(b => {
        b.classList.remove('active');
      });
      if (btn) btn.classList.add('active');

      const cards = document.querySelectorAll('#menu-products-grid .product-card');
      cards.forEach(card => {
        const cat = card.getAttribute('data-category') || '';
        if (catName === 'all' || cat.toLowerCase().includes(catName.toLowerCase())) {
          card.style.display = 'flex';
        } else {
          card.style.display = 'none';
        }
      });
    }
  </script>

  <!-- 6. ĐÁNH GIÁ CỦA KHÁCH HÀNG -->
  <?php if (!empty($reviews)): ?>
  <section class="reviews-showcase" style="margin-bottom: 4.5rem;">
    <div class="section-title-wrap reviews-section-header">
      <div>
        <span class="reviews-eyebrow">ĐÁNH GIÁ THỰC TẾ</span>
        <h2 class="section-title">Đánh Giá Từ Khách Hàng</h2>
        <p class="section-subtitle">Những trải nghiệm chân thực nhất từ thực khách đã tin dùng FASTFOOD</p>
      </div>
      <div class="reviews-summary-pill" aria-label="Đánh giá trung bình <?= escapeHtml($avgReviewRatingFormatted) ?> trên 5 sao (<?= $reviewSatisfactionPercent ?>%)">
        <span class="reviews-summary-stars">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
          <?= escapeHtml($avgReviewRatingFormatted) ?>
        </span>
        <span class="reviews-summary-divider"></span>
        <span class="reviews-summary-label"><?= $reviewSatisfactionPercent ?>% Khách hàng hài lòng<?= $totalReviewsCount > 0 ? ' (' . $totalReviewsCount . ' đánh giá)' : '' ?></span>
      </div>
    </div>

    <div class="reviews-slider-wrap">
      <?php if (count($reviews) > 1): ?>
        <button type="button" class="reviews-arrow-btn is-prev" id="reviews-prev-btn" aria-label="Xem đánh giá trước">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
        </button>
      <?php endif; ?>
      <div class="review-grid" id="home-reviews-carousel">
      <?php foreach ($reviews as $rev): 
        $avatar = getAvatarUrl($rev['avatar_url'] ?? '', 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?w=160&auto=format&fit=crop&q=80');
        $rating = max(1, min(5, (int)($rev['rating'] ?? 5)));
        $comment = trim((string)($rev['comment'] ?? ''));
        if ($comment === '') {
            $comment = 'Món ăn rất ngon, nóng hổi và giao hàng siêu tốc!';
        }
      ?>
        <article class="review-card">
          <div class="review-quote-mark" aria-hidden="true">
            <svg width="36" height="36" viewBox="0 0 24 24" fill="currentColor"><path d="M9.983 3v7.391c0 5.704-3.731 9.57-8.983 10.609l-.995-2.151c2.432-.917 3.995-3.638 3.995-5.849h-4v-10h9.983zm14.017 0v7.391c0 5.704-3.748 9.571-9 10.609l-.996-2.151c2.433-.917 3.996-3.638 3.996-5.849h-3.983v-10h9.983z"/></svg>
          </div>

          <div class="review-header">
            <div class="review-avatar-ring">
              <img src="<?= escapeHtml($avatar) ?>" alt="<?= escapeHtml($rev['full_name'] ?: 'Khách hàng') ?>" class="review-avatar-img">
            </div>
            <div class="review-author-meta">
              <h4 class="review-author-name"><?= escapeHtml($rev['full_name'] ?: 'Khách hàng') ?></h4>
              <span class="review-verified-badge">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                Khách hàng đã đặt món
              </span>
            </div>
          </div>

          <div class="review-rating-row">
            <div class="review-stars" aria-label="<?= $rating ?> trên 5 sao">
              <?php for ($i = 1; $i <= 5; $i++): ?>
                <svg class="review-star-icon <?= $i <= $rating ? 'is-filled' : 'is-empty' ?>" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                </svg>
              <?php endfor; ?>
            </div>
            <span class="review-score-chip"><?= number_format($rating, 1) ?></span>
          </div>

          <p class="review-text"><?= escapeHtml($comment) ?></p>

          <div class="review-order-tag">
            <span class="review-date">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
              <?= formatDateTimeVN($rev['created_at']) ?>
            </span>
            <span class="review-status-pill">Đã xác thực</span>
          </div>
        </article>
      <?php endforeach; ?>
      </div>
      <?php if (count($reviews) > 1): ?>
        <button type="button" class="reviews-arrow-btn is-next" id="reviews-next-btn" aria-label="Xem đánh giá tiếp theo">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
        </button>
      <?php endif; ?>
    </div>
    <?php if (count($reviews) > 1): ?>
      <div class="mob-carousel-nav is-bottom mob-carousel-nav-light" data-carousel-target="home-reviews-carousel" aria-label="Điều hướng đánh giá">
        <button type="button" class="mob-carousel-btn" data-dir="-1" aria-label="Đánh giá trước">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
        </button>
        <div class="mob-carousel-dots" aria-hidden="true"></div>
        <button type="button" class="mob-carousel-btn" data-dir="1" aria-label="Đánh giá tiếp theo">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
        </button>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

</main>

<script>
// Thêm món vào giỏ hàng qua AJAX PHP
async function addToCart(productId) {
  if (window.UIComponents && !window.UIComponents.requireCustomerAuth('Vui lòng đăng nhập hoặc đăng ký tài khoản để mua hàng.')) {
    return;
  }
  try {
    const res = await fetch('<?= getUrl('api/cart.php') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'add', productId, qty: 1 })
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
      if (window.UIComponents?.showToast) {
        window.UIComponents.showToast('Đã thêm món vào giỏ hàng!', 'success');
      } else {
        alert('Đã thêm món vào giỏ hàng!');
      }
      const badge = document.getElementById('nav-cart-badge');
      if (badge) {
        badge.textContent = result.data.totalCount;
        badge.style.display = result.data.totalCount > 0 ? 'flex' : 'none';
      }
    } else {
      alert(result.message || 'Không thể thêm món.');
    }
  } catch (err) {
    console.error(err);
  }
}

function copyCoupon(code) {
  navigator.clipboard?.writeText(code).then(() => {
    if (window.UIComponents?.showToast) {
      window.UIComponents.showToast(`Đã sao chép mã: ${code}`, 'success');
    } else {
      alert(`Đã sao chép mã: ${code}`);
    }
  });
}

function toggleFavorite(productId, btn) {
  if (window.FavoritesManager) {
    window.FavoritesManager.toggle(productId, btn);
  } else {
    const isLiked = btn.classList.toggle('is-liked');
    if (!btn.querySelector('svg')) btn.textContent = isLiked ? '♥' : '♡';
  }
}

// =====================================================================
// HERO BANNER SLIDER - TỰ ĐỘNG CHUYỂN ẢNH SAU 1-2 GIÂY (MẶC ĐỊNH 1.8s)
// =====================================================================
(function() {
  const track = document.getElementById('hero-slider-track');
  if (!track) return;

  const slides = track.querySelectorAll('.hero-slide');
  const dots = document.querySelectorAll('#hero-slider-dots .dot');
  const prevBtn = document.getElementById('slider-prev-btn');
  const nextBtn = document.getElementById('slider-next-btn');
  const totalSlides = slides.length;
  if (totalSlides <= 1) return;

  let currentIndex = 0;
  let slideTimer = null;
  const INTERVAL_MS = <?= $slideInterval ?>; // Tự chuyển ảnh sau 1-2s (1800ms)

  function updateSlider(index) {
    currentIndex = (index + totalSlides) % totalSlides;
    track.style.transform = `translateX(-${currentIndex * 100}%)`;
    dots.forEach((dot, idx) => {
      dot.classList.toggle('active', idx === currentIndex);
    });
  }

  function nextSlide() {
    updateSlider(currentIndex + 1);
  }

  function prevSlide() {
    updateSlider(currentIndex - 1);
  }

  function startAutoSlide() {
    stopAutoSlide();
    slideTimer = setInterval(nextSlide, INTERVAL_MS);
  }

  function stopAutoSlide() {
    if (slideTimer) {
      clearInterval(slideTimer);
      slideTimer = null;
    }
  }

  const heroSectionEl = track.closest('.hero-section');
  let controlsHideTimer = null;
  function revealSliderControls() {
    if (!heroSectionEl) return;
    heroSectionEl.classList.add('controls-visible');
    if (controlsHideTimer) clearTimeout(controlsHideTimer);
    controlsHideTimer = setTimeout(() => {
      heroSectionEl.classList.remove('controls-visible');
    }, 3500);
  }
  if (heroSectionEl) {
    heroSectionEl.addEventListener('pointerdown', revealSliderControls);
    heroSectionEl.addEventListener('touchstart', revealSliderControls, { passive: true });
    heroSectionEl.addEventListener('mouseleave', () => {
      heroSectionEl.classList.remove('controls-visible');
      if (controlsHideTimer) {
        clearTimeout(controlsHideTimer);
        controlsHideTimer = null;
      }
      prevBtn?.blur();
      nextBtn?.blur();
    });
  }

  // Sự kiện nút Tiếp / Lùi
  if (nextBtn) {
    nextBtn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      revealSliderControls();
      nextSlide();
      startAutoSlide();
    });
  }

  if (prevBtn) {
    prevBtn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      revealSliderControls();
      prevSlide();
      startAutoSlide();
    });
  }

  // Sự kiện bấm chọn Dot chỉ số
  dots.forEach((dot) => {
    dot.addEventListener('click', (e) => {
      e.stopPropagation();
      const idx = parseInt(dot.getAttribute('data-index'), 10) || 0;
      updateSlider(idx);
      startAutoSlide();
    });
  });

  // Tạm dừng khi di chuột vào banner để người dùng đọc thông tin ưu đãi
  const container = document.querySelector('.hero-slider-container');
  if (container) {
    container.addEventListener('mouseenter', stopAutoSlide);
    container.addEventListener('mouseleave', startAutoSlide);

    // Hỗ trợ vuốt tay chuyển slide trên điện thoại / tablet
    let touchStartX = 0;
    let touchEndX = 0;
    container.addEventListener('touchstart', (e) => {
      touchStartX = e.changedTouches[0].screenX;
      stopAutoSlide();
    }, { passive: true });

    container.addEventListener('touchend', (e) => {
      touchEndX = e.changedTouches[0].screenX;
      if (touchStartX - touchEndX > 45) {
        nextSlide();
      } else if (touchEndX - touchStartX > 45) {
        prevSlide();
      }
      startAutoSlide();
    }, { passive: true });
  }

  // Kích hoạt chạy tự động
  startAutoSlide();
})();

// Điều hướng nút chuyển trái/phải + chấm chỉ báo giống banner cho các carousel trên mobile
(function() {
  document.querySelectorAll('.mob-carousel-nav[data-carousel-target]').forEach((nav) => {
    const track = document.getElementById(nav.getAttribute('data-carousel-target'));
    const prevBtn = nav.querySelector('.mob-carousel-btn[data-dir="-1"]');
    const nextBtn = nav.querySelector('.mob-carousel-btn[data-dir="1"]');
    const dotsWrap = nav.querySelector('.mob-carousel-dots');
    if (!track || !prevBtn || !nextBtn) return;

    const getMetrics = () => {
      const firstCard = track.firstElementChild;
      const cardStep = firstCard ? (firstCard.getBoundingClientRect().width + 11) : Math.max(180, track.clientWidth * 0.78);
      const maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
      const pages = maxScroll > 4 ? Math.max(2, Math.min(6, Math.ceil(maxScroll / cardStep) + 1)) : 1;
      return { cardStep, maxScroll, pages };
    };

    const renderDots = () => {
      if (!dotsWrap) return;
      const { pages, maxScroll } = getMetrics();
      if (dotsWrap.childElementCount !== pages) {
        dotsWrap.innerHTML = '';
        for (let i = 0; i < pages; i++) {
          const dot = document.createElement('button');
          dot.type = 'button';
          dot.className = 'mob-dot' + (i === 0 ? ' active' : '');
          dot.setAttribute('aria-label', 'Trang ' + (i + 1));
          dot.addEventListener('click', () => {
            const cur = getMetrics();
            const targetLeft = cur.pages > 1 ? (cur.maxScroll * i) / (cur.pages - 1) : 0;
            track.scrollTo({ left: targetLeft, behavior: 'smooth' });
          });
          dotsWrap.appendChild(dot);
        }
      }
      const dots = dotsWrap.querySelectorAll('.mob-dot');
      if (dots.length > 0) {
        const ratio = maxScroll > 0 ? Math.min(1, Math.max(0, track.scrollLeft / maxScroll)) : 0;
        const activeIdx = Math.min(dots.length - 1, Math.round(ratio * (dots.length - 1)));
        dots.forEach((d, idx) => d.classList.toggle('active', idx === activeIdx));
      }
    };

    const updateState = () => {
      const { maxScroll } = getMetrics();
      prevBtn.disabled = track.scrollLeft <= 4;
      nextBtn.disabled = track.scrollLeft >= maxScroll - 4;
      renderDots();
    };

    const stepScroll = (dir) => {
      const { cardStep } = getMetrics();
      track.scrollBy({ left: dir * cardStep, behavior: 'smooth' });
    };

    prevBtn.addEventListener('click', () => stepScroll(-1));
    nextBtn.addEventListener('click', () => stepScroll(1));
    track.addEventListener('scroll', updateState, { passive: true });
    window.addEventListener('resize', updateState);
    setTimeout(updateState, 90);
  });

  // Mũi tên trái/phải cho slide Đánh Giá Từ Khách Hàng
  const revTrack = document.getElementById('home-reviews-carousel');
  const revPrev = document.getElementById('reviews-prev-btn');
  const revNext = document.getElementById('reviews-next-btn');
  if (revTrack && revPrev && revNext) {
    const getReviewStep = () => {
      const first = revTrack.firstElementChild;
      if (!first) return Math.max(280, revTrack.clientWidth * 0.8);
      const style = window.getComputedStyle(revTrack);
      const gap = parseFloat(style.columnGap || style.gap || '24') || 24;
      return first.getBoundingClientRect().width + gap;
    };
    const updateRevArrows = () => {
      const maxScroll = Math.max(0, revTrack.scrollWidth - revTrack.clientWidth);
      revPrev.disabled = revTrack.scrollLeft <= 4;
      revNext.disabled = revTrack.scrollLeft >= maxScroll - 4;
    };
    revPrev.addEventListener('click', () => {
      revTrack.scrollBy({ left: -getReviewStep(), behavior: 'smooth' });
    });
    revNext.addEventListener('click', () => {
      revTrack.scrollBy({ left: getReviewStep(), behavior: 'smooth' });
    });
    revTrack.addEventListener('scroll', updateRevArrows, { passive: true });
    window.addEventListener('resize', updateRevArrows);
    setTimeout(updateRevArrows, 120);
  }
})();
</script>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>

