<?php
/**
 * FASTFOOD - Các hàm tiện ích hỗ trợ
 */

function formatVND($amount) {
    return number_format((float)($amount ?? 0), 0, ',', '.') . ' đ';
}

function escapeHtml($str) {
    return htmlspecialchars((string)($str ?? ''), ENT_QUOTES, 'UTF-8');
}

function getAssetUrl($path) {
    $cleanPath = ltrim($path, '/');
    $url = BASE_URL . '/' . $cleanPath;
    if (preg_match('/\.(css|js)$/i', $cleanPath)) {
        $fullPath = ROOT_PATH . '/' . $cleanPath;
        if (file_exists($fullPath)) {
            $url .= '?v=' . filemtime($fullPath);
        }
    }
    return $url;
}

/**
 * Resolve user avatar URL across root-served and subdirectory-served environments.
 */
function getAvatarUrl(?string $avatarUrl, string $fallback = 'https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?w=160&auto=format&fit=crop&q=80'): string {
    $raw = trim((string)($avatarUrl ?? ''));
    if ($raw === '') {
        return $fallback;
    }
    if (preg_match('#^((https?:)?//|data:image/)#i', $raw)) {
        return $raw;
    }
    return getAssetUrl(ltrim($raw, '/'));
}

/**
 * Validate and store an uploaded profile avatar file under uploads/avatars/.
 */
function processProfileAvatarUpload(array $file, int $userId, ?string $oldAvatarUrl = null): array {
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => false, 'error' => 'Vui lòng chọn tệp hình ảnh để tải lên.'];
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        return ['success' => false, 'error' => 'Dung lượng ảnh vượt quá giới hạn cho phép (tối đa 5MB).'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Lỗi tải ảnh lên máy chủ (mã lỗi ' . (int)$file['error'] . ').'];
    }

    $maxSize = 5 * 1024 * 1024;
    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxSize) {
        return ['success' => false, 'error' => 'Dung lượng hình ảnh không hợp lệ (tối đa 5MB).'];
    }

    $tmpPath = $file['tmp_name'] ?? '';
    if (!$tmpPath || !is_uploaded_file($tmpPath)) {
        return ['success' => false, 'error' => 'Tệp ảnh tải lên không hợp lệ.'];
    }

    $origName = (string)($file['name'] ?? '');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if (!in_array($ext, $allowedExts, true)) {
        return ['success' => false, 'error' => 'Định dạng ảnh không được hỗ trợ. Vui lòng chọn JPG, PNG, WebP hoặc GIF.'];
    }

    $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
    $mimeType = $finfo ? (string)finfo_file($finfo, $tmpPath) : '';
    if ($finfo) {
        finfo_close($finfo);
    }
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if ($mimeType !== '' && !in_array($mimeType, $allowedMimes, true)) {
        return ['success' => false, 'error' => 'Loại tệp hình ảnh không hợp lệ.'];
    }

    $imgInfo = @getimagesize($tmpPath);
    if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
        return ['success' => false, 'error' => 'Tệp tin bị hỏng hoặc không phải hình ảnh hợp lệ.'];
    }

    $uploadDir = ROOT_PATH . '/uploads/avatars';
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        return ['success' => false, 'error' => 'Không thể khởi tạo thư mục lưu ảnh đại diện.'];
    }

    $htaccessPath = $uploadDir . '/.htaccess';
    if (!file_exists($htaccessPath)) {
        @file_put_contents($htaccessPath, "<FilesMatch \"(?i)\\.(php|phtml|php3|php4|php5|php7|php8|phar|inc|pl|py|cgi|sh|bash|exe|bat|cmd)$\">\n    Order Deny,Allow\n    Deny from all\n</FilesMatch>\nOptions -Indexes\n");
    }

    $safeExt = ($ext === 'jpeg') ? 'jpg' : $ext;
    $fileName = 'avatar_' . $userId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $safeExt;
    $destPath = $uploadDir . '/' . $fileName;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['success' => false, 'error' => 'Không thể lưu ảnh đại diện lên hệ thống.'];
    }

    if ($oldAvatarUrl) {
        $oldClean = ltrim(str_replace('\\', '/', trim($oldAvatarUrl)), '/');
        if (preg_match('#^uploads/avatars/[a-zA-Z0-9._-]+$#', $oldClean) && $oldClean !== ('uploads/avatars/' . $fileName)) {
            $oldFullPath = ROOT_PATH . '/' . $oldClean;
            if (is_file($oldFullPath)) {
                @unlink($oldFullPath);
            }
        }
    }

    $relativeUrl = 'uploads/avatars/' . $fileName;
    return [
        'success'      => true,
        'relative_url' => $relativeUrl,
        'full_url'     => getAssetUrl($relativeUrl),
        'file_name'    => $fileName,
    ];
}

function getFoodImageUrl($img) {
    $placeholder = BASE_URL . '/assets/images/foods/banh-mi-chao.jpg';
    if (empty($img)) {
        return $placeholder;
    }
    if (preg_match('#^(https?://|//|data:image/)#i', $img)) {
        return $img;
    }
    $clean = ltrim($img, '/');
    if (strpos($clean, 'assets/') === 0 || strpos($clean, 'frontend/') === 0 || strpos($clean, 'uploads/') === 0) {
        return BASE_URL . '/' . $clean;
    }
    return BASE_URL . '/assets/images/foods/' . $clean;
}

/**
 * Lấy danh sách tất cả hình ảnh của 1 món ăn (ảnh chính trước, sau đó đến ảnh phụ).
 */
function getProductGalleryImages(PDO $db, int $productId, ?string $primaryFallback = null): array {
    $urls = [];
    $seen = [];

    $pushUrl = static function (?string $raw) use (&$urls, &$seen): void {
        $raw = trim((string)$raw);
        if ($raw === '') {
            return;
        }
        $resolved = getFoodImageUrl($raw);
        if (isset($seen[$resolved])) {
            return;
        }
        $seen[$resolved] = true;
        $urls[] = [
            'raw' => $raw,
            'url' => $resolved,
        ];
    };

    if ($primaryFallback) {
        $pushUrl($primaryFallback);
    }

    if ($productId > 0) {
        try {
            $stmt = $db->prepare("SELECT image_url FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, display_order ASC, id ASC");
            $stmt->execute([$productId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $imgUrl) {
                $pushUrl($imgUrl);
            }
        } catch (Exception $e) {}
    }

    if (empty($urls)) {
        $pushUrl('/assets/images/foods/banh-mi-chao.jpg');
    }

    return $urls;
}

function getUrl($path = '') {
    $cleanPath = ltrim($path, '/');
    $url = BASE_URL . ($cleanPath ? '/' . $cleanPath : '');

    // Tự động duy trì tham số tab để phân lập phiên giữa các tab
    if (!empty($_GET['tab'])) {
        $sep = (strpos($url, '?') !== false) ? '&' : '?';
        $url .= $sep . 'tab=' . urlencode($_GET['tab']);
    }

    return $url;
}

/**
 * Format date time sang định dạng Việt Nam
 */
function formatDateTimeVN($datetimeStr) {
    if (!$datetimeStr) return '';
    try {
        $dt = new DateTime($datetimeStr);
        $dt->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'));
        return $dt->format('d/m/Y H:i');
    } catch (Exception $e) {
        return (string)$datetimeStr;
    }
}

function getLifetimeOrderStats(PDO $db): array {
    $orders = $db->query("
        SELECT COUNT(*) AS total_orders,
               SUM(CASE WHEN LOWER(order_status) = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_orders,
               SUM(CASE WHEN LOWER(order_status) IN ('completed', 'delivered') THEN 1 ELSE 0 END) AS completed_orders,
               SUM(CASE WHEN LOWER(order_status) <> 'cancelled' THEN 1 ELSE 0 END) AS valid_orders,
               SUM(CASE WHEN LOWER(order_status) <> 'cancelled' THEN COALESCE(total_amount, 0) ELSE 0 END) AS total_revenue,
               SUM(CASE WHEN LOWER(order_status) IN ('completed', 'delivered') THEN COALESCE(total_amount, 0) ELSE 0 END) AS completed_revenue
        FROM orders
    ")->fetch(PDO::FETCH_ASSOC) ?: [];

    $itemsSold = (int)$db->query("
        SELECT COALESCE(SUM(oi.quantity), 0)
        FROM order_items oi
        INNER JOIN orders o ON o.id = oi.order_id
        WHERE LOWER(o.order_status) <> 'cancelled'
    ")->fetchColumn();

    $totalOrders = (int)($orders['total_orders'] ?? 0);
    $validOrders = (int)($orders['valid_orders'] ?? 0);
    $cancelledOrders = (int)($orders['cancelled_orders'] ?? 0);
    $completedOrders = (int)($orders['completed_orders'] ?? 0);
    $totalRevenue = (int)($orders['total_revenue'] ?? 0);

    return [
        'totalOrders' => $totalOrders,
        'validOrders' => $validOrders,
        'cancelledOrders' => $cancelledOrders,
        'completedOrders' => $completedOrders,
        'totalRevenue' => $totalRevenue,
        'completedRevenue' => (int)($orders['completed_revenue'] ?? 0),
        'totalItemsSold' => $itemsSold,
        'avgOrderValue' => $validOrders > 0 ? (int)round($totalRevenue / $validOrders) : 0,
        'cancelRate' => $totalOrders > 0 ? (int)round(($cancelledOrders / $totalOrders) * 100) : 0,
        'completeRate' => $totalOrders > 0 ? (int)round(($completedOrders / $totalOrders) * 100) : 0,
    ];
}

/**
 * Lấy các món bán chạy nhất theo số lượng trong 30 ngày gần nhất.
 */
function getMonthlyBestSellers(PDO $db, int $limit = 5): array {
    $limit = max(1, $limit);
    $ordersStmt = $db->query("
        SELECT COUNT(*)
        FROM orders
        WHERE order_status <> 'cancelled'
          AND COALESCE(placed_at, created_at) >= DATE_SUB(NOW(), INTERVAL 30 DAY)
          AND COALESCE(placed_at, created_at) <= NOW()
    ");
    $totalOrders = (int)$ordersStmt->fetchColumn();

    $stmt = $db->query("
        SELECT p.*, r.name AS restaurant_name, c.name AS category_name,
               SUM(oi.quantity) AS monthly_sold_qty,
               COUNT(DISTINCT o.id) AS monthly_order_count
        FROM order_items oi
        INNER JOIN orders o ON o.id = oi.order_id
        INNER JOIN products p ON p.id = oi.product_id
        LEFT JOIN restaurants r ON p.restaurant_id = r.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE o.order_status <> 'cancelled'
          AND COALESCE(o.placed_at, o.created_at) >= DATE_SUB(NOW(), INTERVAL 30 DAY)
          AND COALESCE(o.placed_at, o.created_at) <= NOW()
          AND p.is_available = 1
        GROUP BY p.id
        ORDER BY monthly_sold_qty DESC, monthly_order_count DESC, SUM(oi.subtotal) DESC, p.id ASC
        LIMIT $limit
    ");
    $products = $stmt->fetchAll();
    foreach ($products as $idx => &$prod) {
        $prod['monthly_sold_qty'] = (int)$prod['monthly_sold_qty'];
        $prod['monthly_order_count'] = (int)$prod['monthly_order_count'];
        $prod['monthly_rank'] = $idx + 1;
    }
    unset($prod);

    // Nếu trong 30 ngày gần nhất chưa đủ $limit món khác nhau, bổ sung từ các món nổi bật / bán chạy trước đó
    if (count($products) < $limit) {
        $remain = $limit - count($products);
        $excludeIds = array_map(fn($p) => (int)$p['id'], $products);
        $notInSql = !empty($excludeIds) ? ' AND p.id NOT IN (' . implode(',', $excludeIds) . ')' : '';

        $fallbackStmt = $db->query("
            SELECT p.*, r.name AS restaurant_name, c.name AS category_name,
                   0 AS monthly_sold_qty,
                   0 AS monthly_order_count,
                   COALESCE(SUM(CASE WHEN o.order_status <> 'cancelled' THEN oi.quantity ELSE 0 END), 0) AS all_time_sold
            FROM products p
            LEFT JOIN restaurants r ON p.restaurant_id = r.id
            LEFT JOIN categories c ON p.category_id = c.id
            LEFT JOIN order_items oi ON oi.product_id = p.id
            LEFT JOIN orders o ON o.id = oi.order_id
            WHERE p.is_available = 1
              $notInSql
            GROUP BY p.id
            ORDER BY all_time_sold DESC, p.is_featured DESC, p.rating_avg DESC, p.id ASC
            LIMIT $remain
        ");
        $fallbackProducts = $fallbackStmt->fetchAll();
        foreach ($fallbackProducts as $fbProd) {
            $fbProd['monthly_sold_qty'] = 0;
            $fbProd['monthly_order_count'] = 0;
            $fbProd['monthly_rank'] = 0;
            $products[] = $fbProd;
        }
    }

    return [
        'products'     => $products,
        'period_start' => date('Y-m-d', strtotime('-30 days')),
        'period_end'   => date('Y-m-d'),
        'total_orders' => $totalOrders,
    ];
}

/**
 * Render thẻ món ăn chuẩn thiết kế đồng bộ chiều cao và giao diện
 */
function renderProductCard($p, array $opts = []) {
    $buyNowIcon = !empty($opts['buy_now_icon']) ? (string)$opts['buy_now_icon'] : 'plus';
    $id = (int)($p['id'] ?? 0);
    $name = $p['name'] ?? 'Món ăn ngon';
    $basePrice = (float)($p['base_price'] ?? ($p['price'] ?? 0));
    $discountPrice = !empty($p['discount_price']) ? (float)$p['discount_price'] : 0;
    $hasDiscount = $discountPrice > 0 && $discountPrice < $basePrice;
    $currentPrice = $hasDiscount ? $discountPrice : $basePrice;
    $discountPct = $hasDiscount ? round((($basePrice - $discountPrice) / $basePrice) * 100) : 0;
    
    $rawImg = !empty($p['image_url']) ? $p['image_url'] : (!empty($p['image']) ? $p['image'] : '');
    $imgUrl = escapeHtml(getFoodImageUrl($rawImg));
    
    $category = !empty($p['category_name']) ? $p['category_name'] : (!empty($p['category']) ? $p['category'] : 'FASTFOOD');
    $ratingCount = (int)($p['rating_count'] ?? 0);
    $ratingAvgVal = (float)($p['rating_avg'] ?? 0);
    if ($ratingCount > 0 && $ratingAvgVal > 0) {
        $ratingDisplay = '★ ' . number_format($ratingAvgVal, 1) . ' <span style="color:var(--text-muted); font-weight:500;">(' . $ratingCount . ')</span>';
    } elseif (!empty($p['rating']) && (float)$p['rating'] > 0) {
        $ratingDisplay = '★ ' . number_format((float)$p['rating'], 1);
    } else {
        $ratingDisplay = '★ 0.0 <span style="color:var(--text-muted); font-weight:500;">(0)</span>';
    }
    $prepTime = !empty($p['prep_time_minutes']) ? $p['prep_time_minutes'] . ' phút' : '15-20 phút';
    $detailUrl = getUrl('food-detail.php?id=' . $id);
    
    $monthlyRank = (int)($p['monthly_rank'] ?? 0);
    $monthlySoldQty = (int)($p['monthly_sold_qty'] ?? 0);
    $showRankBadge = ($monthlyRank > 0 && $monthlySoldQty > 0);
    
    ob_start();
    ?>
    <div class="product-card" data-product-id="<?= $id ?>" data-category-id="<?= (int)($p['category_id'] ?? 0) ?>" data-category="<?= escapeHtml($category) ?>">
      <div class="product-thumb-wrap">
        <a href="<?= $detailUrl ?>" style="display:block; width:100%; height:100%;">
          <img src="<?= $imgUrl ?>" alt="<?= escapeHtml($name) ?>" class="product-thumb" loading="lazy" referrerpolicy="no-referrer" onerror="this.onerror=null; this.src='<?= getAssetUrl('assets/images/foods/banh-mi-chao.jpg') ?>';">
        </a>
        <?php if ($showRankBadge): ?>
          <span class="product-tag-rank rank-<?= min($monthlyRank, 3) ?>" title="Xếp hạng bán chạy trong 30 ngày gần nhất">Top <?= $monthlyRank ?> • Đã bán <?= number_format($monthlySoldQty) ?></span>
        <?php endif; ?>
        <?php if ($hasDiscount): ?>
          <span class="product-tag-discount<?= $showRankBadge ? ' is-right' : '' ?>">-<?= $discountPct ?>%</span>
        <?php endif; ?>
        <span class="product-tag-time"><?= ffIcon('clock', 12) ?> <?= $prepTime ?></span>
      </div>
      <div class="product-info">
        <div class="product-meta-row">
          <span class="product-category-name" title="<?= escapeHtml($category) ?>"><?= escapeHtml($category) ?></span>
          <span class="product-rating"><?= $ratingDisplay ?></span>
        </div>
        <a href="<?= $detailUrl ?>" class="product-title" title="<?= escapeHtml($name) ?>">
          <?= escapeHtml($name) ?>
        </a>
        <div class="product-bottom-row">
          <div class="product-price-box">
            <span class="product-price"><?= formatVND($currentPrice) ?></span>
            <?php if ($hasDiscount): ?>
              <span class="product-old-price"><?= formatVND($basePrice) ?></span>
            <?php endif; ?>
          </div>
          <div class="product-actions-group">
            <button type="button" class="btn-buy-now-icon" onclick="buyNowProduct(<?= $id ?>)" title="Mua ngay" aria-label="Mua ngay"><?= ffIcon($buyNowIcon, 16) ?></button>
            <button type="button" class="btn-add-cart" onclick="addToCart(<?= $id ?>)" title="Thêm vào giỏ hàng" aria-label="Thêm vào giỏ hàng"><?= ffIcon('cart', 15) ?></button>
          </div>
        </div>
        <div class="product-fav-row">
          <button type="button" class="favorite-btn product-fav-btn" data-id="<?= $id ?>" onclick="toggleFavorite(<?= $id ?>, this)" title="Yêu thích món này" aria-label="Yêu thích món này">
            <?= ffIcon('heart', 14, 'fav-heart-svg') ?>
            <span>Yêu thích</span>
          </button>
        </div>
      </div>
    </div>
    <?php
    return ob_get_clean();
}

function ensureUserFavoritesSchema(PDO $db): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS user_favorites (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            product_id INT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_user_product (user_id, product_id),
            INDEX idx_uf_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {}
}

/**
 * Suy luận Kích cỡ (Size), Toppings và Khẩu vị chuẩn xác dựa trên TÊN sản phẩm trước, danh mục sau.
 */
function resolveProductOptions(array $product): array {
    $rawOpts = $product['options'] ?? null;
    if (!empty($rawOpts)) {
        $decoded = is_array($rawOpts) ? $rawOpts : json_decode((string)$rawOpts, true);
        if (is_array($decoded) && (!empty($decoded['sizes']) || !empty($decoded['toppings']) || !empty($decoded['attributes']))) {
            return $decoded;
        }
    }

    $name = trim((string)($product['name'] ?? ''));
    $pLow = mb_strtolower($name, 'UTF-8');
    $cLow = mb_strtolower(trim((string)($product['category_name'] ?? '')), 'UTF-8');

    $hasAny = static function (string $haystack, array $needles): bool {
        foreach ($needles as $n) {
            if (mb_strpos($haystack, $n, 0, 'UTF-8') !== false) {
                return true;
            }
        }
        return false;
    };

    // 1. Xác định nhóm món theo TÊN sản phẩm trước
    $type = 'rice';
    if ($hasAny($pLow, ['coca', 'pepsi', '7up', 'sprite', 'fanta', 'sting', 'redbull', 'nước ngọt', 'nước suối', 'nước khoáng', 'soda'])) {
        $type = 'soda';
    } elseif ($hasAny($pLow, ['cà phê', 'coffee', 'espresso', 'americano', 'latte', 'cappuccino', 'bạc xỉu', 'cold brew', 'mocha'])) {
        $type = 'coffee';
    } elseif ($hasAny($pLow, ['nước ép', 'nước cam', 'sinh tố', 'smoothie', 'sữa bắp', 'sữa đậu', 'sữa hạt', 'sữa chua', 'yaourt', 'yogurt'])) {
        $type = 'juice';
    } elseif ($hasAny($pLow, ['trà sữa', 'trà đen', 'trà xanh', 'trà ô long', 'trà oolong', 'trà đào', 'trà vải', 'trà chanh', 'trà tắc', 'trà xoài', 'trà bưởi', 'trà hoa', 'trà gừng', 'trà táo', 'trà sâm', 'hồng trà', 'lục trà', 'matcha', 'macchiato', 'boba', 'milk tea']) && !$hasAny($pLow, ['croffle', 'bánh', 'tiramisu', 'cheesecake', 'mousse'])) {
        $type = 'tea';
    } elseif ($hasAny($pLow, ['pizza', 'calzone'])) {
        $type = 'pizza';
    } elseif ($hasAny($pLow, ['mì ý', 'mỳ ý', 'spaghetti', 'pasta', 'lasagna', 'fettuccine', 'ravioli', 'nui đút lò', 'nui sốt'])) {
        $type = 'pasta';
    } elseif ($hasAny($pLow, ['burger', 'hamburger', 'cheeseburger', 'whopper'])) {
        $type = 'burger';
    } elseif ($hasAny($pLow, ['gà rán', 'cánh gà', 'đùi gà', 'gà giòn', 'gà sốt', 'gà viên', 'nugget', 'popcorn gà', 'da gà'])) {
        $type = 'chicken';
    } elseif ($hasAny($pLow, ['sushi', 'sashimi', 'maki', 'nigiri', 'cơm cuộn', 'california roll', 'cá hồi', 'cá ngừ'])) {
        $type = 'sushi';
    } elseif ($hasAny($pLow, ['salad', 'healthy', 'poke', 'ức gà áp chảo', 'bò nướng dầu giấm'])) {
        $type = 'salad';
    } elseif ($hasAny($pLow, ['tàu hũ', 'chè ', 'kem tươi', 'kem ốc', 'kem que', 'kem socola', 'kem vani', 'tiramisu', 'cheesecake', 'mousse', 'bánh flan', 'panna cotta', 'croffle', 'donut', 'cookie', 'bánh tart', 'cheese tart'])) {
        $type = 'dessert';
    } elseif ($hasAny($pLow, ['bánh mì']) && !$hasAny($pLow, ['bơ tỏi'])) {
        $type = 'banh_mi';
    } elseif ($hasAny($pLow, ['phở', 'bún', 'hủ tiếu', 'mì quảng', 'miến', 'bánh canh', 'cháo', 'súp ', 'ramen', 'udon'])) {
        $type = 'noodle';
    } elseif ($hasAny($pLow, ['khoai tây', 'bắp xào', 'bánh tráng', 'phô mai que', 'cá viên', 'bò viên', 'nem chua', 'chả giò', 'xúc xích', 'takoyaki', 'gà lắc', 'bánh bèo', 'bánh xèo'])) {
        $type = 'snack';
    } elseif ($hasAny($pLow, ['cơm', 'xôi'])) {
        $type = 'rice';
    } elseif ($hasAny($cLow, ['trà sữa', 'đồ uống'])) {
        $type = 'tea';
    } elseif ($hasAny($cLow, ['cà phê'])) {
        $type = 'coffee';
    } elseif ($hasAny($cLow, ['burger', 'gà'])) {
        $type = 'burger';
    } elseif ($hasAny($cLow, ['pizza', 'mỳ', 'mì'])) {
        $type = 'pizza';
    } elseif ($hasAny($cLow, ['sushi', 'nhật'])) {
        $type = 'sushi';
    } elseif ($hasAny($cLow, ['salad', 'healthy'])) {
        $type = 'salad';
    } elseif ($hasAny($cLow, ['ăn vặt', 'bánh'])) {
        $type = 'snack';
    }

    // 2. Xây dựng Toppings & Attributes đúng với loại món vừa nhận diện từ tên
    $toppings = [];
    $attributes = [];
    $defaultSizes = [];

    switch ($type) {
        case 'soda':
            $defaultSizes = [
                ['name' => 'Ly Tiêu Chuẩn (330ml)', 'price' => 0, 'is_default' => true],
                ['name' => 'Ly Lớn (500ml)', 'price' => 6000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Thêm lát chanh tươi', 'price' => 3000],
                ['name' => 'Thêm xí muội / tắc thơm', 'price' => 5000],
            ];
            $attributes = [
                ['name' => 'Lượng đá', 'options' => ['100% đá (Chuẩn)', 'Ít đá', 'Ướp lạnh không đá']],
            ];
            break;

        case 'coffee':
            $defaultSizes = [
                ['name' => 'Size M (350ml)', 'price' => 0, 'is_default' => true],
                ['name' => 'Size L (500ml)', 'price' => 8000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Thêm lớp kem muối béo mặn', 'price' => 8000],
                ['name' => 'Thêm 1 shot Espresso đậm vị', 'price' => 10000],
                ['name' => 'Thêm cốt dừa béo thơm', 'price' => 7000],
                ['name' => 'Thạch cà phê giòn thơm', 'price' => 6000],
            ];
            $attributes = [
                ['name' => 'Lượng đường', 'options' => ['100% đường (Chuẩn)', '70% đường', '50% đường', 'Ít ngọt / Không đường']],
                ['name' => 'Lượng đá', 'options' => ['100% đá (Chuẩn)', '50% đá (Ít đá)', 'Không đá']],
            ];
            break;

        case 'juice':
            $defaultSizes = [
                ['name' => 'Size M (500ml)', 'price' => 0, 'is_default' => true],
                ['name' => 'Size L (700ml)', 'price' => 8000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Hạt chia hữu cơ thanh mát', 'price' => 5000],
                ['name' => 'Thạch nha đam tươi giòn', 'price' => 5000],
                ['name' => 'Thêm mật ong rừng nguyên chất', 'price' => 6000],
            ];
            $attributes = [
                ['name' => 'Lượng đường', 'options' => ['100% đường (Chuẩn)', '70% đường', '50% đường', 'Không đường']],
                ['name' => 'Lượng đá', 'options' => ['100% đá (Chuẩn)', '50% đá (Ít đá)', 'Không đá']],
            ];
            break;

        case 'tea':
            $defaultSizes = [
                ['name' => 'Size M (500ml)', 'price' => 0, 'is_default' => true],
                ['name' => 'Size L (700ml)', 'price' => 8000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Trân châu đường đen dẻo', 'price' => 6000],
                ['name' => 'Kem cheese mặn béo ngậy', 'price' => 10000],
                ['name' => 'Thạch nha đam thanh mát', 'price' => 5000],
                ['name' => 'Pudding trứng mịn màng', 'price' => 7000],
                ['name' => 'Thạch dừa sần sật', 'price' => 5000],
            ];
            $attributes = [
                ['name' => 'Lượng đường', 'options' => ['100% đường (Chuẩn)', '70% đường', '50% đường', '30% đường', 'Không đường']],
                ['name' => 'Lượng đá', 'options' => ['100% đá (Chuẩn)', '50% đá (Ít đá)', 'Không đá']],
            ];
            break;

        case 'pizza':
            $defaultSizes = [
                ['name' => 'Cỡ Nhỏ (6 inch)', 'price' => 0, 'is_default' => true],
                ['name' => 'Cỡ Vừa (9 inch)', 'price' => 35000, 'is_default' => false],
                ['name' => 'Cỡ Lớn (12 inch)', 'price' => 70000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Gấp đôi phô mai Mozzarella', 'price' => 15000],
                ['name' => 'Thêm xúc xích Pepperoni cay', 'price' => 18000],
                ['name' => 'Viền xúc xích phô mai', 'price' => 25000],
            ];
            $attributes = [
                ['name' => 'Đế bánh Pizza', 'options' => ['Đế vừa truyền thống', 'Đế mỏng giòn rụm', 'Đế dày xốp mềm']],
            ];
            break;

        case 'pasta':
            $defaultSizes = [
                ['name' => 'Phần Tiêu Chuẩn', 'price' => 0, 'is_default' => true],
                ['name' => 'Phần Lớn (Gấp rưỡi Mì & Sốt)', 'price' => 18000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Gấp đôi phô mai Parmesan', 'price' => 12000],
                ['name' => 'Thêm phô mai Mozzarella đút lò', 'price' => 15000],
                ['name' => 'Thêm bánh mì bơ tỏi ăn kèm', 'price' => 15000],
            ];
            $attributes = [
                ['name' => 'Khẩu vị sốt', 'options' => ['Truyền thống Ý', 'Nhiều sốt kem béo', 'Cay nhẹ ớt bột']],
            ];
            break;

        case 'burger':
            $defaultSizes = [
                ['name' => 'Cỡ Vừa (Regular)', 'price' => 0, 'is_default' => true],
                ['name' => 'Cỡ Lớn (Up-size)', 'price' => 15000, 'is_default' => false],
                ['name' => 'Double Nhân Đôi (Siêu To)', 'price' => 25000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Thêm phô mai lát Cheddar', 'price' => 10000],
                ['name' => 'Thịt ba chỉ xông khói Bacon', 'price' => 15000],
                ['name' => 'Thêm trứng ốp la', 'price' => 8000],
                ['name' => 'Khoai tây chiên nhỏ đi kèm', 'price' => 15000],
            ];
            $attributes = [
                ['name' => 'Khẩu vị', 'options' => ['Chuẩn vị', 'Ít sốt / Không hành tây', 'Thêm sốt cay']],
            ];
            break;

        case 'chicken':
            $defaultSizes = [
                ['name' => 'Phần Tiêu Chuẩn', 'price' => 0, 'is_default' => true],
                ['name' => 'Phần Lớn (+ Thêm gà)', 'price' => 22000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Thêm sốt phô mai tan chảy', 'price' => 10000],
                ['name' => 'Khoai tây chiên giòn', 'price' => 15000],
                ['name' => 'Salad bắp cải Coleslaw', 'price' => 10000],
            ];
            $attributes = [
                ['name' => 'Hương vị', 'options' => ['Giòn truyền thống', 'Sốt cay Hàn Quốc', 'Lắc phô mai (+0đ)']],
            ];
            break;

        case 'sushi':
            $defaultSizes = [
                ['name' => 'Phần Tiêu Chuẩn', 'price' => 0, 'is_default' => true],
                ['name' => 'Phần Đặc Biệt (Gấp rưỡi)', 'price' => 25000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Thêm trứng cá hồi Tobiko', 'price' => 20000],
                ['name' => 'Súp Miso rong biển nóng', 'price' => 12000],
                ['name' => 'Gừng hồng chua ngọt Nhật', 'price' => 6000],
            ];
            $attributes = [
                ['name' => 'Wasabi & Nước tương', 'options' => ['Wasabi vừa (Chuẩn)', 'Nhiều Wasabi', 'Không lấy Wasabi']],
            ];
            break;

        case 'salad':
            $defaultSizes = [
                ['name' => 'Phần Tiêu Chuẩn', 'price' => 0, 'is_default' => true],
                ['name' => 'Phần Lớn (Tăng Protein)', 'price' => 20000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Thêm trứng gà luộc lòng đào', 'price' => 8000],
                ['name' => 'Thêm sốt mè rang Nhật Bản', 'price' => 6000],
                ['name' => 'Thêm hạt hạnh nhân / granola giòn', 'price' => 10000],
            ];
            $attributes = [
                ['name' => 'Sốt trộn Salad', 'options' => ['Sốt mè rang', 'Sốt dầu giấm Balsamic', 'Để riêng nước sốt']],
            ];
            break;

        case 'dessert':
            $defaultSizes = [
                ['name' => 'Phần Tiêu Chuẩn', 'price' => 0, 'is_default' => true],
                ['name' => 'Phần Lớn (+ Thêm phần)', 'price' => 10000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Thêm trân châu đường đen dẻo', 'price' => 6000],
                ['name' => 'Thêm nước cốt dừa béo thơm', 'price' => 6000],
                ['name' => 'Thêm hạt hạnh nhân / dừa khô giòn', 'price' => 7000],
            ];
            $attributes = [
                ['name' => 'Độ ngọt', 'options' => ['Ngọt vừa (Chuẩn)', 'Ít ngọt', 'Thêm đá riêng']],
            ];
            break;

        case 'banh_mi':
            $defaultSizes = [
                ['name' => 'Ổ Tiêu Chuẩn', 'price' => 0, 'is_default' => true],
                ['name' => 'Ổ Đặc Biệt (Thêm nhân)', 'price' => 12000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Thêm trứng ốp la lòng đào', 'price' => 8000],
                ['name' => 'Thêm pate gan & bơ trứng', 'price' => 8000],
                ['name' => 'Thêm chả lụa / thịt nguội', 'price' => 10000],
            ];
            $attributes = [
                ['name' => 'Khẩu vị', 'options' => ['Đầy đủ đồ chua & ớt', 'Không cay / Không ớt', 'Nướng giòn rụm']],
            ];
            break;

        case 'noodle':
            $defaultSizes = [
                ['name' => 'Tô Tiêu Chuẩn', 'price' => 0, 'is_default' => true],
                ['name' => 'Tô Đặc Biệt (Thêm thịt)', 'price' => 15000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Thêm thịt / chả ăn kèm', 'price' => 15000],
                ['name' => 'Thêm trứng chần / trứng cút', 'price' => 8000],
                ['name' => 'Thêm bánh phở / bún', 'price' => 7000],
                ['name' => 'Quẩy giòn ăn kèm', 'price' => 6000],
            ];
            $attributes = [
                ['name' => 'Hành & Rau', 'options' => ['Đầy đủ hành ngò', 'Ít hành', 'Không hành lá']],
                ['name' => 'Mức độ cay', 'options' => ['Không cay', 'Cay vừa', 'Cay nhiều']],
            ];
            break;

        case 'snack':
            $defaultSizes = [
                ['name' => 'Phần Vừa', 'price' => 0, 'is_default' => true],
                ['name' => 'Phần Lớn (+ Thêm phần)', 'price' => 12000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Thêm phô mai lắc / sốt phô mai', 'price' => 8000],
                ['name' => 'Thêm sốt chấm đặc biệt FASTFOOD', 'price' => 5000],
                ['name' => 'Thêm chà bông / hành phi', 'price' => 6000],
            ];
            $attributes = [
                ['name' => 'Khẩu vị', 'options' => ['Chuẩn vị nguyên bản', 'Cay nhẹ', 'Để riêng nước sốt']],
            ];
            break;

        default: // rice
            $defaultSizes = [
                ['name' => 'Hộp Tiêu Chuẩn', 'price' => 0, 'is_default' => true],
                ['name' => 'Suất Lớn (+ Cơm & Thịt)', 'price' => 10000, 'is_default' => false],
                ['name' => 'Suất Đặc Biệt Siêu No', 'price' => 20000, 'is_default' => false],
            ];
            $toppings = [
                ['name' => 'Trứng ốp la lòng đào', 'price' => 8000],
                ['name' => 'Chả trứng / Chả lụa thơm', 'price' => 10000],
                ['name' => 'Canh rong biển súp ấm', 'price' => 12000],
                ['name' => 'Thêm cơm trắng dẻo thơm', 'price' => 5000],
            ];
            $attributes = [
                ['name' => 'Mức độ cay', 'options' => ['Không cay', 'Cay vừa', 'Cay nhiều']],
                ['name' => 'Ghi chú chế biến', 'options' => ['Đầy đủ mỡ hành', 'Ít mỡ hành', 'Không hành lá']],
            ];
            break;
    }

    // 3. Khớp kích cỡ GỐC (is_default = true, price = 0) theo đúng thông số ghi trên TÊN sản phẩm
    $sizes = $defaultSizes;
    if (preg_match('/size\s*xl/iu', $pLow)) {
        $sizes = [
            ['name' => 'Size XL (1000ml)', 'price' => 0, 'is_default' => true],
        ];
    } elseif (preg_match('/size\s*l\b/iu', $pLow)) {
        $sizes = [
            ['name' => 'Size L (700ml)', 'price' => 0, 'is_default' => true],
            ['name' => 'Size XL (1000ml)', 'price' => 10000, 'is_default' => false],
        ];
    } elseif (preg_match('/ly\s*lớn\s*700\s*ml/iu', $pLow)) {
        $sizes = [
            ['name' => 'Ly Lớn (700ml)', 'price' => 0, 'is_default' => true],
            ['name' => 'Ly Khổng Lồ (1000ml)', 'price' => 10000, 'is_default' => false],
        ];
    } elseif (preg_match('/ly\s*lớn\s*500\s*ml/iu', $pLow)) {
        $sizes = [
            ['name' => 'Ly Lớn (500ml)', 'price' => 0, 'is_default' => true],
            ['name' => 'Ly Khổng Lồ (700ml)', 'price' => 8000, 'is_default' => false],
        ];
    } elseif (preg_match('/12\s*inch/iu', $pLow)) {
        $sizes = [
            ['name' => 'Cỡ Lớn (12 inch)', 'price' => 0, 'is_default' => true],
            ['name' => 'Cỡ Siêu Lớn (14 inch)', 'price' => 35000, 'is_default' => false],
        ];
    } elseif (preg_match('/9\s*inch/iu', $pLow)) {
        $sizes = [
            ['name' => 'Cỡ Vừa (9 inch)', 'price' => 0, 'is_default' => true],
            ['name' => 'Cỡ Lớn (12 inch)', 'price' => 35000, 'is_default' => false],
        ];
    } elseif (preg_match('/6\s*inch/iu', $pLow)) {
        $sizes = [
            ['name' => 'Cỡ Nhỏ (6 inch)', 'price' => 0, 'is_default' => true],
            ['name' => 'Cỡ Vừa (9 inch)', 'price' => 35000, 'is_default' => false],
            ['name' => 'Cỡ Lớn (12 inch)', 'price' => 70000, 'is_default' => false],
        ];
    } elseif (preg_match('/(suất|phần|ổ)\s*đặc\s*biệt/iu', $pLow)) {
        $sizes = [
            ['name' => 'Suất Đặc Biệt (Chuẩn)', 'price' => 0, 'is_default' => true],
            ['name' => 'Suất Siêu Lớn (+ Thêm phần)', 'price' => 18000, 'is_default' => false],
        ];
    } elseif (preg_match('/(\d+\s*(?:khoanh|miếng|lát\s*dày|lát|chiếc|cái|viên|cuốn))/iu', $name, $mCount)) {
        $countLabel = trim($mCount[1]);
        $sizes = [
            ['name' => "Phần Tiêu Chuẩn ({$countLabel})", 'price' => 0, 'is_default' => true],
            ['name' => 'Phần Lớn (Gấp rưỡi)', 'price' => 25000, 'is_default' => false],
        ];
    }

    return [
        'sizes'      => $sizes,
        'toppings'   => $toppings,
        'attributes' => $attributes,
    ];
}


