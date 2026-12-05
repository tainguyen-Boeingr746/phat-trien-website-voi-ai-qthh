<?php
/**
 * FASTFOOD - Customer Notifications API (/api/notifications.php)
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once ROOT_PATH . '/helpers/response.php';
require_once ROOT_PATH . '/helpers/notifications.php';

$currentUser = currentUser();
$userId = $currentUser ? (int)$currentUser['id'] : 0;

$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?: [];
$action = strtolower(trim((string)($input['action'] ?? $_GET['action'] ?? $_POST['action'] ?? 'list')));

if ($userId <= 0) {
    if ($action === 'list') {
        jsonSuccess('Khách chưa đăng nhập', [
            'notifications' => [],
            'unread_count'  => 0,
            'is_logged_in'  => false,
        ]);
    }
    jsonError('Vui lòng đăng nhập để quản lý thông báo.', 401);
}

$db = getDB();

switch ($action) {
    case 'list':
        if (!isAdminOrStaff()) {
            ensureTodayBirthdayNotification($db, $userId);
        }

        $limit = min(40, max(10, (int)($_GET['limit'] ?? 25)));
        $stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ?");
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $cntStmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $cntStmt->execute([$userId]);
        $unreadCount = (int)$cntStmt->fetchColumn();

        $items = array_map('formatNotificationRow', $rows);
        jsonSuccess('Lấy danh sách thông báo thành công', [
            'notifications' => $items,
            'unread_count'  => $unreadCount,
            'is_logged_in'  => true,
        ]);
        break;

    case 'mark_read':
        $notifId = (int)($input['id'] ?? $input['notification_id'] ?? $_POST['id'] ?? 0);
        if ($notifId <= 0) {
            jsonError('Thiếu ID thông báo.');
        }
        $upd = $db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        $upd->execute([$notifId, $userId]);

        $cntStmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $cntStmt->execute([$userId]);
        $unreadCount = (int)$cntStmt->fetchColumn();

        jsonSuccess('Đã đánh dấu đã đọc.', [
            'unread_count' => $unreadCount,
        ]);
        break;

    case 'mark_all_read':
        $upd = $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
        $upd->execute([$userId]);

        jsonSuccess('Đã đánh dấu tất cả thông báo là đã đọc.', [
            'unread_count' => 0,
        ]);
        break;

    default:
        jsonError('Hành động không hợp lệ.');
}
