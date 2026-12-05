<?php
/**
 * FASTFOOD - Đăng xuất tài khoản (Logout)
 */
require_once __DIR__ . '/config/config.php';

$wasFallbackAdmin = !empty($GLOBALS['FF_FALLBACK_ADMIN_USER']['id']);
logoutUser('customer');
if ($wasFallbackAdmin || (!empty($_GET['role']) && $_GET['role'] === 'admin')) {
    logoutUser('admin');
}

header('Location: ' . getUrl('login.php?switch=1'));
exit;

