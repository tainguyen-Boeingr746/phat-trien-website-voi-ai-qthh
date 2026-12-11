<?php
/**
 * FASTFOOD - Universal Header Template
 */
require_once dirname(__DIR__) . '/config/config.php';

$pageTitle = $pageTitle ?? 'FASTFOOD - Đặt Đồ Ăn Trực Tuyến Nhanh Chóng & Chuẩn Vị';
$activeNav = $activeNav ?? 'home';
$currentUser = currentUser();
$isManager = isAdminOrStaff();

// Đếm số lượng món trong giỏ hàng (Session - chỉ khi đã đăng nhập)
$cartCount = 0;
if ($currentUser && !empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cartCount += (int)($item['qty'] ?? 1);
    }
}
$favCount = 0;
if ($currentUser && !empty($currentUser['id'])) {
    try {
        $hdrDb = getDB();
        ensureUserFavoritesSchema($hdrDb);
        $ufStmt = $hdrDb->prepare("SELECT product_id FROM user_favorites WHERE user_id = ? ORDER BY created_at DESC, id DESC");
        $ufStmt->execute([(int)$currentUser['id']]);
        $dbFavIds = array_values(array_unique(array_filter(array_map('intval', $ufStmt->fetchAll(PDO::FETCH_COLUMN)))));
        $_SESSION['user_favorites'] = $dbFavIds;
        $favCount = count($dbFavIds);
    } catch (Throwable $e) {
        if (!empty($_SESSION['user_favorites']) && is_array($_SESSION['user_favorites'])) {
            $favCount = count($_SESSION['user_favorites']);
        }
    }
} else {
    $_SESSION['user_favorites'] = [];
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= escapeHtml($pageTitle) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= getAssetUrl('assets/images/logo.svg') ?>">

  <!-- Google Fonts - Chuẩn tiếng Việt không lỗi phông -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

  <!-- CSS Design System -->
  <link rel="stylesheet" href="<?= getAssetUrl('css/variables.css') ?>">
  <link rel="stylesheet" href="<?= getAssetUrl('css/reset.css') ?>">
  <link rel="stylesheet" href="<?= getAssetUrl('css/base.css') ?>?v=<?= @filemtime(__DIR__ . '/../css/base.css') ?: '20261128' ?>">
  <link rel="stylesheet" href="<?= getAssetUrl('css/components.css') ?>?v=<?= @filemtime(__DIR__ . '/../css/components.css') ?: '20261128' ?>">
  <link rel="stylesheet" href="<?= getAssetUrl('css/chatbot.css') ?>?v=<?= @filemtime(__DIR__ . '/../css/chatbot.css') ?: '20261128' ?>">
  <?php if (!empty($extraCss)): ?>
    <?php foreach ((array)$extraCss as $css): ?>
      <?php
        $cssClean = strtok($css, '?');
        $cssHref = getAssetUrl($css);
        if (strpos($css, '?') === false) {
            $cssHref .= '?v=' . (@filemtime(__DIR__ . '/../' . ltrim($cssClean, '/')) ?: '20261128');
        }
      ?>
      <link rel="stylesheet" href="<?= $cssHref ?>">
    <?php endforeach; ?>
  <?php endif; ?>
  <!-- Responsive overrides loaded LAST so page stylesheets never override mobile/tablet breakpoints -->
  <link rel="stylesheet" href="<?= getAssetUrl('css/responsive.css') ?>?v=<?= @filemtime(__DIR__ . '/../css/responsive.css') ?: '20261128' ?>">
</head>
<body>

  <?php
  $isAuthScreen = !empty($hideHeader);
  ?>

  <?php if (!$isAuthScreen): ?>
  <!-- Universal Header -->
  <header class="site-header" id="site-header">
    <div class="container navbar">
      <!-- Brand Logo -->
      <a href="<?= getUrl('index.php') ?>" class="brand-logo">
        <img src="<?= getAssetUrl('assets/images/logo.svg') ?>?v=<?= @filemtime(__DIR__ . '/../assets/images/logo.svg') ?: '20261205' ?>" alt="FASTFOOD Buôn Ma Thuột" class="brand-logo-img">
      </a>

      <!-- Header Search Bar -->
      <form action="<?= getUrl('foods.php') ?>" method="GET" class="header-search-wrap ff-search-suggest-host" autocomplete="off">
        <svg class="header-search-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#888888" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="11" cy="11" r="8"></circle>
          <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
        </svg>
        <input type="text" name="search" id="header-search-input" class="header-search-input" 
               placeholder="Tìm món ăn, trà sữa, pizza..." value="<?= escapeHtml($_GET['search'] ?? '') ?>" autocomplete="off">
      </form>

      <!-- Navigation Menu Links -->
      <nav class="nav-menu" id="main-nav-menu" aria-label="Điều hướng chính">
        <div class="mobile-drawer-extras">
          <form action="<?= getUrl('foods.php') ?>" method="GET" class="mobile-nav-search ff-search-suggest-host" autocomplete="off">
            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="#64748b" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="11" cy="11" r="8"></circle>
              <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <input type="text" name="search" placeholder="Tìm món ăn, trà sữa, pizza..." value="<?= escapeHtml($_GET['search'] ?? '') ?>" aria-label="Tìm món ăn trên di động" autocomplete="off">
            <button type="submit">Tìm</button>
          </form>
        </div>
        <a href="<?= getUrl('index.php') ?>" class="nav-link <?= $activeNav === 'home' ? 'active' : '' ?>">Trang Chủ</a>
        <a href="<?= getUrl('foods.php') ?>" class="nav-link <?= $activeNav === 'foods' ? 'active' : '' ?>">Món Ăn</a>
        <a href="<?= getUrl('vouchers.php') ?>" class="nav-link <?= $activeNav === 'vouchers' ? 'active' : '' ?>">Khuyến Mãi</a>
        <a href="<?= getUrl('order-history.php') ?>" class="nav-link <?= $activeNav === 'orders' ? 'active' : '' ?>">Đơn Hàng</a>
        <?php if (!$currentUser): ?>
          <div class="mobile-drawer-extras mobile-drawer-auth">
            <a href="<?= getUrl('login.php') ?>" class="btn btn-outline btn-sm">Đăng Nhập</a>
            <a href="<?= getUrl('register.php') ?>" class="btn btn-primary btn-sm">Đăng Ký</a>
          </div>
        <?php endif; ?>
      </nav>

      <!-- Right Actions Controls -->
      <div class="header-actions">
        <?php if (!$isManager): ?>
          <?php if ($currentUser): ?>
            <!-- Thông báo bên User (Cập nhật Admin, Voucher mới, Chat Admin, Quà Sinh Nhật) -->
            <div class="user-notif-wrap" id="user-notif-wrap">
              <button type="button" class="notif-nav-btn" id="user-notif-trigger" aria-expanded="false" aria-haspopup="true" title="Thông báo của bạn" aria-label="Thông báo của bạn">
                <?= ffIcon('bell', 20, 'header-action-svg') ?>
                <span id="nav-notif-badge" class="cart-counter" style="display:none;">0</span>
              </button>

              <div class="user-notif-dropdown" id="user-notif-dropdown" role="dialog" aria-label="Danh sách thông báo">
                <div class="notif-dd-header">
                  <div class="notif-dd-title-wrap">
                    <span class="notif-dd-head-icon" aria-hidden="true"><?= ffIcon('bell', 15) ?></span>
                    <strong>Thông báo</strong>
                    <span class="notif-unread-pill" id="notif-unread-pill" style="display:none;">0 mới</span>
                  </div>
                  <div class="notif-dd-head-actions">
                    <button type="button" class="notif-mark-all-btn" id="notif-mark-all-btn">Đọc tất cả</button>
                    <button type="button" class="notif-mobile-close-btn" id="notif-mobile-close-btn" aria-label="Đóng thông báo">✕</button>
                  </div>
                </div>

                <div class="notif-filter-row" id="notif-filter-row">
                  <button type="button" class="notif-filter-btn active" data-filter="all">Tất cả</button>
                  <button type="button" class="notif-filter-btn" data-filter="voucher">Voucher &amp; Quà</button>
                  <button type="button" class="notif-filter-btn" data-filter="admin">Từ Admin</button>
                  <button type="button" class="notif-filter-btn" data-filter="chat">Tin nhắn</button>
                </div>

                <div class="notif-list" id="user-notif-list">
                  <div class="notif-empty-state">
                    <div class="notif-empty-icon"><?= ffIcon('bell', 22) ?></div>
                    <p>Đang tải thông báo...</p>
                  </div>
                </div>

                <div class="notif-dd-footer">
                  <a href="<?= getUrl('vouchers.php#tab-wallet') ?>">
                    <?= ffIcon('ticket', 14) ?>
                    <span>Ví Voucher</span>
                  </a>
                  <a href="<?= getUrl('order-history.php') ?>">
                    <?= ffIcon('bag', 14) ?>
                    <span>Đơn hàng</span>
                  </a>
                  <a href="#" id="notif-open-chat-link">
                    <?= ffIcon('message', 14) ?>
                    <span>Chat Admin</span>
                  </a>
                </div>
              </div>
            </div>
          <?php else: ?>
            <!-- Cart Link cho khách chưa đăng nhập -> yêu cầu đăng nhập/đăng ký để mua hàng -->
            <?php $cartRedirectPath = parse_url(getUrl('cart.php'), PHP_URL_PATH) ?: '/cart.php'; ?>
            <a href="<?= getUrl('login.php?redirect=' . urlencode($cartRedirectPath)) ?>" class="cart-btn-link" title="Đăng nhập để xem giỏ hàng &amp; mua hàng" aria-label="Đăng nhập để xem giỏ hàng">
              <svg class="header-action-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="9" cy="21" r="1"/>
                <circle cx="20" cy="21" r="1"/>
                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
              </svg>
              <span id="nav-cart-badge" class="cart-counter" style="display:none;">0</span>
            </a>
          <?php endif; ?>

          <!-- Favorite Link -->
          <a href="<?= getUrl('favorites.php') ?>" class="favorite-nav-btn<?= $favCount > 0 ? ' is-liked' : '' ?>" title="Yêu thích của bạn" aria-label="Yêu thích của bạn">
            <svg class="header-action-svg nav-heart-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
            </svg>
            <span id="nav-favorite-badge" class="cart-counter" style="<?= $favCount > 0 ? '' : 'display:none;' ?>"><?= $favCount ?></span>
          </a>
        <?php endif; ?>

        <!-- User Session / Login -->
        <?php if ($currentUser): ?>
          <div class="user-dropdown-wrap" id="user-dropdown-wrap">
            <button type="button" class="user-menu-pill" id="user-menu-trigger" aria-expanded="false" aria-haspopup="true" onclick="toggleUserDropdown(event)" title="Tài khoản: <?= escapeHtml($currentUser['full_name']) ?>">
              <img src="<?= escapeHtml(getAvatarUrl($currentUser['avatar_url'] ?? $currentUser['avatar'] ?? '', 'https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?w=100&auto=format&fit=crop&q=80')) ?>" alt="Avatar" class="user-avatar-mini" style="object-fit:cover;">
              <span class="user-pill-name"><?= escapeHtml(explode(' ', $currentUser['full_name'])[count(explode(' ', $currentUser['full_name'])) - 1] ?? 'Tài Khoản') ?></span>
              <?php if (!$isManager): ?>
                <span id="user-pill-cart-badge" class="user-pill-cart-badge" style="<?= $cartCount > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $cartCount ?></span>
              <?php endif; ?>
              <svg class="dropdown-arrow-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </button>

            <div class="user-dropdown-menu" id="user-dropdown-menu">
              <!-- Header info in dropdown -->
              <div class="user-dropdown-header">
                <img src="<?= escapeHtml(getAvatarUrl($currentUser['avatar_url'] ?? $currentUser['avatar'] ?? '', 'https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?w=100&auto=format&fit=crop&q=80')) ?>" alt="Avatar" class="user-dropdown-avatar">
                <div class="user-dropdown-info">
                  <strong class="user-dropdown-name"><?= escapeHtml($currentUser['full_name']) ?></strong>
                  <span class="user-dropdown-email"><?= escapeHtml($currentUser['email']) ?></span>
                  <span class="user-dropdown-role-badge <?= $isManager ? 'role-badge-admin' : 'role-badge-user' ?>">
                    <?= $isManager
                        ? (isAdmin() ? ffIcon('star', 13) . ' Quản Trị Viên' : ffIcon('shield', 13) . ' Quản Lý Hệ Thống')
                        : ffIcon('user', 13) . ' Khách Hàng' ?>
                  </span>
                </div>
              </div>

              <div class="user-dropdown-divider"></div>

              <ul class="user-dropdown-list">
                <?php if ($isManager): ?>
                  <!-- Dành cho Admin / Quản trị viên -->
                  <li>
                    <a href="<?= getUrl('admin/index.php') ?>" class="user-dropdown-item item-highlight">
                      <div class="dropdown-item-text">
                        <strong>Dashboard</strong>
                        <small>Bảng điều khiển &amp; doanh số</small>
                      </div>
                    </a>
                  </li>
                <?php else: ?>
                  <!-- Dành cho Người dùng / Khách hàng (Nhóm: Hồ sơ & Thành viên -> Ưu đãi -> Mua sắm) -->
                  <li>
                    <a href="<?= getUrl('profile.php') ?>" class="user-dropdown-item">
                      <div class="dropdown-item-text">
                        <strong>Hồ sơ tài khoản</strong>
                        <small>Thông tin cá nhân &amp; hạng thành viên</small>
                      </div>
                    </a>
                  </li>
                  <li>
                    <a href="<?= getUrl('rewards.php?tab=tiers') ?>" class="user-dropdown-item">
                      <div class="dropdown-item-text">
                        <strong>Đặc Quyền Cấp Bậc</strong>
                        <small>Quyền lợi các hạng thành viên</small>
                      </div>
                    </a>
                  </li>
                  <li>
                    <a href="<?= getUrl('rewards.php?tab=history') ?>" class="user-dropdown-item">
                      <div class="dropdown-item-text">
                        <strong>Lịch Sử Điểm Thưởng</strong>
                        <small>Biến động tích lũy &amp; đổi điểm</small>
                      </div>
                    </a>
                  </li>
                  <li class="user-dropdown-group-divider" role="separator"></li>
                  <li>
                    <a href="<?= getUrl('vouchers.php#tab-wallet') ?>" class="user-dropdown-item">
                      <div class="dropdown-item-text">
                        <strong>Ví Voucher</strong>
                        <small>Săn voucher &amp; ví ưu đãi shop</small>
                      </div>
                    </a>
                  </li>
                  <li>
                    <a href="<?= getUrl('rewards.php?tab=vouchers') ?>" class="user-dropdown-item">
                      <div class="dropdown-item-text">
                        <strong>Đổi Thưởng &amp; Kho Voucher</strong>
                        <small>Đổi điểm thưởng &amp; kho ưu đãi</small>
                      </div>
                    </a>
                  </li>
                  <li class="user-dropdown-group-divider" role="separator"></li>
                  <li>
                    <a href="<?= getUrl('cart.php') ?>" class="user-dropdown-item">
                      <div class="dropdown-item-text">
                        <strong>Giỏ hàng</strong>
                        <small>Xem món đã chọn &amp; thanh toán</small>
                      </div>
                      <span id="nav-cart-badge" class="dropdown-item-badge" style="<?= $cartCount > 0 ? 'display:flex;' : 'display:none;' ?>"><?= $cartCount ?></span>
                    </a>
                  </li>
                  <li>
                    <a href="<?= getUrl('order-history.php') ?>" class="user-dropdown-item">
                      <div class="dropdown-item-text">
                        <strong>Lịch sử đơn hàng</strong>
                        <small>Theo dõi tình trạng đơn đặt món</small>
                      </div>
                    </a>
                  </li>
                  <li>
                    <a href="<?= getUrl('favorites.php') ?>" class="user-dropdown-item">
                      <div class="dropdown-item-text">
                        <strong>Món ăn yêu thích</strong>
                        <small>Danh sách các món đã lưu</small>
                      </div>
                    </a>
                  </li>
                <?php endif; ?>
              </ul>

              <div class="user-dropdown-divider"></div>

              <div class="user-dropdown-footer">
                <a href="<?= getUrl('logout.php') ?>" class="user-dropdown-logout-btn">
                  <strong>Đăng Xuất</strong>
                </a>
              </div>
            </div>
          </div>
        <?php else: ?>
          <a href="<?= getUrl('login.php') ?>" class="btn btn-outline btn-sm">Đăng Nhập</a>
          <a href="<?= getUrl('register.php') ?>" class="btn btn-primary btn-sm">Đăng Ký</a>
        <?php endif; ?>

        <!-- Mobile Hamburger Toggle -->
        <button type="button" class="mobile-nav-toggle" id="mobile-menu-btn" aria-expanded="false" aria-controls="main-nav-menu" aria-label="Mở menu điều hướng" onclick="UIComponents.toggleMobileMenu()">
          <span class="hamburger-box" aria-hidden="true">
            <span class="hamburger-line"></span>
            <span class="hamburger-line"></span>
            <span class="hamburger-line"></span>
          </span>
        </button>
      </div>
    </div>
  </header>
  <?php endif; ?>
  <script>
    window.BASE_URL = <?= json_encode(BASE_URL) ?>;
    window.FF_SVG_PATHS = <?= ffSvgPathsJson() ?>;
    window.ffIcon = function(name, size = 18, cls = '') {
      const body = (window.FF_SVG_PATHS && window.FF_SVG_PATHS[name]) || (window.FF_SVG_PATHS && window.FF_SVG_PATHS.sparkles) || '';
      const s = Math.max(10, Number(size) || 18);
      const clsAttr = cls ? ` class="${String(cls).replace(/"/g, '&quot;')}"` : '';
      return `<svg${clsAttr} width="${s}" height="${s}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:inline-block;vertical-align:middle;flex-shrink:0;">${body}</svg>`;
    };
    window.getApiUrl = function(path) {
      const base = (window.BASE_URL || '').replace(/\/+$/, '');
      const clean = String(path || '').replace(/^\/+/, '');
      return base ? `${base}/${clean}` : `/${clean}`;
    };
    window.FASTFOOD_INITIAL_FAVORITES = <?= json_encode($_SESSION['user_favorites'] ?? []) ?>;
    window.FASTFOOD_INITIAL_CART_COUNT = <?= (int)$cartCount ?>;

    // Phân lập giỏ hàng theo tài khoản người dùng
    if (typeof sessionStorage !== 'undefined') {
      const curUser = <?= json_encode($currentUser ? (int)$currentUser['id'] : 0) ?>;
      const lastUser = sessionStorage.getItem('fastfood_cart_user');
      if (lastUser !== null && String(lastUser) !== String(curUser)) {
        sessionStorage.removeItem('fastfood_cart');
      }
      sessionStorage.setItem('fastfood_cart_user', String(curUser));
    }
    // Dọn dẹp key cũ không phân quyền
    if (typeof localStorage !== 'undefined') {
      localStorage.removeItem('fastfood_user_favorites');
    }

    window.FASTFOOD_USER = <?= json_encode($currentUser ? [
        'id'         => (int)$currentUser['id'],
        'isLoggedIn' => true,
        'full_name'  => $currentUser['full_name'],
        'name'      => $currentUser['full_name'],
        'email'     => $currentUser['email'] ?? '',
        'phone'     => $currentUser['phone'] ?? '',
        'role'      => $currentUser['role'] ?? 'customer',
        'role_id'   => (int)($currentUser['role_id'] ?? 4),
        'avatar'    => $currentUser['avatar_url'] ?? ''
    ] : null, JSON_UNESCAPED_UNICODE) ?>;

    function toggleUserDropdown(e) {
      if (e) {
        e.preventDefault();
        e.stopPropagation();
      }
      const wrap = document.getElementById('user-dropdown-wrap');
      if (!wrap) return;
      const isOpen = wrap.classList.toggle('open');
      const trigger = document.getElementById('user-menu-trigger');
      if (trigger) trigger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      if (isOpen && window.FASTFOOD_NOTIF && typeof window.FASTFOOD_NOTIF.close === 'function') {
        window.FASTFOOD_NOTIF.close();
      }
    }

    document.addEventListener('click', function(e) {
      const wrap = document.getElementById('user-dropdown-wrap');
      if (!wrap) return;
      const menu = document.getElementById('user-dropdown-menu');
      if (menu && menu.contains(e.target) && !e.target.closest('a')) {
        return;
      }
      if (!wrap.contains(e.target) || e.target.closest('a')) {
        wrap.classList.remove('open');
        const trigger = document.getElementById('user-menu-trigger');
        if (trigger) trigger.setAttribute('aria-expanded', 'false');
      }
    });

    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') {
        const wrap = document.getElementById('user-dropdown-wrap');
        if (wrap) {
          wrap.classList.remove('open');
          const trigger = document.getElementById('user-menu-trigger');
          if (trigger) trigger.setAttribute('aria-expanded', 'false');
        }
      }
    });
  </script>

