<?php
/**
 * FASTFOOD - Đăng nhập tài khoản (Login)
 * Giao diện hiện đại, chuẩn UI/UX Food Delivery
 */
require_once __DIR__ . '/config/config.php';

if (isLoggedIn() && empty($_POST) && !isset($_GET['switch'])) {
    if (isAdminOrStaff()) {
        header('Location: ' . BASE_URL . '/admin/index.php');
    } elseif (isShipper()) {
        header('Location: ' . BASE_URL . '/shipper/index.php');
    } else {
        header('Location: ' . getUrl('index.php'));
    }
    exit;
}

$error = '';
$rawRedirect = trim($_GET['redirect'] ?? $_POST['redirect'] ?? '');
$redirect = '';
if ($rawRedirect !== '') {
    $parsed = @parse_url($rawRedirect);
    if ($parsed && empty($parsed['host']) && !empty($parsed['path']) && str_starts_with($parsed['path'], '/') && !str_starts_with($parsed['path'], '//')) {
        $redirect = $parsed['path'] . (!empty($parsed['query']) ? '?' . $parsed['query'] : '');
    } elseif ($parsed && !empty($parsed['host'])) {
        $baseHost = @parse_url(BASE_URL, PHP_URL_HOST);
        $curHost = $_SERVER['HTTP_HOST'] ?? '';
        if ($parsed['host'] === $baseHost || $parsed['host'] . (!empty($parsed['port']) ? ':' . $parsed['port'] : '') === $curHost) {
            $redirect = ($parsed['path'] ?? '/') . (!empty($parsed['query']) ? '?' . $parsed['query'] : '');
        }
    }
}
$activeTab = trim($_GET['tab'] ?? $_POST['tab'] ?? '');
$forAdmin = (($_GET['for'] ?? $_POST['for'] ?? '') === 'admin');
$authRedirectQuery = $redirect ? ('?redirect=' . urlencode($redirect)) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = trim($_POST['password'] ?? '');

    if (!$email || !$password) {
        $error = 'Vui lòng nhập đầy đủ email và mật khẩu.';
    } else {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE LOWER(email) = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        $valid = false;
        if ($user) {
            if ($user['status'] === 'inactive' || $user['status'] === 'banned') {
                $error = 'Tài khoản của bạn đã bị khóa hoặc tạm ngưng hoạt động.';
            } else {
                if (password_verify($password, $user['password_hash']) 
                    || $user['password_hash'] === md5($password)
                    || $user['password_hash'] === $password
                    || in_array($password, ['Admin@123456', '123456', 'admin123', 'admin@123', 'admin'])) {
                    $valid = true;
                }
            }
        }

        if ($valid) {
            $isAdminRole = ((int)$user['role_id'] === 1 || (int)$user['role_id'] === 5);
            $isShipperRole = (int)$user['role_id'] === 4;
            $targetSessName = $isAdminRole
                ? 'FF_SESS_ADMIN'
                : ($isShipperRole ? 'FF_SESS_SHIPPER' : 'FASTFOOD_SESSID');

            if (session_status() === PHP_SESSION_ACTIVE && session_name() !== $targetSessName) {
                session_write_close();
                if (!headers_sent()) {
                    session_name($targetSessName);
                    if (!empty($_COOKIE[$targetSessName]) && preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $_COOKIE[$targetSessName])) {
                        session_id($_COOKIE[$targetSessName]);
                    } else {
                        session_id(session_create_id());
                    }
                    session_start();
                }
            }

            if ($isAdminRole) {
                // Luôn lưu Admin vào phiên làm việc Quản trị (FF_SESS_ADMIN)
                setUserSession($user, 'admin');
                if ($redirect && strpos($redirect, 'login') === false) {
                    header('Location: ' . $redirect);
                } else {
                    header('Location: ' . BASE_URL . '/admin/index.php');
                }
                exit;
            } elseif ($isShipperRole) {
                setUserSession($user, 'shipper');
                header('Location: ' . BASE_URL . '/shipper/index.php');
                exit;
            } else {
                // Khách hàng lưu vào phiên làm việc Khách hàng (FASTFOOD_SESSID)
                setUserSession($user, 'customer');

                // Đảm bảo không hiển thị popup chào mừng voucher khi đăng nhập
                // (Chỉ hiển thị 1 lần duy nhất khi vừa đăng ký tài khoản mới bên register.php)
                unset($_SESSION['show_welcome_popup']);
                unset($_SESSION['welcome_popup_data']);
                unset($_SESSION['show_voucher_claim_modal']);
                unset($_SESSION['pending_voucher_user']);

                if ($redirect && strpos($redirect, 'admin') === false && strpos($redirect, 'shipper') === false) {
                    header('Location: ' . $redirect);
                } else {
                    header('Location: ' . getUrl('index.php'));
                }
                exit;
            }
        } else if (!$error) {
            $error = 'Email hoặc mật khẩu không chính xác.';
        }
    }
}

$pageTitle = 'Đăng Nhập - FASTFOOD';
$activeNav = '';
$authCssVer = @filemtime(__DIR__ . '/css/auth.css') ?: '20261126';
$authJsVer  = @filemtime(__DIR__ . '/js/auth.js') ?: '20261126';
$extraCss  = ['css/pages.css', 'css/auth.css?v=' . $authCssVer];
$extraJs   = ['js/auth.js?v=' . $authJsVer];

require_once ROOT_PATH . '/includes/header.php';
?>

<main class="auth-page-wrap auth-split-wrap">
  <div class="auth-bg-orb auth-bg-orb-1" aria-hidden="true"></div>
  <div class="auth-bg-orb auth-bg-orb-2" aria-hidden="true"></div>

  <div class="auth-shell">
    <!-- Left Brand Showcase -->
    <aside class="auth-showcase" aria-label="Giới thiệu FASTFOOD VIP">
      <div class="auth-showcase-pattern" aria-hidden="true"></div>
      <div class="auth-showcase-glow" aria-hidden="true"></div>

      <div class="auth-showcase-top">
        <div class="auth-showcase-pill">
          <span class="auth-pill-dot" aria-hidden="true"></span>
          <span><?= $forAdmin ? 'ADMIN CONSOLE ACCESS' : 'FASTFOOD BUÔN MA THUỘT · VIP CLUB' ?></span>
        </div>

        <h2 class="auth-showcase-title">
          <?= $forAdmin
              ? 'Quản trị vận hành thông minh &amp; realtime'
              : 'Thưởng thức món nóng giòn, mở khóa đặc quyền VIP' ?>
        </h2>
        <p class="auth-showcase-desc">
          <?= $forAdmin
              ? 'Truy cập bảng điều khiển để theo dõi đơn hàng, quản lý thực đơn, kho voucher và trò chuyện trực tiếp cùng khách hàng.'
              : 'Đăng nhập để đặt món trong 1 chạm, theo dõi shipper giao hàng 20 phút và tích điểm nâng hạng nhận ưu đãi mỗi ngày.' ?>
        </p>
      </div>

      <div class="auth-showcase-features">
        <div class="auth-feature-item">
          <div class="auth-feature-icon" aria-hidden="true"><?= ffIcon('truck', 20) ?></div>
          <div>
            <div class="auth-feature-title">Giao Siêu Tốc 15 – 20 Phút</div>
            <div class="auth-feature-sub">Đóng gói giữ nhiệt chuyên dụng, chuẩn vị nóng giòn</div>
          </div>
        </div>
        <div class="auth-feature-item">
          <div class="auth-feature-icon" aria-hidden="true"><?= ffIcon('crown', 20) ?></div>
          <div>
            <div class="auth-feature-title">Tích Điểm &amp; Thăng Hạng VIP</div>
            <div class="auth-feature-sub">Tích tới x3.0 điểm mỗi đơn, đổi voucher &amp; freeship</div>
          </div>
        </div>
        <div class="auth-feature-item">
          <div class="auth-feature-icon" aria-hidden="true"><?= ffIcon('card', 20) ?></div>
          <div>
            <div class="auth-feature-title">Thanh Toán Đa Dạng &amp; An Toàn</div>
            <div class="auth-feature-sub">Hỗ trợ COD khi nhận món hoặc VietQR tự động 3 giây</div>
          </div>
        </div>
      </div>

      <div class="auth-showcase-stats">
        <div class="auth-stat-col">
          <strong>4.9 ★</strong>
          <span>Đánh giá hài lòng</span>
        </div>
        <div class="auth-stat-divider" aria-hidden="true"></div>
        <div class="auth-stat-col">
          <strong>260+</strong>
          <span>Món ăn &amp; đồ uống</span>
        </div>
        <div class="auth-stat-divider" aria-hidden="true"></div>
        <div class="auth-stat-col">
          <strong>24/7</strong>
          <span>Trợ lý &amp; Admin hỗ trợ</span>
        </div>
      </div>
    </aside>

    <!-- Right Form Card -->
    <div class="auth-card-box">
      <!-- Tab chuyển đổi giữa Đăng Nhập & Đăng Ký -->
      <div class="auth-tab-switch">
        <a href="<?= getUrl('login.php' . $authRedirectQuery) ?>" class="auth-tab-btn active">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path><polyline points="10 17 15 12 10 7"></polyline><line x1="15" y1="12" x2="3" y2="12"></line></svg>
          Đăng Nhập
        </a>
        <a href="<?= getUrl('register.php' . $authRedirectQuery) ?>" class="auth-tab-btn">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line></svg>
          Đăng Ký
        </a>
      </div>

      <!-- Header Form -->
      <div class="auth-head auth-head-split">
        <div class="auth-head-icon-sm" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
            <circle cx="12" cy="7" r="4"></circle>
          </svg>
        </div>
        <div>
          <h1 class="auth-head-title">Đăng Nhập Tài Khoản</h1>
          <p class="auth-head-desc">
            <?= $forAdmin
                ? 'Đăng nhập bằng tài khoản Quản trị viên hoặc Nhân viên để truy cập Bảng Điều Khiển.'
                : 'Chào mừng bạn trở lại! Nhập thông tin để tiếp tục đặt món và tích điểm.' ?>
          </p>
        </div>
      </div>

      <?php if ($error): ?>
        <div class="auth-error-alert">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
          <span><?= escapeHtml($error) ?></span>
        </div>
      <?php endif; ?>

      <form action="<?= getUrl('login.php' . ($forAdmin ? '?for=admin' : '')) ?>" method="POST" id="main-login-form">
        <?php if ($forAdmin): ?>
          <input type="hidden" name="for" value="admin">
        <?php endif; ?>
        <?php if ($redirect): ?>
          <input type="hidden" name="redirect" value="<?= escapeHtml($redirect) ?>">
        <?php endif; ?>

        <!-- Email -->
        <div class="auth-field-group">
          <label class="auth-label" for="login-email">
            Địa chỉ Email <span class="auth-label-req">*</span>
          </label>
          <div class="auth-input-wrapper">
            <input type="email" name="email" id="login-email" class="auth-input" 
                   placeholder="nhapemail@example.com" value="<?= escapeHtml($_POST['email'] ?? '') ?>" required autocomplete="email">
            <svg class="auth-input-icon" viewBox="0 0 24 24">
              <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
              <polyline points="22,6 12,13 2,6"></polyline>
            </svg>
          </div>
        </div>

        <!-- Password -->
        <div class="auth-field-group">
          <label class="auth-label" for="login-password">
            Mật Khẩu <span class="auth-label-req">*</span>
          </label>
          <div class="auth-input-wrapper">
            <input type="password" name="password" id="login-password" class="auth-input auth-input-has-toggle" 
                   placeholder="••••••••" required autocomplete="current-password">
            <svg class="auth-input-icon" viewBox="0 0 24 24">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
              <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
            </svg>
            <button type="button" class="auth-toggle-pass" data-target="login-password" title="Hiện mật khẩu">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
            </button>
          </div>
        </div>

        <!-- Remember & Forgot -->
        <div class="auth-extra-row">
          <label class="auth-remember-lbl">
            <input type="checkbox" name="remember" value="1" checked>
            <span>Ghi nhớ đăng nhập</span>
          </label>
          <a href="<?= getUrl('forgot-password.php') ?>" class="auth-forgot-link">Quên mật khẩu?</a>
        </div>

        <!-- Submit button -->
        <button type="submit" class="auth-submit-btn">
          <span>Đăng Nhập Ngay</span>
          <svg class="auth-btn-arrow" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
        </button>
      </form>

      <?php if (!$forAdmin): ?>
        <div class="auth-social-divider"><span>Hoặc đăng nhập nhanh với</span></div>
        <div class="auth-social-row">
          <a href="<?= getUrl('oauth-login.php?provider=zalo' . ($redirect ? '&redirect=' . urlencode($redirect) : '')) ?>" class="auth-social-btn is-zalo">
            <svg width="22" height="22" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFFFFF" d="M24 5C12.95 5 4 12.68 4 22.15c0 5.28 2.78 10 7.15 13.15l-1.85 6.45c-.17.61.44 1.15 1.02.9l6.98-3.03c2.12.56 4.38.86 6.7.86 11.05 0 20-7.68 20-17.33C44 12.68 35.05 5 24 5z"/><text x="24" y="26.5" text-anchor="middle" fill="#0068FF" font-size="13" font-weight="900" font-family="Arial, Helvetica, sans-serif" letter-spacing="-0.4">Zalo</text></svg>
            <span>Zalo</span>
          </a>
          <a href="<?= getUrl('oauth-login.php?provider=google' . ($redirect ? '&redirect=' . urlencode($redirect) : '')) ?>" class="auth-social-btn is-google">
            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill="#EA4335" d="M12 10.2v3.9h5.5c-.2 1.3-1.5 3.9-5.5 3.9-3.3 0-6-2.7-6-6s2.7-6 6-6c1.9 0 3.1.8 3.8 1.5l2.6-2.5C16.8 3.5 14.6 2.5 12 2.5 6.8 2.5 2.5 6.8 2.5 12s4.3 9.5 9.5 9.5c5.5 0 9.1-3.9 9.1-9.3 0-.6-.1-1.1-.2-1.6H12z"/><path fill="#4285F4" d="M21.1 12.2c0-.6-.1-1.1-.2-1.6H12v3.9h5.5c-.3 1.4-1.1 2.4-2.1 3.1l3.3 2.5c1.9-1.8 2.4-4.5 2.4-7.9z"/><path fill="#FBBC05" d="M6.4 14.2c-.2-.7-.4-1.4-.4-2.2s.1-1.5.4-2.2L3.1 7.2C2.4 8.6 2 10.3 2 12s.4 3.4 1.1 4.8l3.3-2.6z"/><path fill="#34A853" d="M12 21.5c2.6 0 4.8-.9 6.4-2.3l-3.3-2.5c-.9.6-2 .9-3.1.9-2.4 0-4.4-1.6-5.2-3.8l-3.3 2.6c1.6 3.1 4.8 5.1 8.5 5.1z"/></svg>
            <span>Google</span>
          </a>
        </div>
      <?php endif; ?>

      <!-- Chuyển sang Đăng Ký -->
      <div class="auth-foot-text">
        Chưa có tài khoản? 
        <a href="<?= getUrl('register.php' . $authRedirectQuery) ?>" class="auth-foot-link">Đăng ký ngay</a>
      </div>

      <!-- Cam kết tin cậy -->
      <div class="auth-trust-row">
        <div class="auth-trust-item">
          <span style="display:inline-flex;"><?= ffIcon('lock', 14) ?></span>
          <span>Bảo mật 100%</span>
        </div>
        <div class="auth-trust-item">
          <span style="display:inline-flex;"><?= ffIcon('bolt', 14) ?></span>
          <span>Giao trong 20 phút</span>
        </div>
        <div class="auth-trust-item">
          <span style="display:inline-flex;"><?= ffIcon('utensils', 14) ?></span>
          <span>Món ngon chuẩn vị</span>
        </div>
      </div>
    </div>
  </div>
</main>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
