<?php
/**
 * FASTFOOD - Flash Sale Live Status & Auto-Rotate API (/api/flash-sale.php)
 */
date_default_timezone_set('Asia/Ho_Chi_Minh');
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/config/config.php';
require_once ROOT_PATH . '/helpers/functions.php';
require_once ROOT_PATH . '/helpers/icons.php';
require_once ROOT_PATH . '/helpers/auth.php';
require_once ROOT_PATH . '/helpers/response.php';
require_once ROOT_PATH . '/helpers/flash_sale.php';

$db = getDB();
$raw = file_get_contents('php://input');
$body = json_decode($raw ?: '', true) ?: [];
$action = trim((string)($body['action'] ?? $_GET['action'] ?? $_POST['action'] ?? 'status'));

if ($action === 'force_rotate') {
    if (!isAdminOrStaff()) {
        jsonError('Bạn không có quyền thực hiện thao tác này.', 403);
    }

    $overrideCfg = [];
    if (isset($body['title'])) $overrideCfg['title'] = trim((string)$body['title']);
    if (isset($body['subtitle'])) $overrideCfg['subtitle'] = trim((string)$body['subtitle']);
    if (isset($body['badge'])) $overrideCfg['badge'] = trim((string)$body['badge']);
    if (isset($body['timer_enabled'])) $overrideCfg['timer_enabled'] = !empty($body['timer_enabled']) ? 1 : 0;
    if (isset($body['auto_rotate'])) $overrideCfg['auto_rotate'] = !empty($body['auto_rotate']) ? 1 : 0;
    if (isset($body['cycle_minutes'])) $overrideCfg['cycle_minutes'] = max(1, (int)$body['cycle_minutes']);
    if (isset($body['discount_percent'])) $overrideCfg['discount_percent'] = max(5, min(70, (int)$body['discount_percent']));
    if (isset($body['discount_mode'])) $overrideCfg['discount_mode'] = ($body['discount_mode'] === 'markup') ? 'markup' : 'discount';

    // Ghi đè các tùy chọn cấu hình mới trước khi xoay vòng cưỡng bức
    if (!empty($overrideCfg)) {
        $curRaw = $db->query("SELECT content FROM website_content WHERE collection_name = 'flash_sale' LIMIT 1")->fetchColumn();
        $curCfg = $curRaw ? json_decode((string)$curRaw, true) : [];
        $merged = array_merge(getFlashSaleDefaultConfig(), is_array($curCfg) ? $curCfg : [], $overrideCfg);
        $upStmt = $db->prepare("
            INSERT INTO website_content (collection_name, content, updated_at)
            VALUES ('flash_sale', ?, NOW())
            ON DUPLICATE KEY UPDATE content = VALUES(content), updated_at = NOW()
        ");
        $upStmt->execute([json_encode($merged, JSON_UNESCAPED_UNICODE)]);
    }

    $rotRes = rotateFlashSaleProducts($db, $overrideCfg, true);
    $activeData = getActiveFlashSaleData($db);
    $cardsHtml = '';
    foreach ($activeData['products'] as $prod) {
        $cardsHtml .= renderProductCard($prod, ['buy_now_icon' => 'bolt']);
    }

    jsonSuccess('Đã tự động đổi sang 5 món Flash Sale mới!', [
        'rotated'          => true,
        'config'           => $activeData['config'],
        'products'         => array_map(fn($p) => [
            'id'             => (int)$p['id'],
            'name'           => $p['name'],
            'base_price'     => (int)round((float)$p['base_price']),
            'discount_price' => (int)round((float)($p['discount_price'] ?? 0)),
        ], $activeData['products']),
        'updated_products' => $rotRes['updated_products'] ?? [],
        'html'             => $cardsHtml,
    ]);
}

// Mặc định: kiểm tra hạn giờ, tự xoay vòng nếu đã hết thời gian và trả về HTML thẻ món mới nhất
$activeData = getActiveFlashSaleData($db);
$cardsHtml = '';
foreach ($activeData['products'] as $prod) {
    $cardsHtml .= renderProductCard($prod, ['buy_now_icon' => 'bolt']);
}

jsonSuccess('Đồng bộ trạng thái Flash Sale thành công.', [
    'rotated'          => !empty($activeData['rotated']),
    'config'           => $activeData['config'],
    'updated_products' => $activeData['updated_products'] ?? [],
    'html'             => $cardsHtml,
]);
