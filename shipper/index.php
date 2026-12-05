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
    body { min-height:100vh; background:#f5f7fb; color:#172033; font-family:"Be Vietnam Pro",Arial,sans-serif; }
    .shipper-shell { max-width:1100px; margin:0 auto; padding:24px 20px 56px; }
    .shipper-topbar { display:flex; align-items:center; justify-content:space-between; gap:18px; padding:18px 22px; background:#fff; border:1px solid #e8edf5; border-radius:18px; box-shadow:0 10px 30px rgba(20,35,65,.05); }
    .shipper-brand { display:flex; align-items:center; gap:13px; min-width:0; }
    .shipper-mark { width:46px; height:46px; display:grid; place-items:center; flex:none; border-radius:14px; background:#fff1e8; color:#ea580c; }
    .shipper-mark svg { width:26px; height:26px; }
    .shipper-brand h1 { margin:0; font-size:17px; line-height:1.35; font-weight:800; }
    .shipper-brand p { margin:3px 0 0; color:#687386; font-size:13px; }
    .shipper-user { display:flex; align-items:center; gap:14px; }
    .shipper-name { font-size:13px; font-weight:700; color:#334155; }
    .shipper-logout { color:#c2410c; font-size:13px; font-weight:700; text-decoration:none; white-space:nowrap; }
    .shipper-hero { margin:28px 0 20px; display:flex; justify-content:space-between; align-items:flex-end; gap:16px; }
    .shipper-hero h2 { margin:0; font-size:clamp(23px,4vw,32px); line-height:1.2; letter-spacing:-.03em; }
    .shipper-hero p { margin:8px 0 0; color:#687386; font-size:14px; }
    .shipper-refresh { border:1px solid #dfe5ee; border-radius:11px; background:#fff; color:#334155; padding:10px 14px; font:inherit; font-size:13px; font-weight:700; cursor:pointer; }
    .shipper-refresh:hover { border-color:#fb923c; color:#c2410c; }
    .shipper-metrics { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; margin-bottom:22px; }
    .shipper-metric { padding:18px 20px; background:#fff; border:1px solid #e8edf5; border-radius:15px; }
    .shipper-metric span { display:block; color:#718096; font-size:12px; font-weight:700; }
    .shipper-metric strong { display:block; margin-top:7px; color:#172033; font-size:25px; line-height:1; }
    .shipper-list-head { display:flex; justify-content:space-between; align-items:center; gap:14px; margin:0 0 14px; }
    .shipper-list-head h3 { margin:0; font-size:18px; }
    .shipper-filters { display:flex; gap:7px; padding:4px; background:#e9edf4; border-radius:11px; }
    .shipper-filter { border:0; border-radius:8px; padding:8px 12px; background:transparent; color:#617084; font:inherit; font-size:12px; font-weight:700; cursor:pointer; }
    .shipper-filter.is-active { background:#fff; color:#c2410c; box-shadow:0 2px 6px rgba(30,41,59,.08); }
    .shipper-orders { display:grid; gap:14px; }
    .shipper-order { overflow:hidden; background:#fff; border:1px solid #e8edf5; border-radius:16px; box-shadow:0 7px 22px rgba(20,35,65,.035); }
    .shipper-order-head { display:flex; justify-content:space-between; align-items:flex-start; gap:12px; padding:17px 20px; border-bottom:1px solid #edf0f5; }
    .shipper-order-code { color:#ea580c; font-size:15px; font-weight:800; }
    .shipper-order-date { display:block; margin-top:4px; color:#8390a2; font-size:12px; }
    .shipper-status { padding:6px 10px; border-radius:999px; background:#fff7ed; color:#c2410c; font-size:11px; font-weight:800; white-space:nowrap; }
    .shipper-status.is-done { background:#ecfdf3; color:#15803d; }
    .shipper-status.is-cancelled { background:#fef2f2; color:#b91c1c; }
    .shipper-order-body { display:grid; grid-template-columns:minmax(0,1.3fr) minmax(0,1fr); gap:22px; padding:18px 20px; }
    .shipper-info-label { margin-bottom:5px; color:#8490a1; font-size:11px; font-weight:800; letter-spacing:.04em; text-transform:uppercase; }
    .shipper-info-value { color:#253249; font-size:13px; line-height:1.55; overflow-wrap:anywhere; }
    .shipper-info-value a { color:#c2410c; font-weight:700; text-decoration:none; }
    .shipper-block + .shipper-block { margin-top:15px; }
    .shipper-items { margin:7px 0 0; padding:0; list-style:none; color:#445168; font-size:12px; }
    .shipper-items li { display:flex; justify-content:space-between; gap:12px; padding:5px 0; border-bottom:1px dashed #edf0f5; }
    .shipper-items li:last-child { border-bottom:0; }
    .shipper-order-foot { display:flex; justify-content:space-between; align-items:center; gap:14px; padding:14px 20px; background:#fafbfc; border-top:1px solid #edf0f5; }
    .shipper-payment { color:#64748b; font-size:12px; }
    .shipper-total { margin-left:6px; color:#172033; font-size:15px; font-weight:800; }
    .shipper-update { min-width:150px; border:0; border-radius:10px; padding:11px 15px; background:#ea580c; color:#fff; font:inherit; font-size:13px; font-weight:800; cursor:pointer; }
    .shipper-update:hover { background:#c2410c; }
    .shipper-update:disabled { cursor:wait; opacity:.65; }
    .shipper-empty,.shipper-loading,.shipper-error { padding:34px 20px; text-align:center; color:#718096; background:#fff; border:1px dashed #dbe2ec; border-radius:15px; }
    .shipper-error { color:#b91c1c; }
    .shipper-toast { position:fixed; right:22px; bottom:22px; z-index:20; max-width:min(420px,calc(100vw - 32px)); padding:13px 17px; border-radius:12px; background:#172033; color:#fff; font-size:13px; font-weight:700; box-shadow:0 12px 30px rgba(15,23,42,.22); opacity:0; transform:translateY(8px); pointer-events:none; transition:.2s; }
    .shipper-toast.is-visible { opacity:1; transform:translateY(0); }
    .shipper-toast.is-error { background:#b91c1c; }
    @media (max-width:700px) {
      .shipper-shell { padding:14px 12px 36px; }
      .shipper-topbar { padding:14px; }
      .shipper-name { display:none; }
      .shipper-hero { align-items:flex-start; flex-direction:column; margin-top:22px; }
      .shipper-metrics { gap:8px; }
      .shipper-metric { padding:13px 11px; }
      .shipper-metric strong { font-size:21px; }
      .shipper-metric span { font-size:10px; }
      .shipper-list-head { align-items:flex-start; flex-direction:column; }
      .shipper-filter { padding:8px 10px; }
      .shipper-order-body { grid-template-columns:1fr; gap:18px; }
      .shipper-order-head,.shipper-order-foot { padding-left:14px; padding-right:14px; }
      .shipper-order-body { padding:15px 14px; }
      .shipper-update { min-width:126px; }
    }
    @media (max-width:380px) {
      .shipper-metrics { grid-template-columns:1fr; }
      .shipper-order-foot { align-items:flex-start; flex-direction:column; }
      .shipper-update { width:100%; }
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
          <p>Quản lý các đơn được phân công</p>
        </div>
      </div>
      <div class="shipper-user">
        <span class="shipper-name"><?= escapeHtml($currentUser['full_name'] ?? 'Tài xế') ?></span>
        <a class="shipper-logout" href="<?= getUrl('logout.php?role=shipper') ?>">Đăng xuất</a>
      </div>
    </header>

    <section class="shipper-hero">
      <div>
        <h2>Đơn giao hàng</h2>
        <p>Theo dõi địa chỉ nhận hàng và cập nhật tiến độ giao đơn.</p>
      </div>
      <button class="shipper-refresh" id="shipper-refresh" type="button">Làm mới danh sách</button>
    </section>

    <section class="shipper-metrics" aria-label="Thống kê đơn giao">
      <div class="shipper-metric"><span>Đơn cần xử lý</span><strong id="metric-active">0</strong></div>
      <div class="shipper-metric"><span>Đang giao</span><strong id="metric-delivering">0</strong></div>
      <div class="shipper-metric"><span>Đã giao thành công</span><strong id="metric-completed">0</strong></div>
    </section>

    <section>
      <div class="shipper-list-head">
        <h3>Danh sách đơn</h3>
        <div class="shipper-filters" role="group" aria-label="Lọc đơn giao">
          <button class="shipper-filter is-active" type="button" data-filter="active">Cần xử lý</button>
          <button class="shipper-filter" type="button" data-filter="delivering">Đang giao</button>
          <button class="shipper-filter" type="button" data-filter="completed">Đã giao</button>
          <button class="shipper-filter" type="button" data-filter="all">Tất cả</button>
        </div>
      </div>
      <div class="shipper-orders" id="shipper-orders" aria-live="polite">
        <div class="shipper-loading">Đang tải đơn giao hàng...</div>
      </div>
    </section>
  </main>
  <div class="shipper-toast" id="shipper-toast" role="status" aria-live="polite"></div>
  <script>
    (() => {
      const apiUrl = <?= json_encode(getUrl('shipper/api.php'), JSON_UNESCAPED_SLASHES) ?>;
      const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
      const list = document.getElementById('shipper-orders');
      const toast = document.getElementById('shipper-toast');
      let orders = [];
      let filter = 'active';
      let isLoadingOrders = false;
      let toastTimer;

      const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
      })[char]);
      const money = (value) => new Intl.NumberFormat('vi-VN').format(Number(value) || 0) + ' đ';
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
      const isActive = (order) => !['completed', 'cancelled'].includes(String(order.order_status || '').toLowerCase());

      function render() {
        const activeOrders = orders.filter(isActive);
        document.getElementById('metric-active').textContent = activeOrders.length;
        document.getElementById('metric-delivering').textContent = orders.filter((order) => order.order_status === 'delivering').length;
        document.getElementById('metric-completed').textContent = orders.filter((order) => order.order_status === 'completed').length;

        const visible = orders.filter((order) => {
          if (filter === 'active') return isActive(order);
          if (filter === 'delivering') return order.order_status === 'delivering';
          if (filter === 'completed') return order.order_status === 'completed';
          return true;
        });
        if (!visible.length) {
          list.innerHTML = '<div class="shipper-empty">Chưa có đơn hàng trong mục này.</div>';
          return;
        }

        list.innerHTML = visible.map((order) => {
          const action = nextAction(order);
          const items = Array.isArray(order.items) ? order.items : [];
          const orderItems = items.length
            ? `<ul class="shipper-items">${items.map((item) => `<li><span>${escapeHtml(item.product_name)} × ${Number(item.quantity) || 1}${item.special_instructions ? `<br><small>${escapeHtml(item.special_instructions)}</small>` : ''}</span><strong>${money((Number(item.unit_price) || 0) * (Number(item.quantity) || 1))}</strong></li>`).join('')}</ul>`
            : '<div class="shipper-info-value">Không có thông tin món.</div>';
          const status = String(order.order_status || '').toLowerCase();
          const statusClass = status === 'completed' ? 'is-done' : (status === 'cancelled' ? 'is-cancelled' : '');
          const paymentStatus = String(order.payment_status || '').toLowerCase();
          const paymentLabel = String(order.payment_method || '').toLowerCase() === 'cod'
            ? 'Thanh toán COD'
            : (['completed', 'paid'].includes(paymentStatus) ? 'Đã thanh toán trực tuyến' : 'Thanh toán trực tuyến chưa hoàn tất');
          const address = String(order.delivery_address || '');
          const mapUrl = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(address);
          const actionButton = action
            ? `<button class="shipper-update" type="button" data-order-code="${escapeHtml(order.order_code)}" data-next-status="${action.status}">${action.label}</button>`
            : '';

          return `<article class="shipper-order">
            <header class="shipper-order-head">
              <div><div class="shipper-order-code">#${escapeHtml(order.order_code)}</div><time class="shipper-order-date">${orderDate(order.created_at)}</time></div>
              <span class="shipper-status ${statusClass}">${statusText(status)}</span>
            </header>
            <div class="shipper-order-body">
              <div>
                <div class="shipper-block"><div class="shipper-info-label">Người nhận</div><div class="shipper-info-value">${escapeHtml(order.recipient_name || '—')} · <a href="tel:${escapeHtml(order.recipient_phone || '')}">${escapeHtml(order.recipient_phone || 'Chưa có số điện thoại')}</a></div></div>
                <div class="shipper-block"><div class="shipper-info-label">Địa chỉ giao</div><div class="shipper-info-value">${escapeHtml(address || 'Chưa có địa chỉ')} ${address ? `· <a href="${escapeHtml(mapUrl)}" target="_blank" rel="noopener noreferrer">Mở bản đồ</a>` : ''}</div></div>
                <div class="shipper-block"><div class="shipper-info-label">Nhà hàng</div><div class="shipper-info-value">${escapeHtml(order.restaurant_name || '—')}${order.restaurant_address ? `<br>${escapeHtml(order.restaurant_address)}` : ''}</div></div>
                ${order.note_for_shipper ? `<div class="shipper-block"><div class="shipper-info-label">Ghi chú giao hàng</div><div class="shipper-info-value">${escapeHtml(order.note_for_shipper)}</div></div>` : ''}
              </div>
              <div><div class="shipper-info-label">Món trong đơn</div>${orderItems}</div>
            </div>
            <footer class="shipper-order-foot">
              <div class="shipper-payment">${paymentLabel}<strong class="shipper-total">${money(order.total_amount)}</strong></div>
              ${actionButton}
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
      list.addEventListener('click', async (event) => {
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

      loadOrders(true);
      window.setInterval(() => loadOrders(), 5000);
      document.addEventListener('visibilitychange', () => {
        if (!document.hidden) loadOrders();
      });
    })();
  </script>
</body>
</html>
