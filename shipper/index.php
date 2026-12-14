<?php
/**
 * FASTFOOD - Shipper delivery dashboard
 */
require_once dirname(__DIR__) . '/config/config.php';
requireShipper();

if (empty($_SESSION['shipper_csrf_token'])) {
    $_SESSION['shipper_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['shipper_csrf_token'];
$currentUser = currentUser();
$pageTitle = 'Đơn giao hàng - FASTFOOD';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= escapeHtml($csrfToken) ?>">
  <title><?= escapeHtml($pageTitle) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= getAssetUrl('assets/images/logo.svg') ?>">
  <link rel="stylesheet" href="<?= getAssetUrl('css/variables.css') ?>">
  <link rel="stylesheet" href="<?= getAssetUrl('css/reset.css') ?>">
  <link rel="stylesheet" href="<?= getAssetUrl('css/base.css') ?>">
  <style>
    :root { color-scheme: light; }
    body { min-height:100vh; background:#f4f6fa; color:#172033; font-family:"Be Vietnam Pro",Arial,sans-serif; }
    .shipper-shell { max-width:1160px; margin:0 auto; padding:12px 14px 28px; display:grid; gap:12px; }
    .shipper-topbar { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:10px 14px; background:#fff; border:1px solid #e6ebf2; border-radius:14px; box-shadow:0 4px 16px rgba(20,35,65,.04); }
    .shipper-brand { display:flex; align-items:center; gap:10px; min-width:0; }
    .shipper-mark { width:38px; height:38px; display:grid; place-items:center; flex:none; border-radius:10px; background:#fff1e8; color:#ea580c; }
    .shipper-mark svg { width:21px; height:21px; }
    .shipper-brand h1 { margin:0; font-size:15px; line-height:1.25; font-weight:800; }
    .shipper-brand p { margin:1px 0 0; color:#687386; font-size:12px; }
    .shipper-user { display:flex; align-items:center; gap:10px; flex-wrap:wrap; justify-content:flex-end; }
    .shipper-refresh { border:1px solid #dfe5ee; border-radius:9px; background:#f8fafc; color:#334155; padding:7px 11px; font:inherit; font-size:12px; font-weight:700; cursor:pointer; transition:.15s; }
    .shipper-refresh:hover { border-color:#fb923c; background:#fff7ed; color:#c2410c; }
    .shipper-name { font-size:12.5px; font-weight:700; color:#334155; }
    .shipper-logout { color:#c2410c; font-size:12.5px; font-weight:700; text-decoration:none; white-space:nowrap; padding:6px 10px; border-radius:8px; background:#fff7ed; }
    .shipper-logout:hover { background:#ffedd5; }

    /* Compact 6-column KPI strip on desktop, 3-column on mobile */
    .shipper-metrics { display:grid; grid-template-columns:repeat(6,minmax(0,1fr)); gap:8px; }
    .shipper-metric { padding:10px 12px; background:#fff; border:1px solid #e6ebf2; border-radius:12px; }
    .shipper-metric > span { display:block; color:#64748b; font-size:11px; font-weight:700; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .shipper-metric strong { display:block; margin-top:4px; color:#172033; font-size:18px; line-height:1.15; font-weight:800; }
    .shipper-rating-value { display:inline-flex !important; align-items:center; gap:5px; }
    .shipper-rating-star { display:inline-flex; align-items:center; color:#fbbf24; }
    .shipper-rating-star svg { width:17px; height:17px; display:block; }

    /* Unified compact panel for Orders (2nd) and Reviews (bottom) */
    .shipper-panel { padding:13px 14px; background:#fff; border:1px solid #e6ebf2; border-radius:14px; box-shadow:0 4px 14px rgba(20,35,65,.025); }
    .shipper-list-head { display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:8px; }
    .shipper-list-title-wrap { display:flex; align-items:baseline; gap:10px; flex-wrap:wrap; }
    .shipper-list-head h3 { margin:0; font-size:16px; font-weight:800; }
    .shipper-rate-note { margin:0; color:#7c6a5a; font-size:11.5px; }
    .shipper-list-controls { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
    .shipper-search { min-width:220px; height:34px; display:flex; align-items:center; gap:7px; padding:0 10px; border:1px solid #dfe5ee; border-radius:9px; background:#f8fafc; color:#8490a1; }
    .shipper-search svg { width:14px; height:14px; flex:none; }
    .shipper-search input { width:100%; min-width:0; border:0; outline:0; background:transparent; color:#253249; font:inherit; font-size:12px; }
    .shipper-search input::placeholder { color:#94a3b8; }
    .shipper-filters { display:flex; gap:4px; padding:3px; background:#eef2f7; border-radius:9px; }
    .shipper-filter { border:0; border-radius:7px; padding:6px 10px; background:transparent; color:#617084; font:inherit; font-size:11.5px; font-weight:700; cursor:pointer; }
    .shipper-filter.is-active { background:#fff; color:#c2410c; box-shadow:0 1px 4px rgba(30,41,59,.08); }

    /* Compact multi-column order cards */
    .shipper-orders { display:grid; grid-template-columns:repeat(auto-fit,minmax(340px,1fr)); gap:10px; margin-top:8px; }
    .shipper-order { display:flex; flex-direction:column; overflow:hidden; background:#fcfdff; border:1px solid #e4eaf2; border-radius:12px; }
    .shipper-order-head { display:flex; justify-content:space-between; align-items:center; gap:8px; padding:9px 12px; background:#f8fafc; border-bottom:1px solid #edf0f5; }
    .shipper-order-id-line { display:flex; align-items:baseline; gap:8px; flex-wrap:wrap; min-width:0; }
    .shipper-order-code { color:#ea580c; font-size:14px; font-weight:800; }
    .shipper-order-date { color:#8390a2; font-size:11.5px; }
    .shipper-status { padding:4px 9px; border-radius:999px; background:#fff7ed; color:#c2410c; font-size:11px; font-weight:800; white-space:nowrap; }
    .shipper-status.is-done { background:#ecfdf3; color:#15803d; }
    .shipper-status.is-cancelled { background:#fef2f2; color:#b91c1c; }

    .shipper-order-body { display:grid; gap:7px; padding:10px 12px; flex:1; font-size:12.5px; }
    .shipper-row { display:grid; grid-template-columns:68px minmax(0,1fr); gap:6px; align-items:baseline; line-height:1.4; }
    .shipper-info-label { color:#8490a1; font-size:11px; font-weight:700; }
    .shipper-info-value { color:#253249; font-size:12.5px; line-height:1.4; overflow-wrap:anywhere; }
    .shipper-info-value a { color:#c2410c; font-weight:700; text-decoration:none; }
    .shipper-items-box { margin-top:2px; padding:7px 9px; background:#f8fafc; border:1px solid #edf0f5; border-radius:8px; }
    .shipper-items { margin:0; padding:0; list-style:none; color:#334155; font-size:12px; max-height:96px; overflow-y:auto; }
    .shipper-items li { display:flex; justify-content:space-between; gap:8px; padding:3px 0; border-bottom:1px dashed #e5eaf1; }
    .shipper-items li:last-child { border-bottom:0; }
    .shipper-trip-strip { display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap; padding:6px 9px; border-radius:8px; background:#fff8f1; border:1px solid #ffedd5; font-size:11.5px; color:#7c6a5a; }
    .shipper-trip-strip strong { color:#172033; font-weight:800; }
    .shipper-trip-strip .shipper-earned { color:#c2410c; }

    .shipper-order-foot { display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; padding:8px 12px; background:#f8fafc; border-top:1px solid #edf0f5; }
    .shipper-payment { color:#64748b; font-size:11.5px; }
    .shipper-total { margin-left:6px; color:#172033; font-size:14px; font-weight:800; }
    .shipper-actions { display:flex; align-items:center; gap:6px; }
    .shipper-update { border:0; border-radius:8px; padding:7px 12px; background:#ea580c; color:#fff; font:inherit; font-size:12px; font-weight:800; cursor:pointer; }
    .shipper-update:hover { background:#c2410c; }
    .shipper-update:disabled { cursor:wait; opacity:.65; }
    .shipper-cancel { border:1px solid #fecaca; border-radius:8px; padding:6px 10px; background:#fff; color:#b91c1c; font:inherit; font-size:11.5px; font-weight:800; cursor:pointer; }
    .shipper-cancel:hover { background:#fef2f2; border-color:#fca5a5; }

    /* Compact Reviews at bottom */
    .shipper-reviews { padding:12px 14px; background:#fff; border:1px solid #e6ebf2; border-radius:14px; }
    .shipper-reviews-head { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:9px; }
    .shipper-reviews-head h3 { margin:0; font-size:15px; font-weight:800; }
    .shipper-reviews-summary { color:#64748b; font-size:12px; font-weight:700; }
    .shipper-review-list { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; max-height:240px; overflow-y:auto; }
    .shipper-review { display:flex; align-items:flex-start; justify-content:space-between; gap:8px; flex-wrap:wrap; padding:8px 10px; border:1px solid #edf0f5; border-radius:10px; background:#fbfcfe; }
    .shipper-review-main { min-width:0; flex:1; }
    .shipper-review-name { color:#253249; font-size:12.5px; font-weight:800; }
    .shipper-review-meta { margin-top:2px; color:#8490a1; font-size:11px; }
    .shipper-review-stars { color:#f59e0b; font-size:13.5px; letter-spacing:.5px; white-space:nowrap; }
    .shipper-review-comment { width:100%; margin:4px 0 0; color:#445168; font-size:12px; line-height:1.4; }

    .shipper-cancel-modal { position:fixed; inset:0; z-index:30; display:grid; place-items:center; padding:16px; background:rgba(15,23,42,.52); }
    .shipper-cancel-modal[hidden] { display:none; }
    .shipper-cancel-dialog { width:min(420px,100%); padding:18px; border-radius:16px; background:#fff; box-shadow:0 24px 70px rgba(15,23,42,.25); }
    .shipper-cancel-dialog h3 { margin:0 0 6px; color:#172033; font-size:17px; }
    .shipper-cancel-dialog p { margin:0 0 12px; color:#64748b; font-size:12.5px; line-height:1.5; }
    .shipper-cancel-dialog textarea { width:100%; min-height:88px; resize:vertical; padding:10px 11px; border:1px solid #dfe5ee; border-radius:10px; color:#172033; font:inherit; font-size:13px; }
    .shipper-cancel-dialog textarea:focus { outline:2px solid #fecaca; border-color:#f87171; }
    .shipper-cancel-dialog-actions { display:flex; justify-content:flex-end; gap:8px; margin-top:12px; }
    .shipper-cancel-dialog-actions button { min-height:36px; padding:0 12px; border-radius:9px; font:inherit; font-size:12px; font-weight:800; cursor:pointer; }
    .shipper-cancel-dismiss { border:1px solid #dfe5ee; background:#fff; color:#475569; }
    .shipper-cancel-confirm { border:0; background:#dc2626; color:#fff; }
    .shipper-cancel-confirm:disabled { cursor:wait; opacity:.65; }
    .shipper-empty,.shipper-loading,.shipper-error { grid-column:1/-1; padding:18px 14px; text-align:center; color:#718096; font-size:12.5px; background:#f8fafc; border:1px dashed #dbe2ec; border-radius:10px; }
    .shipper-error { color:#b91c1c; }
    .shipper-toast { position:fixed; right:16px; bottom:16px; z-index:20; max-width:min(400px,calc(100vw - 28px)); padding:11px 15px; border-radius:10px; background:#172033; color:#fff; font-size:12.5px; font-weight:700; box-shadow:0 12px 30px rgba(15,23,42,.22); opacity:0; transform:translateY(8px); pointer-events:none; transition:.2s; }
    .shipper-toast.is-visible { opacity:1; transform:translateY(0); }
    .shipper-toast.is-error { background:#b91c1c; }

    @media (max-width:960px) {
      .shipper-metrics { grid-template-columns:repeat(3,minmax(0,1fr)); }
    }
    @media (max-width:700px) {
      .shipper-shell { padding:10px 10px 24px; gap:10px; }
      .shipper-topbar { padding:9px 11px; }
      .shipper-brand p, .shipper-name { display:none; }
      .shipper-metrics { grid-template-columns:repeat(3,minmax(0,1fr)); gap:6px; }
      .shipper-metric { padding:8px 9px; }
      .shipper-metric strong { font-size:16px; }
      .shipper-metric > span { font-size:10px; }
      .shipper-rating-star svg { width:15px; height:15px; }
      .shipper-panel, .shipper-reviews { padding:11px; }
      .shipper-list-controls { width:100%; flex-direction:column; align-items:stretch; }
      .shipper-search { min-width:0; width:100%; }
      .shipper-filters { max-width:100%; overflow-x:auto; }
      .shipper-filter { white-space:nowrap; flex:1; text-align:center; padding:6px 8px; }
      .shipper-orders { grid-template-columns:1fr; gap:8px; }
      .shipper-review-list { grid-template-columns:1fr; max-height:210px; }
      .shipper-order-foot { align-items:center; }
      .shipper-actions { width:100%; }
      .shipper-update { flex:1; }
    }
    @media (max-width:380px) {
      .shipper-metrics { grid-template-columns:repeat(2,minmax(0,1fr)); }
    }
  </style>
</head>
<body>
  <main class="shipper-shell">
    <header class="shipper-topbar">
      <div class="shipper-brand">
        <span class="shipper-mark" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h11v11H3zM14 11h4l3 3v4h-7z"/><circle cx="7.5" cy="19" r="1.8"/><circle cx="17.5" cy="19" r="1.8"/></svg>
        </span>
        <div>
          <h1>FASTFOOD · Tài xế</h1>
          <p>Theo dõi &amp; cập nhật tiến độ đơn giao hàng</p>
        </div>
      </div>
      <div class="shipper-user">
        <button class="shipper-refresh" id="shipper-refresh" type="button">↻ Làm mới</button>
        <span class="shipper-name"><?= escapeHtml($currentUser['full_name'] ?? 'Tài xế') ?></span>
        <a class="shipper-logout" href="<?= getUrl('logout.php?role=shipper') ?>">Đăng xuất</a>
      </div>
    </header>

    <section class="shipper-metrics" aria-label="Thống kê đơn giao">
      <div class="shipper-metric"><span>Tổng đơn giao</span><strong id="metric-total">0</strong></div>
      <div class="shipper-metric"><span>Cần xử lý</span><strong id="metric-active">0</strong></div>
      <div class="shipper-metric"><span>Đang giao</span><strong id="metric-delivering">0</strong></div>
      <div class="shipper-metric"><span>Đã giao xong</span><strong id="metric-completed">0</strong></div>
      <div class="shipper-metric"><span>Thu nhập</span><strong id="metric-earnings">0 đ</strong></div>
      <div class="shipper-metric"><span id="metric-rating-label">Đánh giá (0)</span><strong id="metric-rating" class="shipper-rating-value">—</strong></div>
    </section>

    <section class="shipper-panel">
      <div class="shipper-list-head">
        <div class="shipper-list-title-wrap">
          <h3>Danh sách đơn</h3>
          <p class="shipper-rate-note" id="shipper-rate-note" role="status"></p>
        </div>
        <div class="shipper-list-controls">
          <label class="shipper-search" for="shipper-search">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 4.5 4.5"/></svg>
            <input id="shipper-search" type="search" placeholder="Tìm mã đơn, khách hàng, SĐT, địa chỉ..." autocomplete="off">
          </label>
          <div class="shipper-filters" role="group" aria-label="Lọc đơn giao">
            <button class="shipper-filter is-active" type="button" data-filter="active">Cần xử lý</button>
            <button class="shipper-filter" type="button" data-filter="delivering">Đang giao</button>
            <button class="shipper-filter" type="button" data-filter="completed">Đã giao</button>
            <button class="shipper-filter" type="button" data-filter="all">Tất cả</button>
          </div>
        </div>
      </div>
      <div class="shipper-orders" id="shipper-orders" aria-live="polite">
        <div class="shipper-loading">Đang tải đơn giao hàng...</div>
      </div>
    </section>

    <section class="shipper-reviews" aria-labelledby="shipper-reviews-title">
      <div class="shipper-reviews-head">
        <h3 id="shipper-reviews-title">Nhận xét từ khách hàng</h3>
        <span class="shipper-reviews-summary" id="shipper-reviews-summary">0 đánh giá</span>
      </div>
      <div class="shipper-review-list" id="shipper-review-list">
        <div class="shipper-empty">Chưa có đánh giá nào.</div>
      </div>
    </section>
  </main>
  <div class="shipper-toast" id="shipper-toast" role="status" aria-live="polite"></div>
  <div class="shipper-cancel-modal" id="shipper-cancel-modal" hidden>
    <section class="shipper-cancel-dialog" role="dialog" aria-modal="true" aria-labelledby="shipper-cancel-title">
      <h3 id="shipper-cancel-title">Hủy đơn hàng</h3>
      <p>Đơn sẽ chuyển sang trạng thái đã hủy và khách hàng được thông báo. Hãy ghi rõ lý do để khách và Admin nắm được tình hình.</p>
      <label class="shipper-info-label" for="shipper-cancel-reason">Lý do hủy</label>
      <textarea id="shipper-cancel-reason" minlength="5" maxlength="240" required placeholder="Nhập lý do hủy đơn..."></textarea>
      <div class="shipper-cancel-dialog-actions">
        <button class="shipper-cancel-dismiss" id="shipper-cancel-dismiss" type="button">Quay lại</button>
        <button class="shipper-cancel-confirm" id="shipper-cancel-confirm" type="button">Xác nhận hủy</button>
      </div>
    </section>
  </div>
  <script>
    (() => {
      const apiUrl = <?= json_encode(getUrl('shipper/api.php'), JSON_UNESCAPED_SLASHES) ?>;
      const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
      const list = document.getElementById('shipper-orders');
      const toast = document.getElementById('shipper-toast');
      let orders = [];
      let filter = 'active';
      let searchTerm = '';
      let ratePerKm = 5000;
      let isLoadingOrders = false;
      let cancelOrderCode = '';
      let toastTimer;
      const cancelModal = document.getElementById('shipper-cancel-modal');
      const cancelReason = document.getElementById('shipper-cancel-reason');
      const cancelConfirm = document.getElementById('shipper-cancel-confirm');
      let shipperRating = { average: 0, count: 0 };
      let shipperReviews = [];

      const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
      })[char]);
      const money = (value) => new Intl.NumberFormat('vi-VN').format(Number(value) || 0) + ' đ';
      const normalizeSearch = (value) => String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/đ/g, 'd')
        .toLocaleLowerCase('vi');
      const isCompleted = (order) => ['completed', 'delivered'].includes(String(order.order_status || '').toLowerCase());
      const statusText = (status) => ({
        placed: 'Chờ xác nhận', pending: 'Chờ xác nhận', confirmed: 'Đã xác nhận',
        preparing: 'Đang chuẩn bị', delivering: 'Đang giao', completed: 'Đã giao',
        cancelled: 'Đã hủy'
      })[String(status || '').toLowerCase()] || 'Chờ cập nhật';
      const orderDate = (value) => {
        if (!value) return '—';
        const date = new Date(String(value).replace(' ', 'T'));
        return Number.isNaN(date.getTime()) ? '—' : new Intl.DateTimeFormat('vi-VN', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
      };
      const starText = (rating) => {
        const safeRating = Math.max(1, Math.min(5, Number(rating) || 0));
        return '★'.repeat(safeRating) + '☆'.repeat(5 - safeRating);
      };
      const renderReviews = () => {
        document.getElementById('shipper-reviews-summary').textContent =
          `${shipperReviews.length} đánh giá${shipperRating.average ? ` · Trung bình ${shipperRating.average.toFixed(1)}/5` : ''}`;
        const reviewList = document.getElementById('shipper-review-list');
        if (!shipperReviews.length) {
          reviewList.innerHTML = '<div class="shipper-empty">Chưa có đánh giá nào từ khách hàng.</div>';
          return;
        }
        reviewList.innerHTML = shipperReviews.map((review) => {
          const commentText = String(review.comment || '').trim();
          return `
          <article class="shipper-review">
            <div class="shipper-review-main">
              <div class="shipper-review-name">${escapeHtml(review.customerName || 'Khách hàng')}</div>
              <div class="shipper-review-meta">Đơn #${escapeHtml(review.orderCode || '—')} · ${orderDate(review.createdAt)}</div>
            </div>
            <div class="shipper-review-stars" aria-label="${review.rating} trên 5 sao">${starText(review.rating)}</div>
            ${commentText ? `<p class="shipper-review-comment">${escapeHtml(commentText)}</p>` : ''}
          </article>`;
        }).join('');
      };
      const showToast = (message, isError = false) => {
        toast.textContent = message;
        toast.classList.toggle('is-error', isError);
        toast.classList.add('is-visible');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toast.classList.remove('is-visible'), 3000);
      };
      const nextAction = (order) => {
        const status = String(order.order_status || '').toLowerCase();
        if (['confirmed', 'preparing'].includes(status)) return { status: 'delivering', label: 'Bắt đầu giao' };
        if (status === 'delivering') return { status: 'completed', label: 'Xác nhận đã giao' };
        return null;
      };
      const isActive = (order) => !['completed', 'delivered', 'cancelled'].includes(String(order.order_status || '').toLowerCase());

      function render() {
        document.getElementById('metric-total').textContent = orders.length;
        const activeOrders = orders.filter(isActive);
        document.getElementById('metric-active').textContent = activeOrders.length;
        document.getElementById('metric-delivering').textContent = orders.filter((order) => order.order_status === 'delivering').length;
        const completedOrders = orders.filter(isCompleted);
        document.getElementById('metric-completed').textContent = completedOrders.length;
        document.getElementById('metric-earnings').textContent = money(
          completedOrders.reduce((total, order) => total + (Number(order.shipper_earning) || 0), 0)
        );
        const ratingEl = document.getElementById('metric-rating');
        if (shipperRating.count > 0) {
          ratingEl.innerHTML = `<span>${shipperRating.average.toFixed(1)}</span><span class="shipper-rating-star" aria-hidden="true"><svg viewBox="0 0 24 24" fill="#fbbf24" stroke="#f59e0b" stroke-width="1.3" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span>`;
        } else {
          ratingEl.textContent = '—';
        }
        document.getElementById('metric-rating-label').textContent = `Đánh giá (${shipperRating.count})`;
        renderReviews();

        const visible = orders.filter((order) => {
          const matchesFilter = filter === 'active' ? isActive(order)
            : filter === 'delivering' ? order.order_status === 'delivering'
              : filter === 'completed' ? isCompleted(order)
                : true;
          if (!matchesFilter) return false;
          if (!searchTerm) return true;
          const searchable = [
            order.order_code,
            order.recipient_name,
            order.recipient_phone,
            order.delivery_address,
            order.restaurant_name,
            ...(Array.isArray(order.items) ? order.items.map((item) => item.product_name) : []),
          ].join(' ');
          return normalizeSearch(searchable).includes(normalizeSearch(searchTerm));
        });
        if (!visible.length) {
          list.innerHTML = `<div class="shipper-empty">${searchTerm ? 'Không tìm thấy đơn hàng phù hợp.' : 'Chưa có đơn hàng trong mục này.'}</div>`;
          return;
        }

        list.innerHTML = visible.map((order) => {
          const action = nextAction(order);
          const items = Array.isArray(order.items) ? order.items : [];
          const orderItems = items.length
            ? `<ul class="shipper-items">${items.map((item) => `<li><span>${escapeHtml(item.product_name)} × ${Number(item.quantity) || 1}${item.special_instructions ? `<br><small>${escapeHtml(item.special_instructions)}</small>` : ''}</span><strong>${money((Number(item.unit_price) || 0) * (Number(item.quantity) || 1))}</strong></li>`).join('')}</ul>`
            : '<div class="shipper-info-value">Không có thông tin món.</div>';
          const status = String(order.order_status || '').toLowerCase();
          const completed = isCompleted(order);
          const statusClass = completed ? 'is-done' : (status === 'cancelled' ? 'is-cancelled' : '');
          const paymentStatus = String(order.payment_status || '').toLowerCase();
          const paymentLabel = String(order.payment_method || '').toLowerCase() === 'cod'
            ? 'Thanh toán COD'
            : (['completed', 'paid'].includes(paymentStatus) ? 'Đã thanh toán trực tuyến' : 'Thanh toán trực tuyến chưa hoàn tất');
          const address = String(order.delivery_address || '');
          const mapUrl = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(address);
          const canCancel = !['completed', 'delivered', 'cancelled'].includes(status);
          const actionButtons = action || canCancel
            ? `<div class="shipper-actions">
                ${action ? `<button class="shipper-update" type="button" data-order-code="${escapeHtml(order.order_code)}" data-next-status="${action.status}">${action.label}</button>` : ''}
                ${canCancel ? `<button class="shipper-cancel" type="button" data-order-code="${escapeHtml(order.order_code)}" data-cancel-order>Hủy đơn</button>` : ''}
              </div>`
            : '';
          const distance = Number(order.delivery_distance_km);
          const distanceText = Number.isFinite(distance) && distance > 0 ? `${distance.toFixed(1)} km` : 'Chưa có dữ liệu';
          const earningsText = completed
            ? (order.shipper_earning !== null && order.shipper_earning !== undefined ? money(order.shipper_earning) : 'Chưa có dữ liệu')
            : 'Ghi nhận khi giao thành công';

          return `<article class="shipper-order">
            <header class="shipper-order-head">
              <div class="shipper-order-id-line"><span class="shipper-order-code">#${escapeHtml(order.order_code)}</span><time class="shipper-order-date">${orderDate(order.created_at)}</time></div>
              <span class="shipper-status ${statusClass}">${statusText(status)}</span>
            </header>
            <div class="shipper-order-body">
              <div class="shipper-row"><span class="shipper-info-label">Khách nhận</span><div class="shipper-info-value"><strong>${escapeHtml(order.recipient_name || '—')}</strong> · <a href="tel:${escapeHtml(order.recipient_phone || '')}">${escapeHtml(order.recipient_phone || 'Chưa có SĐT')}</a></div></div>
              <div class="shipper-row"><span class="shipper-info-label">Địa chỉ</span><div class="shipper-info-value">${escapeHtml(address || 'Chưa có địa chỉ')} ${address ? `· <a href="${escapeHtml(mapUrl)}" target="_blank" rel="noopener noreferrer">Bản đồ</a>` : ''}</div></div>
              <div class="shipper-row"><span class="shipper-info-label">Cửa hàng</span><div class="shipper-info-value">${escapeHtml(order.restaurant_name || '—')}</div></div>
              ${order.note_for_shipper ? `<div class="shipper-row"><span class="shipper-info-label">Ghi chú</span><div class="shipper-info-value">${escapeHtml(order.note_for_shipper)}</div></div>` : ''}
              <div class="shipper-items-box">${orderItems}</div>
              <div class="shipper-trip-strip">
                <span>Quãng đường: <strong>${distanceText}</strong></span>
                <span>Thu nhập: <strong class="${completed ? 'shipper-earned' : ''}">${earningsText}</strong></span>
              </div>
            </div>
            <footer class="shipper-order-foot">
              <div class="shipper-payment">${paymentLabel}<strong class="shipper-total">${money(order.total_amount)}</strong></div>
              ${actionButtons}
            </footer>
          </article>`;
        }).join('');
      }

      async function loadOrders(showLoading = false) {
        if (isLoadingOrders) return;
        isLoadingOrders = true;
        if (showLoading) list.innerHTML = '<div class="shipper-loading">Đang tải đơn giao hàng...</div>';
        try {
          const response = await fetch(apiUrl + '?action=orders', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
          const result = await response.json();
          if (!response.ok || !result.success || !Array.isArray(result.data?.orders)) {
            throw new Error(result.message || 'Không thể tải danh sách đơn.');
          }
          orders = result.data.orders;
          shipperRating = {
            average: Number(result.data.shipper_rating?.average) || 0,
            count: Number(result.data.shipper_rating?.count) || 0,
          };
          shipperReviews = Array.isArray(result.data.shipper_reviews)
            ? result.data.shipper_reviews
            : [];
          ratePerKm = Number(result.data.rate_per_km) || 5000;
          document.getElementById('shipper-rate-note').textContent = `Cước tính: ${money(ratePerKm)}/km (ghi nhận khi giao xong)`;
          render();
        } catch (error) {
          if (!orders.length) list.innerHTML = `<div class="shipper-error">${escapeHtml(error.message || 'Lỗi tải dữ liệu.')}</div>`;
          showToast(error.message || 'Không thể tải danh sách đơn.', true);
        } finally {
          isLoadingOrders = false;
        }
      }

      document.getElementById('shipper-refresh').addEventListener('click', () => loadOrders(true));
      document.querySelector('.shipper-filters').addEventListener('click', (event) => {
        const button = event.target.closest('[data-filter]');
        if (!button) return;
        filter = button.dataset.filter;
        document.querySelectorAll('.shipper-filter').forEach((item) => item.classList.toggle('is-active', item === button));
        render();
      });
      document.getElementById('shipper-search').addEventListener('input', (event) => {
        searchTerm = event.target.value.trim();
        render();
      });
      cancelReason.addEventListener('input', () => cancelReason.setCustomValidity(''));
      function closeCancelModal() {
        cancelModal.hidden = true;
        cancelOrderCode = '';
        cancelReason.value = '';
      }

      document.getElementById('shipper-cancel-dismiss').addEventListener('click', closeCancelModal);
      cancelModal.addEventListener('click', (event) => {
        if (event.target === cancelModal) closeCancelModal();
      });
      document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !cancelModal.hidden) closeCancelModal();
      });

      list.addEventListener('click', async (event) => {
        const cancelButton = event.target.closest('[data-cancel-order]');
        if (cancelButton) {
          cancelOrderCode = cancelButton.dataset.orderCode || '';
          cancelModal.hidden = false;
          cancelReason.focus();
          return;
        }
        const button = event.target.closest('[data-next-status]');
        if (!button) return;
        button.disabled = true;
        try {
          const response = await fetch(apiUrl + '?action=update_status', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({
              csrfToken,
              orderCode: button.dataset.orderCode,
              status: button.dataset.nextStatus
            })
          });
          const result = await response.json();
          if (!response.ok || !result.success) throw new Error(result.message || 'Không thể cập nhật trạng thái.');
          showToast(result.message || 'Đã cập nhật đơn hàng.');
          await loadOrders();
        } catch (error) {
          button.disabled = false;
          showToast(error.message || 'Không thể cập nhật trạng thái.', true);
        }
      });
      cancelConfirm.addEventListener('click', async () => {
        const reason = cancelReason.value.trim();
        if (!cancelOrderCode || reason.length < 5) {
          cancelReason.setCustomValidity('Vui lòng nhập lý do hủy ít nhất 5 ký tự.');
          cancelReason.reportValidity();
          return;
        }
        cancelReason.setCustomValidity('');
        cancelConfirm.disabled = true;
        try {
          const response = await fetch(apiUrl + '?action=cancel_order', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({ csrfToken, orderCode: cancelOrderCode, reason })
          });
          const result = await response.json();
          if (!response.ok || !result.success) throw new Error(result.message || 'Không thể hủy đơn.');
          const canceledCode = cancelOrderCode;
          closeCancelModal();
          showToast(result.message || `Đã hủy đơn #${canceledCode}.`);
          await loadOrders();
        } catch (error) {
          showToast(error.message || 'Không thể hủy đơn.', true);
        } finally {
          cancelConfirm.disabled = false;
        }
      });

      loadOrders(true);
      window.setInterval(() => loadOrders(), 5000);
      document.addEventListener('visibilitychange', () => {
        if (!document.hidden) loadOrders();
      });
    })();
  </script>
</body>
</html>
