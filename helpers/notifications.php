<?php
/**
 * FASTFOOD - Centralized User Notification Helpers
 * Quản lý thông báo cho khách hàng: Cập nhật từ Admin, Voucher mới, Tin nhắn chat Admin, Quà Sinh Nhật.
 */

if (!function_exists('normalizeNotificationDbType')) {
    function normalizeNotificationDbType(string $category): string {
        $c = strtolower(trim($category));
        if (in_array($c, ['order', 'order_status'], true)) {
            return 'order';
        }
        if (in_array($c, ['promotion', 'voucher', 'new_voucher', 'birthday', 'loyalty'], true)) {
            return 'promotion';
        }
        return 'system';
    }
}

if (!function_exists('createUserNotification')) {
    function createUserNotification(
        PDO $db,
        int $userId,
        string $title,
        string $content,
        string $category = 'system',
        array $metadata = []
    ): int {
        if ($userId <= 0 || trim($title) === '' || trim($content) === '') {
            return 0;
        }
        $dbType = normalizeNotificationDbType($category);
        if (!isset($metadata['category'])) {
            $metadata['category'] = $category;
        }
        $safeTitle = mb_substr(trim($title), 0, 195, 'UTF-8');
        $metaJson = json_encode($metadata, JSON_UNESCAPED_UNICODE);

        try {
            $stmt = $db->prepare(
                "INSERT INTO notifications (user_id, title, content, type, is_read, metadata, created_at)
                 VALUES (?, ?, ?, ?, 0, ?, NOW())"
            );
            $stmt->execute([$userId, $safeTitle, trim($content), $dbType, $metaJson]);
            return (int)$db->lastInsertId();
        } catch (Throwable $e) {
            error_log('[Notifications::createUserNotification] ' . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('broadcastCustomerNotification')) {
    function broadcastCustomerNotification(
        PDO $db,
        string $title,
        string $content,
        string $category = 'admin_update',
        array $metadata = []
    ): int {
        if (trim($title) === '' || trim($content) === '') {
            return 0;
        }
        $dbType = normalizeNotificationDbType($category);
        if (!isset($metadata['category'])) {
            $metadata['category'] = $category;
        }
        $safeTitle = mb_substr(trim($title), 0, 195, 'UTF-8');
        $safeContent = trim($content);
        $metaJson = json_encode($metadata, JSON_UNESCAPED_UNICODE);

        try {
            $userIds = $db->query("SELECT id FROM users WHERE status = 'active' AND role_id = 2")->fetchAll(PDO::FETCH_COLUMN);
            if (empty($userIds)) {
                return 0;
            }
            $ownTx = !$db->inTransaction();
            if ($ownTx) {
                $db->beginTransaction();
            }
            $stmt = $db->prepare(
                "INSERT INTO notifications (user_id, title, content, type, is_read, metadata, created_at)
                 VALUES (?, ?, ?, ?, 0, ?, NOW())"
            );
            $count = 0;
            foreach ($userIds as $uid) {
                $id = (int)$uid;
                if ($id > 0) {
                    $stmt->execute([$id, $safeTitle, $safeContent, $dbType, $metaJson]);
                    $count++;
                }
            }
            if ($ownTx) {
                $db->commit();
            }
            return $count;
        } catch (Throwable $e) {
            if ($db->inTransaction() && isset($ownTx) && $ownTx) {
                $db->rollBack();
            }
            error_log('[Notifications::broadcastCustomerNotification] ' . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('resolveChatCustomerUserId')) {
    function resolveChatCustomerUserId(PDO $db, string $sessionId): int {
        $sess = trim($sessionId);
        if ($sess === '') {
            return 0;
        }
        if (preg_match('/^(?:admin_sess_u_|cust-)(\d+)$/', $sess, $m)) {
            $uid = (int)$m[1];
            if ($uid > 0) {
                $chk = $db->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
                $chk->execute([$uid]);
                if ($chk->fetchColumn()) {
                    return $uid;
                }
            }
        }
        try {
            $stmt = $db->prepare("SELECT user_id FROM ai_chat_sessions WHERE session_id = ? AND user_id IS NOT NULL LIMIT 1");
            $stmt->execute([$sess]);
            $uid = (int)$stmt->fetchColumn();
            if ($uid > 0) {
                return $uid;
            }
            $stmt2 = $db->prepare("SELECT user_id FROM ai_chat_messages WHERE session_id = ? AND user_id IS NOT NULL ORDER BY id DESC LIMIT 1");
            $stmt2->execute([$sess]);
            return (int)$stmt2->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('ensureTodayBirthdayNotification')) {
    function ensureTodayBirthdayNotification(PDO $db, int $userId): void {
        if ($userId <= 0) {
            return;
        }
        try {
            if (!function_exists('getUserBirthdayStatus')) {
                require_once ROOT_PATH . '/helpers/voucher.php';
            }
            $status = getUserBirthdayStatus($userId);
            if (empty($status['is_birthday_today'])) {
                return;
            }
            if (empty($status['received_this_year'])) {
                checkAndGiftBirthdayVoucher($userId);
                return;
            }
            $bv = $status['birthday_voucher'] ?? null;
            if (!$bv || empty($bv['code'])) {
                return;
            }
            $chk = $db->prepare(
                "SELECT id FROM notifications
                 WHERE user_id = ?
                   AND YEAR(created_at) = YEAR(NOW())
                   AND (metadata LIKE '%\"birthday\"%' OR title LIKE '%Sinh Nhật%')
                 LIMIT 1"
            );
            $chk->execute([$userId]);
            if (!$chk->fetchColumn()) {
                $pct = rtrim(rtrim(number_format((float)$bv['discount_value'], 1), '0'), '.');
                createUserNotification(
                    $db,
                    $userId,
                    'Chúc Mừng Sinh Nhật Bạn! Quà Voucher Đặc Biệt',
                    "FASTFOOD thân gửi tặng bạn mã voucher sinh nhật {$bv['code']} giảm {$pct}% (HSD 7 ngày). Bấm để dùng ngay trong Ví Voucher!",
                    'birthday',
                    [
                        'category' => 'birthday',
                        'code'     => $bv['code'],
                        'url'      => 'vouchers.php#tab-wallet',
                    ]
                );
            }
        } catch (Throwable $e) {
            error_log('[Notifications::ensureTodayBirthdayNotification] ' . $e->getMessage());
        }
    }
}

if (!function_exists('formatNotificationTimeAgo')) {
    function formatNotificationTimeAgo(string $datetime): string {
        $ts = strtotime($datetime);
        if (!$ts) {
            return 'Vừa xong';
        }
        $diff = time() - $ts;
        if ($diff < 60) {
            return 'Vừa xong';
        }
        if ($diff < 3600) {
            return floor($diff / 60) . ' phút trước';
        }
        if ($diff < 86400) {
            return floor($diff / 3600) . ' giờ trước';
        }
        if ($diff < 86400 * 7) {
            return floor($diff / 86400) . ' ngày trước';
        }
        return date('d/m/Y H:i', $ts);
    }
}

if (!function_exists('formatNotificationRow')) {
    function formatNotificationRow(array $row): array {
        $meta = [];
        if (!empty($row['metadata'])) {
            $decoded = json_decode((string)$row['metadata'], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }
        $titleLower = mb_strtolower((string)($row['title'] ?? ''), 'UTF-8');
        $contentLower = mb_strtolower((string)($row['content'] ?? ''), 'UTF-8');
        $textLower = $titleLower . ' ' . $contentLower;

        $category = (string)($meta['category'] ?? '');
        if ($category === '') {
            if (strpos($titleLower, 'sinh nhật') !== false) {
                $category = 'birthday';
            } elseif (strpos($textLower, 'voucher') !== false || strpos($titleLower, 'khuyến mãi') !== false) {
                $category = 'new_voucher';
            } elseif (strpos($titleLower, 'chat') !== false || strpos($titleLower, 'tin nhắn') !== false) {
                $category = 'admin_chat';
            } elseif (($row['type'] ?? '') === 'order') {
                $category = 'order_status';
            } elseif (($row['type'] ?? '') === 'promotion') {
                $category = 'new_voucher';
            } else {
                $category = 'admin_update';
            }
        }

        $orderCode = trim((string)($meta['orderCode'] ?? ''));
        if ($orderCode === '' && preg_match('/#([A-Z]{1,4}\d{3,})/i', (string)($row['title'] ?? ''), $om)) {
            $orderCode = strtoupper($om[1]);
        }

        $isWalletVoucher = strpos($textLower, 'chào mừng') !== false
            || strpos($textLower, 'vừa nhận') !== false
            || strpos($textLower, 'tặng bạn') !== false
            || strpos($textLower, 'tặng riêng') !== false
            || strpos($textLower, 'đã được tặng') !== false
            || strpos($textLower, 'áp dụng sẵn') !== false
            || strpos($textLower, 'vào ví voucher') !== false
            || strpos($textLower, 'đổi thành công') !== false;

        $defaultUrl = match ($category) {
            'birthday'     => 'vouchers.php#tab-wallet',
            'new_voucher'  => $isWalletVoucher ? 'vouchers.php#tab-wallet' : 'vouchers.php#tab-hunt',
            'order_status' => $orderCode !== '' ? ('order-tracking.php?id=' . urlencode($orderCode)) : 'order-history.php',
            'admin_chat'   => '',
            'loyalty'      => 'rewards.php?tab=history',
            default        => ($orderCode !== ''
                ? ('order-tracking.php?id=' . urlencode($orderCode))
                : (strpos($textLower, 'hạng') !== false || strpos($textLower, 'điểm thưởng') !== false
                    ? 'profile.php'
                    : (strpos($textLower, 'voucher') !== false ? 'vouchers.php#tab-wallet' : 'foods.php'))),
        };

        $resolvedUrl = trim((string)($meta['url'] ?? ''));
        if ($resolvedUrl === '') {
            $resolvedUrl = $defaultUrl;
        }

        $voucherCode = trim((string)($meta['code'] ?? ''));
        if ($voucherCode === '' && in_array($category, ['new_voucher', 'birthday', 'loyalty'], true)) {
            $rawCombined = (string)($row['content'] ?? '') . ' ' . (string)($row['title'] ?? '');
            if (preg_match('/(?:mã|code|voucher\s+mới)\s*[:#]?\s*([A-Z0-9][A-Z0-9_-]{3,31})/iu', $rawCombined, $cm)) {
                $voucherCode = strtoupper(trim($cm[1]));
            }
        }

        if ($voucherCode !== '' && strpos($resolvedUrl, 'vouchers.php') !== false && strpos($resolvedUrl, 'highlight=') === false) {
            [$uPath, $uHash] = array_pad(explode('#', $resolvedUrl, 2), 2, '');
            $sep = strpos($uPath, '?') !== false ? '&' : '?';
            $resolvedUrl = $uPath . $sep . 'highlight=' . urlencode($voucherCode) . ($uHash !== '' ? '#' . $uHash : '');
        }

        return [
            'id'         => (int)$row['id'],
            'user_id'    => (int)$row['user_id'],
            'title'      => (string)$row['title'],
            'content'    => (string)$row['content'],
            'type'       => (string)($row['type'] ?? 'system'),
            'category'   => $category,
            'is_read'    => !empty($row['is_read']),
            'url'        => $resolvedUrl,
            'code'       => $voucherCode,
            'session_id' => (string)($meta['sessionId'] ?? ''),
            'action'     => (string)($meta['action'] ?? ($category === 'admin_chat' ? 'open_admin_chat' : '')),
            'created_at' => (string)$row['created_at'],
            'time_ago'   => formatNotificationTimeAgo((string)$row['created_at']),
        ];
    }
}
