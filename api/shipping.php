<?php
/**
 * FASTFOOD - Distance & Grab-style Shipping Fee API (/api/shipping.php)
 */
header('Content-Type: application/json; charset=utf-8');
require_once dirname(__DIR__) . '/config/config.php';
require_once ROOT_PATH . '/helpers/response.php';
require_once ROOT_PATH . '/helpers/shipping.php';

$db = getDB();
$raw = file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];

$lat = isset($body['lat']) && $body['lat'] !== '' && $body['lat'] !== null ? (float)$body['lat'] : null;
$lng = isset($body['lng']) && $body['lng'] !== '' && $body['lng'] !== null ? (float)$body['lng'] : null;
$address = trim((string)($body['address'] ?? $_GET['address'] ?? ''));
$productId = (int)($body['product_id'] ?? $_GET['product_id'] ?? 0);
$resolveAddress = !empty($body['resolve_address']);

$resolvedAddress = null;
if ($resolveAddress && $lat !== null && $lng !== null && abs($lat) > 0.001 && abs($lng) > 0.001) {
    $resolvedAddress = reverseGeocodeCoordinates($lat, $lng);
    if ($resolvedAddress !== null && $resolvedAddress !== '') {
        $address = $resolvedAddress;
    }
}

if ($productId > 0) {
    $targetCart = [['productId' => $productId]];
} else {
    $cart = $_SESSION['cart'] ?? [];
    $selectedCart = array_filter($cart, function ($item) {
        return !isset($item['selected']) || !empty($item['selected']);
    });
    $targetCart = $selectedCart ?: $cart;
}

$shipInfo = computeOrderShipping($db, $targetCart, $lat, $lng, $address);
if ($resolvedAddress !== null && $resolvedAddress !== '') {
    $shipInfo['resolved_address'] = $resolvedAddress;
}

if ($shipInfo['customer_lat'] !== null && $shipInfo['customer_lng'] !== null) {
    $savedPrev = $_SESSION['delivery_location'] ?? [];
    $_SESSION['delivery_location'] = [
        'lat'     => $shipInfo['customer_lat'],
        'lng'     => $shipInfo['customer_lng'],
        'address' => $address !== '' ? $address : (string)($savedPrev['address'] ?? ''),
    ];
}

jsonSuccess('Tính khoảng cách và phí giao hàng thành công', $shipInfo);

