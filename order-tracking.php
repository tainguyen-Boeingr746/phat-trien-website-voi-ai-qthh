<?php
/**
 * FASTFOOD - Theo dõi tiến độ đơn hàng (Order Tracking)
 */
require_once __DIR__ . '/config/config.php';
requireLogin();

$orderCode = strtoupper(trim($_GET['id'] ?? $_GET['orderCode'] ?? ''));
if (!$orderCode) {
    header('Location: ' . getUrl('order-history.php'));
    exit;
}

$db = getDB();
$currentUser = currentUser();
$isManager = isAdminOrStaff();

function canCustomerModifyOrder(array $ordRow, $currentUser, bool $isManager): bool {
    $status = strtolower((string)($ordRow['order_status'] ?? ''));
    if (in_array($status, ['completed', 'delivered'], true)) return false;
    if ($isManager) return true;
    if (!in_array($status, ['', 'placed', 'confirmed', 'pending', 'awaiting_payment'], true)) {
        return false;
    }
    if (!empty($ordRow['customer_id'])) {
        return $currentUser && (int)$currentUser['id'] === (int)$ordRow['customer_id'];
    }
    return true;
}

// 1. Xử lý hủy đơn nếu khách yêu cầu và đơn còn ở trạng thái chờ/tiếp nhận
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_cancel'])) {
    $chkStmt = $db->prepare("SELECT * FROM orders WHERE order_code = ? LIMIT 1");
    $chkStmt->execute([$orderCode]);
    $ordRow = $chkStmt->fetch();

    if ($ordRow && canCustomerModifyOrder($ordRow, $currentUser, $isManager)) {
        $reasonPreset = trim($_POST['cancel_reason'] ?? '');
        $reasonCustom = trim($_POST['cancel_reason_custom'] ?? '');
        $reason = $reasonPreset === 'other'
            ? ($reasonCustom !== '' ? $reasonCustom : 'Khách hàng tự hủy trên website')
            : ($reasonPreset !== '' ? $reasonPreset : 'Khách hàng tự hủy trên website');
        $reason = mb_substr($reason, 0, 240);

        $cancelStmt = $db->prepare("UPDATE orders SET order_status = 'cancelled', cancellation_reason = ?, cancelled_at = NOW(), updated_at = NOW() WHERE id = ? AND LOWER(order_status) NOT IN ('completed', 'delivered')");
        $cancelStmt->execute([$reason, $ordRow['id']]);
        if ($cancelStmt->rowCount() !== 1) {
            $_SESSION['tracking_flash'] = ['type' => 'error', 'msg' => 'Đơn hàng đã hoàn thành hoặc trạng thái vừa thay đổi, không thể hủy.'];
            header('Location: ' . getUrl('order-tracking.php?id=' . urlencode($orderCode)));
            exit;
        }

        try {
            $cancelRt = $db->prepare("UPDATE realtime_orders SET status = 'cancelled', updated_at = NOW() WHERE order_code = ?");
            $cancelRt->execute([$orderCode]);
        } catch (Exception $e) {}

        require_once ROOT_PATH . '/helpers/loyalty.php';
        if (!empty($ordRow['customer_id']) && (int)$ordRow['customer_id'] > 0) {
            handleOrderCancellation((int)$ordRow['id']);
        }
        $_SESSION['cancelled_order_broadcast'] = $orderCode;
        $_SESSION['tracking_flash'] = ['type' => 'success', 'msg' => 'Đã hủy đơn hàng #' . $orderCode . '.'];
    } else {
        $_SESSION['tracking_flash'] = ['type' => 'error', 'msg' => 'Đơn hàng đã chuyển sang bước chế biến hoặc không đủ quyền hủy.'];
    }

    header('Location: ' . getUrl('order-tracking.php?id=' . urlencode($orderCode)));
    exit;
}

// 1b. Xử lý Đặt lại đơn hàng (thường sau khi khách hàng hủy đơn)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_reorder'])) {
    require_once ROOT_PATH . '/helpers/reorder.php';
    $reorderTarget = trim((string)($_POST['reorder_target'] ?? 'checkout'));
    $reRes = reorderOrderIntoSessionCart($db, $orderCode, $currentUser, $isManager, $reorderTarget);
    if (!empty($reRes['success']) && !empty($reRes['redirect'])) {
        header('Location: ' . getUrl($reRes['redirect']));
        exit;
    }
    $_SESSION['tracking_flash'] = [
        'type' => 'error',
        'msg'  => $reRes['message'] ?? 'Không thể đặt lại đơn hàng lúc này.',
    ];
    header('Location: ' . getUrl('order-tracking.php?id=' . urlencode($orderCode)));
    exit;
}

$stmt = $db->prepare("SELECT o.*, p.status AS realtime_payment_status 
                      FROM orders o
                      LEFT JOIN realtime_payments p ON o.order_code = p.order_code
                      WHERE o.order_code = ? LIMIT 1");
$stmt->execute([$orderCode]);
$order = $stmt->fetch();

if (!$order) {
    $_SESSION['history_flash'] = ['type' => 'error', 'msg' => "Không tìm thấy đơn hàng #$orderCode."];
    header('Location: ' . getUrl('order-history.php'));
    exit;
}

if (!canAccessOrder($order, $currentUser)) {
    $_SESSION['history_flash'] = ['type' => 'error', 'msg' => "Bạn không có quyền xem đơn hàng #$orderCode."];
    header('Location: ' . getUrl('order-history.php'));
    exit;
}

$canViewShipper = $isManager
    || ($currentUser && !empty($order['customer_id']) && (int)$currentUser['id'] === (int)$order['customer_id']);
$shipperInfo = ['full_name' => '', 'phone' => ''];
if ($canViewShipper && !empty($order['shipper_id'])) {
    $shipperStmt = $db->prepare("SELECT full_name, phone FROM users WHERE id = ? AND role_id = 4 LIMIT 1");
    $shipperStmt->execute([(int)$order['shipper_id']]);
    $shipperInfo = $shipperStmt->fetch(PDO::FETCH_ASSOC) ?: $shipperInfo;
}

// Lấy danh sách món trong đơn
$itemStmt = $db->prepare("SELECT * FROM order_items WHERE order_id = ?");
$itemStmt->execute([$order['id']]);
$items = $itemStmt->fetchAll();

// Kiểm tra xem đơn hàng đã được đánh giá chưa
$existingReview = null;
try {
    $revStmt = $db->prepare("SELECT id, rating, comment FROM reviews WHERE order_id = ? LIMIT 1");
    $revStmt->execute([(int)$order['id']]);
    $existingReview = $revStmt->fetch() ?: null;
} catch (Exception $e) {}
$existingShipperReview = null;
$canSubmitReview = $currentUser && (int)$currentUser['id'] === (int)$order['customer_id'];
if (!empty($order['shipper_id']) && $canSubmitReview) {
    try {
        $shipperReviewStmt = $db->prepare(
            'SELECT id, rating, comment FROM shipper_reviews WHERE order_id = ? AND user_id = ? LIMIT 1'
        );
        $shipperReviewStmt->execute([(int)$order['id'], (int)$currentUser['id']]);
        $existingShipperReview = $shipperReviewStmt->fetch() ?: null;
    } catch (Exception $e) {}
}
$hasCompleteReview = !$canSubmitReview || ($existingReview && (empty($order['shipper_id']) || $existingShipperReview));

$pageTitle = "Theo dõi đơn hàng #$orderCode - FASTFOOD";
$activeNav = 'orders';
$extraCss  = ['css/pages.css'];

$status = strtolower($order['order_status'] ?? '');
$steps = [
    'placed'           => 1,
    'confirmed'        => 1,
    'pending'          => 1,
    'awaiting_payment' => 1,
    'preparing'        => 2,
    'delivering'       => 3,
    'delivered'        => 4,
    'completed'        => 4,
    'cancelled'        => 0,
];
$currentStep = $steps[$status] ?? 1;
$canModifyOrder = canCustomerModifyOrder($order, $currentUser, $isManager);
$isPaidOrder = in_array(strtolower((string)($order['payment_status'] ?? '')), ['paid', 'completed'], true)
    || in_array(strtolower((string)($order['realtime_payment_status'] ?? '')), ['paid', 'completed'], true)
    || $currentStep >= 4;

$flashMsg = $_SESSION['tracking_flash'] ?? null;
if ($flashMsg) {
    unset($_SESSION['tracking_flash']);
}

require_once ROOT_PATH . '/includes/header.php';
?>

<style>
  .ot-main {
    max-width: 1140px;
    margin: 2rem auto 5rem;
  }

  .ot-split-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.18fr) minmax(0, 1fr);
    gap: 1.5rem;
    align-items: start;
  }

  .ot-flash {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    padding: 0.9rem 1.15rem;
    border-radius: 14px;
    font-size: 0.92rem;
    font-weight: 700;
    margin-bottom: 1.25rem;
    animation: fadeIn 0.22s ease;
  }
  .ot-flash.is-success {
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    color: #065f46;
  }
  .ot-flash.is-error {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #b91c1c;
  }

  .ot-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 20px;
    padding: 1.5rem 1.65rem;
    box-shadow: 0 8px 26px rgba(15, 23, 42, 0.04);
    margin-bottom: 0;
    min-width: 0;
    overflow: hidden;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
  }

  @media (min-width: 961px) {
    .ot-sticky-card {
      position: sticky;
      top: calc(var(--header-height, 74px) + 18px);
      z-index: 5;
    }
  }

  .ot-food-list {
    padding-right: 2px;
  }

  .ot-card-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.85rem;
    padding-bottom: 1.1rem;
    margin-bottom: 1.4rem;
    border-bottom: 1px dashed #e2e8f0;
  }

  .ot-order-meta {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-wrap: wrap;
  }

  .ot-order-badge-code {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    background: #fff7ed;
    border: 1px solid #fed7aa;
    color: #c2410c;
    font-weight: 800;
    font-size: 0.95rem;
    padding: 0.35rem 0.8rem;
    border-radius: 10px;
  }

  .ot-order-time {
    color: #64748b;
    font-size: 0.86rem;
    font-weight: 500;
  }

  .ot-back-link {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.42rem 0.9rem;
    border-radius: 999px;
    border: 1.5px solid #e2e8f0;
    background: #f8fafc;
    color: #475569;
    font-size: 0.83rem;
    font-weight: 700;
    text-decoration: none;
    transition: all 0.18s ease;
  }
  .ot-back-link:hover {
    border-color: #fdba74;
    background: #fff7ed;
    color: #ea580c;
    transform: translateX(-2px);
  }

  /* Modern Progress Stepper */
  .tracking-steps {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    position: relative;
    margin: 0.75rem 0 1.75rem;
    gap: 0.5rem;
  }
  .tracking-steps-track {
    position: absolute;
    top: 22px;
    left: 12.5%;
    right: 12.5%;
    height: 4px;
    background: #e2e8f0;
    border-radius: 999px;
    z-index: 1;
    overflow: hidden;
  }
  .tracking-steps-fill {
    height: 100%;
    background: linear-gradient(90deg, #10b981, #f97316);
    border-radius: 999px;
    transition: width 0.45s cubic-bezier(0.22, 1, 0.36, 1);
  }
  .tracking-step {
    position: relative;
    z-index: 2;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
  }
  .tracking-dot {
    width: 46px;
    height: 46px;
    border-radius: 50%;
    background: #ffffff;
    border: 3px solid #cbd5e1;
    color: #64748b;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    margin-bottom: 0.65rem;
    transition: all 0.3s cubic-bezier(0.22, 1, 0.36, 1);
  }
  .tracking-step.active .tracking-dot {
    background: linear-gradient(135deg, #f97316, #ea580c);
    border-color: #ea580c;
    color: #ffffff;
    box-shadow: 0 0 0 5px rgba(249, 115, 22, 0.2), 0 6px 14px rgba(234, 88, 12, 0.25);
    transform: scale(1.06);
  }
  .tracking-step.done .tracking-dot {
    background: linear-gradient(135deg, #10b981, #059669);
    border-color: #10b981;
    color: #ffffff;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.22);
  }
  .tracking-step-label {
    font-size: 0.86rem;
    font-weight: 700;
    color: #64748b;
    line-height: 1.3;
  }
  .tracking-step.active .tracking-step-label { color: #ea580c; }
  .tracking-step.done .tracking-step-label { color: #059669; }

  /* Recipient & Payment Bento Box */
  .ot-info-bento {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 0.85rem;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.7rem;
  }

  .ot-field-item {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    min-width: 0;
    padding: 0.75rem 0.85rem;
    border-radius: 12px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    box-shadow: 0 1px 4px rgba(15, 23, 42, 0.03);
  }

  .ot-field-item.is-full {
    grid-column: 1 / -1;
  }

  .ot-field-item.is-note {
    background: #fffbeb;
    border-color: #fde68a;
  }

  .ot-field-icon {
    width: 32px;
    height: 32px;
    border-radius: 9px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    color: #64748b;
    display: grid;
    place-items: center;
    flex-shrink: 0;
  }

  .ot-field-icon.is-warm {
    background: #fff7ed;
    border-color: #fed7aa;
    color: #ea580c;
  }

  .ot-field-icon.is-blue {
    background: #eff6ff;
    border-color: #bfdbfe;
    color: #2563eb;
  }

  .ot-field-icon.is-green {
    background: #ecfdf5;
    border-color: #a7f3d0;
    color: #059669;
  }

  .ot-field-icon.is-red {
    background: #fef2f2;
    border-color: #fecaca;
    color: #dc2626;
  }

  .ot-field-body {
    min-width: 0;
    flex: 1;
  }

  .ot-field-label {
    display: block;
    font-size: 0.72rem;
    font-weight: 700;
    color: #64748b;
    margin-bottom: 3px;
  }

  .ot-field-val {
    display: block;
    font-size: 0.88rem;
    font-weight: 750;
    color: #0f172a;
    line-height: 1.38;
    overflow-wrap: anywhere;
  }

  .ot-field-sub {
    display: block;
    margin-top: 2px;
    font-size: 0.82rem;
    font-weight: 650;
    color: #475569;
  }

  .ot-phone-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin-top: 5px;
    padding: 2px 9px;
    border-radius: 999px;
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    color: #1d4ed8;
    font-size: 0.76rem;
    font-weight: 750;
    text-decoration: none;
    max-width: 100%;
    transition: background .15s ease, border-color .15s ease;
  }

  .ot-phone-pill:hover {
    background: #dbeafe;
    border-color: #93c5fd;
  }

  .ot-phone-pill[hidden] {
    display: none;
  }

  .ot-pay-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-top: 2px;
    padding: 0.2rem 0.62rem;
    border-radius: 999px;
    font-size: 0.74rem;
    font-weight: 750;
    line-height: 1.3;
    max-width: 100%;
    white-space: normal;
  }
  .ot-pay-chip.is-paid { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
  .ot-pay-chip.is-unpaid { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }

  /* Edit & Cancel Action Bar */
  .ot-action-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: nowrap;
    gap: 0.85rem;
    margin-top: 1.15rem;
    padding-top: 1.05rem;
    border-top: 1px dashed #e2e8f0;
  }

  .ot-action-hint {
    font-size: 0.82rem;
    color: #64748b;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
  }

  .ot-action-btns {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    flex-wrap: wrap;
  }

  .ot-btn-edit,
  .ot-btn-cancel {
    height: 40px;
    padding: 0 1.05rem;
    border-radius: 11px;
    font-size: 0.86rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.2s cubic-bezier(0.22, 1, 0.36, 1);
  }

  .ot-btn-edit {
    border: 1.5px solid #fed7aa;
    background: #fff7ed;
    color: #c2410c;
  }
  .ot-btn-edit:hover {
    background: #ea580c;
    border-color: #ea580c;
    color: #ffffff;
    transform: translateY(-2px);
    box-shadow: 0 8px 18px rgba(234, 88, 12, 0.22);
  }

  .ot-btn-cancel {
    border: 1.5px solid #fecaca;
    background: #fef2f2;
    color: #dc2626;
  }
  .ot-btn-cancel:hover {
    background: #dc2626;
    border-color: #dc2626;
    color: #ffffff;
    transform: translateY(-2px);
    box-shadow: 0 8px 18px rgba(220, 38, 38, 0.2);
  }

  /* Cancelled state & Reorder block */
  .ot-cancelled-box {
    background: linear-gradient(180deg, #fff5f5 0%, #fef2f2 100%);
    border: 1.5px solid #fecaca;
    color: #dc2626;
    padding: 1.35rem 1.45rem;
    border-radius: 16px;
    text-align: center;
    margin-bottom: 1.25rem;
  }
  .ot-cancelled-box h3 {
    font-size: 1.18rem;
    font-weight: 800;
    margin: 0 0 0.4rem;
    color: #b91c1c;
  }
  .ot-cancelled-reason {
    margin: 0;
    font-size: 0.94rem;
    color: #991b1b;
  }
  .ot-cancelled-note {
    font-size: 0.82rem;
    margin: 0.45rem 0 0;
    color: #b91c1c;
  }
  .ot-reorder-actions {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-wrap: wrap;
    gap: 0.7rem;
    margin-top: 1.1rem;
    padding-top: 1rem;
    border-top: 1px dashed #fca5a5;
  }
  .ot-btn-reorder,
  .ot-btn-reorder-cart {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 0.65rem 1.25rem;
    border-radius: 11px;
    font-family: inherit;
    font-size: 0.9rem;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.2s cubic-bezier(0.22, 1, 0.36, 1);
  }
  .ot-btn-reorder {
    border: none;
    background: linear-gradient(135deg, #f97316, #ea580c);
    color: #ffffff;
    box-shadow: 0 6px 16px rgba(234, 88, 12, 0.24);
  }
  .ot-btn-reorder:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 22px rgba(234, 88, 12, 0.34);
    filter: brightness(1.03);
  }
  .ot-btn-reorder-cart {
    border: 1.5px solid #fdba74;
    background: #ffffff;
    color: #c2410c;
  }
  .ot-btn-reorder-cart:hover {
    background: #fff7ed;
    border-color: #ea580c;
    color: #ea580c;
    transform: translateY(-2px);
    box-shadow: 0 6px 14px rgba(234, 88, 12, 0.14);
  }

  /* Food Items List & Summary */
  .ot-section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding-bottom: 0.9rem;
    margin-bottom: 0.75rem;
    border-bottom: 1px solid #e2e8f0;
  }
  .ot-section-title {
    margin: 0;
    font-size: 1.12rem;
    font-weight: 800;
    color: #0f172a;
    display: inline-flex;
    align-items: center;
    gap: 8px;
  }
  .ot-item-count-tag {
    font-size: 0.78rem;
    font-weight: 700;
    color: #475569;
    background: #f1f5f9;
    padding: 0.22rem 0.65rem;
    border-radius: 999px;
  }

  .ot-food-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.85rem 0.65rem;
    border-bottom: 1px dashed #f1f5f9;
    border-radius: 10px;
    gap: 0.85rem;
    transition: background-color 0.16s ease;
  }
  .ot-food-row:hover {
    background: #fffaf5;
  }

  .ot-food-left {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    min-width: 0;
    flex: 1;
  }
  .ot-food-thumb {
    width: 54px;
    height: 54px;
    border-radius: 11px;
    object-fit: cover;
    border: 1px solid #e2e8f0;
    flex-shrink: 0;
  }
  .ot-food-name {
    display: block;
    font-size: 0.96rem;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.35;
  }
  .ot-food-meta {
    display: flex;
    flex-direction: column;
    gap: 2px;
    color: #64748b;
    font-size: 0.82rem;
    line-height: 1.38;
    margin-top: 4px;
  }
  .ot-meta-line {
    display: block;
  }
  .ot-meta-line.is-opt::before {
    content: '•';
    color: #cbd5e1;
    margin-right: 5px;
  }
  .ot-food-price {
    color: #0f172a;
    font-weight: 800;
    font-size: 0.96rem;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
  }

  .ot-totals-box {
    margin-top: 1.15rem;
    padding-top: 1rem;
    border-top: 1px solid #e2e8f0;
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
  }
  .ot-totals-box .summary-row {
    font-variant-numeric: tabular-nums;
  }

  /* Modals */
  .ot-modal-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(15, 23, 42, 0.56);
    backdrop-filter: blur(4px);
    align-items: center;
    justify-content: center;
    padding: 1rem;
  }
  .ot-modal-backdrop.is-open {
    display: flex;
  }
  .ot-modal-box {
    background: #ffffff;
    width: 100%;
    max-width: 500px;
    max-height: 92vh;
    overflow-y: auto;
    border-radius: 20px;
    padding: 1.65rem;
    box-shadow: 0 24px 60px rgba(15, 23, 42, 0.24);
    position: relative;
    animation: fadeIn 0.2s ease;
  }
  .ot-modal-close {
    position: absolute;
    top: 14px;
    right: 14px;
    width: 34px;
    height: 34px;
    padding: 0;
    border-radius: 10px;
    border: 1.5px solid #e2e8f0;
    background: #ffffff;
    color: #64748b;
    font-size: 0;
    line-height: 1;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: all 0.18s ease;
  }
  .ot-modal-close svg {
    display: block;
    width: 16px;
    height: 16px;
    pointer-events: none;
  }
  .ot-modal-close:hover {
    background: #fee2e2;
    border-color: #fca5a5;
    color: #dc2626;
    transform: rotate(90deg);
  }

  /* Polished Order Review Modal */
  .ot-modal-box.is-review {
    max-width: 530px;
    max-height: 90vh;
    padding: 0;
    overflow: hidden;
    display: flex;
    flex-direction: column;
  }
  .ot-rv-form {
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    min-height: 0;
  }
  .ot-rv-head {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 1.1rem 3.2rem 0.95rem 1.35rem;
    background: linear-gradient(180deg, #f0fdf4 0%, #ffffff 100%);
    border-bottom: 1px solid #f1f5f9;
  }
  .ot-rv-head-icon {
    width: 44px;
    height: 44px;
    border-radius: 13px;
    background: #ecfdf5;
    border: 1px solid #bbf7d0;
    color: #059669;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }
  .ot-rv-head h3 {
    margin: 0 0 2px;
    font-size: 1.12rem;
    font-weight: 850;
    color: #0f172a;
  }
  .ot-rv-head p {
    margin: 0;
    font-size: 0.84rem;
    color: #64748b;
  }
  .ot-rv-body {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    scrollbar-width: thin;
    padding: 1rem 1.35rem;
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
  }
  .ot-rv-card {
    border-radius: 14px;
    padding: 0.9rem 1rem;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
  }
  .ot-rv-card[hidden] {
    display: none;
  }
  .ot-rv-card.is-food {
    background: linear-gradient(180deg, #fffaf5 0%, #ffffff 100%);
    border-color: #fed7aa;
  }
  .ot-rv-card.is-driver {
    background: linear-gradient(180deg, #f8fbff 0%, #ffffff 100%);
    border-color: #bfdbfe;
  }
  .ot-rv-card-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 0.5rem;
    flex-wrap: wrap;
  }
  .ot-rv-card-title {
    font-size: 0.92rem;
    font-weight: 800;
    color: #0f172a;
    margin: 0;
  }
  .ot-rv-card-sub {
    font-size: 0.77rem;
    color: #64748b;
    margin: 1px 0 0;
  }
  .ot-rv-stars-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    padding: 0.35rem 0.65rem;
    margin-bottom: 0.6rem;
    border-radius: 10px;
    background: #ffffff;
    border: 1px solid #f1f5f9;
  }
  .ot-rv-stars {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 1.55rem;
    line-height: 1;
    cursor: pointer;
    user-select: none;
  }
  .ot-rv-stars .review-star-item:hover,
  .ot-rv-stars .shipper-review-star-item:hover {
    transform: scale(1.14);
  }
  .ot-rv-star-label {
    font-size: 0.8rem;
    font-weight: 750;
    color: #ea580c;
    background: #fff7ed;
    padding: 3px 9px;
    border-radius: 999px;
    border: 1px solid #fed7aa;
    white-space: nowrap;
  }
  .ot-rv-footer {
    flex-shrink: 0;
    padding: 0.85rem 1.35rem;
    background: #f8fafc;
    border-top: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.65rem;
  }
  .ot-form-group {
    margin-bottom: 1rem;
  }
  .ot-form-label {
    display: block;
    font-size: 0.85rem;
    font-weight: 700;
    color: #334155;
    margin-bottom: 0.4rem;
  }
  .ot-form-input {
    width: 100%;
    padding: 0.68rem 0.9rem;
    border: 1.5px solid #cbd5e1;
    border-radius: 10px;
    font-family: inherit;
    font-size: 0.92rem;
    color: #0f172a;
    outline: none;
    transition: border-color 0.16s ease, box-shadow 0.16s ease;
  }
  .ot-form-input:focus {
    border-color: #f97316;
    box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.14);
  }
  .ot-cancel-reasons {
    display: grid;
    gap: 0.5rem;
    margin-bottom: 1rem;
  }
  .ot-reason-option {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.65rem 0.85rem;
    border: 1.5px solid #e2e8f0;
    border-radius: 10px;
    cursor: pointer;
    font-size: 0.88rem;
    font-weight: 600;
    color: #334155;
    transition: all 0.16s ease;
  }
  .ot-reason-option:hover {
    border-color: #fca5a5;
    background: #fef2f2;
  }
  .ot-reason-option input[type="radio"] {
    accent-color: #dc2626;
  }

  @media (max-width: 960px) {
    .ot-split-grid {
      grid-template-columns: minmax(0, 1fr);
    }
  }

  @media (max-width: 700px) {
    .ot-main {
      margin: 1rem auto 2.5rem;
    }
    .ot-split-grid {
      gap: 1rem;
    }
    .ot-card {
      padding: 0.95rem;
      border-radius: 16px;
    }
    .ot-card-top {
      padding-bottom: 0.85rem;
      margin-bottom: 1rem;
      gap: 0.65rem;
    }
    #tracking-delivered-banner {
      padding: 0.82rem 0.95rem !important;
      margin-bottom: 0.95rem !important;
      gap: 0.65rem !important;
    }
    #tracking-delivered-banner > div:last-child {
      display: grid !important;
      grid-template-columns: auto minmax(0, 1fr);
      width: 100%;
      gap: 0.45rem !important;
    }
    #tracking-delivered-banner form {
      display: flex !important;
      margin: 0;
    }
    #tracking-delivered-banner .ot-btn-reorder,
    #tracking-delivered-banner #btn-open-review-modal {
      height: 36px;
      padding: 0 0.58rem !important;
      font-size: 0.74rem !important;
      gap: 4px !important;
      justify-content: center;
      white-space: nowrap;
    }
    #tracking-delivered-banner #btn-open-review-modal {
      width: 100%;
    }
    .ot-info-bento {
      grid-template-columns: repeat(2, minmax(0, 1fr));
      background: #e2e8f0;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 0;
      gap: 1px;
      overflow: hidden;
    }
    .ot-field-item {
      display: grid;
      grid-template-columns: 20px minmax(0, 1fr);
      align-items: center;
      align-content: start;
      column-gap: 0.34rem;
      row-gap: 0.28rem;
      background: #ffffff;
      border: none;
      border-radius: 0;
      box-shadow: none;
      padding: 0.6rem 0.56rem;
    }
    .ot-field-item:last-child,
    .ot-field-item:has(+ .ot-field-item.is-note) {
      border-bottom: none;
    }
    .ot-field-item.is-note {
      background: #fffbeb;
      border: none;
      border-radius: 0;
      padding: 0.6rem 0.56rem;
      margin: 0;
    }
    .ot-field-icon {
      grid-column: 1;
      grid-row: 1;
      width: 20px;
      height: 20px;
      border-radius: 6px;
    }
    .ot-field-icon svg {
      width: 11px;
      height: 11px;
    }
    .ot-field-body {
      display: contents;
    }
    .ot-field-label {
      grid-column: 2;
      grid-row: 1;
      font-size: clamp(0.51rem, 2.4vw, 0.64rem);
      letter-spacing: -0.025em;
      white-space: nowrap;
      margin-bottom: 0;
      line-height: 1.25;
    }
    .ot-field-val,
    .ot-field-sub,
    .ot-phone-pill,
    #tracking-payment-status {
      grid-column: 1 / -1;
      justify-self: start;
    }
    .ot-field-val {
      font-size: 0.82rem;
      line-height: 1.32;
    }
    .ot-field-sub {
      font-size: 0.76rem;
      margin-top: -0.08rem;
    }
    .ot-phone-pill {
      font-size: 0.73rem;
      padding: 2px 8px;
      margin-top: 0;
    }
    .ot-pay-chip {
      font-size: 0.72rem;
      padding: 2px 8px;
      margin-top: 0;
    }
    .tracking-steps-track {
      top: 20px;
    }
    .tracking-dot {
      width: 40px;
      height: 40px;
    }
    .tracking-step-label {
      font-size: 0.76rem;
    }
    .ot-action-bar {
      flex-direction: column;
      align-items: stretch;
      margin-top: 0.85rem;
      padding-top: 0.8rem;
      gap: 0.55rem;
    }
    .ot-action-hint {
      font-size: 0.77rem;
      line-height: 1.38;
    }
    .ot-action-btns {
      width: 100%;
    }
    .ot-btn-edit,
    .ot-btn-cancel,
    .ot-btn-reorder,
    .ot-btn-reorder-cart {
      flex: 1;
      justify-content: center;
      height: 38px;
      font-size: 0.84rem;
      border-radius: 10px;
    }
    .ot-section-head {
      padding-bottom: 0.7rem;
      margin-bottom: 0.35rem;
    }
    .ot-section-title {
      font-size: 1.02rem;
    }
    .ot-food-row {
      display: grid;
      grid-template-columns: 50px minmax(0, 1fr);
      column-gap: 0.72rem;
      row-gap: 0.28rem;
      align-items: start;
      padding: 0.68rem 0.05rem;
      border-bottom: 1px dashed #e2e8f0;
      border-radius: 0;
    }
    .ot-food-row:last-child {
      border-bottom: none;
      padding-bottom: 0.25rem;
    }
    .ot-food-left {
      display: contents;
    }
    .ot-food-thumb {
      grid-column: 1;
      grid-row: 1 / span 2;
      width: 50px;
      height: 50px;
      border-radius: 10px;
    }
    .ot-food-left > div {
      grid-column: 2;
      grid-row: 1;
    }
    .ot-food-name {
      font-size: 0.89rem;
      line-height: 1.32;
    }
    .ot-food-meta {
      font-size: 0.74rem;
      line-height: 1.38;
      gap: 2px;
      margin-top: 4px;
    }
    .ot-food-price {
      grid-column: 2;
      grid-row: 2;
      justify-self: end;
      font-size: 0.9rem;
      color: #ea580c;
    }
    .ot-totals-box {
      margin-top: 0.75rem;
      padding-top: 0.75rem;
      gap: 0.36rem;
    }
    .ot-totals-box .summary-row {
      font-size: 0.86rem;
    }
    .ot-totals-box .summary-row.total-row {
      font-size: 1.1rem !important;
      margin-top: 0.35rem !important;
      padding-top: 0.55rem !important;
    }
    .ot-totals-box > div:last-child:not(.summary-row) {
      margin-top: 0.6rem !important;
      padding: 0.62rem 0.78rem !important;
      font-size: 0.8rem !important;
      border-radius: 10px !important;
    }
  }
</style>

<!-- Page Header Bar -->
<div class="page-header-bar">
  <div class="container">
    <div class="breadcrumb">
      <a href="<?= getUrl('index.php') ?>">Trang chủ</a> <span>/</span> 
      <a href="<?= getUrl('order-history.php') ?>">Đơn hàng</a> <span>/</span> 
      <span>#<?= escapeHtml($orderCode) ?></span>
    </div>
    <h1 class="page-title">Tiến Độ Đơn Hàng #<?= escapeHtml($orderCode) ?></h1>
  </div>
</div>

<main class="container ot-main">
  <?php if ($flashMsg): ?>
    <div class="ot-flash <?= $flashMsg['type'] === 'success' ? 'is-success' : 'is-error' ?>">
      <span><?= $flashMsg['type'] === 'success' ? ffIcon('check', 18) : ffIcon('alert', 18) ?></span>
      <span><?= escapeHtml($flashMsg['msg']) ?></span>
    </div>
  <?php endif; ?>

  <div class="ot-split-grid">
  <!-- Card 1: Trạng thái, Timeline & Thông tin giao nhận (Cố định sticky khi cuộn) -->
  <section class="ot-card ot-sticky-card">
    <div class="ot-card-top">
      <div class="ot-order-meta">
        <span class="ot-order-badge-code">Đơn #<?= escapeHtml($orderCode) ?></span>
        <span class="ot-order-time">Đặt lúc <?= formatDateTimeVN($order['created_at']) ?></span>
      </div>
      <a href="<?= getUrl('order-history.php') ?>" class="ot-back-link">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
        <span>Danh sách đơn hàng</span>
      </a>
    </div>

    <?php if ($status === 'cancelled'): ?>
      <div class="ot-cancelled-box">
        <h3 style="display:inline-flex; align-items:center; justify-content:center; gap:7px;"><?= ffIcon('x-circle', 20) ?> Đơn hàng đã bị hủy</h3>
        <p class="ot-cancelled-reason">Lý do: <strong><?= escapeHtml($order['cancellation_reason'] ?: 'Khách hàng yêu cầu hủy') ?></strong></p>
        <p class="ot-cancelled-note">Lưu ý: Nếu bạn có sử dụng điểm thưởng cho đơn này, điểm đã được tự động hoàn trả.</p>

        <form method="POST" action="<?= getUrl('order-tracking.php?id=' . urlencode($orderCode)) ?>" class="ot-reorder-actions">
          <input type="hidden" name="action_reorder" value="1">
          <button type="submit" name="reorder_target" value="checkout" class="ot-btn-reorder">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
            <span>Đặt lại đơn hàng</span>
          </button>
          <button type="submit" name="reorder_target" value="cart" class="ot-btn-reorder-cart">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
            <span>Thêm vào giỏ &amp; sửa món</span>
          </button>
        </form>
      </div>
    <?php else: ?>
      <?php $progressPct = max(0, min(100, ($currentStep - 1) * 33.333)); ?>
      <div class="tracking-steps">
        <div class="tracking-steps-track" aria-hidden="true">
          <div class="tracking-steps-fill" id="tracking-steps-fill" style="width: <?= $progressPct ?>%;"></div>
        </div>
        <div class="tracking-step <?= $currentStep >= 1 ? ($currentStep > 1 ? 'done' : 'active') : '' ?>">
          <div class="tracking-dot"><?= $currentStep > 1 ? '✓' : '1' ?></div>
          <span class="tracking-step-label">Tiếp nhận đơn</span>
        </div>
        <div class="tracking-step <?= $currentStep >= 2 ? ($currentStep > 2 ? 'done' : 'active') : '' ?>">
          <div class="tracking-dot"><?= $currentStep > 2 ? '✓' : '2' ?></div>
          <span class="tracking-step-label">Bếp nấu món</span>
        </div>
        <div class="tracking-step <?= $currentStep >= 3 ? ($currentStep > 3 ? 'done' : 'active') : '' ?>">
          <div class="tracking-dot"><?= $currentStep > 3 ? '✓' : '3' ?></div>
          <span class="tracking-step-label">Đang giao hàng</span>
        </div>
        <div class="tracking-step <?= $currentStep >= 4 ? 'done' : '' ?>">
          <div class="tracking-dot"><?= $currentStep >= 4 ? '✓' : '4' ?></div>
          <span class="tracking-step-label">Giao thành công</span>
        </div>
      </div>

      <!-- Banner trạng thái Giao hàng thành công -->
      <div id="tracking-delivered-banner" style="background:#ecfdf5; border:1px solid #a7f3d0; border-radius:14px; padding:1rem 1.25rem; margin-bottom:1.25rem; display:<?= $currentStep >= 4 ? 'flex' : 'none' ?>; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:0.75rem;">
        <div style="display:flex; align-items:center; gap:0.75rem;">
          <span style="width:40px; height:40px; border-radius:12px; background:#d1fae5; color:#059669; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0;"><?= ffIcon('check', 20) ?></span>
          <div>
            <strong style="color:#065f46; font-size:1.05rem; display:block;">Giao hàng thành công</strong>
            <span style="color:#047857; font-size:0.88rem;">Đơn hàng #<?= escapeHtml($orderCode) ?> đã được giao đến bạn. Chúc bạn ngon miệng!</span>
          </div>
        </div>
        <div style="display:flex; align-items:center; gap:0.55rem; flex-wrap:wrap;">
          <form method="POST" action="<?= getUrl('order-tracking.php?id=' . urlencode($orderCode)) ?>" style="display:inline-flex; margin:0;">
            <input type="hidden" name="action_reorder" value="1">
            <button type="submit" name="reorder_target" value="checkout" class="ot-btn-reorder" style="height:36px; padding:0 0.9rem; font-size:0.84rem; display:inline-flex; align-items:center; gap:6px;">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
              <span>Đặt lại đơn</span>
            </button>
          </form>
          <?php if ($canSubmitReview): ?>
            <button type="button" id="btn-open-review-modal" class="btn btn-primary btn-sm" style="white-space:nowrap; display:inline-flex; align-items:center; gap:6px;">
              <?= ffIcon('star', 15) ?> <span><?= $existingReview ? 'Xem / Sửa đánh giá (' . (int)$existingReview['rating'] . '★)' : 'Đánh giá đơn hàng' ?></span>
            </button>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>

    <!-- Chi tiết thông tin giao nhận & thanh toán -->
    <div class="ot-info-bento">
      <div class="ot-field-item<?= !$canViewShipper ? ' is-full' : '' ?>">
        <div class="ot-field-icon is-warm" aria-hidden="true">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        </div>
        <div class="ot-field-body">
          <span class="ot-field-label">Người nhận hàng</span>
          <span class="ot-field-val" id="ot-disp-recipient"><?= escapeHtml($order['recipient_name']) ?></span>
          <span class="ot-field-sub"><?= escapeHtml($order['recipient_phone']) ?></span>
        </div>
      </div>

      <?php if ($canViewShipper): ?>
        <div class="ot-field-item">
          <div class="ot-field-icon is-blue" aria-hidden="true">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="17" r="3"/><circle cx="18" cy="17" r="3"/><path d="M9 17h6l-3-7h4l2 4M6 14l2-4h5"/></svg>
          </div>
          <div class="ot-field-body">
            <span class="ot-field-label">Tài xế giao hàng</span>
            <span class="ot-field-val" id="ot-disp-shipper-name"><?= escapeHtml($shipperInfo['full_name'] ?: 'Chưa được phân công') ?></span>
            <a class="ot-phone-pill" id="ot-disp-shipper-phone" href="<?= !empty($shipperInfo['phone']) ? 'tel:' . escapeHtml($shipperInfo['phone']) : '#' ?>" <?= empty($shipperInfo['phone']) ? 'hidden' : '' ?>><?= escapeHtml($shipperInfo['phone'] ?? '') ?></a>
          </div>
        </div>
      <?php endif; ?>

      <div class="ot-field-item is-full">
        <div class="ot-field-icon is-warm" aria-hidden="true">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
        </div>
        <div class="ot-field-body">
          <span class="ot-field-label">Địa chỉ giao hàng</span>
          <span class="ot-field-val" id="ot-disp-address"><?= escapeHtml($order['delivery_address']) ?></span>
        </div>
      </div>

      <div class="ot-field-item">
        <div class="ot-field-icon" aria-hidden="true">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
        </div>
        <div class="ot-field-body">
          <span class="ot-field-label">Phương thức thanh toán</span>
          <span class="ot-field-val"><?= in_array(strtoupper($order['payment_method']), ['BANKING', 'SEPAY', 'VIETQR'], true) ? 'Chuyển khoản SePay / VietQR' : 'Tiền mặt khi nhận hàng (COD)' ?></span>
        </div>
      </div>

      <div class="ot-field-item">
        <div class="ot-field-icon <?= $isPaidOrder ? 'is-green' : 'is-red' ?>" id="tracking-payment-icon" aria-hidden="true">
          <?php if ($isPaidOrder): ?>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
          <?php else: ?>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          <?php endif; ?>
        </div>
        <div class="ot-field-body">
          <span class="ot-field-label">Trạng thái thanh toán</span>
          <div id="tracking-payment-status" style="display:flex; align-items:center; flex-wrap:wrap; gap:0.45rem;">
            <?php if ($isPaidOrder): ?>
              <span class="ot-pay-chip is-paid">Đã thanh toán</span>
            <?php else: ?>
              <span class="ot-pay-chip is-unpaid">Chưa thanh toán</span>
              <?php if ($order['payment_method'] === 'banking' && $status !== 'cancelled'): ?>
                <a href="<?= getUrl('payment.php?orderCode=' . urlencode($orderCode)) ?>" class="btn btn-primary btn-sm" style="padding:0.25rem 0.68rem; font-size:0.76rem;">Quét QR thanh toán</a>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <?php if (!empty($order['note_for_restaurant'])): ?>
        <div class="ot-field-item is-full is-note">
          <div class="ot-field-icon is-warm" aria-hidden="true">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
          </div>
          <div class="ot-field-body">
            <span class="ot-field-label">Ghi chú cho quán</span>
            <span class="ot-field-val"><?= escapeHtml($order['note_for_restaurant']) ?></span>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <!-- Thanh nút Hủy đơn (hiển thị khi đơn đang ở bước Tiếp nhận) -->
    <?php if ($canModifyOrder): ?>
      <div class="ot-action-bar" id="tracking-cancel-wrap">
        <span class="ot-action-hint">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
          Bạn có thể hủy đơn hàng trước khi bếp bắt đầu nấu món.
        </span>
        <div class="ot-action-btns">
          <button type="button" class="ot-btn-cancel" id="btn-open-cancel-order-modal">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
            <span>Hủy đơn hàng</span>
          </button>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- Card 2: Danh sách món ăn trong đơn -->
  <section class="ot-card">
    <div class="ot-section-head">
      <h3 class="ot-section-title">
        <span>Chi Tiết Món Ăn</span>
      </h3>
      <span class="ot-item-count-tag"><?= count($items) ?> món</span>
    </div>

    <div class="ot-food-list">
      <?php foreach ($items as $it): 
        $itImg = '';
        if (!empty($it['product_id'])) {
            try {
                $itImg = $db->query("SELECT image_url FROM products WHERE id = " . (int)$it['product_id'] . " LIMIT 1")->fetchColumn() ?: '';
            } catch (Exception $e) {}
        }
        $itImg = getFoodImageUrl($itImg);
      ?>
        <div class="ot-food-row">
          <div class="ot-food-left">
            <img src="<?= escapeHtml($itImg) ?>" alt="<?= escapeHtml($it['product_name']) ?>" class="ot-food-thumb" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=160&auto=format&fit=crop&q=80';">
            <div style="min-width:0;">
              <strong class="ot-food-name"><?= escapeHtml($it['product_name']) ?></strong>
              <div class="ot-food-meta">
                <span class="ot-meta-line">Số lượng: <strong>×<?= (int)$it['quantity'] ?></strong></span>
                <?php
                  $metaParts = !empty($it['special_instructions'])
                    ? array_values(array_filter(array_map('trim', preg_split('/\s*(?:[•\r\n]+|,(?!\d))\s*/u', (string)$it['special_instructions']))))
                    : [];
                  foreach ($metaParts as $metaPart):
                ?>
                  <span class="ot-meta-line is-opt"><?= escapeHtml($metaPart) ?></span>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <span class="ot-food-price"><?= formatVND($it['subtotal']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- Tóm tắt số tiền & Điểm thưởng Loyalty -->
    <div class="ot-totals-box">
      <div class="summary-row"><span>Tạm tính:</span><span><?= formatVND($order['subtotal']) ?></span></div>

      <?php if (!empty($order['discount_amount']) && (float)$order['discount_amount'] > 0): ?>
        <div class="summary-row" style="color:#16a34a;">
          <span>Giảm giá khuyến mãi / Voucher:</span>
          <span>-<?= formatVND($order['discount_amount']) ?></span>
        </div>
      <?php endif; ?>

      <?php if (!empty($order['points_used']) && (int)$order['points_used'] > 0): ?>
        <div class="summary-row" style="color:#ea580c; font-weight:600;">
          <span>Giảm giá tích điểm (<?= number_format($order['points_used']) ?> điểm):</span>
          <span>-<?= formatVND($order['points_discount']) ?></span>
        </div>
      <?php endif; ?>

      <div class="summary-row"><span>Phí giao hàng:</span><span><?= formatVND($order['shipping_fee']) ?></span></div>

      <div class="summary-row total-row" style="font-size:1.3rem; font-weight:900; color:var(--primary-color); margin-top:0.5rem; padding-top:0.65rem; border-top:1px dashed #e2e8f0;">
        <span>Tổng cộng:</span>
        <span><?= formatVND($order['total_amount']) ?></span>
      </div>

      <?php if (!empty($order['points_earned']) && (int)$order['points_earned'] > 0): ?>
        <div style="margin-top:0.85rem; padding:0.75rem 1rem; background:#ecfdf5; border:1px solid #a7f3d0; border-radius:12px; color:#065f46; display:flex; align-items:center; gap:0.65rem; font-size:0.9rem;">
          <span style="display:inline-flex; color:#059669; flex-shrink:0;"><?= ffIcon('gift', 19) ?></span>
          <div>
            Đơn hàng đã tích lũy thành công <strong>+<?= number_format($order['points_earned']) ?> điểm thưởng</strong> vào tài khoản thành viên của bạn!
          </div>
        </div>
      <?php elseif ($status === 'cancelled' && !empty($order['points_used']) && (int)$order['points_used'] > 0): ?>
        <div style="margin-top:0.85rem; padding:0.75rem 1rem; background:#eff6ff; border:1px solid #bfdbfe; border-radius:12px; color:#1e40af; display:flex; align-items:center; gap:0.65rem; font-size:0.9rem;">
          <span style="display:inline-flex; color:#2563eb; flex-shrink:0;"><?= ffIcon('refresh', 18) ?></span>
          <div>
            Đã hoàn trả <strong><?= number_format($order['points_used']) ?> điểm thưởng</strong> về tài khoản thành viên của bạn.
          </div>
        </div>
      <?php elseif ($status !== 'cancelled' && !empty($order['customer_id']) && (int)$order['customer_id'] > 0): ?>
        <?php
          require_once ROOT_PATH . '/helpers/loyalty.php';
          $uTier = 'BRONZE';
          try {
              $uRow = $db->query("SELECT member_tier FROM users WHERE id = " . (int)$order['customer_id'])->fetch();
              if ($uRow && !empty($uRow['member_tier'])) {
                  $uTier = $uRow['member_tier'];
              }
          } catch (Exception $e) {}
          $estPoints = calculateEarnPoints((float)$order['total_amount'], $uTier);
          if ($estPoints > 0):
        ?>
          <div style="margin-top:0.85rem; padding:0.75rem 1rem; background:#fffbeb; border:1px solid #fde68a; border-radius:12px; color:#92400e; display:flex; align-items:center; gap:0.65rem; font-size:0.88rem;">
            <span style="display:inline-flex; color:#d97706; flex-shrink:0;"><?= ffIcon('sparkles', 18) ?></span>
            <div>
              Dự kiến tích lũy <strong>+<?= number_format($estPoints) ?> điểm</strong> sau khi đơn hàng giao thành công!
            </div>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </section>
  </div>
</main>

<?php if ($canModifyOrder): ?>
<!-- Modal Xác Nhận Hủy Đơn Hàng -->
<div id="cancel-order-modal" class="ot-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cancel-order-modal-title">
  <div class="ot-modal-box">
    <button type="button" class="ot-modal-close" id="btn-close-cancel-order-modal" aria-label="Đóng"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    <h3 id="cancel-order-modal-title" style="margin:0 0 0.25rem; font-size:1.2rem; font-weight:800; color:#dc2626;">Xác nhận hủy đơn #<?= escapeHtml($orderCode) ?></h3>
    <p style="margin:0 0 1.1rem; font-size:0.86rem; color:#64748b;">Vui lòng chọn lý do hủy đơn để FASTFOOD phục vụ bạn tốt hơn:</p>

    <form action="<?= getUrl('order-tracking.php?id=' . urlencode($orderCode)) ?>" method="POST">
      <input type="hidden" name="action_cancel" value="1">
      <div class="ot-cancel-reasons">
        <label class="ot-reason-option"><input type="radio" name="cancel_reason" value="Đặt nhầm món / số lượng" checked> Đặt nhầm món hoặc số lượng</label>
        <label class="ot-reason-option"><input type="radio" name="cancel_reason" value="Thay đổi địa chỉ nhận hàng"> Thay đổi địa chỉ / người nhận</label>
        <label class="ot-reason-option"><input type="radio" name="cancel_reason" value="Muốn đổi phương thức thanh toán / voucher"> Muốn đổi voucher hoặc hình thức thanh toán</label>
        <label class="ot-reason-option"><input type="radio" name="cancel_reason" value="other" id="radio-cancel-other"> Lý do khác...</label>
      </div>
      <div class="ot-form-group" id="wrap-cancel-custom-reason" style="display:none;">
        <input type="text" name="cancel_reason_custom" class="ot-form-input" placeholder="Nhập lý do hủy đơn của bạn...">
      </div>
      <p style="font-size:0.8rem; color:#b91c1c; background:#fef2f2; border:1px solid #fecaca; padding:0.6rem 0.85rem; border-radius:9px; margin:0 0 1.15rem;">
        Lưu ý: Mỗi lần hủy đơn có thể ảnh hưởng ưu đãi phí ship cho đơn kế tiếp theo chính sách hệ thống.
      </p>
      <div style="display:flex; gap:0.65rem; justify-content:flex-end;">
        <button type="button" class="btn btn-outline btn-sm" id="btn-keep-order-modal">Giữ lại đơn</button>
        <button type="submit" class="btn btn-sm" style="background:#dc2626; color:#fff; border:none;">Xác nhận hủy đơn</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Pop-up Đánh Giá Đơn Hàng khi Giao hàng thành công -->
<div id="order-review-modal" class="ot-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="order-review-modal-title">
  <div class="ot-modal-box is-review">
    <button type="button" id="btn-close-review-modal" aria-label="Đóng" class="ot-modal-close"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    <div class="ot-rv-head">
      <div class="ot-rv-head-icon"><?= ffIcon('check', 22) ?></div>
      <div>
        <h3 id="order-review-modal-title">Giao hàng thành công!</h3>
        <p>Chia sẻ trải nghiệm về đơn hàng <strong>#<?= escapeHtml($orderCode) ?></strong></p>
      </div>
    </div>

    <form id="order-review-form" class="ot-rv-form">
      <div class="ot-rv-body">
        <!-- 1. Đánh giá món ăn & đơn hàng -->
        <div class="ot-rv-card is-food">
          <div class="ot-rv-card-head">
            <div>
              <h4 class="ot-rv-card-title">1. Đánh giá món ăn &amp; đơn hàng</h4>
              <p class="ot-rv-card-sub">Chất lượng món ăn và đóng gói từ quán</p>
            </div>
          </div>
          <div class="ot-rv-stars-row">
            <div id="review-stars-picker" class="ot-rv-stars">
              <?php $initRating = $existingReview ? (int)$existingReview['rating'] : 0; ?>
              <?php for ($s = 1; $s <= 5; $s++): ?>
                <span class="review-star-item" data-star="<?= $s ?>" style="color:<?= $s <= $initRating ? '#f59e0b' : '#cbd5e1' ?>; transition:transform .15s;">★</span>
              <?php endfor; ?>
            </div>
            <span id="review-rating-label" class="ot-rv-star-label">Chọn số sao</span>
            <input type="hidden" id="review-rating-input" value="<?= $initRating ?>">
          </div>
          <label for="review-comment-input" class="ot-form-label" style="font-size:0.8rem; margin-bottom:0.3rem;">Nhận xét món ăn (không bắt buộc):</label>
          <textarea id="review-comment-input" rows="2" placeholder="Món ăn nóng hổi, hương vị vừa miệng..." class="ot-form-input" style="font-size:0.86rem; padding:0.55rem 0.8rem;"><?= escapeHtml($existingReview['comment'] ?? '') ?></textarea>
        </div>

        <?php if ($canSubmitReview): ?>
          <!-- 2. Đánh giá tài xế -->
          <div class="ot-rv-card is-driver" id="shipper-review-card" <?= empty($order['shipper_id']) ? 'hidden' : '' ?>>
            <div class="ot-rv-card-head">
              <div>
                <h4 class="ot-rv-card-title">2. Đánh giá tài xế: <span id="shipper-review-name"><?= escapeHtml($shipperInfo['full_name'] ?: 'Tài xế') ?></span></h4>
                <p class="ot-rv-card-sub">Đánh giá riêng về thái độ và tốc độ giao hàng</p>
              </div>
            </div>
            <div class="ot-rv-stars-row">
              <div id="shipper-review-stars-picker" class="ot-rv-stars" aria-label="Chọn số sao cho tài xế">
                <?php $initShipperRating = $existingShipperReview ? (int)$existingShipperReview['rating'] : 0; ?>
                <?php for ($s = 1; $s <= 5; $s++): ?>
                  <span class="shipper-review-star-item" data-star="<?= $s ?>" style="color:<?= $s <= $initShipperRating ? '#f59e0b' : '#cbd5e1' ?>; transition:transform .15s;">★</span>
                <?php endfor; ?>
              </div>
              <span id="shipper-review-rating-label" class="ot-rv-star-label">Chọn số sao</span>
              <input type="hidden" id="shipper-review-rating-input" value="<?= $initShipperRating ?>">
            </div>
            <label for="shipper-review-comment-input" class="ot-form-label" style="font-size:0.8rem; margin-bottom:0.3rem;">Nhận xét về tài xế (không bắt buộc):</label>
            <textarea id="shipper-review-comment-input" rows="2" placeholder="Thái độ phục vụ, thời gian giao hàng..." class="ot-form-input" style="font-size:0.86rem; padding:0.55rem 0.8rem;"><?= escapeHtml($existingShipperReview['comment'] ?? '') ?></textarea>
          </div>
        <?php endif; ?>
      </div>

      <div class="ot-rv-footer">
        <button type="button" id="btn-skip-review-modal" class="btn btn-outline btn-sm">Để sau</button>
        <button type="submit" id="btn-submit-review" class="btn btn-primary btn-sm">Gửi đánh giá</button>
      </div>
    </form>
  </div>
</div>

<script>
  window.TRACKED_ORDER_CODE = '<?= escapeHtml($orderCode) ?>';

  (function() {
    const channel = (typeof BroadcastChannel !== 'undefined') ? new BroadcastChannel('fastfood_realtime') : null;

    <?php if (!empty($_GET['just_ordered'])): ?>
    if (channel) {
      const orderPayload = {
        order: {
          id: '<?= escapeHtml($order['order_code']) ?>',
          orderNo: '#<?= escapeHtml($order['order_code']) ?>',
          orderCode: '<?= escapeHtml($order['order_code']) ?>',
          customer: '<?= escapeHtml($order['recipient_name']) ?>',
          recipient: {
            name: '<?= escapeHtml($order['recipient_name']) ?>',
            phone: '<?= escapeHtml($order['recipient_phone']) ?>',
            address: '<?= escapeHtml($order['delivery_address']) ?>'
          },
          total: <?= (float)$order['total_amount'] ?>,
          paymentMethod: '<?= escapeHtml($order['payment_method']) ?>',
          paymentStatus: '<?= escapeHtml($order['payment_status']) ?>',
          status: '<?= escapeHtml($order['order_status']) ?>',
          createdAt: '<?= date('c') ?>'
        }
      };
      channel.postMessage({ type: 'order:new', data: orderPayload });
      channel.postMessage({ type: 'content:updated', collection: 'vouchers' });
    }
    try { localStorage.setItem('ff_vouchers_dirty', String(Date.now())); } catch (e) {}
    <?php endif; ?>

    <?php
    $cancelledBroadcast = $_SESSION['cancelled_order_broadcast'] ?? '';
    if ($cancelledBroadcast) {
        unset($_SESSION['cancelled_order_broadcast']);
    }
    ?>
    <?php if ($cancelledBroadcast === $orderCode): ?>
    if (channel) {
      channel.postMessage({
        type: 'order:updated',
        data: {
          id: '<?= escapeHtml($orderCode) ?>',
          orderCode: '<?= escapeHtml($orderCode) ?>',
          orderNo: '#<?= escapeHtml($orderCode) ?>',
          status: 'cancelled',
          order_status: 'cancelled'
        }
      });
    }
    <?php endif; ?>

    // Modal handlers (Hủy đơn)
    const cancelModal = document.getElementById('cancel-order-modal');
    const toggleModal = (el, open) => {
      if (!el) return;
      el.classList.toggle('is-open', open);
    };

    document.getElementById('btn-open-cancel-order-modal')?.addEventListener('click', () => toggleModal(cancelModal, true));
    document.getElementById('btn-close-cancel-order-modal')?.addEventListener('click', () => toggleModal(cancelModal, false));
    document.getElementById('btn-keep-order-modal')?.addEventListener('click', () => toggleModal(cancelModal, false));
    cancelModal?.addEventListener('click', (e) => { if (e.target === cancelModal) toggleModal(cancelModal, false); });

    document.querySelectorAll('input[name="cancel_reason"]').forEach((r) => {
      r.addEventListener('change', () => {
        const customWrap = document.getElementById('wrap-cancel-custom-reason');
        if (customWrap) customWrap.style.display = (r.value === 'other' && r.checked) ? 'block' : 'none';
      });
    });

    const stepMap = {
      'placed': 1,
      'confirmed': 1,
      'pending': 1,
      'awaiting_payment': 1,
      'preparing': 2,
      'delivering': 3,
      'delivered': 4,
      'completed': 4,
      'cancelled': 0
    };

    let currentStepVal = <?= (int)$currentStep ?>;
    let trackingTimerId = null;

    function applyTrackingUpdate(newStatus, newPaymentStatus, shipperName, shipperPhone, shipperId) {
      const shipperNameEl = document.getElementById('ot-disp-shipper-name');
      const shipperPhoneEl = document.getElementById('ot-disp-shipper-phone');
      if (shipperNameEl && typeof shipperName === 'string') {
        shipperNameEl.textContent = shipperName.trim() || 'Chưa được phân công';
      }
      if (shipperId) {
        const newlyAssignedShipper = !window.__trackedShipperId;
        window.__trackedShipperId = Number(shipperId);
        const shipperReviewCard = document.getElementById('shipper-review-card');
        const shipperReviewName = document.getElementById('shipper-review-name');
        if (shipperReviewCard) shipperReviewCard.hidden = false;
        if (shipperReviewName && typeof shipperName === 'string' && shipperName.trim()) {
          shipperReviewName.textContent = shipperName.trim();
        }
        if (newlyAssignedShipper && !window.__hasShipperReview) {
          window.__orderReviewed = false;
          if (currentStepVal >= 4 && !reviewModal?.classList.contains('is-open')) {
            window.__reviewModalOpenedOnce = true;
            setTimeout(openReviewModal, 350);
          }
        }
      }
      if (shipperPhoneEl && typeof shipperPhone === 'string') {
        const normalizedPhone = shipperPhone.trim();
        shipperPhoneEl.textContent = normalizedPhone;
        shipperPhoneEl.href = normalizedPhone ? `tel:${normalizedPhone.replace(/[^\d+]/g, '')}` : '#';
        shipperPhoneEl.hidden = !normalizedPhone;
      }
      function markPaymentPaidUI() {
        const payEl = document.getElementById('tracking-payment-status');
        if (payEl) {
          payEl.innerHTML = '<span class="ot-pay-chip is-paid">Đã thanh toán</span>';
        }
        const payIconEl = document.getElementById('tracking-payment-icon');
        if (payIconEl) {
          payIconEl.classList.remove('is-red');
          payIconEl.classList.add('is-green');
          payIconEl.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
        }
      }
      if (newPaymentStatus === 'completed' || newPaymentStatus === 'paid') {
        markPaymentPaidUI();
      }
      if (!newStatus) return;
      const clean = String(newStatus).toLowerCase();
      if (clean === 'cancelled') {
        if (currentStepVal === 0) {
          if (trackingTimerId) { clearInterval(trackingTimerId); trackingTimerId = null; }
          return;
        }
        currentStepVal = 0;
        if (trackingTimerId) { clearInterval(trackingTimerId); trackingTimerId = null; }
        window.location.reload();
        return;
      }
      const targetStep = stepMap[clean] || 1;
      if (targetStep >= 2) {
        const cancelWrap = document.getElementById('tracking-cancel-wrap');
        if (cancelWrap) cancelWrap.style.display = 'none';
        toggleModal(cancelModal, false);
      }
      if (targetStep >= 4) {
        const deliveredBanner = document.getElementById('tracking-delivered-banner');
        if (deliveredBanner) deliveredBanner.style.display = 'flex';
        markPaymentPaidUI();
        if (!window.__orderReviewed && !window.__reviewModalOpenedOnce) {
          window.__reviewModalOpenedOnce = true;
          setTimeout(() => openReviewModal(), 350);
        }
      }
      if (targetStep === currentStepVal) return;
      currentStepVal = targetStep;

      const fillEl = document.getElementById('tracking-steps-fill');
      if (fillEl) {
        fillEl.style.width = `${Math.max(0, Math.min(100, (targetStep - 1) * 33.333))}%`;
      }

      const steps = document.querySelectorAll('.tracking-step');
      steps.forEach((el, idx) => {
        const stepNum = idx + 1;
        const dot = el.querySelector('.tracking-dot');
        el.classList.remove('active', 'done');
        if (targetStep > stepNum) {
          el.classList.add('done');
          if (dot) dot.textContent = '✓';
        } else if (targetStep === stepNum) {
          if (targetStep === 4) {
            el.classList.add('done');
            if (dot) dot.textContent = '✓';
          } else {
            el.classList.add('active');
            if (dot) dot.textContent = String(stepNum);
          }
        } else {
          if (dot) dot.textContent = String(stepNum);
        }
      });

      if (window.UIComponents?.showToast) {
        const statusLabels = {
          'preparing': 'Bếp đã xác nhận và bắt đầu nấu món ăn!',
          'delivering': 'Shipper đang trên đường giao hàng đến bạn!',
          'delivered': 'Đơn hàng đã được giao thành công! Chúc bạn ngon miệng!',
          'completed': 'Đơn hàng đã được giao thành công! Chúc bạn ngon miệng!'
        };
        window.UIComponents.showToast(statusLabels[clean] || 'Trạng thái đơn hàng vừa được cập nhật!', 'info');
      }
    }

    if (channel) {
      channel.onmessage = function(e) {
        if (!e.data) return;
        if (e.data.type === 'order:updated') {
          const d = e.data.data || e.data;
          const code = String(d.id || d.orderCode || d.orderNo || '').replace(/^#/, '');
          if (code === window.TRACKED_ORDER_CODE) {
            applyTrackingUpdate(d.status || d.order_status, d.paymentStatus || d.payment_status, d.shipperName, d.shipperPhone, d.shipperId || d.shipper_id);
          }
        } else if (e.data.type === 'payment:updated') {
          const d = e.data.data || e.data;
          const code = String(d.orderCode || d.id || '').replace(/^#/, '');
          if (code === window.TRACKED_ORDER_CODE) {
            applyTrackingUpdate(null, d.paymentStatus);
          }
        } else if (e.data.type === 'content:updated' && e.data.collection === 'orders') {
          checkOrderStatus();
        }
      };
    }

    window.addEventListener('fastfood:order-updated', function(e) {
      const d = e.detail;
      if (!d) return;
      const code = String(d.id || d.orderCode || d.orderNo || '').replace(/^#/, '');
      if (code === window.TRACKED_ORDER_CODE) {
        applyTrackingUpdate(d.status || d.order_status, d.paymentStatus || d.payment_status, d.shipperName, d.shipperPhone, d.shipperId || d.shipper_id);
      }
    });

    async function checkOrderStatus() {
      if (!window.TRACKED_ORDER_CODE || currentStepVal === 0) return;
      try {
        const pollUrl = (typeof window.getApiUrl === 'function')
          ? window.getApiUrl('api/realtime.php')
          : ((window.BASE_URL || '').replace(/\/+$/, '') + '/api/realtime.php');
        const res = await fetch(`${pollUrl}?action=poll&orderCode=${encodeURIComponent(window.TRACKED_ORDER_CODE)}`, {
          credentials: 'same-origin',
          headers: { 'Accept': 'application/json' }
        });
        const json = await res.json();
        if (json.success && json.data && json.data.trackedOrderUnauthorized) {
          if (trackingTimerId) clearInterval(trackingTimerId);
          window.location.replace(<?= json_encode(getUrl('order-history.php')) ?>);
          return;
        }
        if (json.success && json.data && json.data.trackedOrder) {
          const ord = json.data.trackedOrder;
          applyTrackingUpdate(ord.order_status, ord.payment_status, ord.shipper_name, ord.shipper_phone, ord.shipper_id);
        }
      } catch (e) {}
    }

    if (currentStepVal !== 0) {
      trackingTimerId = setInterval(checkOrderStatus, 1500);
    }

    // Pop-up Đánh Giá Đơn Hàng
    window.__orderReviewed = <?= $hasCompleteReview ? 'true' : 'false' ?>;
    window.__hasShipperReview = <?= $existingShipperReview ? 'true' : 'false' ?>;
    window.__trackedShipperId = <?= !empty($order['shipper_id']) ? (int)$order['shipper_id'] : 'null' ?>;
    window.__reviewModalOpenedOnce = false;
    const reviewModal = document.getElementById('order-review-modal');
    const starLabels = { 0: 'Chọn số sao', 1: 'Rất tệ (1/5 sao)', 2: 'Không hài lòng (2/5 sao)', 3: 'Bình thường (3/5 sao)', 4: 'Hài lòng (4/5 sao)', 5: 'Tuyệt vời (5/5 sao)' };

    function openReviewModal() {
      if (reviewModal) reviewModal.classList.add('is-open');
    }
    function closeReviewModal() {
      if (reviewModal) reviewModal.classList.remove('is-open');
    }
    function setStars(pickerId, inputId, labelId, val) {
      const n = Math.max(0, Math.min(5, Number(val) || 0));
      document.getElementById(inputId).value = String(n);
      document.getElementById(labelId).textContent = starLabels[n] || '';
      document.querySelectorAll(`#${pickerId} [data-star]`).forEach(el => {
        const s = Number(el.dataset.star);
        el.style.color = s <= n ? '#f59e0b' : '#cbd5e1';
      });
    }

    document.querySelectorAll('#review-stars-picker [data-star]').forEach(el => {
      el.addEventListener('click', () => setStars('review-stars-picker', 'review-rating-input', 'review-rating-label', el.dataset.star));
    });
    document.querySelectorAll('#shipper-review-stars-picker [data-star]').forEach(el => {
      el.addEventListener('click', () => setStars('shipper-review-stars-picker', 'shipper-review-rating-input', 'shipper-review-rating-label', el.dataset.star));
    });
    document.getElementById('btn-open-review-modal')?.addEventListener('click', openReviewModal);
    document.getElementById('btn-close-review-modal')?.addEventListener('click', closeReviewModal);
    document.getElementById('btn-skip-review-modal')?.addEventListener('click', closeReviewModal);
    reviewModal?.addEventListener('click', (e) => { if (e.target === reviewModal) closeReviewModal(); });

    setStars('review-stars-picker', 'review-rating-input', 'review-rating-label', document.getElementById('review-rating-input')?.value);
    if (document.getElementById('shipper-review-rating-input')) {
      setStars('shipper-review-stars-picker', 'shipper-review-rating-input', 'shipper-review-rating-label', document.getElementById('shipper-review-rating-input').value);
    }
    if (currentStepVal >= 4 && !window.__orderReviewed) {
      window.__reviewModalOpenedOnce = true;
      setTimeout(openReviewModal, 400);
    }

    document.getElementById('order-review-form')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = document.getElementById('btn-submit-review');
      const rating = Number(document.getElementById('review-rating-input').value || 5);
      const comment = document.getElementById('review-comment-input').value.trim();
      const shipperReviewCard = document.getElementById('shipper-review-card');
      const shipperRatingInput = document.getElementById('shipper-review-rating-input');
      const shipperRating = shipperReviewCard && !shipperReviewCard.hidden && shipperRatingInput
        ? Number(shipperRatingInput.value || 5)
        : null;
      const shipperComment = shipperRating !== null
        ? document.getElementById('shipper-review-comment-input')?.value.trim() || ''
        : '';
      if (rating < 1 || rating > 5) {
        alert('Vui lòng chọn từ 1 đến 5 sao cho món ăn.');
        return;
      }
      if (shipperReviewCard && !shipperReviewCard.hidden && (!shipperRatingInput || shipperRating < 1 || shipperRating > 5)) {
        alert('Vui lòng chọn từ 1 đến 5 sao cho tài xế.');
        return;
      }
      btn.disabled = true;
      btn.textContent = 'Đang gửi...';
      try {
        const apiUrl = (typeof window.getApiUrl === 'function')
          ? window.getApiUrl('api/realtime.php')
          : ((window.BASE_URL || '').replace(/\/+$/, '') + '/api/realtime.php');
        const res = await fetch(apiUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            action: 'submit_review',
            orderCode: window.TRACKED_ORDER_CODE,
            rating,
            comment,
            shipperRating,
            shipperComment
          })
        });
        const json = await res.json();
        if (json.success) {
          if (json.data?.shipperReview) window.__hasShipperReview = true;
          const needsShipperReview = Boolean(json.data?.needsShipperReview);
          window.__orderReviewed = !needsShipperReview;
          if (needsShipperReview) {
            await checkOrderStatus();
            if (shipperReviewCard) shipperReviewCard.hidden = false;
            window.__reviewModalOpenedOnce = true;
            openReviewModal();
          } else {
            closeReviewModal();
          }
          const openBtn = document.getElementById('btn-open-review-modal');
          if (openBtn) {
            const buttonLabel = needsShipperReview
              ? 'Tiếp tục đánh giá tài xế'
              : `Xem / Sửa đánh giá (${rating}★)`;
            openBtn.innerHTML = `${window.ffIcon ? window.ffIcon('star', 15) : ''}<span>${buttonLabel}</span>`;
          }
          if (channel && json.data?.review) {
            channel.postMessage({ type: 'review:new', data: json.data.review });
          }
          if (window.UIComponents?.showToast) {
            window.UIComponents.showToast(
              needsShipperReview
                ? 'Đã lưu đánh giá món ăn. Vui lòng chọn số sao cho tài xế.'
                : 'Cảm ơn bạn đã đánh giá đơn hàng!',
              needsShipperReview ? 'info' : 'success'
            );
          }
        } else {
          alert(json.message || 'Không thể gửi đánh giá.');
        }
      } catch (err) {
        alert('Lỗi kết nối: ' + err.message);
      } finally {
        btn.disabled = false;
        btn.textContent = 'Gửi đánh giá';
      }
    });
  })();
</script>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
