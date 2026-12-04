<?php
/**
 * FASTFOOD - Helper quản lý & hiển thị Pop-up Quảng Cáo Sản Phẩm cho Khách Hàng
 */

function getDefaultAdPopupsConfig(): array {
    return [
        'frequency' => 'session', // 'session' | 'daily' | 'always'
        'delay_ms'  => 1200,
        'popups'    => [
            [
                'id'         => 'ad-popup-1',
                'order'      => 1,
                'title'      => '🔥 Siêu Phẩm Bán Chạy Hôm Nay!',
                'subtitle'   => 'Ưu đãi đặc biệt dành riêng cho tài khoản khách hàng FASTFOOD — Giao nóng hổi trong 20 phút.',
                'badge'      => 'DEAL ĐỘC QUYỀN',
                'product_id' => 0, // 0 = tự động chọn ngẫu nhiên sản phẩm bất kỳ đang bán
                'image'      => '',
                'cta_text'   => 'Đặt Món Ngay',
                'cta_link'   => '',
                'startAt'    => '',
                'endAt'      => '',
                'active'     => true,
            ],
            [
                'id'         => 'ad-popup-2',
                'order'      => 2,
                'title'      => '🎁 Gợi Ý Món Ngon Dành Riêng Cho Bạn',
                'subtitle'   => 'Đổi gió bữa ăn hôm nay với món ngon chuẩn vị nhà hàng cùng mức giá cực hời!',
                'badge'      => 'GỢI Ý HÔM NAY',
                'product_id' => 0,
                'image'      => '',
                'cta_text'   => 'Khám Phá Ngay',
                'cta_link'   => '',
                'startAt'    => '',
                'endAt'      => '',
                'active'     => true,
            ],
        ],
    ];
}

function getAdPopupsConfig(PDO $db): array {
    $raw = null;
    try {
        $raw = $db->query("SELECT content FROM website_content WHERE collection_name = 'ad_popups' LIMIT 1")->fetchColumn();
    } catch (Exception $e) {}

    $data = $raw ? json_decode($raw, true) : null;
    if (!$data || !is_array($data) || !isset($data['popups']) || !is_array($data['popups'])) {
        return getDefaultAdPopupsConfig();
    }

    $freq = $data['frequency'] ?? 'session';
    if (!in_array($freq, ['session', 'daily', 'always'], true)) {
        $freq = 'session';
    }
    $delayMs = (int)($data['delay_ms'] ?? 1200);
    $delayMs = max(300, min(30000, $delayMs));

    return [
        'frequency'  => $freq,
        'delay_ms'   => $delayMs,
        'popups'     => $data['popups'],
        'updated_at' => $data['updated_at'] ?? null,
    ];
}

function resolveActiveAdPopupsForCustomer(PDO $db): array {
    $config = getAdPopupsConfig($db);
    $now = time();

    $activePopups = array_values(array_filter($config['popups'], static function ($p) use ($now) {
        if (!is_array($p) || (isset($p['active']) && $p['active'] === false)) {
            return false;
        }
        if (!empty($p['startAt'])) {
            $ts = strtotime((string)$p['startAt']);
            if ($ts !== false && $now < $ts) return false;
        }
        if (!empty($p['endAt'])) {
            $ts = strtotime((string)$p['endAt']);
            if ($ts !== false && $now > $ts) return false;
        }
        return true;
    }));

    usort($activePopups, static function ($a, $b) {
        return ((int)($a['order'] ?? 0)) <=> ((int)($b['order'] ?? 0));
    });

    if (empty($activePopups)) {
        return ['frequency' => $config['frequency'], 'delay_ms' => $config['delay_ms'], 'popups' => []];
    }

    // Lấy danh sách sản phẩm đang bán (từ DB) để gán cho các pop-up
    $allProducts = [];
    try {
        $stmt = $db->query("
            SELECT p.id, p.name, p.description, p.image_url, p.base_price, p.discount_price, p.prep_time_minutes,
                   c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.is_available = 1
            ORDER BY p.is_featured DESC, p.id ASC
        ");
        $allProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $allProducts = [];
    }

    $productsById = [];
    foreach ($allProducts as $prod) {
        $productsById[(int)$prod['id']] = $prod;
    }

    $usedRandomIds = [];
    $resolved = [];

    foreach ($activePopups as $idx => $p) {
        $pid = (int)($p['product_id'] ?? 0);
        $product = null;

        if ($pid > 0 && isset($productsById[$pid])) {
            $product = $productsById[$pid];
        } elseif (!empty($allProducts)) {
            // Chọn ngẫu nhiên 1 sản phẩm bất kỳ chưa trùng với pop-up trước đó
            $candidates = array_values(array_filter($allProducts, static function ($item) use ($usedRandomIds) {
                return !in_array((int)$item['id'], $usedRandomIds, true);
            }));
            if (empty($candidates)) {
                $candidates = $allProducts;
            }
            $product = $candidates[array_rand($candidates)];
            $usedRandomIds[] = (int)$product['id'];
        }

        $basePrice = $product ? (float)$product['base_price'] : 0;
        $discPrice = $product ? (float)$product['discount_price'] : 0;
        $currentPrice = ($discPrice > 0 && $discPrice < $basePrice) ? $discPrice : $basePrice;
        $discountPercent = ($basePrice > 0 && $discPrice > 0 && $discPrice < $basePrice)
            ? (int)round((($basePrice - $discPrice) / $basePrice) * 100)
            : 0;

        $rawImage = trim((string)($p['image'] ?? ''));
        if ($rawImage === '' && $product) {
            $rawImage = (string)($product['image_url'] ?? '');
        }
        $resolvedImage = getFoodImageUrl($rawImage);

        $customLink = trim((string)($p['cta_link'] ?? ''));
        if ($customLink !== '') {
            $ctaLink = (strpos($customLink, 'http') === 0) ? $customLink : getUrl(ltrim($customLink, '/'));
        } elseif ($product) {
            $ctaLink = getUrl('food-detail.php?id=' . (int)$product['id']);
        } else {
            $ctaLink = getUrl('foods.php');
        }

        $resolved[] = [
            'id'               => (string)($p['id'] ?? ('ad-popup-' . ($idx + 1))),
            'order'            => (int)($p['order'] ?? ($idx + 1)),
            'title'            => (string)($p['title'] ?? 'Ưu đãi món ngon hôm nay'),
            'subtitle'         => (string)($p['subtitle'] ?? ''),
            'badge'            => (string)($p['badge'] ?? 'HOT DEAL'),
            'image'            => $resolvedImage,
            'cta_text'         => trim((string)($p['cta_text'] ?? '')) ?: 'Đặt Món Ngay',
            'cta_link'         => $ctaLink,
            'product_id'       => $product ? (int)$product['id'] : 0,
            'product_name'     => $product ? (string)$product['name'] : '',
            'category_name'    => $product ? (string)($product['category_name'] ?? '') : '',
            'prep_time'        => $product ? (int)($product['prep_time_minutes'] ?? 15) : 15,
            'price_formatted'  => $currentPrice > 0 ? formatVND($currentPrice) : '',
            'original_formatted' => ($discountPercent > 0 && $basePrice > 0) ? formatVND($basePrice) : '',
            'discount_percent' => $discountPercent,
        ];
    }

    return [
        'frequency' => $config['frequency'],
        'delay_ms'  => $config['delay_ms'],
        'popups'    => $resolved,
    ];
}
