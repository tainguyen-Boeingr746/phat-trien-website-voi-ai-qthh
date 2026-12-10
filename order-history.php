<?php
/**
 * FASTFOOD - Lịch sử đơn hàng của tôi (Order History)
 */
require_once __DIR__ . '/config/config.php';
requireLogin();

$currentUser = currentUser();
$db = getDB();

// Xử lý Đặt lại đơn hàng từ trang Lịch sử đơn hàng
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_reorder'])) {
    require_once ROOT_PATH . '/helpers/reorder.php';
    $reqOrderCode = trim((string)($_POST['order_code'] ?? ''));
    $reqTarget = trim((string)($_POST['reorder_target'] ?? 'checkout'));
    $reRes = reorderOrderIntoSessionCart($db, $reqOrderCode, $currentUser, isAdminOrStaff(), $reqTarget);
    if (!empty($reRes['success']) && !empty($reRes['redirect'])) {
        header('Location: ' . getUrl($reRes['redirect']));
        exit;
    }
    $_SESSION['history_flash'] = [
        'type' => 'error',
        'msg'  => $reRes['message'] ?? 'Không thể đặt lại đơn hàng lúc này.',
    ];
    header('Location: ' . getUrl('order-history.php'));
    exit;
}

$historyFlash = $_SESSION['history_flash'] ?? null;
if ($historyFlash) {
    unset($_SESSION['history_flash']);
}

$stmt = $db->prepare("SELECT o.*, 
                             (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count
                      FROM orders o
                      WHERE o.customer_id = ?
                      ORDER BY o.id DESC");
$stmt->execute([$currentUser['id']]);
$orders = $stmt->fetchAll();

// Lấy tóm tắt món ăn cho từng đơn hàng (1 query gọn nhẹ)
$orderItemsMap = [];
if (!empty($orders)) {
    $orderIds = array_map(fn($o) => (int)$o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itStmt = $db->prepare("SELECT order_id, product_name, quantity FROM order_items WHERE order_id IN ($placeholders) ORDER BY id ASC");
    $itStmt->execute($orderIds);
    foreach ($itStmt->fetchAll() as $it) {
        $oid = (int)$it['order_id'];
        $orderItemsMap[$oid][] = $it;
    }
}

$totalOrdersCount = count($orders);
$completedOrdersCount = 0;
$totalSpentAll = 0;
foreach ($orders as $oRow) {
    $stLower = strtolower((string)($oRow['order_status'] ?? ''));
    if ($stLower !== 'cancelled') {
        $totalSpentAll += (float)($oRow['total_amount'] ?? 0);
    }
    if ($stLower === 'completed' || $stLower === 'delivered') {
        $completedOrdersCount++;
    }
}

$pageTitle = 'Lịch Sử Đơn Hàng Của Bạn - FASTFOOD';
$activeNav = 'orders';
$extraCss  = ['css/pages.css'];

require_once ROOT_PATH . '/includes/header.php';
?>

<style>
  .oh-main {
    max-width: 920px;
    margin: 2rem auto 5rem;
  }

  /* Summary & Filter Bar */
  .oh-summary-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 1rem;
    margin-bottom: 1.35rem;
  }

  .oh-summary-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 1rem 1.15rem;
    display: flex;
    align-items: center;
    gap: 0.9rem;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
    transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
  }

  .oh-summary-card:hover {
    transform: translateY(-2px);
    border-color: rgba(249, 115, 22, 0.35);
    box-shadow: 0 10px 22px rgba(249, 115, 22, 0.08);
  }

  .oh-summary-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
  }
  .oh-summary-icon.is-orange { background: #fff7ed; color: #ea580c; border: 1px solid #fed7aa; }
  .oh-summary-icon.is-green  { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
  .oh-summary-icon.is-amber  { background: #fefce8; color: #d97706; border: 1px solid #fde68a; }

  .oh-summary-label {
    font-size: 0.78rem;
    font-weight: 600;
    color: #64748b;
    display: block;
    margin-bottom: 2px;
  }

  .oh-summary-val {
    font-size: 1.2rem;
    font-weight: 800;
    color: #0f172a;
    font-variant-numeric: tabular-nums;
  }

  .oh-filter-bar {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
    margin-bottom: 1.35rem;
  }

  .oh-filter-pill {
    padding: 0.48rem 0.95rem;
    border-radius: 999px;
    border: 1.5px solid #e2e8f0;
    background: #ffffff;
    color: #475569;
    font-size: 0.84rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.18s ease;
  }

  .oh-filter-pill:hover {
    border-color: #fdba74;
    background: #fffaf5;
    color: #c2410c;
    transform: translateY(-1px);
  }

  .oh-filter-pill.active {
    background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
    border-color: #ea580c;
    color: #ffffff;
    box-shadow: 0 4px 12px rgba(234, 88, 12, 0.24);
  }

  /* Order History Cards */
  .oh-list {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
  }

  .oh-card {
    position: relative;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    padding: 1.35rem 1.5rem;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
    overflow: hidden;
    transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1),
                box-shadow 0.24s cubic-bezier(0.22, 1, 0.36, 1),
                border-color 0.22s ease;
  }

  .oh-card::before {
    content: '';
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 4px;
    background: linear-gradient(180deg, #f97316, #ea580c);
    opacity: 0;
    transition: opacity 0.22s ease;
  }

  .oh-card:hover {
    transform: translateY(-3px);
    border-color: rgba(249, 115, 22, 0.38);
    box-shadow: 0 14px 30px rgba(234, 88, 12, 0.1), 0 4px 12px rgba(15, 23, 42, 0.05);
  }

  .oh-card:hover::before {
    opacity: 1;
  }

  .oh-card-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.75rem;
    padding-bottom: 0.95rem;
    margin-bottom: 1rem;
    border-bottom: 1px dashed #e2e8f0;
  }

  .oh-head-left {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-wrap: wrap;
    min-width: 0;
  }

  .oh-order-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: #fff7ed;
    border: 1px solid #fed7aa;
    color: #ea580c;
    display: grid;
    place-items: center;
    flex-shrink: 0;
  }

  .oh-code {
    font-weight: 800;
    font-size: 1.05rem;
    color: #0f172a;
    letter-spacing: -0.2px;
  }

  .oh-meta-dot {
    color: #cbd5e1;
  }

  .oh-date {
    color: #64748b;
    font-size: 0.85rem;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 4px;
  }

  .oh-item-count-pill {
    font-size: 0.75rem;
    font-weight: 700;
    color: #475569;
    background: #f1f5f9;
    padding: 0.2rem 0.6rem;
    border-radius: 999px;
  }

  .order-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 0.36rem 0.85rem;
    border-radius: 999px;
    font-weight: 700;
    font-size: 0.8rem;
    white-space: nowrap;
  }

  .oh-card-body {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 1.25rem;
  }

  .oh-info-col {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  .oh-items-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    margin-bottom: 0.2rem;
  }

  .oh-item-chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    max-width: 100%;
    padding: 0.25rem 0.65rem;
    border-radius: 8px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    font-size: 0.78rem;
    font-weight: 600;
    color: #334155;
  }

  .oh-item-chip span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .oh-info-line {
    display: flex;
    align-items: flex-start;
    gap: 0.55rem;
    font-size: 0.9rem;
    color: #475569;
    line-height: 1.45;
    min-width: 0;
  }

  .oh-info-line svg {
    flex-shrink: 0;
    margin-top: 2px;
    color: #94a3b8;
  }

  .oh-info-text {
    min-width: 0;
    overflow-wrap: anywhere;
  }

  .oh-pay-pill {
    display: inline-flex;
    align-items: center;
    font-size: 0.76rem;
    font-weight: 700;
    padding: 0.14rem 0.55rem;
    border-radius: 999px;
    margin-left: 0.35rem;
  }
  .oh-pay-pill.is-paid {
    background: #ecfdf5;
    color: #059669;
  }
  .oh-pay-pill.is-unpaid {
    background: #fff7ed;
    color: #ea580c;
  }

  .oh-aside {
    text-align: right;
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.55rem;
    flex-shrink: 0;
  }

  .oh-total-label {
    font-size: 0.74rem;
    font-weight: 600;
    color: #94a3b8;
    text-transform: uppercase;
    letter-spacing: 0.04em;
  }

  .oh-total-val {
    font-size: 1.38rem;
    font-weight: 900;
    color: #ea580c;
    line-height: 1.15;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
  }

  .oh-actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
    justify-content: flex-end;
  }

  .oh-track-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 36px;
    padding: 0 0.95rem;
    border-radius: 10px;
    border: 1.5px solid #e2e8f0;
    background: #ffffff;
    color: #1e293b;
    font-size: 0.84rem;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
    transition: all 0.18s ease;
  }

  .oh-track-btn svg {
    transition: transform 0.18s ease;
  }

  .oh-track-btn:hover {
    border-color: #ea580c;
    background: #fff7ed;
    color: #ea580c;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(234, 88, 12, 0.14);
  }

  .oh-track-btn:hover svg {
    transform: translateX(2px);
  }

  .oh-reorder-form {
    display: inline-flex;
    margin: 0;
  }

  .oh-reorder-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 0.56rem 1.05rem;
    border-radius: 10px;
    border: 1.5px solid #fdba74;
    background: #fff7ed;
    color: #c2410c;
    font-family: inherit;
    font-size: 0.84rem;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.18s ease;
  }

  .oh-reorder-btn:hover {
    border-color: #ea580c;
    background: linear-gradient(135deg, #f97316, #ea580c);
    color: #ffffff;
    transform: translateY(-1px);
    box-shadow: 0 6px 14px rgba(234, 88, 12, 0.24);
  }

  .oh-reorder-btn svg {
    transition: transform 0.25s ease;
  }

  .oh-reorder-btn:hover svg {
    transform: rotate(-45deg);
  }

  @media (max-width: 768px) {
    .oh-summary-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 0.65rem;
    }
    .oh-summary-card:last-child {
      grid-column: 1 / -1;
    }
    .oh-summary-card:last-child > div:last-child {
      flex: 1;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem;
    }
    .oh-summary-card:last-child .oh-summary-label {
      margin-bottom: 0;
    }
    .oh-card-body {
      grid-template-columns: 1fr;
      align-items: stretch;
      gap: 0.85rem;
    }
    .oh-aside {
      flex-direction: column;
      align-items: stretch;
      text-align: left;
      padding-top: 0.78rem;
      border-top: 1px dashed #e2e8f0;
      gap: 0.65rem;
    }
    .oh-aside > div:first-child {
      display: flex;
      align-items: baseline;
      justify-content: space-between;
      gap: 0.5rem;
    }
    .oh-actions {
      width: 100%;
      justify-content: stretch;
    }
    .oh-track-btn,
    .oh-reorder-btn,
    .oh-reorder-form,
    .oh-actions .btn {
      flex: 1;
      justify-content: center;
    }
  }

  @media (max-width: 640px) {
    .oh-main {
      margin: 1rem auto 2.25rem;
    }
    .oh-summary-grid {
      gap: 0.52rem;
      margin-bottom: 0.85rem;
    }
    .oh-summary-card {
      padding: 0.65rem 0.75rem;
      gap: 0.58rem;
      border-radius: 13px;
    }
    .oh-summary-icon {
      width: 34px;
      height: 34px;
      border-radius: 9px;
    }
    .oh-summary-icon svg {
      width: 17px;
      height: 17px;
    }
    .oh-summary-label {
      font-size: 0.69rem;
      letter-spacing: -0.2px;
      margin-bottom: 1px;
      white-space: nowrap;
    }
    .oh-summary-val {
      font-size: 0.96rem;
    }
    .oh-filter-bar {
      flex-wrap: nowrap;
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
      scrollbar-width: none;
      gap: 0.4rem;
      margin-bottom: 0.95rem;
      padding-bottom: 2px;
    }
    .oh-filter-bar::-webkit-scrollbar {
      display: none;
    }
    .oh-filter-pill {
      flex-shrink: 0;
      white-space: nowrap;
      padding: 0.36rem 0.78rem;
      font-size: 0.78rem;
    }
    .oh-list {
      gap: 0.85rem;
    }
    .oh-card {
      padding: 0.9rem 0.92rem;
      border-radius: 15px;
    }
    .oh-card-head {
      display: grid;
      grid-template-columns: minmax(0, 1fr) auto;
      align-items: center;
      gap: 0.32rem 0.5rem;
      padding-bottom: 0.65rem;
      margin-bottom: 0.68rem;
    }
    .oh-head-left {
      display: contents;
    }
    .oh-order-icon,
    .oh-meta-dot {
      display: none;
    }
    .oh-code {
      order: 1;
      font-size: 0.94rem;
    }
    .order-status-badge {
      order: 2;
      justify-self: end;
      padding: 0.22rem 0.58rem;
      font-size: 0.7rem;
    }
    .oh-date {
      order: 3;
      font-size: 0.75rem;
    }
    .oh-item-count-pill {
      order: 4;
      justify-self: end;
      font-size: 0.69rem;
      padding: 0.13rem 0.48rem;
    }
    .oh-info-col {
      gap: 0.38rem;
    }
    .oh-item-chip {
      padding: 0.2rem 0.55rem;
      font-size: 0.75rem;
    }
    .oh-info-line {
      font-size: 0.82rem;
      line-height: 1.38;
      gap: 0.42rem;
    }
    .oh-pay-pill {
      font-size: 0.7rem;
      padding: 0.1rem 0.45rem;
    }
    .oh-total-val {
      font-size: 1.15rem;
    }
    .oh-track-btn,
    .oh-reorder-btn {
      height: 38px;
      padding: 0 0.7rem;
      font-size: 0.8rem;
    }
  }
</style>

<!-- Page Header Bar -->
<div class="page-header-bar">
  <div class="container">
    <div class="breadcrumb">
      <a href="<?= getUrl('index.php') ?>">Trang chủ</a> <span>/</span> <span>Lịch sử đơn hàng</span>
    </div>
    <h1 class="page-title">Đơn Hàng Của Bạn</h1>
  </div>
</div>

<main class="container oh-main">
  <?php if (!empty($historyFlash)): ?>
    <div style="margin-bottom:1.15rem; padding:0.9rem 1.15rem; border-radius:12px; font-weight:600; font-size:0.92rem; display:flex; align-items:center; gap:0.55rem; <?= ($historyFlash['type'] ?? '') === 'success' ? 'background:#ecfdf5; border:1px solid #a7f3d0; color:#047857;' : 'background:#fef2f2; border:1px solid #fecaca; color:#dc2626;' ?>">
      <span><?= ($historyFlash['type'] ?? '') === 'success' ? ffIcon('check', 18) : ffIcon('alert', 18) ?></span>
      <span><?= escapeHtml($historyFlash['msg'] ?? '') ?></span>
    </div>
  <?php endif; ?>

  <!-- Thống kê nhanh đơn hàng -->
  <div class="oh-summary-grid">
    <div class="oh-summary-card">
      <div class="oh-summary-icon is-orange" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
      </div>
      <div>
        <span class="oh-summary-label">Tổng số đơn hàng</span>
        <strong class="oh-summary-val"><?= number_format($totalOrdersCount) ?> đơn</strong>
      </div>
    </div>

    <div class="oh-summary-card">
      <div class="oh-summary-icon is-green" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
      </div>
      <div>
        <span class="oh-summary-label">Giao thành công</span>
        <strong class="oh-summary-val" style="color:#059669;"><?= number_format($completedOrdersCount) ?> đơn</strong>
      </div>
    </div>

    <div class="oh-summary-card">
      <div class="oh-summary-icon is-amber" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
      </div>
      <div>
        <span class="oh-summary-label">Tổng chi tiêu</span>
        <strong class="oh-summary-val" style="color:#ea580c;"><?= formatVND($totalSpentAll) ?></strong>
      </div>
    </div>
  </div>

  <!-- Bộ lọc trạng thái nhanh -->
  <div class="oh-filter-bar" role="group" aria-label="Lọc đơn hàng theo trạng thái">
    <button type="button" class="oh-filter-pill active" data-filter="all">Tất cả (<?= $totalOrdersCount ?>)</button>
    <button type="button" class="oh-filter-pill" data-filter="active">Đang xử lý / Giao</button>
    <button type="button" class="oh-filter-pill" data-filter="completed">Đã giao thành công</button>
    <button type="button" class="oh-filter-pill" data-filter="cancelled">Đã hủy</button>
  </div>

  <?php if (!empty($orders)): ?>
    <div class="oh-list" id="oh-orders-list">
      <?php foreach ($orders as $ord): 
        $status = strtolower($ord['order_status'] ?? '');
        $statusLabels = [
            'pending'          => ['Chờ xác nhận', '#d97706', '#fef3c7'],
            'placed'           => ['Chờ xác nhận', '#d97706', '#fef3c7'],
            'confirmed'        => ['Đã xác nhận', '#0284c7', '#e0f2fe'],
            'awaiting_payment' => ['Chờ thanh toán', '#ea580c', '#ffedd5'],
            'preparing'        => ['Đang chuẩn bị', '#2563eb', '#dbeafe'],
            'delivering'       => ['Đang giao hàng', '#7c3aed', '#ede9fe'],
            'delivered'        => ['Đã giao thành công', '#059669', '#d1fae5'],
            'completed'        => ['Đã giao thành công', '#059669', '#d1fae5'],
            'cancelled'        => ['Đã hủy', '#dc2626', '#fee2e2'],
        ];
        $st = $statusLabels[$status] ?? ['Đang xử lý', '#475569', '#f1f5f9'];
        $filterGroup = ($status === 'completed' || $status === 'delivered')
            ? 'completed'
            : ($status === 'cancelled' ? 'cancelled' : 'active');
        $payStatus = strtolower((string)($ord['payment_status'] ?? 'pending'));
        $isPaid = in_array($payStatus, ['paid', 'completed'], true) || $status === 'completed' || $status === 'delivered';
        $ordItems = $orderItemsMap[(int)$ord['id']] ?? [];
      ?>
        <article class="oh-card order-history-card" data-order-code="<?= escapeHtml($ord['order_code']) ?>" data-filter-group="<?= $filterGroup ?>">
          <div class="oh-card-head">
            <div class="oh-head-left">
              <div class="oh-order-icon" aria-hidden="true">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
              </div>
              <span class="oh-code">#<?= escapeHtml($ord['order_code']) ?></span>
              <span class="oh-meta-dot" aria-hidden="true">•</span>
              <span class="oh-date">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                <?= formatDateTimeVN($ord['created_at']) ?>
              </span>
              <?php if ((int)($ord['item_count'] ?? 0) > 0): ?>
                <span class="oh-item-count-pill"><?= (int)$ord['item_count'] ?> món</span>
              <?php endif; ?>
            </div>
            <span class="order-status-badge" style="background:<?= $st[2] ?>; color:<?= $st[1] ?>;">
              <?= $st[0] ?>
            </span>
          </div>

          <div class="oh-card-body">
            <div class="oh-info-col">
              <?php if (!empty($ordItems)): ?>
                <div class="oh-items-chips">
                  <?php foreach (array_slice($ordItems, 0, 2) as $it): ?>
                    <span class="oh-item-chip" title="<?= escapeHtml($it['product_name']) ?>">
                      <span><?= (int)$it['quantity'] ?>× <?= escapeHtml($it['product_name']) ?></span>
                    </span>
                  <?php endforeach; ?>
                  <?php if (count($ordItems) > 2): ?>
                    <span class="oh-item-chip" style="color:#ea580c; background:#fff7ed; border-color:#fed7aa;">
                      +<?= count($ordItems) - 2 ?> món khác
                    </span>
                  <?php endif; ?>
                </div>
              <?php endif; ?>

              <div class="oh-info-line">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                <span class="oh-info-text">Địa chỉ: <strong><?= escapeHtml($ord['delivery_address']) ?></strong></span>
              </div>

              <div class="oh-info-line">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                <span class="oh-info-text">
                  Thanh toán: <strong><?= strtoupper($ord['payment_method']) ?></strong>
                  <span class="order-payment-badge">
                    <span class="oh-pay-pill <?= $isPaid ? 'is-paid' : 'is-unpaid' ?>">
                      <?= $isPaid ? 'Đã thanh toán' : 'Chưa thanh toán' ?>
                    </span>
                  </span>
                </span>
              </div>
            </div>

            <div class="oh-aside">
              <div>
                <div class="oh-total-label">Tổng thanh toán</div>
                <div class="oh-total-val"><?= formatVND($ord['total_amount']) ?></div>
              </div>
              <div class="oh-actions">
                <?php if ($status === 'awaiting_payment' && $ord['payment_method'] === 'banking'): ?>
                  <a href="<?= getUrl('payment.php?orderCode=' . urlencode($ord['order_code'])) ?>" class="btn btn-primary btn-sm">
                    Thanh toán ngay
                  </a>
                <?php endif; ?>
                <?php if (in_array($status, ['cancelled', 'delivered', 'completed'], true)): ?>
                  <form method="POST" action="<?= getUrl('order-history.php') ?>" class="oh-reorder-form">
                    <input type="hidden" name="action_reorder" value="1">
                    <input type="hidden" name="order_code" value="<?= escapeHtml($ord['order_code']) ?>">
                    <input type="hidden" name="reorder_target" value="checkout">
                    <button type="submit" class="oh-reorder-btn" title="Đặt lại các món từ đơn hàng này">
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                      <span>Đặt lại</span>
                    </button>
                  </form>
                <?php endif; ?>
                <?php $isFinishedOrder = in_array($status, ['cancelled', 'delivered', 'completed'], true); ?>
                <a href="<?= getUrl('order-tracking.php?id=' . urlencode($ord['order_code'])) ?>" class="oh-track-btn">
                  <span class="oh-track-btn-label"><?= $isFinishedOrder ? 'Xem đơn hàng' : 'Theo dõi tiến độ' ?></span>
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                </a>
              </div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="state-box" id="oh-empty-state" style="text-align:center; padding:4rem 1.25rem;<?= !empty($orders) ? ' display:none;' : '' ?>">
    <div style="width:74px; height:74px; border-radius:20px; background:#fff7ed; border:1px solid #fed7aa; color:#ea580c; display:inline-flex; align-items:center; justify-content:center; margin-bottom:1.1rem;"><?= ffIcon('bag', 34) ?></div>
    <h3 class="state-title" id="oh-empty-title">Bạn chưa có đơn hàng nào</h3>
    <p class="state-desc" id="oh-empty-desc" style="color:var(--text-muted); margin:0.5rem auto 1.5rem;">Hãy khám phá các món ăn thơm ngon và đặt bữa ăn đầu tiên cùng FASTFOOD nhé!</p>
    <a href="<?= getUrl('foods.php') ?>" class="btn btn-primary btn-lg">Khám Phá Món Ngon Ngay</a>
  </div>
</main>

<script>
  (function() {
    const emptyState = document.getElementById('oh-empty-state');
    const emptyTitle = document.getElementById('oh-empty-title');
    const emptyDesc  = document.getElementById('oh-empty-desc');
    const emptyCopyMap = {
      all:       ['Bạn chưa có đơn hàng nào', 'Hãy khám phá các món ăn thơm ngon và đặt bữa ăn đầu tiên cùng FASTFOOD nhé!'],
      active:    ['Không có đơn hàng đang xử lý / giao', 'Hiện bạn không có đơn hàng nào đang được chuẩn bị hoặc trên đường giao.'],
      completed: ['Chưa có đơn hàng giao thành công', 'Các đơn hàng đã hoàn tất giao sẽ hiển thị đầy đủ tại đây.'],
      cancelled: ['Không có đơn hàng đã hủy', 'Bạn chưa có đơn hàng nào bị hủy.']
    };

    function syncEmptyState(filterKey) {
      if (!emptyState) return;
      const cards = Array.from(document.querySelectorAll('.order-history-card'));
      const visibleCount = cards.filter((c) => c.style.display !== 'none').length;
      if (visibleCount === 0) {
        const hasAnyOrders = cards.length > 0;
        const copy = hasAnyOrders ? (emptyCopyMap[filterKey] || emptyCopyMap.all) : emptyCopyMap.all;
        if (emptyTitle) emptyTitle.textContent = copy[0];
        if (emptyDesc) emptyDesc.textContent = copy[1];
        emptyState.style.display = '';
      } else {
        emptyState.style.display = 'none';
      }
    }

    // Filter pills interaction
    document.querySelectorAll('.oh-filter-pill').forEach((btn) => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('.oh-filter-pill').forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
        const f = btn.dataset.filter || 'all';
        document.querySelectorAll('.order-history-card').forEach((card) => {
          card.style.display = (f === 'all' || card.dataset.filterGroup === f) ? '' : 'none';
        });
        syncEmptyState(f);
      });
    });

    const statusMap = {
      'pending': ['Chờ xác nhận', '#d97706', '#fef3c7', 'active'],
      'placed': ['Chờ xác nhận', '#d97706', '#fef3c7', 'active'],
      'confirmed': ['Đã xác nhận', '#0284c7', '#e0f2fe', 'active'],
      'awaiting_payment': ['Chờ thanh toán', '#ea580c', '#ffedd5', 'active'],
      'preparing': ['Đang chuẩn bị', '#2563eb', '#dbeafe', 'active'],
      'delivering': ['Đang giao hàng', '#7c3aed', '#ede9fe', 'active'],
      'delivered': ['Đã giao thành công', '#059669', '#d1fae5', 'completed'],
      'completed': ['Đã giao thành công', '#059669', '#d1fae5', 'completed'],
      'cancelled': ['Đã hủy', '#dc2626', '#fee2e2', 'cancelled']
    };

    function applyHistoryUpdate(d) {
      if (!d) return;
      const code = String(d.orderCode || d.id || d.orderNo || '').replace(/^#/, '');
      if (!code) return;
      const card = document.querySelector(`.order-history-card[data-order-code="${CSS.escape(code)}"]`);
      if (!card) return;

      const rawStatus = String(d.status || d.order_status || '').toLowerCase();
      if (rawStatus && statusMap[rawStatus]) {
        const [label, color, bg, group] = statusMap[rawStatus];
        card.dataset.filterGroup = group;
        const badge = card.querySelector('.order-status-badge');
        if (badge && badge.textContent.trim() !== label) {
          badge.textContent = label;
          badge.style.color = color;
          badge.style.background = bg;
          if (window.UIComponents?.showToast) {
            window.UIComponents.showToast(`Đơn #${code}: ${label}`, 'info');
          }
        }
        const actionsWrap = card.querySelector('.oh-actions');
        if (actionsWrap) {
          const canReorder = rawStatus === 'cancelled' || rawStatus === 'delivered' || rawStatus === 'completed';
          const trackLabel = actionsWrap.querySelector('.oh-track-btn-label');
          if (trackLabel) {
            trackLabel.textContent = canReorder ? 'Xem đơn hàng' : 'Theo dõi tiến độ';
          }
          const existingReorder = actionsWrap.querySelector('.oh-reorder-form');
          if (canReorder && !existingReorder) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = <?= json_encode(getUrl('order-history.php')) ?>;
            form.className = 'oh-reorder-form';
            form.innerHTML = `
              <input type="hidden" name="action_reorder" value="1">
              <input type="hidden" name="order_code" value="">
              <input type="hidden" name="reorder_target" value="checkout">
              <button type="submit" class="oh-reorder-btn" title="Đặt lại các món từ đơn hàng này">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                <span>Đặt lại</span>
              </button>
            `;
            form.querySelector('input[name="order_code"]').value = code;
            actionsWrap.prepend(form);
          } else if (!canReorder && existingReorder) {
            existingReorder.remove();
          }
        }
      }

      if (d.paymentStatus === 'completed' || d.paymentStatus === 'paid' || d.payment_status === 'completed' || d.payment_status === 'paid') {
        const payEl = card.querySelector('.order-payment-badge');
        if (payEl) {
          payEl.innerHTML = '<span class="oh-pay-pill is-paid">Đã thanh toán</span>';
        }
      }
    }

    window.addEventListener('fastfood:order-updated', (e) => applyHistoryUpdate(e.detail));
    window.addEventListener('fastfood:payment-updated', (e) => applyHistoryUpdate(e.detail));
    if (typeof BroadcastChannel !== 'undefined') {
      const ch = new BroadcastChannel('fastfood_realtime');
      ch.onmessage = (e) => {
        if (e.data?.type === 'order:updated' || e.data?.type === 'payment:updated') {
          applyHistoryUpdate(e.data.data || e.data);
        }
      };
    }
  })();
</script>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
