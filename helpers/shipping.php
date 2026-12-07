<?php
/**
 * FASTFOOD - Grab-style Distance & Shipping Fee Calculator
 */

/**
 * Tính khoảng cách đường đi thực tế (km) từ 2 tọa độ bằng công thức Haversine (nhân hệ số đường phố 1.25)
 */
function haversineDistanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $earthRadiusKm = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) * sin($dLat / 2)
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) * sin($dLng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    $straightKm = $earthRadiusKm * $c;
    $roadKm = $straightKm * 1.25;
    return max(0.1, round($roadKm, 1));
}

/**
 * Tính giá ship theo bậc thang giống GrabFood:
 * - 0 - 2.0 km: 14.000 đ (giá mở cửa)
 * - > 2.0 - 5.0 km: +4.000 đ / km
 * - > 5.0 km: +5.000 đ / km
 */
function calculateGrabShippingFee(float $distanceKm): float {
    if ($distanceKm <= 2.0) {
        return 14000.0;
    }
    if ($distanceKm <= 5.0) {
        $extraKm = ceil($distanceKm - 2.0);
        return 14000.0 + ($extraKm * 4000.0);
    }
    $extraBeyond5 = ceil($distanceKm - 5.0);
    return 26000.0 + ($extraBeyond5 * 5000.0);
}

/**
 * Ước tính thời gian giao hàng dự kiến (phút) = thời gian chuẩn bị món + thời gian di chuyển (~3 phút/km)
 */
function estimateDeliveryMinutes(float $distanceKm, int $prepMinutes = 12): int {
    return max(10, $prepMinutes + (int)ceil($distanceKm * 3));
}

/**
 * Ước lượng tọa độ GPS tại Buôn Ma Thuột theo tên đường trong địa chỉ (fallback khi không bật GPS)
 */
function estimateCoordinatesFromAddress(string $address): ?array {
    $addr = mb_strtolower(trim($address), 'UTF-8');
    if ($addr === '') return null;

    $streets = [
        'nguyễn tất thành' => [12.6810, 108.0518],
        'phan chu trinh'   => [12.6680, 108.0448],
        'lê duẩn'          => [12.6625, 108.0345],
        'hoàng diệu'       => [12.6821, 108.0385],
        'y jút'            => [12.6785, 108.0370],
        'lý thường kiệt'   => [12.6805, 108.0398],
        'nguyễn công trứ'  => [12.6762, 108.0431],
        'y moan'           => [12.6952, 108.0528],
        'ama khê'          => [12.6924, 108.0467],
        'lê thánh tông'    => [12.6812, 108.0428],
        'nguyễn lâm'       => [12.6745, 108.0412],
        'giải phóng'       => [12.6980, 108.0610],
        'hùng vương'       => [12.6845, 108.0450],
        'ngô quyền'        => [12.6838, 108.0415],
        'trần phú'         => [12.6750, 108.0365],
        'mai hắc đế'       => [12.6690, 108.0310],
        'điện biên phủ'    => [12.6860, 108.0355],
        'hà huy tập'       => [12.7040, 108.0580],
        'phạm ngũ lão'     => [12.6890, 108.0285],
        'phan bội châu'    => [12.6798, 108.0352],
        'trường chinh'     => [12.6675, 108.0510],
        'nguyễn văn cừ'    => [12.6945, 108.0680],
        'tân lợi'          => [12.7010, 108.0490],
        'tân an'           => [12.7080, 108.0630],
        'tự an'            => [12.6710, 108.0520],
        'khánh xuân'       => [12.6420, 108.0210],
        'hòa thắng'        => [12.6680, 108.1120],
        'ea tam'           => [12.6520, 108.0260],
    ];

    foreach ($streets as $keyword => $coords) {
        if (mb_strpos($addr, $keyword) !== false) {
            return ['lat' => $coords[0], 'lng' => $coords[1], 'matched_street' => $keyword];
        }
    }

    // Nếu địa chỉ ở Buôn Ma Thuột / Đắk Lắk nhưng chưa khớp tên đường cụ thể -> tạo offset ổn định quanh trung tâm BMT
    $hash = crc32($addr);
    $latOffset = (($hash % 40) - 20) * 0.0012; // ~ ±2.5km
    $lngOffset = ((($hash >> 6) % 40) - 20) * 0.0012;
    return [
        'lat' => 12.6795 + $latOffset,
        'lng' => 108.0435 + $lngOffset,
        'matched_street' => 'area_estimate'
    ];
}

/**
 * Suy ra tọa độ quán ăn từ DB hoặc ước lượng theo tên đường tại BMT
 */
function resolveRestaurantCoordinates(array $rest): array {
    if (!empty($rest['latitude']) && !empty($rest['longitude'])) {
        $rest['latitude'] = (float)$rest['latitude'];
        $rest['longitude'] = (float)$rest['longitude'];
        return $rest;
    }

    $addr = trim((string)($rest['address'] ?? ''));
    if ($addr !== '') {
        $est = estimateCoordinatesFromAddress($addr);
        if ($est) {
            $rest['latitude'] = (float)$est['lat'];
            $rest['longitude'] = (float)$est['lng'];
            return $rest;
        }
    }

    $rest['latitude'] = 12.6795;
    $rest['longitude'] = 108.0505;
    return $rest;
}

/**
 * Lấy tọa độ/địa chỉ định vị đã lưu trong Session hoặc hồ sơ người dùng
 */
function getSavedDeliveryLocation(?array $currentUser = null): array {
    $saved = $_SESSION['delivery_location'] ?? [];
    $lat = (isset($saved['lat']) && is_numeric($saved['lat']) && abs((float)$saved['lat']) > 0.001)
        ? (float)$saved['lat']
        : null;
    $lng = (isset($saved['lng']) && is_numeric($saved['lng']) && abs((float)$saved['lng']) > 0.001)
        ? (float)$saved['lng']
        : null;
    $address = trim((string)($saved['address'] ?? ($currentUser['address'] ?? '')));

    return [
        'lat'     => $lat,
        'lng'     => $lng,
        'address' => $address,
    ];
}

/**
 * Lấy thông tin quán ăn chính của giỏ hàng / món ăn (kèm tọa độ & thời gian chuẩn bị)
 */
function getCartPrimaryRestaurant(PDO $db, array $cart): array {
    $restaurantId = 1;
    $prepMinutes = 12;
    foreach ($cart as $id => $item) {
        $prodId = !empty($item['productId']) ? (int)$item['productId'] : (int)preg_replace('/\D/', '', (string)$id);
        if ($prodId > 0) {
            $stmt = $db->prepare("SELECT restaurant_id, prep_time_minutes FROM products WHERE id = ? LIMIT 1");
            $stmt->execute([$prodId]);
            $pRow = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($pRow) {
                $rid = (int)($pRow['restaurant_id'] ?? 0);
                if ($rid > 0) $restaurantId = $rid;
                $pt = (int)($pRow['prep_time_minutes'] ?? 0);
                if ($pt > 0) $prepMinutes = $pt;
                break;
            }
        }
    }

    $rStmt = $db->prepare("SELECT id, name, address, latitude, longitude FROM restaurants WHERE id = ? LIMIT 1");
    $rStmt->execute([$restaurantId]);
    $rest = $rStmt->fetch(PDO::FETCH_ASSOC);

    if (!$rest) {
        $rest = [
            'id'        => 1,
            'name'      => 'Burger King Station - Buôn Ma Thuột',
            'address'   => '25 Nguyễn Tất Thành, Buôn Ma Thuột, Đắk Lắk',
            'latitude'  => 12.6795,
            'longitude' => 108.0505,
        ];
    }

    $rest = resolveRestaurantCoordinates($rest);
    $rest['prep_minutes'] = $prepMinutes;
    return $rest;
}

/**
 * Tính toàn bộ thông tin giao hàng chuẩn Grab cho giỏ hàng / sản phẩm
 */
function computeOrderShipping(PDO $db, array $cart, ?float $customerLat = null, ?float $customerLng = null, string $address = ''): array {
    $rest = getCartPrimaryRestaurant($db, $cart);
    $prepMinutes = max(8, (int)($rest['prep_minutes'] ?? 12));
    $source = 'default';

    if ($customerLat !== null && $customerLng !== null && abs($customerLat) > 0.001 && abs($customerLng) > 0.001) {
        $source = 'gps';
    } elseif (trim($address) !== '') {
        $est = estimateCoordinatesFromAddress($address);
        if ($est) {
            $customerLat = $est['lat'];
            $customerLng = $est['lng'];
            $source = 'address';
        }
    }

    if ($customerLat !== null && $customerLng !== null && abs($customerLat) > 0.001 && abs($customerLng) > 0.001) {
        $distanceKm = haversineDistanceKm((float)$rest['latitude'], (float)$rest['longitude'], $customerLat, $customerLng);
        $fee = calculateGrabShippingFee($distanceKm);
        $eta = estimateDeliveryMinutes($distanceKm, $prepMinutes);
    } else {
        $distanceKm = null;
        $fee = 14000.0; // Giá mở cửa 2km đầu mặc định khi chưa chọn địa chỉ
        $eta = $prepMinutes + 6;
    }

    return [
        'restaurant_id'      => (int)$rest['id'],
        'restaurant_name'    => $rest['name'],
        'restaurant_address' => $rest['address'],
        'restaurant_lat'     => (float)$rest['latitude'],
        'restaurant_lng'     => (float)$rest['longitude'],
        'customer_lat'       => $customerLat,
        'customer_lng'       => $customerLng,
        'distance_km'        => $distanceKm,
        'prep_minutes'       => $prepMinutes,
        'eta_minutes'        => $eta,
        'shipping_fee'       => $fee,
        'source'             => $source,
    ];
}

/**
 * Reverse geocode tọa độ GPS sang địa chỉ tiếng Việt ngắn gọn (OpenStreetMap Nominatim)
 */
function reverseGeocodeCoordinates(float $lat, float $lng): ?string {
    $url = sprintf(
        'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=%s&lon=%s&accept-language=vi',
        rawurlencode((string)$lat),
        rawurlencode((string)$lng)
    );
    $raw = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 4,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_USERAGENT      => 'FASTFOOD-BMT/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $resp = curl_exec($ch);
        if (is_string($resp)) {
            $raw = $resp;
        }
        curl_close($ch);
    } elseif (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => [
                'method'  => 'GET',
                'header'  => "User-Agent: FASTFOOD-BMT/1.0\r\n",
                'timeout' => 4,
            ],
        ]);
        $resp = @file_get_contents($url, false, $ctx);
        if (is_string($resp)) {
            $raw = $resp;
        }
    }
    if ($raw === '') {
        return null;
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return null;
    }
    $addr = is_array($data['address'] ?? null) ? $data['address'] : [];
    $street = trim(implode(' ', array_filter([
        (string)($addr['house_number'] ?? ''),
        (string)($addr['road'] ?? ($addr['pedestrian'] ?? '')),
    ])));
    $ward = (string)($addr['suburb'] ?? ($addr['quarter'] ?? ($addr['neighbourhood'] ?? ($addr['village'] ?? ''))));
    $district = (string)($addr['city_district'] ?? ($addr['district'] ?? ($addr['town'] ?? ($addr['city'] ?? ($addr['county'] ?? '')))));
    $province = (string)($addr['state'] ?? '');
    $parts = [];
    foreach ([$street, $ward, $district, $province] as $p) {
        $p = trim($p);
        if ($p !== '' && !in_array($p, $parts, true)) {
            $parts[] = $p;
        }
    }
    if (!empty($parts)) {
        return mb_substr(implode(', ', $parts), 0, 240, 'UTF-8');
    }
    $displayName = trim((string)($data['display_name'] ?? ''));
    return $displayName !== '' ? mb_substr($displayName, 0, 240, 'UTF-8') : null;
}

