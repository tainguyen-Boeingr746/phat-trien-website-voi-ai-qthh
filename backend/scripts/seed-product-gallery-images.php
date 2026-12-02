<?php
/**
 * Idempotent seed script:
 * Đảm bảo TẤT CẢ sản phẩm đều có 3 hình ảnh hợp lệ (1 ảnh chính + 2 ảnh phụ cùng danh mục)
 * trong bảng `product_images`.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';

$db = getDB();

$isValidImg = static function (?string $url): bool {
    $url = trim((string)$url);
    if ($url === '') return false;
    if (preg_match('#^https?://#i', $url)) return true;
    $clean = '/' . ltrim($url, '/');
    if (strpos($clean, '/assets/') === 0 || strpos($clean, '/uploads/') === 0) {
        return is_file(ROOT_PATH . $clean);
    }
    return is_file(ROOT_PATH . '/assets/images/foods/' . ltrim($url, '/'));
};

$products = $db->query("SELECT id, category_id, image_url FROM products ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

// Gom pool ảnh hợp lệ theo từng category_id
$categoryPools = [];
$globalPool = [];
foreach ($products as $p) {
    $img = trim((string)($p['image_url'] ?? ''));
    if (!$isValidImg($img)) continue;
    $cid = (int)$p['category_id'];
    $categoryPools[$cid][$img] = $img;
    $globalPool[$img] = $img;
}

// Bổ sung ảnh cục bộ trong assets/images/foods vào globalPool nếu cần
foreach (glob(ROOT_PATH . '/assets/images/foods/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [] as $filePath) {
    $rel = '/assets/images/foods/' . basename($filePath);
    $globalPool[$rel] = $rel;
}

foreach ($categoryPools as $cid => $map) {
    $categoryPools[$cid] = array_values($map);
}
$globalList = array_values($globalPool);

$existingStmt = $db->prepare("SELECT id, image_url, is_primary, display_order FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, display_order ASC, id ASC");
$insertStmt = $db->prepare("INSERT INTO product_images (product_id, image_url, is_primary, display_order) VALUES (?, ?, ?, ?)");

$updatedProducts = 0;
$insertedRows = 0;

foreach ($products as $idx => $p) {
    $pid = (int)$p['id'];
    $cid = (int)$p['category_id'];
    $mainImg = trim((string)($p['image_url'] ?? ''));

    $existingStmt->execute([$pid]);
    $rows = $existingStmt->fetchAll(PDO::FETCH_ASSOC);

    $seen = [];
    $maxOrder = 0;
    $hasPrimary = false;
    foreach ($rows as $r) {
        $u = trim((string)$r['image_url']);
        if ($u !== '') $seen[$u] = true;
        if ((int)$r['is_primary'] === 1) $hasPrimary = true;
        $maxOrder = max($maxOrder, (int)$r['display_order']);
    }

    $addedForProduct = 0;
    if (!$hasPrimary && $mainImg !== '' && !isset($seen[$mainImg])) {
        $insertStmt->execute([$pid, $mainImg, 1, 1]);
        $seen[$mainImg] = true;
        $maxOrder = max($maxOrder, 1);
        $insertedRows++;
        $addedForProduct++;
    }

    $currentCount = count($seen);
    if ($currentCount < 3) {
        $pool = !empty($categoryPools[$cid]) ? $categoryPools[$cid] : $globalList;
        $poolCount = count($pool);
        $candidates = [];

        if ($poolCount > 0) {
            $offset = ($pid * 3 + $idx) % $poolCount;
            for ($k = 0; $k < $poolCount; $k++) {
                $cand = $pool[($offset + $k) % $poolCount];
                if (!isset($seen[$cand])) {
                    $candidates[] = $cand;
                }
                if (count($candidates) + $currentCount >= 3) {
                    break;
                }
            }
        }

        // Nếu pool danh mục ít ảnh quá thì bổ sung từ globalList
        if (count($candidates) + $currentCount < 3 && count($globalList) > 0) {
            $gCount = count($globalList);
            $gOffset = ($pid * 5) % $gCount;
            for ($k = 0; $k < $gCount; $k++) {
                $cand = $globalList[($gOffset + $k) % $gCount];
                if (!isset($seen[$cand]) && !in_array($cand, $candidates, true)) {
                    $candidates[] = $cand;
                }
                if (count($candidates) + $currentCount >= 3) {
                    break;
                }
            }
        }

        foreach ($candidates as $candUrl) {
            $maxOrder++;
            $insertStmt->execute([$pid, $candUrl, 0, $maxOrder]);
            $seen[$candUrl] = true;
            $insertedRows++;
            $addedForProduct++;
        }
    }

    if ($addedForProduct > 0) {
        $updatedProducts++;
    }
}

$minImgs = (int)$db->query("SELECT MIN(cnt) FROM (SELECT p.id, COUNT(pi.id) AS cnt FROM products p LEFT JOIN product_images pi ON pi.product_id = p.id GROUP BY p.id) t")->fetchColumn();
$totalRows = (int)$db->query("SELECT COUNT(*) FROM product_images")->fetchColumn();

echo "SEEDED_GALLERY: updated_products={$updatedProducts}, inserted_rows={$insertedRows}, total_product_images={$totalRows}, min_images_per_product={$minImgs}\n";
