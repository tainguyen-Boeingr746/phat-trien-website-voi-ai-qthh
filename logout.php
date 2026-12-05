<?php
/**
 * FASTFOOD - Đăng xuất tài khoản (Logout)
 */
require_once __DIR__ . '/config/config.php';

$requestedRole = $_GET['role'] ?? '';
if ($requestedRole === 'shipper') {
    logoutUser('shipper');
    header('Location: ' . getUrl('login.php?for=shipper&switch=1'));
    exit;
}

$wasFallbackAdmin = !empty($GLOBALS['FF_FALLBACK_ADMIN_USER']['id']);
logoutUser('customer');
if ($wasFallbackAdmin || (!empty($_GET['role']) && $_GET['role'] === 'admin')) {
    logoutUser('admin');
}

header('Location: ' . getUrl('login.php?switch=1'));
exit;

