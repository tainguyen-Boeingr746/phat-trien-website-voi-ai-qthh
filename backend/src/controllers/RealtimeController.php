<?php
namespace FastFood\Controllers;

use FastFood\Config\Database;
use FastFood\Middlewares\AuthMiddleware;
use FastFood\Constants\HttpStatusCodes;

/**
 * Realtime Content & Orders Controller
 */
class RealtimeController extends BaseController {
    public function getContent(): void {
        $db = Database::getConnection();

        $categories = $db->query("SELECT id, name, slug, icon_url, display_order, is_active FROM categories ORDER BY display_order ASC, id ASC")->fetchAll();
        $products = $db->query("SELECT p.id, p.name, p.slug, p.base_price AS price, p.discount_price, p.is_available, p.image_url AS image, p.category_id, p.restaurant_id, c.name AS category, r.name AS restaurant, r.address 
                                FROM products p 
                                LEFT JOIN categories c ON p.category_id = c.id 
                                LEFT JOIN restaurants r ON p.restaurant_id = r.id 
                                ORDER BY p.id DESC")->fetchAll();
        $restaurants = $db->query("SELECT id, name, address, phone, rating_avg, is_active FROM restaurants ORDER BY id ASC")->fetchAll();

        $bsRaw = $db->query("SELECT content FROM website_content WHERE collection_name = 'bestseller' LIMIT 1")->fetchColumn();
        $bestseller = $bsRaw ? json_decode($bsRaw, true) : null;
        $flashSaleRaw = $db->query("SELECT content FROM website_content WHERE collection_name = 'flash_sale' LIMIT 1")->fetchColumn();
        $flashSale = $flashSaleRaw ? json_decode($flashSaleRaw, true) : null;

        $this->sendSuccess('Lấy nội dung website thành công!', [
            'categories' => $categories,
            'products' => $products,
            'restaurants' => $restaurants,
            'bestseller' => $bestseller,
            'flash_sale' => $flashSale
        ]);
    }

    public function getOrders(): void {
        $user = AuthMiddleware::authenticate();
        $db = Database::getConnection();

        $isAdminOrStaff = in_array($user['role'], ['admin', 'staff']);
        if ($isAdminOrStaff) {
            $stmt = $db->query("SELECT o.order_code, o.order_data, o.status,
                                       p.payment_method AS paymentMethod, p.status AS paymentStatus, p.paid_at AS paymentPaidAt
                                FROM realtime_orders o
                                LEFT JOIN realtime_payments p ON p.order_code = o.order_code
                                ORDER BY o.id DESC");
        } else {
            $stmt = $db->prepare("SELECT o.order_code, o.order_data, o.status,
                                         p.payment_method AS paymentMethod, p.status AS paymentStatus, p.paid_at AS paymentPaidAt
                                  FROM realtime_orders o
                                  LEFT JOIN realtime_payments p ON p.order_code = o.order_code
                                  WHERE o.user_id = ?
                                  ORDER BY o.id DESC");
            $stmt->execute([$user['id']]);
        }

        $rows = $stmt->fetchAll();
        $orders = [];
        foreach ($rows as $row) {
            $item = json_decode($row['order_data'], true) ?: [];
            $item['id'] = $row['order_code'];
            $item['orderNo'] = $row['order_code'];
            $item['status'] = $row['status'];
            $item['paymentMethod'] = $row['paymentMethod'] ?? ($item['paymentMethod'] ?? 'COD');
            $item['paymentStatus'] = $row['paymentStatus'] ?? 'pending';
            $orders[] = $item;
        }

        $this->sendSuccess('Lấy danh sách đơn hàng thành công!', $orders);
    }

    public function updateOrderStatus(string $orderCode): void {
        AuthMiddleware::requireAdminOrStaff();
        $body = $this->getJsonBody();
        $rawStatus = trim($body['status'] ?? $body['order_status'] ?? '');

        if (!$rawStatus) {
            $this->sendError('Thiếu trạng thái mới.', HttpStatusCodes::BAD_REQUEST);
        }

        $cleanCode = preg_replace('/^#/', '', $orderCode);
        $newStatus = strtolower($rawStatus);
        $orderDbStatus = ($newStatus === 'delivered') ? 'completed' : $newStatus;
        $rtDbStatus    = ($newStatus === 'completed') ? 'delivered' : $newStatus;

        $db = Database::getConnection();

        // Query existing order
        $ordStmt = $db->prepare("SELECT id, order_code, customer_id, total_amount, order_status, points_earned, points_used FROM orders WHERE order_code = ? LIMIT 1");
        $ordStmt->execute([$cleanCode]);
        $order = $ordStmt->fetch();

        if (!$order) {
            $this->sendError('Không tìm thấy đơn hàng.', HttpStatusCodes::NOT_FOUND);
        }

        $orderId = (int)$order['id'];
        $currentStatus = strtolower((string)$order['order_status']);
        if (in_array($currentStatus, ['completed', 'delivered'], true)) {
            if ($orderDbStatus === 'completed') {
                $this->sendSuccess('Đơn hàng đã hoàn thành; trạng thái được giữ nguyên.', [
                    'orderCode' => $cleanCode,
                    'status' => $currentStatus,
                ]);
                return;
            }
            $this->sendError('Đơn hàng đã hoàn thành, không thể thay đổi trạng thái.', HttpStatusCodes::CONFLICT);
            return;
        }
        if ($orderDbStatus === $currentStatus) {
            $this->sendSuccess('Trạng thái đơn hàng không thay đổi.', [
                'orderCode' => $cleanCode,
                'status' => $currentStatus,
            ]);
            return;
        }

        if ($orderDbStatus === 'completed') {
            $stmt = $db->prepare("UPDATE orders SET order_status = ?, completed_at = IFNULL(completed_at, NOW()), updated_at = NOW() WHERE id = ? AND LOWER(order_status) NOT IN ('completed', 'delivered')");
        } elseif ($orderDbStatus === 'cancelled') {
            $stmt = $db->prepare("UPDATE orders SET order_status = ?, cancelled_at = IFNULL(cancelled_at, NOW()), cancellation_reason = IFNULL(cancellation_reason, 'Admin cập nhật hủy đơn'), updated_at = NOW() WHERE id = ? AND LOWER(order_status) NOT IN ('completed', 'delivered')");
        } else {
            $stmt = $db->prepare("UPDATE orders SET order_status = ?, updated_at = NOW() WHERE id = ? AND LOWER(order_status) NOT IN ('completed', 'delivered')");
        }
        $stmt->execute([$orderDbStatus, $orderId]);
        if ($stmt->rowCount() !== 1) {
            $this->sendError('Đơn hàng đã hoàn thành hoặc vừa được cập nhật. Vui lòng tải lại.', HttpStatusCodes::CONFLICT);
            return;
        }

        $rStmt = $db->prepare("UPDATE realtime_orders SET status = ?, updated_at = NOW() WHERE order_code = ?");
        $rStmt->execute([$rtDbStatus, $cleanCode]);

        // Loyalty Hooks
        $helpersPath = defined('ROOT_PATH') ? ROOT_PATH . '/helpers/loyalty.php' : dirname(__DIR__, 3) . '/helpers/loyalty.php';
        if (file_exists($helpersPath)) {
            require_once $helpersPath;
            if (!empty($order['customer_id']) && (int)$order['customer_id'] > 0) {
                if ($orderDbStatus === 'completed') {
                    \processOrderEarnPoints($orderId);
                } elseif ($orderDbStatus === 'cancelled') {
                    \handleOrderCancellation($orderId);
                }
            }
        }

        $this->sendSuccess('Cập nhật trạng thái đơn hàng thành công!', [
            'orderCode' => $cleanCode,
            'status'    => $orderDbStatus
        ]);
    }

    public function updateContent(string $collection): void {
        AuthMiddleware::requireAdminOrStaff();
        $body = $this->getJsonBody();
        $records = $body['records'] ?? [];

        $db = Database::getConnection();

        // 1. Lưu toàn bộ records định dạng JSON vào bảng website_content
        $stmt = $db->prepare("INSERT INTO website_content (collection_name, content, updated_at) 
                              VALUES (?, ?, NOW()) 
                              ON DUPLICATE KEY UPDATE content = VALUES(content), updated_at = NOW()");
        $stmt->execute([$collection, json_encode($records, JSON_UNESCAPED_UNICODE)]);

        // 2. Nếu là products, đồng bộ trực tiếp vào bảng products MySQL
        if ($collection === 'products' && is_array($records)) {
            $upProdStmt = $db->prepare("UPDATE products SET 
                name = ?, 
                base_price = ?, 
                discount_price = ?, 
                image_url = ?, 
                description = ?, 
                is_available = ?, 
                updated_at = NOW() 
                WHERE id = ?");

            foreach ($records as $item) {
                $rawId = $item['id'] ?? '';
                $numId = (int)preg_replace('/\D/', '', $rawId);
                if ($numId <= 0) continue;

                $name = trim($item['name'] ?? '');
                $basePrice = (float)($item['oldPrice'] ?? $item['basePrice'] ?? $item['price'] ?? 0);
                $discountPrice = (float)($item['price'] ?? 0);
                if ($discountPrice >= $basePrice) {
                    $basePrice = $discountPrice;
                    $discountPrice = 0;
                }
                $imageUrl = trim($item['image'] ?? $item['image_url'] ?? '');
                $desc = trim($item['description'] ?? '');
                $status = trim($item['status'] ?? 'Đang bán');
                $isAvailable = (mb_strpos(mb_strtolower($status), 'hết') !== false || mb_strpos(mb_strtolower($status), 'ẩn') !== false) ? 0 : 1;

                if ($name) {
                    $upProdStmt->execute([
                        $name,
                        $basePrice,
                        $discountPrice,
                        $imageUrl,
                        $desc,
                        $isAvailable,
                        $numId
                    ]);
                }
            }
        }

        $this->sendSuccess("Đồng bộ {$collection} và cập nhật cơ sở dữ liệu thành công!", ['count' => count($records)]);
    }

    public function getReviews(): void {
        $db = Database::getConnection();
        require_once dirname(__DIR__, 3) . '/helpers/reviews.php';
        ensureOrderReviewModerationSchema($db);
        $stmt = $db->query("SELECT r.*, u.full_name AS customer_name FROM reviews r LEFT JOIN users u ON r.user_id = u.id WHERE r.is_approved = 1 ORDER BY r.id DESC LIMIT 100");
        $reviews = $stmt->fetchAll();
        $this->sendSuccess('Lấy danh sách đánh giá thành công!', $reviews);
    }
}

