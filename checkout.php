<?php
/**
 * FASTFOOD - Xác nhận & Thanh toán đơn hàng (Checkout)
 */
require_once __DIR__ . '/config/config.php';
requireLogin();

$currentUser = currentUser();
$rawCart = $_SESSION['cart'] ?? [];
$cart = array_filter($rawCart, function($item) {
    return !isset($item['selected']) || !empty($item['selected']);
});

if (empty($cart)) {
    header('Location: ' . getUrl('cart.php'));
    exit;
}

$db = getDB();
require_once ROOT_PATH . '/helpers/loyalty.php';

// Lấy thông tin điểm thưởng và hạng thành viên mới nhất
$userLoyalty = null;
$userPoints = 0;
$userTier = 'BRONZE';
$userId = (int)($currentUser['id'] ?? 0);

if ($userId > 0) {
    $uStmt = $db->prepare("SELECT full_name, phone, address, points_balance, member_tier, total_spent FROM users WHERE id = ? LIMIT 1");
    $uStmt->execute([$userId]);
    $userLoyalty = $uStmt->fetch(PDO::FETCH_ASSOC);
    if ($userLoyalty) {
        $userPoints = (int)$userLoyalty['points_balance'];
        $userTier = strtoupper($userLoyalty['member_tier'] ?? 'BRONZE');
    }
}

$loyaltySettings = getLoyaltySettings();
$pointRate = !empty($loyaltySettings['point_to_vnd_rate']) ? (float)$loyaltySettings['point_to_vnd_rate'] : 100.0;
$minRedeem = !empty($loyaltySettings['min_redeem_points']) ? (int)$loyaltySettings['min_redeem_points'] : 100;
$tiers = getMembershipTiers();
$currentTierData = $tiers[$userTier] ?? ($tiers['BRONZE'] ?? [
    'tier_name' => 'Đồng',
    'badge_icon' => '🥉',
    'badge_color' => '#cd7f32'
]);

$reorderPrefill = $_SESSION['reorder_prefill'] ?? null;
if ($reorderPrefill) {
    unset($_SESSION['reorder_prefill']);
}
$savedLoc = $_SESSION['delivery_location'] ?? [];
$defaultName = $reorderPrefill['name'] ?? ($userLoyalty['full_name'] ?? ($currentUser['full_name'] ?? ''));
$defaultPhone = $reorderPrefill['phone'] ?? ($userLoyalty['phone'] ?? ($currentUser['phone'] ?? ''));
$defaultAddress = $reorderPrefill['address'] ?? (!empty($savedLoc['address']) ? (string)$savedLoc['address'] : ($userLoyalty['address'] ?? ($currentUser['address'] ?? '')));
$defaultNotes = $reorderPrefill['notes'] ?? '';
$prefillPay = strtolower((string)($reorderPrefill['payment_method'] ?? 'cod'));
$selectedPayUi = strtolower((string)($_POST['paymentMethod'] ?? (in_array($prefillPay, ['banking', 'vietqr', 'momo'], true) ? 'vietqr' : 'cod')));

$error = '';
$subtotal = 0;
foreach ($cart as $item) {
    $subtotal += (float)$item['price'] * (int)$item['qty'];
}
require_once ROOT_PATH . '/helpers/shipping.php';
$reqLat = isset($_POST['delivery_latitude']) && $_POST['delivery_latitude'] !== '' ? (float)$_POST['delivery_latitude'] : ($savedLoc['lat'] ?? null);
$reqLng = isset($_POST['delivery_longitude']) && $_POST['delivery_longitude'] !== '' ? (float)$_POST['delivery_longitude'] : ($savedLoc['lng'] ?? null);
$reqAddr = trim((string)($_POST['customer_address'] ?? $defaultAddress ?? ($savedLoc['address'] ?? '')));
$shippingInfo = ($subtotal > 0)
    ? computeOrderShipping($db, array_values($cart), $reqLat, $reqLng, $reqAddr)
    : ['shipping_fee' => 0.0, 'distance_km' => null, 'eta_minutes' => 18, 'restaurant_name' => '', 'restaurant_address' => '', 'customer_lat' => null, 'customer_lng' => null];
$shippingFee = (float)$shippingInfo['shipping_fee'];

// Xử lý giảm giá từ Coupon / Voucher (Hỗ trợ dùng đồng thời 1 mã giảm món + 1 mã Freeship)
require_once ROOT_PATH . '/helpers/voucher.php';
$appliedCoupon = $_SESSION['applied_coupon'] ?? null;
$appliedFreeship = $_SESSION['applied_freeship_coupon'] ?? null;
$foodDiscount = 0.0;
$shippingDiscount = 0.0;

if ($appliedCoupon && $subtotal > 0) {
    $cType = strtolower((string)($appliedCoupon['voucher_type'] ?? ($appliedCoupon['discount_type'] ?? '')));
    if ($cType === 'free_shipping') {
        $_SESSION['applied_freeship_coupon'] = $appliedCoupon;
        $appliedFreeship = $appliedCoupon;
        unset($_SESSION['applied_coupon']);
        $appliedCoupon = null;
    } else {
        $vCheck = validateAndCalculateVoucher($appliedCoupon, (float)$subtotal, $userId > 0 ? $userId : null, (float)$shippingFee, array_values($cart));
        if (!empty($vCheck['valid'])) {
            $foodDiscount = (float)$vCheck['discount_amount'];
        } else {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $error = $vCheck['reason'] ?? 'Voucher đang áp dụng không còn hợp lệ.';
            }
            if (empty($vCheck['missing_amount']) || !empty($vCheck['scope_mismatch'])) {
                unset($_SESSION['applied_coupon']);
                $appliedCoupon = null;
            }
            $foodDiscount = 0.0;
        }
    }
}

if ($appliedFreeship && $subtotal > 0) {
    if ($shippingFee > 0) {
        $fsCheck = validateAndCalculateVoucher($appliedFreeship, (float)$subtotal, $userId > 0 ? $userId : null, (float)$shippingFee, array_values($cart));
        if (!empty($fsCheck['valid'])) {
            $shippingDiscount = (float)$fsCheck['discount_amount'];
        } else {
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {
                $error = $fsCheck['reason'] ?? 'Mã Freeship đang áp dụng không còn hợp lệ.';
            }
            if (empty($fsCheck['missing_amount'])) {
                unset($_SESSION['applied_freeship_coupon']);
                $appliedFreeship = null;
            }
            $shippingDiscount = 0.0;
        }
    } else {
        $shippingDiscount = 0.0;
    }
}

$discount = min($subtotal + $shippingFee, $foodDiscount + $shippingDiscount);
$payableBeforePoints = max(0, $subtotal + $shippingFee - $discount);
$maxPointsForOrder = (int)floor($payableBeforePoints / $pointRate);
$maxUsablePoints = min($userPoints, $maxPointsForOrder);
if ($maxUsablePoints < $minRedeem) {
    $maxUsablePoints = 0;
}
$total = $payableBeforePoints;
$freeshipSuggestions = getCartFreeshipRecommendations(array_values($cart), (float)$subtotal, (float)$shippingFee, $userId > 0 ? $userId : null, $db);

// Xử lý gửi Form Đặt Hàng
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = trim($_POST['customer_name'] ?? '');
    $phone   = trim($_POST['customer_phone'] ?? '');
    $address = trim($_POST['customer_address'] ?? '');
    $notes   = trim($_POST['customer_notes'] ?? '');
    $method  = trim($_POST['paymentMethod'] ?? 'cod');

    if ($error) {
        // Giữ lỗi voucher từ bước xác thực trước khi tạo đơn
    } elseif (mb_strlen($name) < 3) {
        $error = 'Vui lòng nhập họ và tên người nhận hợp lệ.';
    } elseif (!preg_match('/^[0-9+() -]{10,15}$/', $phone)) {
        $error = 'Số điện thoại người nhận không hợp lệ.';
    } elseif (mb_strlen($address) < 6) {
        $error = 'Vui lòng nhập địa chỉ giao hàng cụ thể.';
    } else {
        // Xử lý điểm thưởng muốn sử dụng
        $pointsToUse = 0;
        $pointsDiscount = 0.0;
        if (isset($_POST['points_to_use'])) {
            $rawPoints = trim((string)$_POST['points_to_use']);
            if ($rawPoints !== '') {
                if (!ctype_digit($rawPoints)) {
                    $error = 'Số điểm thưởng phải là một số nguyên không âm.';
                } else {
                    $pointsToUse = (int)$rawPoints;
                }
            }
        }

        if (!$error && $pointsToUse > 0) {
            if (!$currentUser || $userId <= 0) {
                $error = 'Bạn cần đăng nhập để sử dụng điểm thưởng.';
            } elseif ($pointsToUse < $minRedeem) {
                $error = "Số điểm tối thiểu để sử dụng là {$minRedeem} điểm.";
            } elseif ($pointsToUse > $userPoints) {
                $error = "Số điểm sử dụng ({$pointsToUse}) vượt quá số dư hiện tại của bạn (" . number_format($userPoints) . " điểm).";
            } else {
                $pointsDiscount = $pointsToUse * $pointRate;
                if ($pointsDiscount > $payableBeforePoints) {
                    $error = "Số tiền giảm giá từ điểm (" . formatVND($pointsDiscount) . ") không được vượt quá số tiền cần thanh toán (" . formatVND($payableBeforePoints) . ").";
                }
            }
        }
    }

    if (!$error) {
        // Sinh mã đơn hàng ngẫu nhiên FFxxxx
        $orderCode = 'FF' . rand(1000, 9999);
        
        // Đảm bảo user_id hợp lệ trong bảng users để tránh lỗi foreign key constraint
        $userId = (int)($currentUser['id'] ?? 0);
        $userCheck = $db->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
        $userCheck->execute([$userId]);
        if (!$userCheck->fetch()) {
            $fallbackUser = $db->query("SELECT id FROM users WHERE role_id = 2 ORDER BY id ASC LIMIT 1")->fetch();
            $userId = $fallbackUser ? (int)$fallbackUser['id'] : 1;
            $_SESSION['user_id'] = $userId;
        }

        // Lấy restaurant_id từ sản phẩm đầu tiên trong giỏ hàng (mặc định 1)
        $restaurantId = 1;
        foreach ($cart as $id => $item) {
            $checkProdId = !empty($item['productId']) ? (int)$item['productId'] : (int)preg_replace('/\D/', '', (string)$id);
            if ($checkProdId > 0) {
                $pCheck = $db->prepare("SELECT restaurant_id FROM products WHERE id = ? LIMIT 1");
                $pCheck->execute([$checkProdId]);
                $rRow = $pCheck->fetch();
                if (!empty($rRow['restaurant_id'])) {
                    $restaurantId = (int)$rRow['restaurant_id'];
                    break;
                }
            }
        }

        $db->beginTransaction();
        try {
            // Xác thực & khóa cả 2 slot voucher (mã giảm món + mã Freeship) trong transaction
            $lockAndCalcVoucher = static function (?array $sessionVoucher, string $sessionKey) use ($db, $subtotal, $userId, $shippingFee, $cart) {
                if (!$sessionVoucher || empty($sessionVoucher['code'])) {
                    return null;
                }
                $vCode = strtoupper(trim((string)$sessionVoucher['code']));
                $vLockStmt = $db->prepare("SELECT * FROM vouchers WHERE UPPER(code) = ? LIMIT 1 FOR UPDATE");
                $vLockStmt->execute([$vCode]);
                $freshV = $vLockStmt->fetch();
                $lockedFrom = $freshV ? 'vouchers' : null;
                if (!$freshV) {
                    $cLockStmt = $db->prepare("SELECT * FROM coupons WHERE UPPER(code) = ? LIMIT 1 FOR UPDATE");
                    $cLockStmt->execute([$vCode]);
                    $freshV = $cLockStmt->fetch();
                    if ($freshV) $lockedFrom = 'coupons';
                }
                if (!$freshV) {
                    unset($_SESSION[$sessionKey]);
                    throw new Exception('Mã ưu đãi "' . $vCode . '" không còn hiệu lực.');
                }
                $reCheck = validateAndCalculateVoucher($freshV, (float)$subtotal, $userId > 0 ? $userId : null, (float)$shippingFee, array_values($cart));
                if (empty($reCheck['valid'])) {
                    unset($_SESSION[$sessionKey]);
                    throw new Exception($reCheck['reason'] ?? 'Voucher "' . $vCode . '" không còn hợp lệ để áp dụng.');
                }
                $fkStmt = $db->prepare("SELECT id FROM coupons WHERE UPPER(code) = ? LIMIT 1");
                $fkStmt->execute([$vCode]);
                $fkId = $fkStmt->fetchColumn();
                return [
                    'voucher_id'  => (int)$freshV['id'],
                    'locked_from' => $lockedFrom,
                    'coupon_id'   => $fkId ? (int)$fkId : null,
                    'discount'    => (float)$reCheck['discount_amount'],
                ];
            };

            $lockedFood = $lockAndCalcVoucher($appliedCoupon, 'applied_coupon');
            $lockedShip = ($shippingFee > 0) ? $lockAndCalcVoucher($appliedFreeship, 'applied_freeship_coupon') : null;

            $foodDiscount = $lockedFood ? $lockedFood['discount'] : 0.0;
            $shippingDiscount = $lockedShip ? $lockedShip['discount'] : 0.0;
            $discount = min($subtotal + $shippingFee, $foodDiscount + $shippingDiscount);
            $couponIdForOrder = $lockedFood['coupon_id'] ?? ($lockedShip['coupon_id'] ?? null);

            $payableBeforePoints = max(0, $subtotal + $shippingFee - $discount);
            if ($pointsDiscount > $payableBeforePoints) {
                $pointsDiscount = $payableBeforePoints;
            }

            $total = max(0, $payableBeforePoints - $pointsDiscount);

            // Xác định trạng thái thanh toán nếu đơn hàng được thanh toán 100% bằng điểm (total == 0)
            if ($total == 0) {
                $paymentStatus = 'paid';
                $orderStatus   = 'pending';
            } else {
                $paymentStatus = 'pending';
                $orderStatus   = in_array($method, ['vietqr', 'banking', 'momo']) ? 'awaiting_payment' : 'pending';
            }
            $paymentMethodDb = ($method === 'vietqr' || $method === 'banking') ? 'banking' : (($method === 'momo') ? 'momo' : 'cod');

            // 1. Lưu vào bảng orders bao gồm delivery_latitude, delivery_longitude, points_used và points_discount
            $delivLat = $shippingInfo['customer_lat'] !== null ? (float)$shippingInfo['customer_lat'] : null;
            $delivLng = $shippingInfo['customer_lng'] !== null ? (float)$shippingInfo['customer_lng'] : null;
            $deliveryDistanceKm = $shippingInfo['distance_km'] !== null ? (float)$shippingInfo['distance_km'] : null;
            $stmt = $db->prepare("INSERT INTO orders 
                (order_code, customer_id, restaurant_id, coupon_id, recipient_name, recipient_phone, delivery_address, delivery_latitude, delivery_longitude, delivery_distance_km, note_for_restaurant,
                 subtotal, shipping_fee, discount_amount, points_used, points_discount, total_amount, payment_method, payment_status, order_status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([
                $orderCode,
                $userId,
                $restaurantId,
                $couponIdForOrder,
                $name,
                $phone,
                $address,
                $delivLat,
                $delivLng,
                $deliveryDistanceKm,
                $notes,
                $subtotal,
                $shippingFee,
                $discount,
                $pointsToUse,
                $pointsDiscount,
                $total,
                $paymentMethodDb,
                $paymentStatus,
                $orderStatus
            ]);
            $orderId = (int)$db->lastInsertId();

            // Áp dụng trừ điểm thưởng qua helpers/loyalty.php
            if ($pointsToUse > 0) {
                $redeemRes = redeemPointsAtCheckout($userId, $orderId, $pointsToUse, $orderCode);
                if (empty($redeemRes['success'])) {
                    throw new Exception($redeemRes['error'] ?? 'Không thể áp dụng trừ điểm thưởng.');
                }
            }

            foreach ([$lockedFood, $lockedShip] as $lockedV) {
                if ($lockedV && $lockedV['voucher_id'] > 0) {
                    if ($lockedV['locked_from'] === 'vouchers') {
                        if (!recordVoucherUsage($lockedV['voucher_id'], $userId, $orderId, $orderCode, (float)$lockedV['discount'])) {
                            throw new Exception('Không thể ghi nhận lượt sử dụng voucher.');
                        }
                    } elseif ($lockedV['locked_from'] === 'coupons') {
                        $db->prepare("UPDATE coupons SET usage_count = usage_count + 1 WHERE id = ?")->execute([$lockedV['voucher_id']]);
                    }
                }
            }

            // 2. Lưu từng món vào order_items
            $itemStmt = $db->prepare("INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price, subtotal, special_instructions)
                                      VALUES (?, ?, ?, ?, ?, ?, ?)");
            $orderItemsData = [];
            foreach ($cart as $id => $item) {
                $itemSub = (float)$item['price'] * (int)$item['qty'];
                $rawProdId = !empty($item['productId']) ? $item['productId'] : explode('_', (string)$id)[0];
                $realProdId = (int)preg_replace('/\D/', '', (string)$rawProdId);
                if ($realProdId <= 0) {
                    $realProdId = 1;
                }

                $variantParts = [];
                if (!empty($item['size']['name'])) {
                    $variantParts[] = $item['size']['name'];
                }
                if (!empty($item['toppings']) && is_array($item['toppings'])) {
                    $tNames = array_filter(array_map(fn($t) => $t['name'] ?? '', $item['toppings']));
                    if (!empty($tNames)) {
                        $variantParts[] = implode(', ', $tNames);
                    }
                }
                if (!empty($item['attributes']) && is_array($item['attributes'])) {
                    $aVals = array_filter(array_map(fn($a) => $a['value'] ?? '', $item['attributes']));
                    if (!empty($aVals)) {
                        $variantParts[] = implode(', ', $aVals);
                    }
                }
                if (!empty($item['note'])) {
                    $variantParts[] = trim((string)$item['note']);
                }
                $specText = !empty($variantParts) ? mb_substr(implode(' • ', $variantParts), 0, 250, 'UTF-8') : null;

                $itemStmt->execute([
                    $orderId,
                    $realProdId,
                    $item['name'],
                    $item['qty'],
                    $item['price'],
                    $itemSub,
                    $specText
                ]);
                $orderItemsData[] = [
                    'id'        => $id,
                    'productId' => $realProdId,
                    'name'      => $item['name'],
                    'price'     => $item['price'],
                    'qty'       => $item['qty'],
                    'image'     => $item['image'] ?? '',
                ];
            }

            // 3. Đồng bộ với realtime_orders để hỗ trợ Socket và VietQR
            $orderData = [
                'id'              => $orderCode,
                'orderCode'       => $orderCode,
                'userId'          => $userId,
                'customerName'    => $name,
                'recipient'       => ['name' => $name, 'phone' => $phone, 'address' => $address],
                'deliveryAddress' => $address,
                'phone'           => $phone,
                'subtotal'        => $subtotal,
                'shippingFee'     => $shippingFee,
                'discount'        => $discount,
                'pointsUsed'      => $pointsToUse,
                'pointsDiscount'  => $pointsDiscount,
                'total'           => $total,
                'paymentMethod'   => $paymentMethodDb,
                'paymentStatus'   => $paymentStatus,
                'status'          => $orderStatus,
                'statusText'      => ($method === 'cod') ? 'Chờ xác nhận' : 'Chờ thanh toán',
                'items'           => $orderItemsData,
                'notes'           => $notes,
                'createdAt'       => date('c'),
            ];

            $rtStmt = $db->prepare("INSERT INTO realtime_orders (order_code, user_id, order_data, status, created_at)
                                    VALUES (?, ?, ?, ?, NOW())");
            $rtStmt->execute([$orderCode, $userId, json_encode($orderData, JSON_UNESCAPED_UNICODE), $orderStatus]);

            // 4. Nếu thanh toán Online (VietQR / MoMo), tạo realtime_payments (nếu còn số tiền cần trả)
            if ($total > 0 && ($paymentMethodDb === 'banking' || $paymentMethodDb === 'momo')) {
                $qrUrl = buildVietQrUrl($orderCode, (float)$total);
                $requestId = $orderCode . '_' . time();
                $rpStmt = $db->prepare("INSERT INTO realtime_payments 
                    (order_code, payment_method, request_id, amount, status, qr_url, expires_at, created_at)
                    VALUES (?, ?, ?, ?, 'pending', ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE), NOW())");
                $rpStmt->execute([$orderCode, $paymentMethodDb, $requestId, $total, $qrUrl]);
            }

            $db->commit();

            // Xóa các món đã đặt khỏi giỏ hàng và gỡ voucher đã áp dụng
            foreach (array_keys($cart) as $orderedKey) {
                unset($_SESSION['cart'][$orderedKey]);
            }
            if (empty($_SESSION['cart'])) {
                unset($_SESSION['cart']);
            }
            if ($userId > 0) {
                require_once ROOT_PATH . '/helpers/cart_storage.php';
                saveUserCartToDB($userId, $_SESSION['cart'] ?? []);
            }
            unset($_SESSION['applied_coupon'], $_SESSION['applied_freeship_coupon']);

            // Điều hướng
            if ($total > 0 && ($paymentMethodDb === 'banking' || $paymentMethodDb === 'momo')) {
                header('Location: ' . getUrl("payment.php?orderCode=" . urlencode($orderCode) . "&just_ordered=1"));
            } else {
                header('Location: ' . getUrl("order-tracking.php?id=" . urlencode($orderCode) . "&just_ordered=1"));
            }
            exit;

        } catch (Exception $e) {
            $db->rollBack();
            if (empty($_SESSION['applied_coupon'])) {
                $appliedCoupon = null;
                $foodDiscount = 0.0;
            }
            if (empty($_SESSION['applied_freeship_coupon'])) {
                $appliedFreeship = null;
                $shippingDiscount = 0.0;
            }
            $discount = min($subtotal + $shippingFee, $foodDiscount + $shippingDiscount);
            $payableBeforePoints = max(0, $subtotal + $shippingFee - $discount);
            $total = $payableBeforePoints;
            $error = 'Lỗi hệ thống khi đặt hàng: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Xác Nhận & Thanh Toán Đơn Hàng - FASTFOOD';
$activeNav = 'cart';
$vCssVer = @filemtime(__DIR__ . '/css/vouchers.css') ?: '20261201';
$extraCss  = ['css/pages.css', 'css/vouchers.css?v=' . $vCssVer];

require_once ROOT_PATH . '/includes/header.php';
?>

<!-- Page Header Bar -->
<div class="page-header-bar">
  <div class="container">
    <div class="breadcrumb">
      <a href="<?= getUrl('index.php') ?>">Trang chủ</a> <span>/</span> 
      <a href="<?= getUrl('cart.php') ?>">Giỏ hàng</a> <span>/</span> 
      <span>Thanh toán</span>
    </div>
    <h1 class="page-title">Xác Nhận & Thanh Toán Đơn Hàng</h1>
  </div>
</div>

<main class="container">
  <?php if (!empty($reorderPrefill['added_count'])): ?>
    <div style="background:linear-gradient(135deg,#fffaf5,#fff7ed); border:1.5px solid #fed7aa; color:#9a3412; padding:0.95rem 1.2rem; border-radius:12px; margin-bottom:1.25rem; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:0.75rem;">
      <div style="font-size:0.92rem; line-height:1.45;">
        <span style="display:inline-flex; align-items:center; gap:6px;"><?= ffIcon('refresh', 16) ?> <strong>Đã khôi phục <?= (int)$reorderPrefill['added_count'] ?> món từ đơn #<?= escapeHtml($reorderPrefill['order_code'] ?? '') ?></strong> và điền sẵn thông tin giao nhận trước đó.</span>
        <?php if (!empty($reorderPrefill['skipped_items'])): ?>
          <div style="font-size:0.82rem; color:#b45309; margin-top:4px; display:flex; align-items:center; gap:5px;">
            <?= ffIcon('alert', 14) ?> <span>Đã bỏ qua <?= count($reorderPrefill['skipped_items']) ?> món tạm hết hàng: <?= escapeHtml(implode(', ', $reorderPrefill['skipped_items'])) ?>.</span>
          </div>
        <?php endif; ?>
      </div>
      <a href="<?= getUrl('cart.php') ?>" class="btn btn-outline btn-sm" style="white-space:nowrap; border-color:#fdba74; color:#c2410c; background:#fff; display:inline-flex; align-items:center; gap:5px;">
        <?= ffIcon('edit', 14) ?> Chỉnh sửa trong giỏ hàng
      </a>
    </div>
  <?php endif; ?>

  <?php if ($error): ?>
    <div style="background:#fef2f2; border:1px solid #fecaca; color:#dc2626; padding:1rem 1.25rem; border-radius:10px; margin-bottom:1.5rem; font-weight:600; display:flex; align-items:center; gap:8px;">
      <?= ffIcon('x-circle', 18) ?> <span><?= escapeHtml($error) ?></span>
    </div>
  <?php endif; ?>

  <form action="<?= getUrl('checkout.php') ?>" method="POST" class="checkout-layout">
    <!-- Left: Delivery Information & Payment Method -->
    <div>
      <!-- 1. Thông tin nhận hàng -->
      <div class="card" style="margin-bottom:2rem; padding:1.5rem; background:#fff; border-radius:12px; box-shadow:0 2px 10px rgba(0,0,0,0.04);">
        <h3 style="font-size:1.2rem; font-weight:800; color:var(--text-main); margin-bottom:1.25rem; display:flex; align-items:center; gap:8px;">
          <?= ffIcon('pin', 20) ?> <span>1. Thông Tin Nhận Hàng</span>
        </h3>

        <div class="grid grid-cols-2" style="gap:1rem; margin-bottom:1rem;">
          <div class="form-group">
            <label class="form-label" for="customer-name">Họ và Tên người nhận *</label>
            <input type="text" name="customer_name" id="customer-name" class="form-control" 
                   value="<?= escapeHtml($_POST['customer_name'] ?? $defaultName) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="customer-phone">Số điện thoại liên hệ *</label>
            <input type="tel" name="customer_phone" id="customer-phone" class="form-control" 
                   value="<?= escapeHtml($_POST['customer_phone'] ?? $defaultPhone) ?>" placeholder="0912345678" required>
          </div>
        </div>

        <div class="form-group" style="margin-bottom:1rem;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.4rem; gap:8px; flex-wrap:wrap;">
            <label class="form-label" for="customer-address" style="margin-bottom:0;">Địa chỉ nhận món chi tiết *</label>
            <button type="button" id="btn-detect-gps" style="display:inline-flex; align-items:center; gap:6px; padding:5px 12px; border-radius:999px; border:1px solid #00b14f; background:#ecfdf5; color:#047857; font-size:0.8rem; font-weight:700; cursor:pointer; transition:all .16s ease;">
              <?= ffIcon('pin', 14) ?><span>Lấy vị trí hiện tại (GPS)</span>
            </button>
          </div>
          <input type="text" name="customer_address" id="customer-address" class="form-control" 
                 value="<?= escapeHtml($_POST['customer_address'] ?? $defaultAddress) ?>" placeholder="Số nhà, tên đường, phường/xã" required>
          <input type="hidden" name="delivery_latitude" id="delivery-latitude" value="<?= $shippingInfo['customer_lat'] !== null ? escapeHtml((string)$shippingInfo['customer_lat']) : '' ?>">
          <input type="hidden" name="delivery_longitude" id="delivery-longitude" value="<?= $shippingInfo['customer_lng'] !== null ? escapeHtml((string)$shippingInfo['customer_lng']) : '' ?>">
        </div>

        <!-- Thẻ Khoảng cách & Giá ship theo km (đặt ngay dưới ô địa chỉ để định vị trực tiếp) -->
        <div id="grab-distance-card" style="background:linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%); border:1.5px solid #a7f3d0; border-radius:12px; padding:0.9rem 1.05rem; margin-bottom:1rem;">
          <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px;">
            <div style="flex:1; min-width:0;">
              <div style="font-size:0.86rem; font-weight:800; color:#047857; display:flex; align-items:center; gap:6px;">
                <?= ffIcon('truck', 16) ?><span>Khoảng cách &amp; Thời gian giao hàng</span>
              </div>
              <div style="font-size:0.8rem; color:#065f46; margin-top:4px; line-height:1.4;">
                Từ quán: <strong><?= escapeHtml($shippingInfo['restaurant_name'] ?? 'FASTFOOD') ?></strong><br>
                <span style="color:#047857; font-size:0.76rem;"><?= escapeHtml($shippingInfo['restaurant_address'] ?? '') ?></span>
              </div>
            </div>
            <div style="flex-shrink:0; text-align:right;">
              <span id="grab-distance-badge" style="display:inline-block; background:#059669; color:#fff; font-size:0.82rem; font-weight:800; padding:3px 10px; border-radius:999px; white-space:nowrap;">
                <?= $shippingInfo['distance_km'] !== null ? number_format((float)$shippingInfo['distance_km'], 1) . ' km' : '≤ 2.0 km' ?>
              </span>
              <div id="grab-eta-badge" style="font-size:0.8rem; color:#065f46; font-weight:700; margin-top:5px; white-space:nowrap;">
                ~<?= (int)$shippingInfo['eta_minutes'] ?> phút • <span id="grab-fee-inline" style="color:#047857; font-weight:800;"><?= formatVND($shippingFee) ?></span>
              </div>
            </div>
          </div>
        </div>

        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label" for="customer-notes">Ghi chú đơn hàng (cho tài xế/bếp làm món)</label>
          <input type="text" name="customer_notes" id="customer-notes" class="form-control" 
                 value="<?= escapeHtml($_POST['customer_notes'] ?? $defaultNotes) ?>" placeholder="Ví dụ: Gọi trước khi giao 5 phút, ít đá...">
        </div>
      </div>

      <!-- 2. Sử Dụng Điểm Thưởng FASTFOOD Rewards -->
      <?php if ($userId > 0): ?>
        <div class="card" style="margin-bottom:2rem; padding:1.5rem; background:#fff; border-radius:12px; box-shadow:0 2px 10px rgba(0,0,0,0.04); border-left:4px solid #ea580c;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.25rem;">
            <h3 style="font-size:1.2rem; font-weight:800; color:var(--text-main); margin:0; display:flex; align-items:center; gap:8px;">
              <?= ffIcon('gift', 20) ?> <span>2. Điểm Thưởng FASTFOOD Rewards</span>
            </h3>
            <span style="display:inline-flex; align-items:center; gap:0.4rem; padding:0.25rem 0.75rem; border-radius:20px; font-size:0.8rem; font-weight:700; background:<?= escapeHtml($currentTierData['badge_color'] ?? '#cd7f32') ?>18; color:<?= escapeHtml($currentTierData['badge_color'] ?? '#cd7f32') ?>; border:1px solid <?= escapeHtml($currentTierData['badge_color'] ?? '#cd7f32') ?>44;">
              <?= renderTierIconSvg($userTier, 15) ?> Hạng <?= escapeHtml($currentTierData['tier_name'] ?? 'Đồng') ?>
            </span>
          </div>

          <div style="display:flex; align-items:center; justify-content:space-between; background:#fff7ed; border:1px solid #fed7aa; border-radius:10px; padding:0.85rem 1rem; margin-bottom:1.25rem;">
            <div>
              <span style="font-size:0.85rem; color:#9a3412;">Số dư điểm khả dụng:</span>
              <div style="font-size:1.25rem; font-weight:900; color:#ea580c;">
                <?= number_format($userPoints) ?> <span style="font-size:0.85rem; font-weight:600;">điểm</span>
              </div>
            </div>
            <div style="text-align:right;">
              <span style="font-size:0.8rem; color:#9a3412;">Quy đổi tương đương:</span>
              <div style="font-size:1.05rem; font-weight:800; color:#c2410c;">
                ≈ <?= formatVND($userPoints * $pointRate) ?>
              </div>
            </div>
          </div>

          <?php if ($maxUsablePoints >= $minRedeem): ?>
            <div class="form-group" style="margin-bottom:0.75rem;">
              <label class="form-label" for="points-to-use" style="display:flex; justify-content:space-between; align-items:center; font-weight:700; font-size:0.9rem;">
                <span>Số điểm bạn muốn sử dụng:</span>
                <span style="font-size:0.8rem; color:var(--text-muted);">
                  Tối đa: <strong style="color:#ea580c;"><?= number_format($maxUsablePoints) ?></strong> điểm
                </span>
              </label>
              <div style="display:flex; gap:0.5rem; align-items:center;">
                <input type="number" 
                       name="points_to_use" 
                       id="points-to-use" 
                       class="form-control" 
                       min="0" 
                       max="<?= $maxUsablePoints ?>" 
                       step="10" 
                       placeholder="Nhập số điểm (VD: 100, 200...)" 
                       value="<?= escapeHtml($_POST['points_to_use'] ?? '') ?>"
                       style="font-weight:700; font-size:1.05rem; color:#ea580c;">
                <button type="button" id="btn-clear-points" class="btn" style="padding:0.6rem 0.9rem; white-space:nowrap; border-radius:8px; border:1px solid #cbd5e1; background:#f8fafc; font-weight:600; font-size:0.85rem; color:#64748b; cursor:pointer;">
                  ✕ Bỏ chọn
                </button>
              </div>
            </div>

            <!-- Quick selection chips -->
            <div style="display:flex; flex-wrap:wrap; gap:0.5rem; margin-bottom:0.85rem;">
              <?php if ($maxUsablePoints >= 100): ?>
                <button type="button" class="btn-quick-points" data-points="100" style="padding:0.35rem 0.75rem; border-radius:6px; border:1px solid #fdba74; background:#fffaf0; font-size:0.82rem; font-weight:700; color:#c2410c; cursor:pointer;">
                  +100 điểm (-10K)
                </button>
              <?php endif; ?>
              <?php if ($maxUsablePoints >= 200): ?>
                <button type="button" class="btn-quick-points" data-points="200" style="padding:0.35rem 0.75rem; border-radius:6px; border:1px solid #fdba74; background:#fffaf0; font-size:0.82rem; font-weight:700; color:#c2410c; cursor:pointer;">
                  +200 điểm (-20K)
                </button>
              <?php endif; ?>
              <?php if ($maxUsablePoints >= 500): ?>
                <button type="button" class="btn-quick-points" data-points="500" style="padding:0.35rem 0.75rem; border-radius:6px; border:1px solid #fdba74; background:#fffaf0; font-size:0.82rem; font-weight:700; color:#c2410c; cursor:pointer;">
                  +500 điểm (-50K)
                </button>
              <?php endif; ?>
              <button type="button" class="btn-quick-points" data-points="<?= $maxUsablePoints ?>" style="padding:0.35rem 0.75rem; border-radius:6px; border:1px solid #ea580c; background:#ea580c; font-size:0.82rem; font-weight:700; color:#fff; cursor:pointer; display:inline-flex; align-items:center; gap:5px;">
                <?= ffIcon('star', 13) ?><span>Dùng tối đa (<?= number_format($maxUsablePoints) ?> điểm)</span>
              </button>
            </div>

            <div id="points-feedback-msg" style="font-size:0.85rem; font-weight:600; min-height:1.25rem; margin-bottom:0.5rem;"></div>

            <p style="font-size:0.78rem; color:var(--text-muted); margin:0; line-height:1.4; display:flex; align-items:center; gap:6px;">
              <?= ffIcon('bulb', 14) ?> <span><strong>Tỷ lệ quy đổi:</strong> 100 điểm = 10.000 VNĐ. Điểm sẽ được trừ trực tiếp vào giá trị thanh toán của đơn hàng.</span>
            </p>
          <?php else: ?>
            <p style="font-size:0.85rem; color:#64748b; margin:0; line-height:1.5;">
              ℹ️ Bạn cần tối thiểu <strong><?= $minRedeem ?> điểm</strong> (tương đương <?= formatVND($minRedeem * $pointRate) ?>) để áp dụng giảm giá. Hãy tích lũy thêm điểm từ các đơn hàng tiếp theo nhé!
            </p>
            <input type="hidden" name="points_to_use" value="0">
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <!-- 3. Phương thức thanh toán -->
      <div class="card" style="padding:1.5rem; background:#fff; border-radius:12px; box-shadow:0 2px 10px rgba(0,0,0,0.04);">
        <h3 style="font-size:1.2rem; font-weight:800; color:var(--text-main); margin-bottom:1.25rem; display:flex; align-items:center; gap:8px;">
          <?= ffIcon('card', 20) ?> <span>3. Phương Thức Thanh Toán</span>
        </h3>

        <label class="payment-method-card" style="display:flex; align-items:center; gap:1rem; padding:1rem; border:2px solid <?= $selectedPayUi === 'cod' ? '#00b14f' : 'var(--border-color)' ?>; background:<?= $selectedPayUi === 'cod' ? '#f6fef9' : '#fff' ?>; border-radius:10px; margin-bottom:1rem; cursor:pointer;">
          <input type="radio" name="paymentMethod" value="cod" <?= $selectedPayUi === 'cod' ? 'checked' : '' ?> style="accent-color:var(--primary-color);">
          <div style="width:44px; height:44px; border-radius:8px; background:#e8f8ee; color:#00b14f; display:flex; align-items:center; justify-content:center; font-weight:800;">
            COD
          </div>
          <div>
            <strong style="display:block; font-size:0.95rem;">Thanh toán tiền mặt khi nhận hàng (COD)</strong>
            <small style="color:var(--text-secondary);">Thanh toán trực tiếp cho shipper khi giao đồ ăn</small>
          </div>
        </label>

        <label class="payment-method-card" style="display:flex; align-items:center; gap:1rem; padding:1rem; border:2px solid <?= $selectedPayUi === 'vietqr' ? '#ea580c' : '#fed7aa' ?>; background:<?= $selectedPayUi === 'vietqr' ? '#fff7ed' : '#fffaf6' ?>; border-radius:10px; margin-bottom:1rem; cursor:pointer;">
          <input type="radio" name="paymentMethod" value="vietqr" <?= $selectedPayUi === 'vietqr' ? 'checked' : '' ?> style="accent-color:var(--primary-color);">
          <div style="width:44px; height:44px; border-radius:8px; background:#ffedd5; color:#ea580c; display:flex; align-items:center; justify-content:center; font-weight:900;">
            QR
          </div>
          <div>
            <strong style="display:block; font-size:0.95rem; color:#ea580c;">Chuyển khoản VietQR tự động (Khuyên dùng)</strong>
            <small style="color:var(--text-secondary);">Quét mã QR chuẩn VietQR / Napas 247, hệ thống tự động duyệt đơn</small>
          </div>
        </label>
      </div>
    </div>

    <!-- Right: Order Summary Bill -->
    <div>
      <div class="cart-summary-card" style="padding:1.5rem; background:#fff; border-radius:12px; box-shadow:0 2px 10px rgba(0,0,0,0.04); position:sticky; top:90px;">
        <h3 style="font-size:1.15rem; font-weight:800; color:var(--text-main); margin-bottom:1.25rem;">
          Đơn Hàng Của Bạn (<?= count($cart) ?> món)
        </h3>

        <!-- Danh sách tóm tắt món -->
        <div style="max-height:240px; overflow-y:auto; margin-bottom:1rem; border-bottom:1px solid var(--border-color); padding-bottom:0.75rem;">
          <?php foreach ($cart as $cKey => $item): 
            $cImg = !empty($item['image']) ? $item['image'] : '';
            if (!$cImg) {
                $pId = (int)preg_replace('/\D/', '', $item['productId'] ?? $cKey);
                if ($pId > 0) {
                    try {
                        $cImg = $db->query("SELECT image_url FROM products WHERE id = $pId LIMIT 1")->fetchColumn() ?: '';
                    } catch (Exception $e) {}
                }
            }
            $cImg = getFoodImageUrl($cImg);
          ?>
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.75rem; font-size:0.9rem; gap:0.75rem;">
              <div style="display:flex; align-items:center; gap:0.75rem;">
                <img src="<?= escapeHtml($cImg) ?>" alt="<?= escapeHtml($item['name']) ?>" style="width:44px; height:44px; border-radius:8px; object-fit:cover; border:1px solid #f1f5f9; box-shadow:0 1px 3px rgba(0,0,0,0.06);" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=160&auto=format&fit=crop&q=80';">
                <div>
                  <strong><?= escapeHtml($item['name']) ?></strong>
                  <span style="color:var(--text-muted);"> × <?= $item['qty'] ?></span>
                  <?php if (!empty($item['size']['name'])): ?>
                    <div style="font-size:0.75rem; color:#2563eb; font-weight:700; margin-top:2px; display:flex; align-items:center; gap:4px;">
                      <?= ffIcon('ruler', 12) ?> <span>Cỡ: <?= escapeHtml($item['size']['name']) ?><?= !empty($item['size']['price']) ? ' (+' . formatVND($item['size']['price']) . ')' : '' ?></span>
                    </div>
                  <?php endif; ?>
                  <?php if (!empty($item['toppings']) && is_array($item['toppings'])): ?>
                    <div style="font-size:0.75rem; color:#ea580c; font-weight:600; margin-top:2px; display:flex; align-items:center; gap:4px;">
                      <?= ffIcon('sparkles', 12) ?> <span>Topping: <?= implode(', ', array_map(function($t) { return escapeHtml($t['name']); }, $item['toppings'])) ?></span>
                    </div>
                  <?php endif; ?>
                  <?php if (!empty($item['attributes']) && is_array($item['attributes'])): ?>
                    <div style="font-size:0.72rem; color:#64748b; font-weight:500; margin-top:1px; display:flex; align-items:center; gap:4px;">
                      <?= ffIcon('tag', 12) ?> <span><?= implode(' • ', array_map(function($a) { return escapeHtml($a['name'] . ': ' . $a['value']); }, $item['attributes'])) ?></span>
                    </div>
                  <?php endif; ?>
                  <?php if (!empty($item['note'])): ?>
                    <div style="font-size:0.72rem; color:#64748b; font-style:italic; margin-top:1px; display:flex; align-items:center; gap:4px;">
                      <?= ffIcon('note', 12) ?> <span><?= escapeHtml($item['note']) ?></span>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
              <span style="font-weight:700; white-space:nowrap;"><?= formatVND((float)$item['price'] * (int)$item['qty']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="summary-row">
          <span>Tạm tính món ăn:</span>
          <span style="font-weight:700;"><?= formatVND($subtotal) ?></span>
        </div>

        <div class="summary-row">
          <span>Phí vận chuyển <small id="summary-distance-label" style="color:#64748b;"><?= $shippingInfo['distance_km'] !== null ? '(' . number_format((float)$shippingInfo['distance_km'], 1) . ' km)' : '' ?></small>:</span>
          <span id="summary-shipping-fee" style="font-weight:700;"><?= $shippingFee > 0 ? formatVND($shippingFee) : '<span style="color:var(--success);">Miễn phí</span>' ?></span>
        </div>

        <?php if ($foodDiscount > 0): ?>
          <div class="summary-row" style="color:var(--success);">
            <span>Giảm giá khuyến mãi:</span>
            <span style="font-weight:700;">-<?= formatVND($foodDiscount) ?></span>
          </div>
        <?php endif; ?>

        <?php if ($shippingDiscount > 0): ?>
          <div class="summary-row" style="color:#0284c7;">
            <span>Giảm phí vận chuyển:</span>
            <span style="font-weight:700;">-<?= formatVND($shippingDiscount) ?></span>
          </div>
        <?php endif; ?>

        <!-- Tiêu đề Freeship & Voucher + nút Xem tất cả tách riêng ra ngoài hộp -->
        <div class="svb-outside-bar">
          <span class="svb-label"><?= ffIcon('ticket', 15) ?> <span>Freeship &amp; Voucher</span></span>
          <button type="button" class="svb-picker-link" onclick="openCheckoutVoucherPicker()">Xem tất cả ➔</button>
        </div>

        <!-- Khung gộp Freeship & Voucher giảm giá (Freeship trên + Voucher dưới) -->
        <div id="checkout-voucher-box" class="summary-voucher-box <?= ($appliedFreeship || $appliedCoupon) ? 'is-applied' : '' ?>">
          <div class="svb-input-row">
            <input type="text" id="checkout-coupon-input" placeholder="Nhập mã ưu đãi..." onkeydown="if(event.key==='Enter'){event.preventDefault();applyCheckoutManualVoucher();}">
            <button type="button" class="svb-apply-btn" onclick="applyCheckoutManualVoucher()">Áp dụng</button>
          </div>

          <?php if ($appliedFreeship || !empty($freeshipSuggestions['already_free']) || $appliedCoupon): ?>
            <div class="svb-unified-slots">
              <?php if ($appliedFreeship): ?>
                <div class="svb-slot-card is-ship">
                  <div class="svb-slot-head">
                    <div class="svb-slot-badges">
                      <span class="svb-code-pill is-ship"><?= escapeHtml($appliedFreeship['code']) ?></span>
                      <span class="svb-discount-pill">-<?= formatVND($shippingDiscount) ?> ship</span>
                    </div>
                    <button type="button" class="svb-slot-rm-btn" onclick="removeCheckoutVoucher('freeship')">Gỡ</button>
                  </div>
                  <div class="svb-slot-title"><?= escapeHtml($appliedFreeship['title']) ?></div>
                </div>
              <?php elseif (!empty($freeshipSuggestions['already_free'])): ?>
                <div class="svb-slot-card is-auto">
                  <?= ffIcon('truck', 14) ?>
                  <span><?= escapeHtml($freeshipSuggestions['context_label']) ?></span>
                </div>
              <?php endif; ?>

              <?php if ($appliedCoupon): ?>
                <div class="svb-slot-card is-food">
                  <div class="svb-slot-head">
                    <div class="svb-slot-badges">
                      <span class="svb-code-pill"><?= escapeHtml($appliedCoupon['code']) ?></span>
                      <span class="svb-discount-pill">-<?= formatVND($foodDiscount) ?></span>
                    </div>
                    <button type="button" class="svb-slot-rm-btn" onclick="removeCheckoutVoucher('food')">Gỡ</button>
                  </div>
                  <div class="svb-slot-title"><?= escapeHtml($appliedCoupon['title']) ?></div>
                </div>
              <?php endif; ?>
            </div>
          <?php elseif (!empty($freeshipSuggestions['vouchers'])): ?>
            <div class="svb-hint-line">
              <?= ffIcon('truck', 14) ?>
              <span>Có <?= count($freeshipSuggestions['vouchers']) ?> mã Freeship phù hợp — bấm <strong>Xem tất cả</strong> để chọn</span>
            </div>
          <?php endif; ?>
        </div>

        <div id="points-discount-row" class="summary-row" style="color:#ea580c; display:none;">
          <span>Giảm giá từ điểm (<span id="points-used-text">0</span> điểm):</span>
          <span style="font-weight:700;" id="points-discount-display">-0đ</span>
        </div>

        <div class="summary-row total-row" style="border-top:1px solid var(--border-color); padding-top:1rem; margin-top:0.75rem;">
          <span style="font-size:1.1rem; font-weight:800;">Tổng thanh toán:</span>
          <span id="order-total-display" style="color:var(--primary-color); font-size:1.4rem; font-weight:800;"><?= formatVND($total) ?></span>
        </div>

        <button type="submit" class="btn btn-primary btn-lg" style="width:100%; margin-top:1.5rem; font-size:1.05rem; display:inline-flex; align-items:center; justify-content:center; gap:8px;">
          <?= ffIcon('check', 18) ?> <span>Xác Nhận Đặt Hàng</span>
        </button>

        <p style="font-size:0.8rem; color:var(--text-muted); text-align:center; margin-top:0.75rem; line-height:1.4;">
          Bằng việc nhấn đặt hàng, bạn đồng ý với Điều khoản dịch vụ và Chính sách giao nhận của FASTFOOD.
        </p>
      </div>
    </div>
  </form>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const cfg = {
    pointRate: <?= (float)$pointRate ?>,
    minRedeem: <?= (int)$minRedeem ?>,
    maxUsablePoints: <?= (int)$maxUsablePoints ?>,
    subtotal: <?= (float)$subtotal ?>,
    foodDiscount: <?= (float)$foodDiscount ?>,
    shippingDiscountMax: <?= (float)$shippingDiscount ?>,
    hasFreeshipVoucher: <?= $appliedFreeship ? 'true' : 'false' ?>,
    shippingFee: <?= (float)$shippingFee ?>,
    payableBeforePoints: <?= (float)$payableBeforePoints ?>
  };

  // === TÍNH KHOẢNG CÁCH & GIÁ SHIP CHUẨN GRAB REALTIME ===
  const addrInput = document.getElementById('customer-address');
  const latInput = document.getElementById('delivery-latitude');
  const lngInput = document.getElementById('delivery-longitude');
  const gpsBtn = document.getElementById('btn-detect-gps');

  function applyShippingUpdate(shipData) {
    if (!shipData) return;
    const newFee = Number(shipData.shipping_fee) || 0;
    cfg.shippingFee = newFee;
    const effShipDiscount = cfg.hasFreeshipVoucher ? Math.min(newFee, cfg.shippingDiscountMax || newFee) : 0;
    const totalDisc = Math.min(cfg.subtotal + newFee, cfg.foodDiscount + effShipDiscount);
    cfg.payableBeforePoints = Math.max(0, cfg.subtotal + newFee - totalDisc);

    const distBadge = document.getElementById('grab-distance-badge');
    const etaBadge = document.getElementById('grab-eta-badge');
    const sumDist = document.getElementById('summary-distance-label');
    const sumFee = document.getElementById('summary-shipping-fee');

    if (distBadge) {
      distBadge.textContent = shipData.distance_km !== null && shipData.distance_km !== undefined
        ? `${Number(shipData.distance_km).toFixed(1)} km`
        : '≤ 2.0 km';
    }
    if (etaBadge) {
      etaBadge.innerHTML = `~${shipData.eta_minutes || 18} phút • <span id="grab-fee-inline" style="color:#047857; font-weight:800;">${formatVND(newFee)}</span>`;
    }
    if (sumDist) {
      sumDist.textContent = shipData.distance_km !== null && shipData.distance_km !== undefined
        ? `(${Number(shipData.distance_km).toFixed(1)} km)`
        : '';
    }
    if (sumFee) {
      sumFee.innerHTML = newFee > 0 ? formatVND(newFee) : '<span style="color:var(--success);">Miễn phí</span>';
    }
    if (typeof updatePreview === 'function' && pointsInput && pointsInput.value.trim() !== '') {
      updatePreview();
    } else if (totalDisplay) {
      totalDisplay.textContent = formatVND(cfg.payableBeforePoints);
    }
  }

  async function recalcGrabShipping(lat = null, lng = null, resolveAddress = false) {
    try {
      const apiUrl = window.getApiUrl ? window.getApiUrl('api/shipping.php') : 'api/shipping.php';
      const res = await fetch(apiUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          lat: lat,
          lng: lng,
          address: addrInput ? addrInput.value.trim() : '',
          resolve_address: Boolean(resolveAddress)
        })
      });
      const json = await res.json();
      if (json && json.success && json.data) {
        if (latInput && json.data.customer_lat !== null) latInput.value = json.data.customer_lat;
        if (lngInput && json.data.customer_lng !== null) lngInput.value = json.data.customer_lng;
        applyShippingUpdate(json.data);
        return json.data;
      }
    } catch (err) {
      console.warn('[Shipping Calc]', err);
    }
    return null;
  }

  function formatReverseGeocodeAddress(nomJson) {
    if (!nomJson || typeof nomJson !== 'object') return '';
    const addr = nomJson.address || {};
    const street = [addr.house_number, addr.road || addr.pedestrian].filter(Boolean).join(' ').trim();
    const ward = addr.suburb || addr.quarter || addr.neighbourhood || addr.village || '';
    const district = addr.city_district || addr.district || addr.town || addr.city || addr.county || '';
    const province = addr.state || '';
    const parts = [];
    [street, ward, district, province].forEach((p) => {
      const clean = String(p || '').trim();
      if (clean && !parts.includes(clean)) parts.push(clean);
    });
    if (parts.length > 0) return parts.join(', ').slice(0, 240);
    return String(nomJson.display_name || '').trim().slice(0, 240);
  }

  let addrDebounce = null;
  addrInput?.addEventListener('input', () => {
    if (latInput) latInput.value = '';
    if (lngInput) lngInput.value = '';
    clearTimeout(addrDebounce);
    addrDebounce = setTimeout(() => recalcGrabShipping(null, null), 450);
  });

  const GPS_PIN_HTML = <?= json_encode(ffIcon('pin', 14) . '<span>Lấy vị trí hiện tại (GPS)</span>') ?>;
  const GPS_WAIT_HTML = <?= json_encode(ffIcon('clock', 14) . '<span>Đang định vị...</span>') ?>;
  const GPS_DONE_HTML = <?= json_encode(ffIcon('check', 14) . '<span>Đã định vị GPS</span>') ?>;

  gpsBtn?.addEventListener('click', () => {
    if (!navigator.geolocation) {
      alert('Trình duyệt của bạn không hỗ trợ định vị GPS.');
      return;
    }
    gpsBtn.disabled = true;
    gpsBtn.innerHTML = GPS_WAIT_HTML;
    navigator.geolocation.getCurrentPosition(
      async (pos) => {
        const lat = Number(pos.coords.latitude.toFixed(6));
        const lng = Number(pos.coords.longitude.toFixed(6));
        if (latInput) latInput.value = String(lat);
        if (lngInput) lngInput.value = String(lng);

        // Luôn cập nhật ô địa chỉ theo vị trí GPS vừa xác nhận (client Nominatim -> fallback server Nominatim -> tọa độ)
        let resolvedAddress = '';
        try {
          const ctrl = new AbortController();
          const tid = setTimeout(() => ctrl.abort(), 4500);
          const nomRes = await fetch(
            `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}&accept-language=vi`,
            { signal: ctrl.signal }
          );
          clearTimeout(tid);
          const nomJson = await nomRes.json();
          resolvedAddress = formatReverseGeocodeAddress(nomJson);
        } catch (e) {}

        let shipRes = null;
        if (resolvedAddress && addrInput) {
          addrInput.value = resolvedAddress;
          shipRes = await recalcGrabShipping(lat, lng, false);
        } else {
          shipRes = await recalcGrabShipping(lat, lng, true);
          if (shipRes && shipRes.resolved_address) {
            resolvedAddress = String(shipRes.resolved_address).trim();
          }
          if (!resolvedAddress) {
            resolvedAddress = `Vị trí GPS ${lat}, ${lng}`;
          }
          if (addrInput) {
            addrInput.value = resolvedAddress;
          }
          if (!shipRes || !shipRes.resolved_address) {
            await recalcGrabShipping(lat, lng, false);
          }
        }

        if (addrInput) {
          addrInput.style.borderColor = '#10b981';
          addrInput.style.boxShadow = '0 0 0 3px rgba(16, 185, 129, 0.16)';
          setTimeout(() => {
            addrInput.style.borderColor = '';
            addrInput.style.boxShadow = '';
          }, 2200);
        }

        try {
          localStorage.setItem('ff_delivery_loc', JSON.stringify({
            lat,
            lng,
            address: resolvedAddress || (addrInput ? addrInput.value.trim() : ''),
            ts: Date.now()
          }));
        } catch (e) {}

        if (typeof UIComponents !== 'undefined' && typeof UIComponents.showToast === 'function') {
          UIComponents.showToast('Đã cập nhật địa chỉ nhận món theo vị trí GPS!', 'success');
        }
        gpsBtn.disabled = false;
        gpsBtn.innerHTML = GPS_DONE_HTML;
        setTimeout(() => { gpsBtn.innerHTML = GPS_PIN_HTML; }, 2500);
      },
      () => {
        gpsBtn.disabled = false;
        gpsBtn.innerHTML = GPS_PIN_HTML;
        alert('Không thể lấy vị trí GPS. Hệ thống sẽ tự tính khoảng cách theo địa chỉ bạn nhập.');
      },
      { enableHighAccuracy: true, timeout: 8000 }
    );
  });

  const pointsInput = document.getElementById('points-to-use');
  const clearBtn = document.getElementById('btn-clear-points');
  const quickBtns = document.querySelectorAll('.btn-quick-points');
  const discountRow = document.getElementById('points-discount-row');
  const pointsUsedText = document.getElementById('points-used-text');
  const discountDisplay = document.getElementById('points-discount-display');
  const totalDisplay = document.getElementById('order-total-display');
  const feedbackMsg = document.getElementById('points-feedback-msg');

  function formatVND(val) {
    return new Intl.NumberFormat('vi-VN').format(Math.round(val)) + 'đ';
  }

  function updatePreview() {
    if (!pointsInput) return;
    let valStr = pointsInput.value.trim();
    if (valStr === '') {
      resetPreview();
      return;
    }
    let pts = parseInt(valStr, 10);
    if (isNaN(pts) || pts <= 0) {
      resetPreview();
      return;
    }

    if (pts < cfg.minRedeem) {
      if (discountRow) discountRow.style.display = 'none';
      if (totalDisplay) totalDisplay.textContent = formatVND(cfg.payableBeforePoints);
      if (feedbackMsg) {
        feedbackMsg.style.color = '#dc2626';
        feedbackMsg.innerHTML = `<span style="display:inline-flex;align-items:center;gap:5px;">${window.ffIcon ? window.ffIcon('alert', 14) : ''}<span>Tối thiểu cần ${cfg.minRedeem} điểm để đổi giảm giá.</span></span>`;
      }
      return;
    }

    if (pts > cfg.maxUsablePoints) {
      if (discountRow) discountRow.style.display = 'none';
      if (totalDisplay) totalDisplay.textContent = formatVND(cfg.payableBeforePoints);
      if (feedbackMsg) {
        feedbackMsg.style.color = '#dc2626';
        feedbackMsg.innerHTML = `<span style="display:inline-flex;align-items:center;gap:5px;">${window.ffIcon ? window.ffIcon('alert', 14) : ''}<span>Số điểm không được vượt quá ${cfg.maxUsablePoints.toLocaleString('vi-VN')} điểm.</span></span>`;
      }
      return;
    }

    // Valid points
    let discountVnd = pts * cfg.pointRate;
    let netTotal = Math.max(0, cfg.payableBeforePoints - discountVnd);

    if (discountRow) discountRow.style.display = 'flex';
    if (pointsUsedText) pointsUsedText.textContent = pts.toLocaleString('vi-VN');
    if (discountDisplay) discountDisplay.textContent = '-' + formatVND(discountVnd);
    if (totalDisplay) totalDisplay.textContent = formatVND(netTotal);
    if (feedbackMsg) {
      feedbackMsg.style.color = '#16a34a';
      feedbackMsg.innerHTML = `<span style="display:inline-flex;align-items:center;gap:5px;">${window.ffIcon ? window.ffIcon('check', 14) : ''}<span>Áp dụng giảm ${formatVND(discountVnd)} thành công!</span></span>`;
    }
  }

  function resetPreview() {
    if (discountRow) discountRow.style.display = 'none';
    if (totalDisplay) totalDisplay.textContent = formatVND(cfg.payableBeforePoints);
    if (feedbackMsg) {
      feedbackMsg.textContent = '';
    }
  }

  if (pointsInput) {
    pointsInput.addEventListener('input', updatePreview);
    pointsInput.addEventListener('change', updatePreview);
  }

  if (clearBtn) {
    clearBtn.addEventListener('click', function() {
      if (pointsInput) {
        pointsInput.value = '';
        updatePreview();
      }
    });
  }

  quickBtns.forEach(function(btn) {
    btn.addEventListener('click', function() {
      let pts = parseInt(this.getAttribute('data-points'), 10);
      if (pointsInput && !isNaN(pts)) {
        pointsInput.value = pts;
        updatePreview();
      }
    });
  });

  // Initial trigger if POST validation previously returned with points_to_use
  if (pointsInput && pointsInput.value) {
    updatePreview();
  }

  // Intercept form submit if invalid points entered
  const form = document.querySelector('.checkout-layout');
  if (form && pointsInput) {
    form.addEventListener('submit', function(e) {
      let pts = parseInt(pointsInput.value.trim(), 10) || 0;
      if (pts > 0 && pts < cfg.minRedeem) {
        e.preventDefault();
        alert('Số điểm tối thiểu để sử dụng là ' + cfg.minRedeem + ' điểm. Vui lòng kiểm tra lại.');
        pointsInput.focus();
        return false;
      }
      if (pts > cfg.maxUsablePoints) {
        e.preventDefault();
        alert('Số điểm không được vượt quá mức tối đa ' + cfg.maxUsablePoints.toLocaleString('vi-VN') + ' điểm.');
        pointsInput.focus();
        return false;
      }
    });
  }
});

function openCheckoutVoucherPicker() {
  const subtotal = <?= (float)$subtotal ?>;
  if (typeof VoucherModal !== 'undefined') {
    VoucherModal.open({
      subtotal: subtotal,
      onCloseChanged: function() {
        window.location.reload();
      }
    });
  }
}

async function applyCheckoutManualVoucher() {
  const inp = document.getElementById('checkout-coupon-input');
  if (!inp) return;
  const code = inp.value.trim();
  if (!code) {
    alert('Vui lòng nhập mã Freeship hoặc voucher.');
    inp.focus();
    return;
  }
  await applyCheckoutVoucherCode(code);
}

async function applyCheckoutVoucherCode(code) {
  if (!code) return;
  try {
    const url = window.getApiUrl ? window.getApiUrl('api/vouchers.php') : 'api/vouchers.php';
    const res = await fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'apply', code: code, subtotal: <?= (float)$subtotal ?> })
    });
    const data = await res.json();
    if (data && data.success) {
      window.location.reload();
    } else {
      alert((data && data.message) || 'Không thể áp dụng mã Freeship này.');
    }
  } catch (err) {
    console.error(err);
    alert('Lỗi kết nối khi áp dụng mã Freeship.');
  }
}

async function removeCheckoutVoucher(slot = '') {
  if (typeof VoucherModal !== 'undefined' && !slot) {
    await VoucherModal.removeVoucher();
    return;
  }
  try {
    const url = window.getApiUrl ? window.getApiUrl('api/vouchers.php') : 'api/vouchers.php';
    await fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'remove', slot })
    });
    window.location.reload();
  } catch (err) {
    console.error(err);
  }
}
</script>

<?php require_once ROOT_PATH . '/includes/voucher-modal.php'; ?>
<?php require_once ROOT_PATH . '/includes/footer.php'; ?>

