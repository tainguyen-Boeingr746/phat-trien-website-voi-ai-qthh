<?php
/**
 * FASTFOOD - Cấu hình hệ thống chung
 */

// ====================================================================
// MULTI-TAB SESSION ISOLATION ENGINE
// Tách phiên Quản Trị, Khách Hàng và Shipper để đăng nhập song song trên cùng trình duyệt.
// ====================================================================
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
$referer    = $_SERVER['HTTP_REFERER'] ?? '';
$reqRole    = $_SERVER['HTTP_X_REQUESTED_ROLE'] ?? '';
$requestedRole = $_GET['role'] ?? $_POST['role'] ?? '';
$requestedFor = $_GET['for'] ?? $_POST['for'] ?? '';

// Tự động nhận diện ngữ cảnh Admin:
$isAdminContext = (
    strpos($requestUri, '/admin') !== false ||
    strpos($requestUri, 'admin/api.php') !== false ||
    preg_match('#^/admin(?:/|$|\?)#i', $requestUri) !== 0 ||
    strpos($requestUri, 'admin/index.php') !== false ||
    strpos($requestUri, 'admin/login.php') !== false ||
    strpos($requestUri, 'admin/logout.php') !== false ||
    $requestedRole === 'admin' ||
    $requestedFor === 'admin' ||
    (strcasecmp($reqRole, 'admin') === 0) ||
    // API gọi từ trang Admin
    (strpos($requestUri, '/api/') !== false && strpos($referer, '/admin') !== false)
);

$isShipperContext = (
    strpos($requestUri, '/shipper') !== false ||
    $requestedRole === 'shipper' ||
    $requestedFor === 'shipper' ||
    strpos((string)($_GET['redirect'] ?? $_POST['redirect'] ?? ''), '/shipper') !== false ||
    strcasecmp($reqRole, 'shipper') === 0 ||
    (strpos($requestUri, '/api/') !== false && strpos($referer, '/shipper') !== false)
);

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    if ($isAdminContext) {
        @session_name('FF_SESS_ADMIN');
    } elseif ($isShipperContext) {
        @session_name('FF_SESS_SHIPPER');
    } else {
        @session_name('FASTFOOD_SESSID');
    }
    @session_start();
} elseif (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

// Nếu đang ở trang khách hàng mà chưa có phiên khách hàng, nhưng Admin đã đăng nhập ở FF_SESS_ADMIN
// -> Cho phép Admin truy cập website với tài khoản Admin (không ảnh hưởng nếu đã có khách hàng đăng nhập)
$GLOBALS['FF_FALLBACK_ADMIN_USER'] = null;
if (
    !$isAdminContext &&
    !$isShipperContext &&
    empty($_SESSION['customer_user']['id']) &&
    empty($_SESSION['user_id']) &&
    !empty($_COOKIE['FF_SESS_ADMIN']) &&
    preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $_COOKIE['FF_SESS_ADMIN'])
) {
    $customerSessId = session_id();
    $customerSessName = session_name();
    @session_write_close();
    @session_name('FF_SESS_ADMIN');
    @session_id($_COOKIE['FF_SESS_ADMIN']);
    @session_start();
    if (!empty($_SESSION['admin_user']['id'])) {
        $GLOBALS['FF_FALLBACK_ADMIN_USER'] = $_SESSION['admin_user'];
    }
    @session_write_close();
    // Khôi phục lại phiên khách hàng
    @session_name($customerSessName ?: 'FASTFOOD_SESSID');
    if ($customerSessId) {
        @session_id($customerSessId);
    }
    @session_start();
}

define('ROOT_PATH', dirname(__DIR__));
require_once ROOT_PATH . '/config/env.php';

// Tự động tính BASE_URL chuẩn (hỗ trợ cả HTTPS trực tiếp và Reverse Proxy / Tunnel)
$forwardedProto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
$protocol = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (int)($_SERVER['SERVER_PORT'] ?? 80) === 443
    || $forwardedProto === 'https'
) ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$dir = dirname($scriptName);

// Tìm base folder của website
$cleanDir = rtrim($dir, '/\\');
if ($cleanDir === '.' || $cleanDir === '/' || $cleanDir === '\\') {
    $cleanDir = '';
}
if (preg_match('#/(admin|api|pages|includes|shipper)#', $cleanDir, $matches)) {
    $cleanDir = substr($cleanDir, 0, strpos($cleanDir, $matches[0]));
}
$cleanDir = rtrim($cleanDir, '/\\');
if ($cleanDir !== '' && $cleanDir[0] !== '/') {
    $cleanDir = '/' . $cleanDir;
}
define('BASE_URL', rtrim($protocol . $host . $cleanDir, '/'));

// Cấu hình VietQR Quick Link & VietQR.vn Callback (lấy từ .env)
define('VIETQR_BANK_CODE', getenv('VIETQR_BANK_CODE') ?: 'BIDV');
define('VIETQR_ACCOUNT_NUMBER', getenv('VIETQR_ACCOUNT_NUMBER') ?: '8855033140');
define('VIETQR_ACCOUNT_NAME', getenv('VIETQR_ACCOUNT_NAME') ?: 'NGUYEN HIEN TAI');
define('VIETQR_TEMPLATE', getenv('VIETQR_TEMPLATE') ?: 'compact2');
define('VIETQR_IMAGE_EXT', getenv('VIETQR_IMAGE_EXT') ?: 'svg');
define('VIETQR_BASIC_USER', getenv('VIETQR_BASIC_USER') ?: 'fastfood_vietqr');
define('VIETQR_BASIC_PASS', getenv('VIETQR_BASIC_PASS') ?: 'fastfood_vietqr_secret_2026');
define('VIETQR_TOKEN_SECRET', getenv('VIETQR_TOKEN_SECRET') ?: 'fastfood_vietqr_hmac_secret_2026');
define('VIETQR_VERIFY_CALLBACK', filter_var(getenv('VIETQR_VERIFY_CALLBACK') ?: 'true', FILTER_VALIDATE_BOOLEAN));

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/helpers/functions.php';
require_once ROOT_PATH . '/helpers/icons.php';
require_once ROOT_PATH . '/helpers/auth.php';
require_once ROOT_PATH . '/helpers/vietqr.php';
