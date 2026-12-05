<?php
/**
 * FASTFOOD - Shipper earnings and delivery distance helpers
 */

require_once __DIR__ . '/shipping.php';

const DEFAULT_SHIPPER_RATE_PER_KM = 5000;

function getShipperRatePerKm(PDO $db): int
{
    $stmt = $db->prepare("SELECT content FROM website_content WHERE collection_name = 'shipper_earnings' LIMIT 1");
    $stmt->execute();
    $content = $stmt->fetchColumn();
    if ($content === false) {
        return DEFAULT_SHIPPER_RATE_PER_KM;
    }

    $settings = json_decode((string)$content, true);
    $rate = is_array($settings) ? filter_var($settings['rate_per_km'] ?? null, FILTER_VALIDATE_INT) : false;
    if ($rate === false || $rate < 1 || $rate > 100000) {
        throw new RuntimeException('Cấu hình đơn giá giao hàng của tài xế không hợp lệ.');
    }

    return $rate;
}

function estimateOrderDeliveryDistanceKm(PDO $db, array $order): ?float
{
    $savedDistance = $order['delivery_distance_km'] ?? null;
    if (is_numeric($savedDistance) && (float)$savedDistance > 0) {
        return round((float)$savedDistance, 1);
    }

    $restaurantId = (int)($order['restaurant_id'] ?? 0);
    if ($restaurantId <= 0) {
        return null;
    }

    $restaurantStmt = $db->prepare('SELECT id, address, latitude, longitude FROM restaurants WHERE id = ? LIMIT 1');
    $restaurantStmt->execute([$restaurantId]);
    $restaurant = $restaurantStmt->fetch(PDO::FETCH_ASSOC);
    if (!$restaurant) {
        return null;
    }

    $deliveryLat = is_numeric($order['delivery_latitude'] ?? null) ? (float)$order['delivery_latitude'] : null;
    $deliveryLng = is_numeric($order['delivery_longitude'] ?? null) ? (float)$order['delivery_longitude'] : null;
    if ($deliveryLat === null || $deliveryLng === null || abs($deliveryLat) <= 0.001 || abs($deliveryLng) <= 0.001) {
        $deliveryCoordinates = estimateCoordinatesFromAddress((string)($order['delivery_address'] ?? ''));
        if (!$deliveryCoordinates) {
            return null;
        }
        $deliveryLat = (float)$deliveryCoordinates['lat'];
        $deliveryLng = (float)$deliveryCoordinates['lng'];
    }

    $restaurant = resolveRestaurantCoordinates($restaurant);
    return haversineDistanceKm(
        (float)$restaurant['latitude'],
        (float)$restaurant['longitude'],
        $deliveryLat,
        $deliveryLng
    );
}

function persistShipperEarning(PDO $db, array $order): array
{
    $orderId = (int)($order['id'] ?? 0);
    $shipperId = (int)($order['shipper_id'] ?? 0);
    if ($orderId <= 0 || $shipperId <= 0) {
        throw new DomainException('Đơn hàng chưa được phân công tài xế.', 409);
    }

    $savedRate = $order['shipper_rate_per_km'] ?? null;
    $savedEarning = $order['shipper_earning'] ?? null;
    $savedDistance = $order['delivery_distance_km'] ?? null;
    if ($savedRate !== null && $savedEarning !== null && is_numeric($savedDistance) && (float)$savedDistance > 0) {
        return [
            'distance_km' => round((float)$savedDistance, 1),
            'rate_per_km' => (int)$savedRate,
            'earning' => (float)$savedEarning,
        ];
    }

    $distanceKm = estimateOrderDeliveryDistanceKm($db, $order);
    if ($distanceKm === null) {
        throw new DomainException('Không thể tính quãng đường đơn hàng. Vui lòng kiểm tra địa chỉ giao và tọa độ nhà hàng.', 422);
    }

    $ratePerKm = $savedRate !== null ? (int)$savedRate : getShipperRatePerKm($db);
    $earning = round($distanceKm * $ratePerKm);
    $updateStmt = $db->prepare(
        'UPDATE orders
         SET delivery_distance_km = COALESCE(delivery_distance_km, ?),
             shipper_rate_per_km = COALESCE(shipper_rate_per_km, ?),
             shipper_earning = COALESCE(shipper_earning, ?)
         WHERE id = ? AND shipper_id = ?
           AND (delivery_distance_km IS NULL OR shipper_rate_per_km IS NULL OR shipper_earning IS NULL)'
    );
    $updateStmt->execute([$distanceKm, $ratePerKm, $earning, $orderId, $shipperId]);

    $savedStmt = $db->prepare(
        'SELECT delivery_distance_km, shipper_rate_per_km, shipper_earning
         FROM orders WHERE id = ? AND shipper_id = ? LIMIT 1'
    );
    $savedStmt->execute([$orderId, $shipperId]);
    $saved = $savedStmt->fetch(PDO::FETCH_ASSOC);
    if (!$saved || $saved['delivery_distance_km'] === null || $saved['shipper_rate_per_km'] === null || $saved['shipper_earning'] === null) {
        throw new RuntimeException('Không thể lưu thu nhập của tài xế cho đơn hàng.');
    }

    return [
        'distance_km' => round((float)$saved['delivery_distance_km'], 1),
        'rate_per_km' => (int)$saved['shipper_rate_per_km'],
        'earning' => (float)$saved['shipper_earning'],
    ];
}
