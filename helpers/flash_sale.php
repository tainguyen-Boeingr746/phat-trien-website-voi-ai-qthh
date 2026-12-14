<?php
/**
 * FASTFOOD - Flash Sale Timer & Auto-Rotation Helper
 * Quản lý thời gian đếm ngược Flash Sale và tự động xoay vòng sang 5 món mới khi hết giờ.
 */

if (!function_exists('getFlashSaleDefaultConfig')) {
    function getFlashSaleDefaultConfig(): array {
        return [
            'title'            => 'Flash Sale - Món ngon giá tốt',
            'subtitle'         => 'Ưu đãi hấp dẫn cho các món ăn đang giảm giá',
            'badge'            => 'FLASH SALE',
            'timer_enabled'    => 1,
            'end_time'         => date('Y-m-d H:i:s', time() + 7200),
            'auto_rotate'      => 1,
            'cycle_minutes'    => 120,
            'discount_percent' => 20,
            'discount_mode'    => 'discount',
            'product_ids'      => [],
        ];
    }

    function normalizeFlashSaleIds($ids, int $limit = 5): array {
        if (!is_array($ids)) {
            return [];
        }
        $clean = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
        return array_slice($clean, 0, $limit);
    }

    /**
     * Xoay vòng sang 5 món Flash Sale mới (khác đợt cũ), khôi phục giá đợt cũ (nếu do hệ thống tự giảm)
     * và áp mức giảm giá cho 5 món mới, đồng thời đặt lại end_time cho chu kỳ tiếp theo.
     */
    function rotateFlashSaleProducts(PDO $db, array $fallbackCfg = [], bool $forceNow = false): array {
        $defaults = getFlashSaleDefaultConfig();
        $didRotate = false;
        $updatedProducts = [];

        $inOwnTx = !$db->inTransaction();
        if ($inOwnTx) {
            $db->beginTransaction();
        }

        try {
            $lockStmt = $db->prepare("SELECT content FROM website_content WHERE collection_name = ? FOR UPDATE");
            $lockStmt->execute(['flash_sale']);
            $rawCfg = $lockStmt->fetchColumn();
            $storedCfg = $rawCfg ? json_decode((string)$rawCfg, true) : null;
            $cfg = array_merge($defaults, is_array($fallbackCfg) ? $fallbackCfg : [], is_array($storedCfg) ? $storedCfg : []);

            $timerEnabled = !isset($cfg['timer_enabled']) || !empty($cfg['timer_enabled']);
            $autoRotate   = !isset($cfg['auto_rotate']) || !empty($cfg['auto_rotate']);
            $endTs        = !empty($cfg['end_time']) ? strtotime((string)$cfg['end_time']) : false;
            $isExpired    = ($endTs === false) || ($endTs <= time());

            if (!$forceNow && (!$timerEnabled || !$autoRotate || !$isExpired)) {
                if ($inOwnTx) {
                    $db->commit();
                }
                return [
                    'rotated'          => false,
                    'config'           => $cfg,
                    'updated_products' => [],
                ];
            }

            // Đọc trạng thái backup giá của đợt tự động trước
            $lockStmt->execute(['flash_sale_state']);
            $rawState = $lockStmt->fetchColumn();
            $state = $rawState ? json_decode((string)$rawState, true) : [];
            if (!is_array($state)) {
                $state = [];
            }
            $oldBackups = isset($state['price_backups']) && is_array($state['price_backups']) ? $state['price_backups'] : [];

            // 1. Khôi phục giá gốc của các món từng được Flash Sale tự động giảm ở đợt trước
            if (!empty($oldBackups)) {
                $restoreStmt = $db->prepare("UPDATE products SET base_price = ?, discount_price = ?, updated_at = NOW() WHERE id = ?");
                foreach ($oldBackups as $pidStr => $bkp) {
                    $pid = (int)$pidStr;
                    if ($pid <= 0 || !is_array($bkp)) continue;
                    $origBase = (int)round((float)($bkp['base_price'] ?? 0));
                    $origDisc = (int)round((float)($bkp['discount_price'] ?? 0));
                    if ($origBase > 0) {
                        $restoreStmt->execute([$origBase, $origDisc, $pid]);
                        $updatedProducts[] = [
                            'id'             => $pid,
                            'base_price'     => $origBase,
                            'discount_price' => $origDisc,
                        ];
                    }
                }
            }

            // 2. Chọn 5 món mới khả dụng, ưu tiên khác hoàn toàn 5 món của đợt vừa kết thúc
            $currentIds = normalizeFlashSaleIds($cfg['product_ids'] ?? [], 5);
            $newIds = [];

            if (!empty($currentIds)) {
                $notIn = implode(',', array_map('intval', $currentIds));
                $candRows = $db->query("
                    SELECT id FROM products
                    WHERE is_available = 1 AND base_price > 0 AND id NOT IN ($notIn)
                    ORDER BY RAND()
                    LIMIT 5
                ")->fetchAll(PDO::FETCH_COLUMN);
                $newIds = normalizeFlashSaleIds($candRows, 5);
            }

            if (count($newIds) < 5) {
                $need = 5 - count($newIds);
                $exclude = !empty($newIds) ? ' AND id NOT IN (' . implode(',', array_map('intval', $newIds)) . ')' : '';
                $moreRows = $db->query("
                    SELECT id FROM products
                    WHERE is_available = 1 AND base_price > 0 $exclude
                    ORDER BY RAND()
                    LIMIT $need
                ")->fetchAll(PDO::FETCH_COLUMN);
                $newIds = normalizeFlashSaleIds(array_merge($newIds, $moreRows), 5);
            }

            // 3. Áp mức giảm Flash Sale cho các món mới chưa có giá giảm (và lưu backup để khôi phục sau)
            $newBackups = [];
            $percent = max(5, min(70, (int)($cfg['discount_percent'] ?? 20)));
            $mode    = (($cfg['discount_mode'] ?? 'discount') === 'markup') ? 'markup' : 'discount';

            if (!empty($newIds)) {
                $inSql = implode(',', array_map('intval', $newIds));
                $prodRows = $db->query("SELECT id, base_price, discount_price FROM products WHERE id IN ($inSql)")->fetchAll();
                $updProdStmt = $db->prepare("UPDATE products SET base_price = ?, discount_price = ?, updated_at = NOW() WHERE id = ?");

                foreach ($prodRows as $row) {
                    $pid = (int)$row['id'];
                    $curBase = (int)round((float)$row['base_price']);
                    $curDisc = (int)round((float)($row['discount_price'] ?? 0));
                    if ($curBase <= 0 && $curDisc <= 0) continue;

                    // Chỉ tự áp giảm giá (và ghi backup) nếu món đó hiện chưa giảm giá
                    $alreadyDiscounted = ($curDisc > 0 && $curDisc < $curBase);
                    if (!$alreadyDiscounted) {
                        $newBackups[(string)$pid] = [
                            'base_price'     => $curBase,
                            'discount_price' => $curDisc,
                        ];
                        $sellPrice = $curBase;
                        if ($mode === 'discount') {
                            $newDisc = (int)(round(($curBase * (100 - $percent) / 100) / 1000) * 1000);
                            $newDisc = max(1000, min($curBase - 1000, $newDisc));
                            $newBase = $curBase;
                        } else {
                            $newBase = (int)(ceil(($sellPrice / (1 - $percent / 100)) / 1000) * 1000);
                            $minGap = $sellPrice < 25000 ? 3000 : 5000;
                            if ($newBase - $sellPrice < $minGap) {
                                $newBase = (int)(ceil(($sellPrice + $minGap) / 1000) * 1000);
                            }
                            $newDisc = $sellPrice;
                        }
                        $updProdStmt->execute([$newBase, $newDisc, $pid]);
                        $updatedProducts[] = [
                            'id'             => $pid,
                            'base_price'     => $newBase,
                            'discount_price' => $newDisc,
                        ];
                    }
                }
            }

            // 4. Đặt lại đồng hồ cho chu kỳ mới
            $cycleMinutes = max(1, min(10080, (int)($cfg['cycle_minutes'] ?? 120)));
            $cfg['product_ids']   = $newIds;
            $cfg['cycle_minutes'] = $cycleMinutes;
            $cfg['end_time']      = date('Y-m-d H:i:s', time() + ($cycleMinutes * 60));
            $cfg['last_rotated']  = date('Y-m-d H:i:s');

            $saveStmt = $db->prepare("
                INSERT INTO website_content (collection_name, content, updated_at)
                VALUES (?, ?, NOW())
                ON DUPLICATE KEY UPDATE content = VALUES(content), updated_at = NOW()
            ");
            $saveStmt->execute(['flash_sale', json_encode($cfg, JSON_UNESCAPED_UNICODE)]);
            $saveStmt->execute(['flash_sale_state', json_encode([
                'price_backups' => $newBackups,
                'previous_ids'  => $currentIds,
                'rotated_at'    => $cfg['last_rotated'],
            ], JSON_UNESCAPED_UNICODE)]);

            if ($inOwnTx) {
                $db->commit();
            }
            $didRotate = true;

            return [
                'rotated'          => $didRotate,
                'config'           => $cfg,
                'updated_products' => $updatedProducts,
            ];
        } catch (Throwable $e) {
            if ($inOwnTx && $db->inTransaction()) {
                $db->rollBack();
            }
            return [
                'rotated'          => false,
                'config'           => array_merge($defaults, $fallbackCfg),
                'updated_products' => [],
                'error'            => $e->getMessage(),
            ];
        }
    }

    /**
     * Lấy cấu hình + danh sách 5 sản phẩm Flash Sale đang hoạt động (tự xoay vòng nếu đã hết giờ).
     */
    function getActiveFlashSaleData(PDO $db): array {
        $defaults = getFlashSaleDefaultConfig();
        $raw = $db->query("SELECT content FROM website_content WHERE collection_name = 'flash_sale' LIMIT 1")->fetchColumn();
        $stored = $raw ? json_decode((string)$raw, true) : null;
        $hasStoredRow = is_array($stored);
        $cfg = array_merge($defaults, $hasStoredRow ? $stored : []);

        $cfg['timer_enabled']    = !isset($cfg['timer_enabled']) || !empty($cfg['timer_enabled']) ? 1 : 0;
        $cfg['auto_rotate']      = !isset($cfg['auto_rotate']) || !empty($cfg['auto_rotate']) ? 1 : 0;
        $cfg['cycle_minutes']    = max(1, (int)($cfg['cycle_minutes'] ?? 120));
        $cfg['discount_percent'] = max(5, min(70, (int)($cfg['discount_percent'] ?? 20)));
        $cfg['discount_mode']    = (($cfg['discount_mode'] ?? 'discount') === 'markup') ? 'markup' : 'discount';

        // Nếu chưa có product_ids ban đầu, lấy tối đa 5 món đang giảm giá
        $selectedIds = normalizeFlashSaleIds($cfg['product_ids'] ?? [], 5);
        $needsInitSave = !$hasStoredRow || empty($stored['end_time']);
        if (empty($selectedIds) && (!array_key_exists('product_ids', $hasStoredRow ? $stored : []))) {
            $initIds = $db->query("
                SELECT id FROM products
                WHERE is_available = 1 AND discount_price > 0 AND discount_price < base_price
                ORDER BY id DESC LIMIT 5
            ")->fetchAll(PDO::FETCH_COLUMN);
            $selectedIds = normalizeFlashSaleIds($initIds, 5);
            $cfg['product_ids'] = $selectedIds;
            $needsInitSave = true;
        } else {
            $cfg['product_ids'] = $selectedIds;
        }

        if (empty($cfg['end_time']) || strtotime((string)$cfg['end_time']) === false) {
            $cfg['end_time'] = date('Y-m-d H:i:s', time() + ($cfg['cycle_minutes'] * 60));
            $needsInitSave = true;
        }

        $rotated = false;
        $updatedProducts = [];
        $endTs = strtotime((string)$cfg['end_time']);

        if ($cfg['timer_enabled'] && $cfg['auto_rotate'] && $endTs !== false && $endTs <= time()) {
            $rotRes = rotateFlashSaleProducts($db, $cfg, false);
            $cfg = $rotRes['config'];
            $rotated = !empty($rotRes['rotated']);
            $updatedProducts = $rotRes['updated_products'] ?? [];
            $selectedIds = normalizeFlashSaleIds($cfg['product_ids'] ?? [], 5);
        } elseif ($needsInitSave) {
            $saveStmt = $db->prepare("
                INSERT INTO website_content (collection_name, content, updated_at)
                VALUES ('flash_sale', ?, NOW())
                ON DUPLICATE KEY UPDATE content = VALUES(content), updated_at = NOW()
            ");
            $saveStmt->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE)]);
        }

        // Truy vấn 5 món Flash Sale theo đúng thứ tự đã chọn
        $products = [];
        if (!empty($selectedIds)) {
            $inList = implode(',', $selectedIds);
            $products = $db->query("
                SELECT p.*, r.name AS restaurant_name, c.name AS category_name
                FROM products p
                LEFT JOIN restaurants r ON p.restaurant_id = r.id
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.is_available = 1
                  AND p.id IN ($inList)
                ORDER BY FIELD(p.id, $inList)
                LIMIT 5
            ")->fetchAll();
        }

        if (count($products) < 5) {
            $haveIds = array_map('intval', array_column($products, 'id'));
            $notIn = !empty($haveIds) ? ' AND p.id NOT IN (' . implode(',', $haveIds) . ')' : '';
            $need = 5 - count($products);
            $more = $db->query("
                SELECT p.*, r.name AS restaurant_name, c.name AS category_name
                FROM products p
                LEFT JOIN restaurants r ON p.restaurant_id = r.id
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.is_available = 1
                  AND p.discount_price > 0
                  AND p.discount_price < p.base_price
                  $notIn
                ORDER BY p.id DESC
                LIMIT $need
            ")->fetchAll();
            $products = array_merge($products, $more);
        }

        if (count($products) < 5) {
            $haveIds = array_map('intval', array_column($products, 'id'));
            $notIn = !empty($haveIds) ? ' AND p.id NOT IN (' . implode(',', $haveIds) . ')' : '';
            $need = 5 - count($products);
            $moreAvail = $db->query("
                SELECT p.*, r.name AS restaurant_name, c.name AS category_name
                FROM products p
                LEFT JOIN restaurants r ON p.restaurant_id = r.id
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.is_available = 1
                  $notIn
                ORDER BY p.is_featured DESC, p.id DESC
                LIMIT $need
            ")->fetchAll();
            $products = array_merge($products, $moreAvail);
        }

        if (empty($selectedIds) && !empty($products)) {
            $cfg['product_ids'] = array_values(array_map(fn($p) => (int)$p['id'], $products));
            $saveInitStmt = $db->prepare("
                INSERT INTO website_content (collection_name, content, updated_at)
                VALUES ('flash_sale', ?, NOW())
                ON DUPLICATE KEY UPDATE content = VALUES(content), updated_at = NOW()
            ");
            $saveInitStmt->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE)]);
        }

        return [
            'config'           => $cfg,
            'products'         => $products,
            'rotated'          => $rotated,
            'updated_products' => $updatedProducts,
        ];
    }
}
