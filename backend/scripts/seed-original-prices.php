<?php
/**
 * FASTFOOD - Seed giá gốc (base_price) & giá ưu đãi (discount_price) cho toàn bộ sản phẩm.
 * Giữ nguyên giá bán thực tế hiện tại làm discount_price, nâng base_price lên mức giá gốc hợp lý
 * (làm tròn đẹp theo nghìn đồng) để thẻ sản phẩm luôn hiển thị giá gốc gạch ngang & badge giảm %.
 *
 * Idempotent: chỉ cập nhật khi discount_price <= 0 hoặc discount_price >= base_price.
 */
require_once __DIR__ . '/../../config/database.php';

$db = getDB();

// Giá gốc chuẩn theo bảng Best Sellers gốc
$explicitBasePrices = [
    1 => 89000,   // 69.000 đ -> gốc 89.000 đ (-22%)
    2 => 109000,  // 89.000 đ -> gốc 109.000 đ (-18%)
    3 => 125000,  // 99.000 đ -> gốc 125.000 đ (-21%)
    5 => 89000,   // 75.000 đ -> gốc 89.000 đ (-16%)
    6 => 169000,  // 139.000 đ -> gốc 169.000 đ (-18%)
];

/**
 * Tính giá gốc hợp lý (chia hết cho 1.000đ) từ giá bán hiện tại.
 */
function computeCleanOriginalPrice(int $id, int $sellPrice): int
{
    if ($sellPrice <= 0) {
        return 0;
    }

    // Mức cộng thêm tự nhiên theo phân khúc giá (15% - 25%)
    $pctChoices = [18, 20, 22, 16, 25];
    $pct = $pctChoices[$id % count($pctChoices)];

    $raw = (int) round(($sellPrice * (100 + $pct)) / 100);
    // Làm tròn đẹp lên bội số 1.000đ
    $rounded = (int) (ceil($raw / 1000) * 1000);

    // Đảm bảo tối thiểu chênh lệch rõ ràng (>= 2.000đ cho món nhỏ, >= 5.000đ cho món từ 25k)
    $minGap = $sellPrice < 25000 ? 3000 : ($sellPrice < 60000 ? 6000 : 10000);
    if ($rounded - $sellPrice < $minGap) {
        $rounded = (int) (ceil(($sellPrice + $minGap) / 1000) * 1000);
    }

    // Chuẩn hóa đuôi đẹp hơn cho các mức giá phổ biến (vd: kết thúc bằng 9.000đ hoặc 5.000đ khi >= 50k)
    if ($rounded >= 50000 && ($rounded % 10000 === 1000 || $rounded % 10000 === 6000)) {
        $rounded -= 1000;
    }

    return $rounded;
}

$rows = $db->query("SELECT id, name, base_price, discount_price FROM products ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

$stmt = $db->prepare("UPDATE products SET base_price = ?, discount_price = ?, updated_at = NOW() WHERE id = ?");

$updated = 0;
$skipped = 0;

$db->beginTransaction();
try {
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $curBase = (int) round((float) $row['base_price']);
        $curDisc = (int) round((float) ($row['discount_price'] ?? 0));

        // Giá bán thực tế đang áp dụng
        $sellPrice = ($curDisc > 0 && $curDisc < $curBase) ? $curDisc : ($curDisc > 0 ? $curDisc : $curBase);
        if ($sellPrice <= 0) {
            $skipped++;
            continue;
        }

        // Nếu đã có giá gốc cao hơn giá ưu đãi (và không thuộc nhóm explicit chưa khớp), bỏ qua trừ khi explicit khác
        if ($curDisc > 0 && $curDisc < $curBase && !isset($explicitBasePrices[$id])) {
            $skipped++;
            continue;
        }

        $newBase = $explicitBasePrices[$id] ?? computeCleanOriginalPrice($id, $sellPrice);
        if ($newBase <= $sellPrice) {
            $newBase = $sellPrice + 5000;
        }

        if ($curBase === $newBase && $curDisc === $sellPrice) {
            $skipped++;
            continue;
        }

        $stmt->execute([$newBase, $sellPrice, $id]);
        $updated++;
    }
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    fwrite(STDERR, "ERROR: " . $e->getMessage() . PHP_EOL);
    exit(1);
}

$stats = $db->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN discount_price > 0 AND discount_price < base_price THEN 1 ELSE 0 END) AS with_discount
    FROM products
")->fetch(PDO::FETCH_ASSOC);

echo "UPDATED={$updated}, SKIPPED={$skipped}, TOTAL={$stats['total']}, WITH_DISCOUNT={$stats['with_discount']}" . PHP_EOL;
