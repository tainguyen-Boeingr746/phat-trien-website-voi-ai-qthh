<?php
/**
 * FASTFOOD - Helper đặt lại đơn hàng đã hủy / đã hoàn thành vào giỏ hàng
 */

require_once __DIR__ . '/cart_storage.php';

/**
 * Khớp chuỗi special_instructions từ order_items với options JSON hiện tại của sản phẩm.
 */
function parseOrderItemOptionsForReorder(string $specText, ?string $optionsJson, float $liveBase): array {
    $result = [
        'size'          => null,
        'sizePrice'     => 0.0,
        'toppings'      => [],
        'toppingsExtra' => 0.0,
        'attributes'    => [],
        'note'          => '',
    ];

    $specText = trim($specText);
    if ($specText === '') {
        return $result;
    }

    $opts = $optionsJson ? json_decode($optionsJson, true) : null;
    if (!is_array($opts)) {
        $result['note'] = $specText;
        return $result;
    }

    $sizesMap = [];
    foreach (($opts['sizes'] ?? []) as $sz) {
        $name = trim((string)($sz['name'] ?? ''));
        if ($name !== '') {
            $sizesMap[mb_strtolower($name, 'UTF-8')] = [
                'name'  => $name,
                'price' => (float)($sz['price'] ?? 0),
            ];
        }
    }

    $toppingsMap = [];
    foreach (($opts['toppings'] ?? []) as $tp) {
        $name = trim((string)($tp['name'] ?? ''));
        if ($name !== '') {
            $toppingsMap[mb_strtolower($name, 'UTF-8')] = [
                'name'  => $name,
                'price' => (float)($tp['price'] ?? 0),
            ];
        }
    }

    $attrsLookup = [];
    foreach (($opts['attributes'] ?? []) as $attr) {
        $attrName = trim((string)($attr['name'] ?? ''));
        $values = $attr['values'] ?? (!empty($attr['value']) ? [$attr['value']] : []);
        if ($attrName !== '' && is_array($values)) {
            foreach ($values as $v) {
                $valStr = trim((string)$v);
                if ($valStr !== '') {
                    $attrsLookup[mb_strtolower($valStr, 'UTF-8')] = [
                        'name'  => $attrName,
                        'value' => $valStr,
                    ];
                }
            }
        }
    }

    $unmatched = [];
    $parts = array_filter(array_map('trim', explode('•', $specText)), fn($p) => $p !== '');

    foreach ($parts as $part) {
        $lowerPart = mb_strtolower($part, 'UTF-8');

        if ($result['size'] === null && isset($sizesMap[$lowerPart])) {
            $result['size'] = $sizesMap[$lowerPart];
            $result['sizePrice'] = (float)$sizesMap[$lowerPart]['price'];
            continue;
        }

        // Các lựa chọn nhiều mục được nối bằng dấu phẩy (toppings hoặc attributes)
        $subTokens = array_filter(array_map('trim', explode(',', $part)), fn($t) => $t !== '');
        $allMatchedInSub = !empty($subTokens);
        $matchedHereToppings = [];
        $matchedHereAttrs = [];
        $unmatchedSub = [];

        foreach ($subTokens as $sub) {
            $lowerSub = mb_strtolower($sub, 'UTF-8');
            if (isset($toppingsMap[$lowerSub])) {
                $matchedHereToppings[] = $toppingsMap[$lowerSub];
            } elseif (isset($attrsLookup[$lowerSub])) {
                $matchedHereAttrs[] = $attrsLookup[$lowerSub];
            } else {
                $allMatchedInSub = false;
                $unmatchedSub[] = $sub;
            }
        }

        if (!empty($matchedHereToppings)) {
            foreach ($matchedHereToppings as $tp) {
                $result['toppings'][] = $tp;
                $result['toppingsExtra'] += (float)$tp['price'];
            }
        }
        if (!empty($matchedHereAttrs)) {
            foreach ($matchedHereAttrs as $at) {
                $result['attributes'][] = $at;
            }
        }
        if (!$allMatchedInSub && !empty($unmatchedSub)) {
            $unmatched[] = implode(', ', $unmatchedSub);
        }
    }

    if (!empty($unmatched)) {
        $result['note'] = mb_substr(implode(' • ', $unmatched), 0, 255, 'UTF-8');
    }

    return $result;
}

/**
 * Khôi phục các món ăn trong đơn hàng vào $_SESSION['cart'] và lưu DB cart nếu đã đăng nhập.
 */
function reorderOrderIntoSessionCart(PDO $db, string $orderCode, $currentUser, bool $isManager, string $target = 'checkout'): array {
    $orderCode = strtoupper(trim($orderCode));
    $target = ($target === 'cart') ? 'cart' : 'checkout';

    if ($orderCode === '') {
        return ['success' => false, 'message' => 'Mã đơn hàng không hợp lệ.'];
    }

    $stmt = $db->prepare("SELECT * FROM orders WHERE order_code = ? LIMIT 1");
    $stmt->execute([$orderCode]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        return ['success' => false, 'message' => "Không tìm thấy đơn hàng #$orderCode."];
    }

    if (!$isManager && !empty($order['customer_id'])) {
        if (!$currentUser || (int)$currentUser['id'] !== (int)$order['customer_id']) {
            return ['success' => false, 'message' => 'Bạn không có quyền đặt lại đơn hàng này.'];
        }
    }

    $status = strtolower((string)($order['order_status'] ?? ''));
    if (!in_array($status, ['cancelled', 'delivered', 'completed'], true)) {
        return ['success' => false, 'message' => 'Chỉ có thể đặt lại từ đơn hàng đã hủy hoặc đã hoàn thành.'];
    }

    $itemStmt = $db->prepare("
        SELECT oi.*, p.id AS live_product_id, p.category_id, p.name AS live_name,
               p.base_price, p.discount_price, p.image_url, p.is_available, p.options
        FROM order_items oi
        LEFT JOIN products p ON oi.product_id = p.id
        WHERE oi.order_id = ?
        ORDER BY oi.id ASC
    ");
    $itemStmt->execute([(int)$order['id']]);
    $orderItems = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($orderItems)) {
        return ['success' => false, 'message' => 'Đơn hàng này không có danh sách món ăn để đặt lại.'];
    }

    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }

    // Khi nhấn Đặt lại đơn hàng -> tách riêng món trong đơn đặt lại để thanh toán đúng những món vừa chọn
    if ($target === 'checkout') {
        foreach ($_SESSION['cart'] as $existingKey => $existingItem) {
            $_SESSION['cart'][$existingKey]['selected'] = false;
        }
    }

    $addedCount = 0;
    $totalQtyAdded = 0;
    $skippedItems = [];

    foreach ($orderItems as $oi) {
        if (empty($oi['live_product_id']) || (int)($oi['is_available'] ?? 0) !== 1) {
            $skippedItems[] = (string)($oi['product_name'] ?: ('Món #' . $oi['product_id']));
            continue;
        }

        $idKey = (string)$oi['live_product_id'];
        $liveBase = (!empty($oi['discount_price']) && (float)$oi['discount_price'] > 0)
            ? (float)$oi['discount_price']
            : (float)$oi['base_price'];

        $parsed = parseOrderItemOptionsForReorder(
            (string)($oi['special_instructions'] ?? ''),
            $oi['options'] ?? null,
            $liveBase
        );

        $unitPrice = $liveBase + (float)$parsed['sizePrice'] + (float)$parsed['toppingsExtra'];
        $qty = min(MAX_CART_ITEM_QTY, max(1, (int)($oi['quantity'] ?? 1)));

        $sizeName = $parsed['size']['name'] ?? '';
        $variantPayload = [
            'size'     => $sizeName,
            'toppings' => $parsed['toppings'],
            'attrs'    => $parsed['attributes'],
            'note'     => $parsed['note'],
        ];
        $hasVariants = ($sizeName !== '' || !empty($parsed['toppings']) || !empty($parsed['attributes']) || $parsed['note'] !== '');
        $variantSig = $hasVariants ? '_' . substr(md5(json_encode($variantPayload)), 0, 8) : '';
        $cartKey = $idKey . $variantSig;

        $itemImg = !empty($oi['image_url']) ? (string)$oi['image_url'] : '';
        if ($itemImg === '') {
            try {
                $imgStmt = $db->prepare("SELECT image_url FROM product_images WHERE product_id = ? ORDER BY is_primary DESC LIMIT 1");
                $imgStmt->execute([(int)$oi['live_product_id']]);
                $itemImg = (string)($imgStmt->fetchColumn() ?: '');
            } catch (\Throwable $e) {}
        }
        if ($itemImg === '') {
            $itemImg = 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=600&auto=format&fit=crop&q=80';
        } elseif (strpos($itemImg, 'http') !== 0 && function_exists('getAssetUrl')) {
            $itemImg = getAssetUrl($itemImg);
        }

        if (isset($_SESSION['cart'][$cartKey])) {
            $newQty = min(MAX_CART_ITEM_QTY, (int)$_SESSION['cart'][$cartKey]['qty'] + $qty);
            $_SESSION['cart'][$cartKey]['qty'] = $newQty;
            $_SESSION['cart'][$cartKey]['selected'] = true;
            $_SESSION['cart'][$cartKey]['price'] = $unitPrice;
            if (empty($_SESSION['cart'][$cartKey]['image'])) {
                $_SESSION['cart'][$cartKey]['image'] = $itemImg;
            }
        } else {
            $_SESSION['cart'][$cartKey] = [
                'id'            => $cartKey,
                'productId'     => $idKey,
                'category_id'   => (int)($oi['category_id'] ?? 0),
                'name'          => (string)$oi['live_name'],
                'basePrice'     => $liveBase,
                'size'          => $parsed['size'],
                'toppings'      => $parsed['toppings'],
                'toppingsExtra' => (float)$parsed['toppingsExtra'],
                'attributes'    => $parsed['attributes'],
                'note'          => $parsed['note'],
                'price'         => $unitPrice,
                'image'         => $itemImg,
                'qty'           => $qty,
                'selected'      => true,
            ];
        }

        $addedCount++;
        $totalQtyAdded += $qty;
    }

    if ($addedCount === 0) {
        return [
            'success'       => false,
            'message'       => 'Các món trong đơn #' . $orderCode . ' hiện đã ngừng phục vụ hoặc tạm hết hàng.',
            'skipped_items' => $skippedItems,
        ];
    }

    $uid = (int)($currentUser['id'] ?? ($_SESSION['user_id'] ?? 0));
    if ($uid > 0) {
        if (!isset($_SESSION['user_carts']) || !is_array($_SESSION['user_carts'])) {
            $_SESSION['user_carts'] = [];
        }
        $_SESSION['user_carts'][$uid] = $_SESSION['cart'];
        saveUserCartToDB($uid, $_SESSION['cart']);
    }

    $_SESSION['reorder_prefill'] = [
        'order_code'     => $orderCode,
        'name'           => (string)($order['recipient_name'] ?? ''),
        'phone'          => (string)($order['recipient_phone'] ?? ''),
        'address'        => (string)($order['delivery_address'] ?? ''),
        'notes'          => (string)($order['note_for_restaurant'] ?? ''),
        'payment_method' => strtolower((string)($order['payment_method'] ?? 'cod')),
        'added_count'    => $addedCount,
        'total_qty'      => $totalQtyAdded,
        'skipped_items'  => $skippedItems,
    ];

    $redirectPath = $target === 'cart' ? 'cart.php?reorder=1' : 'checkout.php?reorder=1';
    return [
        'success'       => true,
        'message'       => "Đã khôi phục $addedCount món từ đơn #$orderCode.",
        'added_count'   => $addedCount,
        'skipped_items' => $skippedItems,
        'redirect'      => $redirectPath,
    ];
}
