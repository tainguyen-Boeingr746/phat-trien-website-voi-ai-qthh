<?php
/**
 * FASTFOOD - Đồng bộ giỏ hàng với Database (carts & cart_items)
 * Giúp giữ nguyên giỏ hàng cũ khi đăng nhập, đăng xuất hoặc mở phiên mới.
 */

if (!defined('MAX_CART_ITEM_QTY')) {
    define('MAX_CART_ITEM_QTY', 50);
}

/**
 * Lấy hoặc tạo bản ghi cart trong bảng `carts` cho user
 */
function getOrCreateUserCartId(PDO $db, int $userId): ?int {
    if ($userId <= 0) return null;

    $stmt = $db->prepare("SELECT id FROM carts WHERE user_id = ? ORDER BY id ASC LIMIT 1");
    $stmt->execute([$userId]);
    $cartId = $stmt->fetchColumn();
    if ($cartId) {
        return (int)$cartId;
    }

    $restId = (int)$db->query("SELECT id FROM restaurants ORDER BY id ASC LIMIT 1")->fetchColumn();
    if ($restId <= 0) {
        return null;
    }

    $ins = $db->prepare("INSERT INTO carts (user_id, restaurant_id) VALUES (?, ?)");
    $ins->execute([$userId, $restId]);
    return (int)$db->lastInsertId();
}

/**
 * Tải giỏ hàng đã lưu từ DB cho user
 */
function loadUserCartFromDB(int $userId): array {
    if ($userId <= 0) return [];
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT ci.*, p.name AS product_name, p.category_id, p.base_price, p.discount_price, p.image_url
            FROM cart_items ci
            INNER JOIN carts c ON ci.cart_id = c.id
            INNER JOIN products p ON ci.product_id = p.id
            WHERE c.user_id = ?
            ORDER BY ci.id ASC
        ");
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return [];

        $cart = [];
        foreach ($rows as $row) {
            $meta = !empty($row['item_meta']) ? json_decode($row['item_meta'], true) : [];
            if (!is_array($meta)) $meta = [];

            $cartKey = !empty($row['item_key']) ? (string)$row['item_key'] : (string)$row['product_id'];
            $qty = min(MAX_CART_ITEM_QTY, max(1, (int)$row['quantity']));

            $basePrice = isset($meta['basePrice'])
                ? (float)$meta['basePrice']
                : (!empty($row['discount_price']) && (float)$row['discount_price'] > 0
                    ? (float)$row['discount_price']
                    : (float)$row['base_price']);

            $cart[$cartKey] = [
                'id'            => $cartKey,
                'productId'     => (string)$row['product_id'],
                'category_id'   => (int)($meta['category_id'] ?? $row['category_id'] ?? 0),
                'name'          => $meta['name'] ?? $row['product_name'],
                'basePrice'     => $basePrice,
                'size'          => $meta['size'] ?? null,
                'toppings'      => $meta['toppings'] ?? [],
                'toppingsExtra' => (float)($meta['toppingsExtra'] ?? 0),
                'attributes'    => $meta['attributes'] ?? [],
                'note'          => $meta['note'] ?? ($row['notes'] ?? ''),
                'price'         => (float)$row['unit_price'],
                'image'         => $meta['image'] ?? ($row['image_url'] ?? ''),
                'qty'           => $qty,
                'selected'      => isset($meta['selected']) ? (bool)$meta['selected'] : true,
            ];
        }
        return $cart;
    } catch (\Throwable $e) {
        return [];
    }
}

/**
 * Lưu toàn bộ giỏ hàng hiện tại của user xuống DB
 */
function saveUserCartToDB(int $userId, array $cart): void {
    if ($userId <= 0) return;
    try {
        $db = getDB();
        $cartId = getOrCreateUserCartId($db, $userId);
        if (!$cartId) return;

        $db->beginTransaction();
        $del = $db->prepare("DELETE FROM cart_items WHERE cart_id = ?");
        $del->execute([$cartId]);

        if (!empty($cart)) {
            $ins = $db->prepare("
                INSERT INTO cart_items (cart_id, product_id, item_key, quantity, unit_price, notes, item_meta)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($cart as $key => $item) {
                $productId = (int)preg_replace('/\D/', '', (string)($item['productId'] ?? $key));
                if ($productId <= 0) continue;

                $qty = min(MAX_CART_ITEM_QTY, max(1, (int)($item['qty'] ?? 1)));
                $unitPrice = (float)($item['price'] ?? 0);
                $note = mb_substr((string)($item['note'] ?? ''), 0, 255, 'UTF-8');
                $meta = [
                    'category_id'   => (int)($item['category_id'] ?? 0),
                    'name'          => $item['name'] ?? '',
                    'basePrice'     => (float)($item['basePrice'] ?? $unitPrice),
                    'size'          => $item['size'] ?? null,
                    'toppings'      => $item['toppings'] ?? [],
                    'toppingsExtra' => (float)($item['toppingsExtra'] ?? 0),
                    'attributes'    => $item['attributes'] ?? [],
                    'note'          => $item['note'] ?? '',
                    'image'         => $item['image'] ?? '',
                    'selected'      => !isset($item['selected']) || !empty($item['selected']),
                ];

                $ins->execute([
                    $cartId,
                    $productId,
                    (string)$key,
                    $qty,
                    $unitPrice,
                    $note,
                    json_encode($meta, JSON_UNESCAPED_UNICODE)
                ]);
            }
        }
        $db->commit();
    } catch (\Throwable $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
    }
}

/**
 * Gộp giỏ hàng cũ (đã lưu) với giỏ hàng khách (trước khi đăng nhập)
 */
function mergeCarts(array $savedCart, array $guestCart, int $maxQty = MAX_CART_ITEM_QTY): array {
    $merged = $savedCart;
    foreach ($guestCart as $key => $gItem) {
        $gQty = min($maxQty, max(1, (int)($gItem['qty'] ?? 1)));
        if (isset($merged[$key])) {
            $merged[$key]['qty'] = min($maxQty, (int)($merged[$key]['qty'] ?? 1) + $gQty);
            $merged[$key]['selected'] = true;
        } else {
            $gItem['qty'] = $gQty;
            if (!isset($gItem['selected'])) {
                $gItem['selected'] = true;
            }
            $merged[$key] = $gItem;
        }
    }
    return $merged;
}
