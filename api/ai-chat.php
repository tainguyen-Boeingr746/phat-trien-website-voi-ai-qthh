<?php
/**
 * FASTFOOD - API Chatbot Nhân Viên Hỗ Trợ AI
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once ROOT_PATH . '/helpers/response.php';

$raw = file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];
$message = trim($body['message'] ?? $_POST['message'] ?? '');

if (!$message) {
    jsonError('Tin nhắn không được để trống.');
}

$currentUser = currentUser();
if (!$currentUser || empty($currentUser['id'])) {
    jsonError('Vui lòng đăng nhập hoặc đăng ký tài khoản để sử dụng chatbot.', 401);
}
$db = getDB();

// Lưu tin nhắn khách hàng vào CSDL
if ($currentUser) {
    try {
        $stmt = $db->prepare("INSERT INTO chat_messages (customer_id, sender_id, sender_role, message, created_at)
                              VALUES (?, ?, 'customer', ?, NOW())");
        $stmt->execute([$currentUser['id'], $currentUser['id'], $message]);
    } catch (Exception $e) {}
}

// Gọi Gemini 2.5 AI Engine (kèm fallback nếu chưa cấu hình API key)
require_once ROOT_PATH . '/backend/src/config/Database.php';
require_once ROOT_PATH . '/backend/src/services/AiService.php';
$aiResult = \FastFood\Services\AiService::processPrompt($message, (int)$currentUser['id']);
$reply = $aiResult['reply'] ?? 'Dạ FASTFOOD xin chào bạn! Bạn cần em hỗ trợ thông tin gì ạ?';

// Lưu tin nhắn phản hồi vào CSDL
if ($currentUser) {
    try {
        $stmt = $db->prepare("INSERT INTO chat_messages (customer_id, sender_id, sender_role, message, created_at)
                              VALUES (?, 1, 'admin', ?, NOW())");
        $stmt->execute([$currentUser['id'], $reply]);
    } catch (Exception $e) {}
}

jsonSuccess('Phản hồi thành công', [
    'reply'       => $reply,
    'products'    => $aiResult['products'] ?? [],
    'order'       => $aiResult['order'] ?? null,
    'suggestions' => $aiResult['suggestions'] ?? [],
    'timestamp'   => date('H:i'),
]);

