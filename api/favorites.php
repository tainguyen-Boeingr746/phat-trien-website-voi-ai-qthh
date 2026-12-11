<?php
/**
 * FASTFOOD - API Lưu & Lấy Món Ăn Yêu Thích (Favorites)
 */
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once dirname(__DIR__) . '/config/config.php';
require_once ROOT_PATH . '/helpers/response.php';

try {
    $db = getDB();
    ensureUserFavoritesSchema($db);
} catch (Exception $e) {
    jsonError('Không thể kết nối cơ sở dữ liệu: ' . $e->getMessage(), 500);
}

$raw = file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];
$action = $body['action'] ?? $_GET['action'] ?? 'get_items';

// Lấy danh sách ID sản phẩm
$rawIds = $body['ids'] ?? $_GET['ids'] ?? '';
$ids = [];
if (is_array($rawIds)) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds))));
} elseif (is_string($rawIds) && trim($rawIds) !== '') {
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $rawIds)))));
}

$curUser = function_exists('currentUser') ? currentUser() : null;
$userId = (int)($curUser['id'] ?? $_SESSION['user_id'] ?? ($_SESSION['customer_user']['id'] ?? 0));

switch ($action) {
    case 'get_items':
        if ($userId > 0) {
            try {
                $dbStmt = $db->prepare("SELECT product_id FROM user_favorites WHERE user_id = ?");
                $dbStmt->execute([$userId]);
                $userDbIds = array_map('intval', $dbStmt->fetchAll(PDO::FETCH_COLUMN));
                if (!empty($userDbIds) || empty($ids)) {
                    $ids = $userDbIds;
                }
                $_SESSION['user_favorites'] = $ids;
            } catch (\Throwable $e) {}
        }

        if (empty($ids)) {
            jsonSuccess('Danh sách yêu thích trống', ['products' => [], 'count' => 0]);
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("SELECT p.*, c.name AS category_name, r.name AS restaurant_name 
                              FROM products p 
                              LEFT JOIN categories c ON p.category_id = c.id 
                              LEFT JOIN restaurants r ON p.restaurant_id = r.id 
                              WHERE p.id IN ($placeholders) AND p.is_available = 1");
        $stmt->execute($ids);
        $products = $stmt->fetchAll();

        foreach ($products as &$item) {
            $curPrice = (float)($item['discount_price'] > 0 ? $item['discount_price'] : $item['base_price']);
            $item['current_price'] = $curPrice;
            $item['price_formatted'] = formatVND($curPrice);
            $item['original_price_formatted'] = formatVND((float)$item['base_price']);
            $item['image_url_full'] = getFoodImageUrl($item['image_url'] ?? '');
            $item['detail_url'] = getUrl('food-detail.php?id=' . $item['id']);
        }
        unset($item);

        jsonSuccess('Lấy danh sách món ăn yêu thích thành công', [
            'products' => $products,
            'count'    => count($products)
        ]);
        break;

    case 'toggle':
        if ($userId <= 0) {
            jsonError('Vui lòng đăng nhập để lưu món ăn yêu thích.', 401);
        }
        $prodId = (int)($body['productId'] ?? $_POST['productId'] ?? 0);
        if ($prodId <= 0) {
            jsonError('Thiếu ID món ăn');
        }

        $existsStmt = $db->prepare("SELECT id FROM user_favorites WHERE user_id = ? AND product_id = ? LIMIT 1");
        $existsStmt->execute([$userId, $prodId]);
        $existingId = $existsStmt->fetchColumn();

        if ($existingId) {
            $delStmt = $db->prepare("DELETE FROM user_favorites WHERE user_id = ? AND product_id = ?");
            $delStmt->execute([$userId, $prodId]);
            $isLiked = false;
        } else {
            $insStmt = $db->prepare("INSERT IGNORE INTO user_favorites (user_id, product_id, created_at) VALUES (?, ?, NOW())");
            $insStmt->execute([$userId, $prodId]);
            $isLiked = true;
        }

        $allStmt = $db->prepare("SELECT product_id FROM user_favorites WHERE user_id = ? ORDER BY created_at DESC, id DESC");
        $allStmt->execute([$userId]);
        $_SESSION['user_favorites'] = array_values(array_unique(array_filter(array_map('intval', $allStmt->fetchAll(PDO::FETCH_COLUMN)))));

        jsonSuccess($isLiked ? 'Đã thêm vào yêu thích' : 'Đã xóa khỏi yêu thích', [
            'productId' => $prodId,
            'isLiked'   => $isLiked,
            'ids'       => $_SESSION['user_favorites'],
            'count'     => count($_SESSION['user_favorites'])
        ]);
        break;

    default:
        jsonError('Hành động không hợp lệ');
}

