<?php
/**
 * FASTFOOD - Đăng nhập nhanh bằng Google & Facebook (OAuth 2.0 + Local Dev Fallback)
 */
require_once __DIR__ . '/config/config.php';

/**
 * Chuẩn hóa URL chuyển hướng nội bộ an toàn sau khi đăng nhập.
 */
function sanitizeOAuthRedirect(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    $parsed = @parse_url($raw);
    if ($parsed && empty($parsed['host']) && !empty($parsed['path']) && str_starts_with($parsed['path'], '/') && !str_starts_with($parsed['path'], '//')) {
        return $parsed['path'] . (!empty($parsed['query']) ? '?' . $parsed['query'] : '');
    }
    if ($parsed && !empty($parsed['host'])) {
        $baseHost = @parse_url(BASE_URL, PHP_URL_HOST);
        $curHost  = $_SERVER['HTTP_HOST'] ?? '';
        $targetHost = $parsed['host'] . (!empty($parsed['port']) ? ':' . $parsed['port'] : '');
        if ($parsed['host'] === $baseHost || $targetHost === $curHost) {
            return ($parsed['path'] ?? '/') . (!empty($parsed['query']) ? '?' . $parsed['query'] : '');
        }
    }
    return '';
}

/**
 * Tạo request HTTP GET/POST bằng cURL cho OAuth 2.0 callback.
 */
function oauthHttpRequest(string $url, array $postFields = [], array $headers = []): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'data' => null, 'error' => 'Máy chủ chưa bật extension php_curl.'];
    }
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => $headers,
    ];
    if (!empty($postFields)) {
        $opts[CURLOPT_POST]       = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($postFields);
    }
    curl_setopt_array($ch, $opts);
    $raw  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $code >= 400) {
        return ['ok' => false, 'data' => null, 'error' => $err ?: ('HTTP ' . $code)];
    }
    $decoded = json_decode($raw, true);
    return ['ok' => is_array($decoded), 'data' => $decoded, 'error' => ''];
}

/**
 * Đảm bảo bảng users có đủ 2 cột oauth_provider và oauth_id (tự động migrate nếu DB cũ chưa có).
 */
function ensureOAuthUserColumns(PDO $db): bool
{
    static $checked = null;
    if ($checked !== null) {
        return $checked;
    }
    try {
        $cols = $db->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
        $hasProvider = in_array('oauth_provider', $cols, true);
        $hasOAuthId  = in_array('oauth_id', $cols, true);
        if (!$hasProvider) {
            $db->exec("ALTER TABLE users ADD COLUMN oauth_provider VARCHAR(30) NULL DEFAULT NULL AFTER status");
        }
        if (!$hasOAuthId) {
            $db->exec("ALTER TABLE users ADD COLUMN oauth_id VARCHAR(191) NULL DEFAULT NULL AFTER oauth_provider");
        }
        $checked = true;
    } catch (Throwable $e) {
        $checked = false;
    }
    return $checked;
}

/**
 * Tìm hoặc tạo tài khoản khách hàng (role_id = 2) từ thông tin Google/Facebook và thiết lập session.
 */
function completeSocialCustomerLogin(
    PDO $db,
    string $provider,
    string $oauthId,
    string $email,
    string $fullName,
    string $avatarUrl = '',
    string $redirect = ''
): array {
    $email    = strtolower(trim($email));
    $fullName = trim($fullName) ?: 'Khách hàng ' . ucfirst($provider);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Email từ ' . ucfirst($provider) . ' không hợp lệ.'];
    }

    $hasOAuthCols = ensureOAuthUserColumns($db);
    $user = false;
    if ($hasOAuthCols) {
        $stmt = $db->prepare("SELECT * FROM users WHERE oauth_provider = ? AND oauth_id = ? LIMIT 1");
        $stmt->execute([$provider, $oauthId]);
        $user = $stmt->fetch();
    }

    if (!$user) {
        $stmt = $db->prepare("SELECT * FROM users WHERE LOWER(email) = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
    }

    $isNewUser = false;
    if ($user) {
        if ((int)$user['role_id'] !== 2) {
            return ['ok' => false, 'error' => 'Email này thuộc tài khoản quản trị/shipper, vui lòng đăng nhập bằng mật khẩu.'];
        }
        if (($user['status'] ?? 'active') !== 'active') {
            return ['ok' => false, 'error' => 'Tài khoản của bạn đã bị khóa hoặc tạm ngưng hoạt động.'];
        }
        $nextAvatar = !empty($user['avatar_url']) ? $user['avatar_url'] : $avatarUrl;
        if ($hasOAuthCols) {
            $upd = $db->prepare("UPDATE users SET oauth_provider = ?, oauth_id = ?, avatar_url = ? WHERE id = ?");
            $upd->execute([$provider, $oauthId, $nextAvatar, (int)$user['id']]);
            $user['oauth_provider'] = $provider;
            $user['oauth_id']       = $oauthId;
        } else {
            $upd = $db->prepare("UPDATE users SET avatar_url = ? WHERE id = ?");
            $upd->execute([$nextAvatar, (int)$user['id']]);
        }
        $user['avatar_url'] = $nextAvatar;
    } else {
        $isNewUser = true;
        $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
        if ($hasOAuthCols) {
            $ins = $db->prepare("INSERT INTO users (role_id, full_name, email, password_hash, avatar_url, status, oauth_provider, oauth_id, created_at)
                                 VALUES (2, ?, ?, ?, ?, 'active', ?, ?, NOW())");
            $ins->execute([$fullName, $email, $hash, $avatarUrl ?: null, $provider, $oauthId]);
        } else {
            $ins = $db->prepare("INSERT INTO users (role_id, full_name, email, password_hash, avatar_url, status, created_at)
                                 VALUES (2, ?, ?, ?, ?, 'active', NOW())");
            $ins->execute([$fullName, $email, $hash, $avatarUrl ?: null]);
        }
        $newId = (int)$db->lastInsertId();
        $user = $db->query("SELECT * FROM users WHERE id = " . $newId . " LIMIT 1")->fetch();
    }

    if (session_status() === PHP_SESSION_ACTIVE && session_name() !== 'FASTFOOD_SESSID') {
        session_write_close();
        if (!headers_sent()) {
            session_name('FASTFOOD_SESSID');
            if (!empty($_COOKIE['FASTFOOD_SESSID']) && preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $_COOKIE['FASTFOOD_SESSID'])) {
                session_id($_COOKIE['FASTFOOD_SESSID']);
            } else {
                session_id(session_create_id());
            }
            session_start();
        }
    }

    setUserSession($user, 'customer');
    unset($_SESSION['show_welcome_popup'], $_SESSION['welcome_popup_data'], $_SESSION['show_voucher_claim_modal'], $_SESSION['pending_voucher_user']);

    if ($isNewUser) {
        $_SESSION['new_user_broadcast'] = [
            'id'     => (string)$user['id'],
            'name'   => $user['full_name'],
            'email'  => $user['email'],
            'phone'  => $user['phone'] ?: 'Chưa cập nhật',
            'role'   => 'Khách hàng',
            'roleId' => 2,
            'status' => 'Đang hoạt động',
        ];
    }

    $target = ($redirect && strpos($redirect, 'admin') === false && strpos($redirect, 'shipper') === false)
        ? $redirect
        : getUrl('index.php');

    return ['ok' => true, 'redirect' => $target];
}

$provider = strtolower(trim($_GET['provider'] ?? $_POST['provider'] ?? ''));
if (!in_array($provider, ['google', 'facebook'], true)) {
    header('Location: ' . getUrl('login.php'));
    exit;
}

$redirect = sanitizeOAuthRedirect($_GET['redirect'] ?? $_POST['redirect'] ?? ($_SESSION['oauth_redirect'] ?? ''));
if ($redirect !== '') {
    $_SESSION['oauth_redirect'] = $redirect;
}

$callbackUrl = BASE_URL . '/oauth-login.php?provider=' . urlencode($provider);
$googleId     = trim((string)(getenv('GOOGLE_CLIENT_ID') ?: ''));
$googleSecret = trim((string)(getenv('GOOGLE_CLIENT_SECRET') ?: ''));
$fbId         = trim((string)(getenv('FACEBOOK_APP_ID') ?: ''));
$fbSecret     = trim((string)(getenv('FACEBOOK_APP_SECRET') ?: ''));

$hasRealOAuth = ($provider === 'google' && $googleId !== '' && $googleSecret !== '')
    || ($provider === 'facebook' && $fbId !== '' && $fbSecret !== '');

$error = '';
$db    = getDB();

// Luồng OAuth 2.0 thật khi đã cấu hình Client ID / Secret trong .env
if ($hasRealOAuth) {
    if (!empty($_GET['error'])) {
        $error = 'Bạn đã hủy đăng nhập bằng ' . ($provider === 'google' ? 'Google' : 'Facebook') . '.';
    } elseif (!empty($_GET['code'])) {
        $state = (string)($_GET['state'] ?? '');
        $expected = (string)($_SESSION['oauth_state_' . $provider] ?? '');
        unset($_SESSION['oauth_state_' . $provider]);
        if ($expected === '' || !hash_equals($expected, $state)) {
            $error = 'Phiên xác thực OAuth không hợp lệ hoặc đã hết hạn. Vui lòng thử lại.';
        } else {
            if ($provider === 'google') {
                $tokenRes = oauthHttpRequest('https://oauth2.googleapis.com/token', [
                    'code'          => $_GET['code'],
                    'client_id'     => $googleId,
                    'client_secret' => $googleSecret,
                    'redirect_uri'  => $callbackUrl,
                    'grant_type'    => 'authorization_code',
                ]);
                $accessToken = $tokenRes['data']['access_token'] ?? '';
                if ($accessToken) {
                    $profRes = oauthHttpRequest('https://www.googleapis.com/oauth2/v3/userinfo', [], [
                        'Authorization: Bearer ' . $accessToken,
                    ]);
                    $profile = $profRes['data'] ?? [];
                    if (!empty($profile['sub']) && !empty($profile['email'])) {
                        $loginRes = completeSocialCustomerLogin(
                            $db,
                            'google',
                            (string)$profile['sub'],
                            (string)$profile['email'],
                            (string)($profile['name'] ?? ''),
                            (string)($profile['picture'] ?? ''),
                            $redirect
                        );
                        if ($loginRes['ok']) {
                            unset($_SESSION['oauth_redirect']);
                            header('Location: ' . $loginRes['redirect']);
                            exit;
                        }
                        $error = $loginRes['error'];
                    } else {
                        $error = 'Không lấy được thông tin email từ Google.';
                    }
                } else {
                    $error = 'Không thể trao đổi mã xác thực Google OAuth.';
                }
            } else {
                $tokenUrl = 'https://graph.facebook.com/v19.0/oauth/access_token?' . http_build_query([
                    'client_id'     => $fbId,
                    'client_secret' => $fbSecret,
                    'redirect_uri'  => $callbackUrl,
                    'code'          => $_GET['code'],
                ]);
                $tokenRes = oauthHttpRequest($tokenUrl);
                $accessToken = $tokenRes['data']['access_token'] ?? '';
                if ($accessToken) {
                    $profUrl = 'https://graph.facebook.com/me?' . http_build_query([
                        'fields'       => 'id,name,email,picture.type(large)',
                        'access_token' => $accessToken,
                    ]);
                    $profRes = oauthHttpRequest($profUrl);
                    $profile = $profRes['data'] ?? [];
                    if (!empty($profile['id']) && !empty($profile['email'])) {
                        $loginRes = completeSocialCustomerLogin(
                            $db,
                            'facebook',
                            (string)$profile['id'],
                            (string)$profile['email'],
                            (string)($profile['name'] ?? ''),
                            (string)($profile['picture']['data']['url'] ?? ''),
                            $redirect
                        );
                        if ($loginRes['ok']) {
                            unset($_SESSION['oauth_redirect']);
                            header('Location: ' . $loginRes['redirect']);
                            exit;
                        }
                        $error = $loginRes['error'];
                    } else {
                        $error = 'Tài khoản Facebook chưa cấp quyền Email để đăng nhập.';
                    }
                } else {
                    $error = 'Không thể xác thực tài khoản Facebook.';
                }
            }
        }
    } else {
        $state = bin2hex(random_bytes(16));
        $_SESSION['oauth_state_' . $provider] = $state;
        if ($provider === 'google') {
            $authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
                'client_id'     => $googleId,
                'redirect_uri'  => $callbackUrl,
                'response_type' => 'code',
                'scope'         => 'openid email profile',
                'state'         => $state,
                'prompt'        => 'select_account',
            ]);
        } else {
            $authUrl = 'https://www.facebook.com/v19.0/dialog/oauth?' . http_build_query([
                'client_id'     => $fbId,
                'redirect_uri'  => $callbackUrl,
                'response_type' => 'code',
                'scope'         => 'email,public_profile',
                'state'         => $state,
            ]);
        }
        header('Location: ' . $authUrl);
        exit;
    }
}

// Chế độ Local Quick Login khi chưa khai báo OAuth Client ID/Secret trong .env
if (!$hasRealOAuth && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string)($_POST['csrf_token'] ?? '');
    $expectedCsrf = (string)($_SESSION['oauth_local_csrf'] ?? '');
    if ($expectedCsrf === '' || !hash_equals($expectedCsrf, $csrf)) {
        $error = 'Phiên biểu mẫu đã hết hạn, vui lòng thử lại.';
    } else {
        $email    = strtolower(trim($_POST['social_email'] ?? ''));
        $fullName = trim($_POST['social_name'] ?? '');
        $oauthId  = $provider . '_local_' . substr(sha1($email), 0, 16);
        $loginRes = completeSocialCustomerLogin($db, $provider, $oauthId, $email, $fullName, '', $redirect);
        if ($loginRes['ok']) {
            unset($_SESSION['oauth_redirect'], $_SESSION['oauth_local_csrf']);
            header('Location: ' . $loginRes['redirect']);
            exit;
        }
        $error = $loginRes['error'];
    }
}

if (empty($_SESSION['oauth_local_csrf'])) {
    $_SESSION['oauth_local_csrf'] = bin2hex(random_bytes(16));
}

$quickAccounts = [];
try {
    $stmtAcc = $db->query("SELECT id, full_name, email, avatar_url, oauth_provider FROM users WHERE role_id = 2 AND status = 'active' ORDER BY (oauth_provider = " . $db->quote($provider) . ") DESC, id DESC LIMIT 3");
    $quickAccounts = $stmtAcc ? $stmtAcc->fetchAll() : [];
} catch (Exception $e) {}

$isGoogle    = ($provider === 'google');
$brandTitle  = $isGoogle ? 'Đăng nhập với Google' : 'Đăng nhập với Facebook';
$defaultEmail = $isGoogle ? 'khachhang.google@gmail.com' : 'khachhang.fb@facebook.com';
$defaultName  = $isGoogle ? 'Khách Hàng Google' : 'Khách Hàng Facebook';
$pageTitle    = $brandTitle . ' - FASTFOOD';
$authCssVer   = @filemtime(__DIR__ . '/css/auth.css') ?: '20261207';
$extraCss     = ['css/pages.css', 'css/auth.css?v=' . $authCssVer];

require_once ROOT_PATH . '/includes/header.php';
?>
<main class="auth-page-wrap">
  <div class="auth-oauth-card">
    <a href="<?= getUrl('login.php' . ($redirect ? '?redirect=' . urlencode($redirect) : '')) ?>" class="auth-oauth-back">
      ← Quay lại trang đăng nhập
    </a>

    <div class="auth-oauth-brand">
      <div class="auth-oauth-badge <?= $isGoogle ? 'is-google' : 'is-facebook' ?>" aria-hidden="true">
        <?php if ($isGoogle): ?>
          <svg width="24" height="24" viewBox="0 0 24 24"><path fill="#EA4335" d="M12 10.2v3.9h5.5c-.2 1.3-1.5 3.9-5.5 3.9-3.3 0-6-2.7-6-6s2.7-6 6-6c1.9 0 3.1.8 3.8 1.5l2.6-2.5C16.8 3.5 14.6 2.5 12 2.5 6.8 2.5 2.5 6.8 2.5 12s4.3 9.5 9.5 9.5c5.5 0 9.1-3.9 9.1-9.3 0-.6-.1-1.1-.2-1.6H12z"/><path fill="#4285F4" d="M21.1 12.2c0-.6-.1-1.1-.2-1.6H12v3.9h5.5c-.3 1.4-1.1 2.4-2.1 3.1l3.3 2.5c1.9-1.8 2.4-4.5 2.4-7.9z"/><path fill="#FBBC05" d="M6.4 14.2c-.2-.7-.4-1.4-.4-2.2s.1-1.5.4-2.2L3.1 7.2C2.4 8.6 2 10.3 2 12s.4 3.4 1.1 4.8l3.3-2.6z"/><path fill="#34A853" d="M12 21.5c2.6 0 4.8-.9 6.4-2.3l-3.3-2.5c-.9.6-2 .9-3.1.9-2.4 0-4.4-1.6-5.2-3.8l-3.3 2.6c1.6 3.1 4.8 5.1 8.5 5.1z"/></svg>
        <?php else: ?>
          <svg width="24" height="24" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" fill="#1877F2"/><path fill="#fff" d="M13.6 19v-6.4h2.1l.3-2.5h-2.4V8.6c0-.7.2-1.2 1.3-1.2h1.2V5.2c-.2 0-1-.1-1.9-.1-1.9 0-3.2 1.1-3.2 3.3v1.7H9v2.5h2V19h2.6z"/></svg>
        <?php endif; ?>
      </div>
      <div>
        <h1 class="auth-oauth-title"><?= escapeHtml($brandTitle) ?></h1>
        <p class="auth-oauth-sub">Đăng nhập nhanh để đặt món và tích điểm tại FASTFOOD.</p>
      </div>
    </div>

    <?php if ($error): ?>
      <div class="auth-error-alert">
        <span><?= escapeHtml($error) ?></span>
      </div>
    <?php endif; ?>

    <?php if (!$hasRealOAuth): ?>
      <div class="auth-oauth-note">
        Đang chạy ở chế độ <strong>Local Demo</strong> (chưa cấu hình <code><?= $isGoogle ? 'GOOGLE_CLIENT_ID' : 'FACEBOOK_APP_ID' ?></code> trong <code>.env</code>). Chọn nhanh tài khoản hoặc nhập email để đăng nhập ngay.
      </div>

      <?php if (!empty($quickAccounts)): ?>
        <div class="auth-oauth-list">
          <?php foreach ($quickAccounts as $acc): ?>
            <form method="POST" action="<?= getUrl('oauth-login.php?provider=' . urlencode($provider)) ?>" class="auth-oauth-account-form">
              <input type="hidden" name="csrf_token" value="<?= escapeHtml($_SESSION['oauth_local_csrf']) ?>">
              <input type="hidden" name="provider" value="<?= escapeHtml($provider) ?>">
              <input type="hidden" name="redirect" value="<?= escapeHtml($redirect) ?>">
              <input type="hidden" name="social_email" value="<?= escapeHtml($acc['email']) ?>">
              <input type="hidden" name="social_name" value="<?= escapeHtml($acc['full_name']) ?>">
              <button type="submit" class="auth-oauth-account-btn">
                <span class="auth-oauth-avatar"><?= strtoupper(mb_substr($acc['full_name'], 0, 1)) ?></span>
                <span class="auth-oauth-account-meta">
                  <strong><?= escapeHtml($acc['full_name']) ?></strong>
                  <span><?= escapeHtml($acc['email']) ?></span>
                </span>
                <span class="auth-oauth-go">Chọn →</span>
              </button>
            </form>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="<?= getUrl('oauth-login.php?provider=' . urlencode($provider)) ?>" class="auth-oauth-custom-form">
        <input type="hidden" name="csrf_token" value="<?= escapeHtml($_SESSION['oauth_local_csrf']) ?>">
        <input type="hidden" name="provider" value="<?= escapeHtml($provider) ?>">
        <input type="hidden" name="redirect" value="<?= escapeHtml($redirect) ?>">
        <div class="auth-field-group">
          <label class="auth-label" for="oauth-email">Hoặc dùng email <?= $isGoogle ? 'Google' : 'Facebook' ?> khác</label>
          <input type="email" id="oauth-email" name="social_email" class="auth-input auth-input-plain" value="<?= escapeHtml($defaultEmail) ?>" required>
        </div>
        <div class="auth-field-group">
          <label class="auth-label" for="oauth-name">Tên hiển thị</label>
          <input type="text" id="oauth-name" name="social_name" class="auth-input auth-input-plain" value="<?= escapeHtml($defaultName) ?>" required>
        </div>
        <button type="submit" class="auth-submit-btn">
          <span>Tiếp tục với <?= $isGoogle ? 'Google' : 'Facebook' ?></span>
        </button>
      </form>
    <?php endif; ?>
  </div>
</main>
<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
