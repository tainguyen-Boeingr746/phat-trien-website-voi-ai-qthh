<?php
/**
 * FASTFOOD - Giỏ hàng (Shopping Cart)
 */
require_once __DIR__ . '/config/config.php';

$pageTitle = 'Giỏ Hàng Của Bạn - FASTFOOD';
$activeNav = 'cart';
$vCssVer = @filemtime(__DIR__ . '/css/vouchers.css') ?: '20261201';
$extraCss  = ['css/pages.css', 'css/vouchers.css?v=' . $vCssVer];

$maxCartQty = 50;
$cart = $_SESSION['cart'] ?? [];
$selectedCart = [];
$subtotal = 0;
foreach ($cart as $k => $item) {
    $isSelected = !isset($item['selected']) || !empty($item['selected']);
    if ($isSelected) {
        $selectedCart[$k] = $item;
        $subtotal += (float)$item['price'] * (int)$item['qty'];
    }
}
$selectedCount = count($selectedCart);
$allSelected = (count($cart) > 0 && $selectedCount === count($cart));
require_once ROOT_PATH . '/helpers/shipping.php';
$savedLoc = $_SESSION['delivery_location'] ?? [];
$cartShipInfo = ($subtotal > 0)
    ? computeOrderShipping(getDB(), $selectedCart, $savedLoc['lat'] ?? null, $savedLoc['lng'] ?? null, (string)($savedLoc['address'] ?? ''))
    : ['shipping_fee' => 0.0, 'distance_km' => null];
$shippingFee = ($subtotal > 0) ? (float)$cartShipInfo['shipping_fee'] : 0.0;

// Xử lý giảm giá từ Coupon / Voucher (Hỗ trợ dùng đồng thời 1 mã giảm món + 1 mã Freeship)
require_once ROOT_PATH . '/helpers/voucher.php';
$cUser = currentUser();
$cUid = $cUser ? (int)$cUser['id'] : null;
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
        $vCheck = validateAndCalculateVoucher($appliedCoupon, (float)$subtotal, $cUid, (float)$shippingFee, array_values($selectedCart));
        if (!empty($vCheck['valid'])) {
            $foodDiscount = (float)$vCheck['discount_amount'];
        } else {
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
        $fsCheck = validateAndCalculateVoucher($appliedFreeship, (float)$subtotal, $cUid, (float)$shippingFee, array_values($selectedCart));
        if (!empty($fsCheck['valid'])) {
            $shippingDiscount = (float)$fsCheck['discount_amount'];
        } else {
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
$total = max(0, $subtotal + $shippingFee - $discount);
$freeshipSuggestions = getCartFreeshipRecommendations(array_values($selectedCart), (float)$subtotal, (float)$shippingFee, $cUid);

$cartReorderNotice = null;
if (!empty($_GET['reorder']) && !empty($_SESSION['reorder_prefill'])) {
    $cartReorderNotice = $_SESSION['reorder_prefill'];
    unset($_SESSION['reorder_prefill']);
}

require_once ROOT_PATH . '/includes/header.php';
?>

<!-- Page Header Bar -->
<div class="page-header-bar">
  <div class="container">
    <div class="breadcrumb">
      <a href="<?= getUrl('index.php') ?>">Trang chủ</a> <span>/</span> <span>Giỏ hàng</span>
    </div>
    <h1 class="page-title">Giỏ Hàng Của Bạn</h1>
  </div>
</div>

<main class="container" id="cart-page-content">
  <?php if (!empty($cartReorderNotice['added_count'])): ?>
    <div style="background:linear-gradient(135deg,#fffaf5,#fff7ed); border:1.5px solid #fed7aa; color:#9a3412; padding:0.95rem 1.2rem; border-radius:12px; margin-bottom:1.25rem;">
      <div style="font-size:0.92rem; line-height:1.45; display:flex; align-items:center; gap:8px;">
        <?= ffIcon('refresh', 16) ?>
        <span><strong>Đã thêm <?= (int)$cartReorderNotice['added_count'] ?> món từ đơn #<?= escapeHtml($cartReorderNotice['order_code'] ?? '') ?> vào giỏ hàng!</strong> Bạn có thể tăng giảm số lượng hoặc chọn thêm món mới bên dưới.</span>
      </div>
      <?php if (!empty($cartReorderNotice['skipped_items'])): ?>
        <div style="font-size:0.82rem; color:#b45309; margin-top:4px; display:flex; align-items:center; gap:6px;">
          <?= ffIcon('alert', 14) ?> <span>Đã bỏ qua <?= count($cartReorderNotice['skipped_items']) ?> món tạm hết hàng: <?= escapeHtml(implode(', ', $cartReorderNotice['skipped_items'])) ?>.</span>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if (empty($cart)): ?>
    <!-- Empty State -->
    <div class="state-box" style="max-width:600px; margin:2rem auto 4rem; text-align:center;">
      <img src="https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=160&auto=format&fit=crop&q=80" 
           alt="Empty Cart" style="width:110px; height:110px; border-radius:50%; object-fit:cover; margin:0 auto 1.25rem; box-shadow:var(--shadow-md); border:3px solid var(--secondary-color);">
      <h3 class="state-title">Giỏ hàng của bạn đang trống</h3>
      <p class="state-desc" style="color:var(--text-muted); margin:0.5rem auto 1.5rem;">Hãy khám phá thực đơn thơm ngon và ngập tràn ưu đãi của FASTFOOD ngay bây giờ!</p>
      <a href="<?= getUrl('foods.php') ?>" class="btn btn-primary btn-lg">Khám Phá Món Ngon</a>
    </div>
  <?php else: ?>
    <!-- Active Cart Layout -->
    <div class="cart-layout">
      <!-- Items List -->
      <div class="cart-items-card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; border-bottom:1px solid var(--border-color); padding-bottom:1rem; margin-bottom:1rem;">
          <div style="display:flex; align-items:center; gap:0.75rem;">
            <label style="display:inline-flex; align-items:center; gap:0.5rem; cursor:pointer; font-weight:700; color:var(--text-main); user-select:none;">
              <input type="checkbox" id="cart-select-all" <?= $allSelected ? 'checked' : '' ?> onchange="toggleSelectAll(this.checked)" style="width:18px; height:18px; accent-color:var(--primary-color); cursor:pointer;">
              <h3 id="cart-count-title" style="font-size:1.1rem; font-weight:800; color:var(--text-main); margin:0;">Chọn Tất Cả (<?= count($cart) ?> món)</h3>
            </label>
          </div>
          <div style="display:flex; align-items:center; gap:0.5rem;">
            <button type="button" id="btn-remove-selected" class="btn btn-outline btn-sm text-danger" onclick="removeSelectedItems()" <?= $selectedCount === 0 ? 'disabled style="opacity:0.5;cursor:not-allowed;"' : '' ?>>
              Xóa Đã Chọn (<span id="selected-delete-count"><?= $selectedCount ?></span>)
            </button>
            <button type="button" class="btn btn-outline btn-sm text-danger" onclick="clearCart()">
              Xóa Toàn Bộ
            </button>
          </div>
        </div>

        <div id="cart-items-container">
          <?php foreach ($cart as $id => $item): 
            $itemTotal = (float)$item['price'] * (int)$item['qty'];
            $isSelected = !isset($item['selected']) || !empty($item['selected']);

            // Xử lý và chuẩn hóa ảnh món ăn
            $itemImg = !empty($item['image']) ? $item['image'] : '';
            if (!$itemImg) {
                $prodId = (int)preg_replace('/\D/', '', $item['productId'] ?? $id);
                if ($prodId > 0) {
                    try {
                        $dbImg = getDB()->query("SELECT image_url FROM products WHERE id = $prodId LIMIT 1")->fetchColumn();
                        if ($dbImg) {
                            $itemImg = $dbImg;
                            $_SESSION['cart'][$id]['image'] = $dbImg;
                        }
                    } catch (Exception $e) {}
                }
            }
            $itemImg = getFoodImageUrl($itemImg);
          ?>
            <div class="cart-item-row" id="cart-item-row-<?= escapeHtml($id) ?>" style="display:flex; align-items:center; justify-content:space-between; padding:1rem 0; border-bottom:1px solid var(--border-color); gap:1rem;">
              <div style="display:flex; align-items:center; gap:0.85rem; flex:1;">
                <input type="checkbox" class="cart-item-checkbox" id="cart-check-<?= escapeHtml($id) ?>" data-key="<?= escapeHtml($id) ?>" <?= $isSelected ? 'checked' : '' ?> onchange="toggleSelectItem('<?= escapeHtml($id) ?>', this.checked)" style="width:18px; height:18px; accent-color:var(--primary-color); cursor:pointer; flex-shrink:0;">
                <img src="<?= escapeHtml($itemImg) ?>" 
                     alt="<?= escapeHtml($item['name']) ?>" 
                     style="width:76px; height:76px; border-radius:10px; object-fit:cover; border:1px solid #f1f5f9; box-shadow:0 2px 8px rgba(0,0,0,0.06);"
                     onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=160&auto=format&fit=crop&q=80';">
                <div>
                  <h4 style="font-size:1rem; font-weight:700; margin:0 0 0.35rem;"><?= escapeHtml($item['name']) ?></h4>
                  <?php if (!empty($item['size']['name'])): ?>
                    <div style="font-size:0.8rem; color:#2563eb; margin-bottom:0.25rem; font-weight:700; display:flex; align-items:center; gap:5px;">
                      <?= ffIcon('ruler', 13) ?> <span>Cỡ: <?= escapeHtml($item['size']['name']) ?><?= !empty($item['size']['price']) ? ' (+' . formatVND($item['size']['price']) . ')' : '' ?></span>
                    </div>
                  <?php endif; ?>
                  <?php if (!empty($item['toppings']) && is_array($item['toppings'])): ?>
                    <div style="font-size:0.8rem; color:#ea580c; margin-bottom:0.25rem; font-weight:600; display:flex; align-items:center; gap:5px;">
                      <?= ffIcon('sparkles', 13) ?> <span>Topping: <?= implode(', ', array_map(function($t) { return escapeHtml($t['name']) . ' (+' . formatVND($t['price']) . ')'; }, $item['toppings'])) ?></span>
                    </div>
                  <?php endif; ?>
                  <?php if (!empty($item['attributes']) && is_array($item['attributes'])): ?>
                    <div style="font-size:0.78rem; color:#475569; margin-bottom:0.25rem; font-weight:500; display:flex; align-items:center; gap:5px;">
                      <?= ffIcon('tag', 13) ?> <span><?= implode(' • ', array_map(function($a) { return escapeHtml($a['name'] . ': ' . $a['value']); }, $item['attributes'])) ?></span>
                    </div>
                  <?php endif; ?>
                  <?php if (!empty($item['note'])): ?>
                    <div style="font-size:0.75rem; color:#64748b; font-style:italic; margin-bottom:0.25rem; display:flex; align-items:center; gap:5px;">
                      <?= ffIcon('note', 13) ?> <span>Ghi chú: <?= escapeHtml($item['note']) ?></span>
                    </div>
                  <?php endif; ?>
                  <span style="color:var(--primary-color); font-weight:700;"><?= formatVND($item['price']) ?></span>
                </div>
              </div>

              <!-- Quantity Control (Cho phép nhập tay + Giới hạn 1..50) -->
              <div style="display:flex; flex-direction:column; align-items:center; margin:0 0.75rem;">
                <div class="quantity-control" style="margin:0;">
                  <button type="button" class="qty-btn" onclick="changeItemQty('<?= escapeHtml($id) ?>', -1)" title="Giảm số lượng">-</button>
                  <input type="text" inputmode="numeric" pattern="[0-9]*" id="qty-input-<?= escapeHtml($id) ?>" class="qty-input" value="<?= (int)$item['qty'] ?>" data-last-qty="<?= (int)$item['qty'] ?>" oninput="this.value = this.value.replace(/[^0-9]/g, '');" onchange="onManualQtyChange('<?= escapeHtml($id) ?>', this)" onkeydown="if(event.key==='Enter'){event.preventDefault();this.blur();}" style="width:52px; text-align:center;">
                  <button type="button" class="qty-btn" onclick="changeItemQty('<?= escapeHtml($id) ?>', 1)" title="Tăng số lượng">+</button>
                </div>
                <span style="font-size:0.7rem; color:#94a3b8; margin-top:3px;">Tối đa <?= $maxCartQty ?></span>
              </div>

              <!-- Item Total Price -->
              <strong id="item-total-<?= escapeHtml($id) ?>" style="min-width:90px; text-align:right; font-size:1.05rem;"><?= formatVND($itemTotal) ?></strong>

              <!-- Remove button -->
              <button type="button" onclick="removeItem('<?= escapeHtml($id) ?>')" style="background:none; border:none; color:#ef4444; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; padding:6px; border-radius:8px;" title="Xóa món" aria-label="Xóa món"><?= ffIcon('trash', 17) ?></button>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Summary Bill Card -->
      <div class="cart-summary-card">
        <h3 style="font-size:1.15rem; font-weight:800; color:var(--text-main); margin-bottom:1.25rem;">
          Tóm Tắt Đơn Hàng
        </h3>

        <div class="summary-row">
          <span>Tạm tính món ăn:</span>
          <span id="cart-subtotal" style="font-weight:700;"><?= formatVND($subtotal) ?></span>
        </div>

        <div class="summary-row">
          <span>Phí vận chuyển:</span>
          <span id="cart-shipping-fee" style="font-weight:700;"><?= $shippingFee > 0 ? formatVND($shippingFee) : '<span style="color:var(--success);">Miễn phí</span>' ?></span>
        </div>

        <div class="summary-row" style="color:var(--success);">
          <span>Giảm giá khuyến mãi:</span>
          <span id="cart-discount-amount" style="font-weight:700;">-<?= formatVND($foodDiscount) ?></span>
        </div>

        <div id="cart-ship-discount-row" class="summary-row" style="color:#0284c7;<?= $shippingDiscount > 0 ? '' : ' display:none;' ?>">
          <span>Giảm phí vận chuyển:</span>
          <span id="cart-ship-discount-amount" style="font-weight:700;">-<?= formatVND($shippingDiscount) ?></span>
        </div>

        <!-- Mã Freeship theo sản phẩm trong giỏ (Ưu tiên hiển thị trên cùng) -->
        <div id="cart-freeship-box" class="svb-freeship-box <?= $appliedFreeship ? 'is-applied' : (!empty($freeshipSuggestions['already_free']) ? 'is-free-auto' : '') ?>">
          <?php if ($appliedFreeship): ?>
            <div class="svb-applied-top">
              <span class="svb-code-pill is-ship"><?= escapeHtml($appliedFreeship['code']) ?></span>
              <span class="svb-discount-pill">-<?= formatVND($shippingDiscount) ?> ship</span>
            </div>
            <div class="svb-applied-title">
              <?= escapeHtml($appliedFreeship['title']) ?>
            </div>
            <div class="svb-freeship-actions">
              <button type="button" class="svb-action-btn svb-action-change is-ship" onclick="openCartVoucherPicker()">Đổi mã ship</button>
              <button type="button" class="svb-action-btn svb-action-remove" onclick="removeCoupon('freeship')">Gỡ bỏ</button>
            </div>
          <?php elseif (!empty($freeshipSuggestions['already_free'])): ?>
            <?= ffIcon('truck', 15) ?>
            <span><?= escapeHtml($freeshipSuggestions['context_label']) ?></span>
          <?php elseif (!empty($freeshipSuggestions['vouchers'])): ?>
            <div class="svb-header" style="margin-bottom:0.5rem;">
              <span class="svb-freeship-label"><?= ffIcon('truck', 14) ?> <span><?= escapeHtml($freeshipSuggestions['context_label']) ?></span></span>
              <button type="button" class="svb-freeship-picker-link" onclick="openCartVoucherPicker()">Xem tất cả</button>
            </div>
            <div class="svb-fs-list">
              <?php foreach ($freeshipSuggestions['vouchers'] as $fs): ?>
                <div class="svb-fs-row">
                  <div class="svb-fs-info">
                    <div class="svb-fs-top">
                      <span class="svb-fs-code"><?= escapeHtml($fs['code']) ?></span>
                      <span class="svb-fs-save">-<?= formatVND($fs['estimated_saving']) ?> ship</span>
                    </div>
                    <span class="svb-fs-sub">
                      <?= !empty($fs['is_eligible']) ? escapeHtml($fs['title']) : 'Thêm ' . formatVND($fs['missing_amount']) . ' để áp dụng' ?>
                    </span>
                  </div>
                  <button type="button" class="svb-fs-btn" <?= empty($fs['is_eligible']) ? 'disabled' : 'onclick="applyCouponCode(\'' . escapeHtml($fs['code']) . '\')"' ?>>
                    <?= !empty($fs['is_eligible']) ? 'Áp dụng' : 'Chưa đạt' ?>
                  </button>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <?= ffIcon('truck', 15) ?>
            <span>Chọn sản phẩm để xem gợi ý mã Freeship phù hợp.</span>
          <?php endif; ?>
        </div>

        <!-- Mã Giảm Giá / Voucher Box -->
        <div id="cart-voucher-box" class="summary-voucher-box <?= $appliedCoupon ? 'is-applied' : '' ?>">
          <?php if ($appliedCoupon): ?>
            <div class="svb-applied-top">
              <span class="svb-code-pill"><?= escapeHtml($appliedCoupon['code']) ?></span>
              <span class="svb-discount-pill">-<?= formatVND($foodDiscount) ?></span>
            </div>
            <div class="svb-applied-title">
              <?= escapeHtml($appliedCoupon['title']) ?>
            </div>
            <div class="svb-applied-actions">
              <button type="button" class="svb-action-btn svb-action-change" onclick="openCartVoucherPicker()">Đổi mã</button>
              <button type="button" class="svb-action-btn svb-action-remove" onclick="removeCoupon('food')">Gỡ bỏ</button>
            </div>
          <?php else: ?>
            <div class="svb-header">
              <label for="cart-coupon-input" class="svb-label">Mã Giảm Giá / Voucher</label>
              <button type="button" class="svb-picker-link" onclick="openCartVoucherPicker()">Chọn từ Ví ➔</button>
            </div>
            <div class="svb-input-row">
              <input type="text" id="cart-coupon-input" placeholder="Nhập mã (GIAM5K, DEAL10P3K...)" onkeydown="if(event.key==='Enter'){event.preventDefault();applyCoupon();}">
              <button type="button" class="svb-apply-btn" onclick="applyCoupon()">Áp dụng</button>
            </div>
          <?php endif; ?>
        </div>

        <div class="summary-row total-row" style="border-top:1px solid var(--border-color); padding-top:1rem; margin-top:0.5rem;">
          <span style="font-size:1.1rem; font-weight:800;">Tổng thanh toán:</span>
          <span id="cart-total-amount" style="color:var(--primary-color); font-size:1.4rem; font-weight:800;"><?= formatVND($total) ?></span>
        </div>

        <button type="button" id="cart-checkout-btn" class="btn btn-primary btn-lg" style="width:100%; margin-top:1.5rem;<?= $selectedCount === 0 ? ' opacity:0.6;' : '' ?>" 
                onclick="proceedToCheckout()">
          Tiến Hành Thanh Toán (<span id="cart-selected-count"><?= $selectedCount ?></span> món) ➔
        </button>

        <a href="<?= getUrl('foods.php') ?>" style="display:block; text-align:center; margin-top:1rem; font-size:0.85rem; color:var(--text-muted);">
          ← Tiếp tục chọn thêm món
        </a>
      </div>
    </div>
  <?php endif; ?>
</main>

<script>
const MAX_CART_QTY = <?= (int)$maxCartQty ?>;

function showCartToast(msg, type = 'info') {
  if (typeof UIComponents !== 'undefined' && UIComponents.showToast) {
    UIComponents.showToast(msg, type);
  } else {
    alert(msg);
  }
}

function formatVND(amount) {
  return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(amount || 0);
}

function updateCartUI(data) {
  if (!data) return;

  // 1. Nếu giỏ hàng trống, cập nhật giao diện rỗng ngay lập tức không reload
  if (!data.items || data.items.length === 0) {
    const pageContent = document.getElementById('cart-page-content');
    if (pageContent) {
      pageContent.innerHTML = `
        <div class="state-box" style="max-width:600px; margin:2rem auto 4rem; text-align:center;">
          <img src="https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=160&auto=format&fit=crop&q=80" 
               alt="Empty Cart" style="width:110px; height:110px; border-radius:50%; object-fit:cover; margin:0 auto 1.25rem; box-shadow:var(--shadow-md); border:3px solid var(--secondary-color);">
          <h3 class="state-title">Giỏ hàng của bạn đang trống</h3>
          <p class="state-desc" style="color:var(--text-muted); margin:0.5rem auto 1.5rem;">Hãy khám phá thực đơn thơm ngon và ngập tràn ưu đãi của FASTFOOD ngay bây giờ!</p>
          <a href="<?= getUrl('foods.php') ?>" class="btn btn-primary btn-lg">Khám Phá Món Ngon</a>
        </div>
      `;
    }
    const badge = document.getElementById('nav-cart-badge');
    if (badge) {
      badge.textContent = '0';
      badge.style.display = 'none';
    }
    return;
  }

  // 2. Cập nhật số lượng trên badge giỏ hàng thanh điều hướng
  const badge = document.getElementById('nav-cart-badge');
  if (badge) {
    badge.textContent = data.totalCount;
    badge.style.display = data.totalCount > 0 ? 'flex' : 'none';
  }

  // 3. Cập nhật tiêu đề chọn tất cả và nút xóa đã chọn
  const countTitle = document.getElementById('cart-count-title');
  if (countTitle) {
    countTitle.textContent = `Chọn Tất Cả (${data.items.length} món)`;
  }

  const selectAllEl = document.getElementById('cart-select-all');
  if (selectAllEl) {
    selectAllEl.checked = !!data.allSelected;
  }

  const selectedCount = typeof data.selectedCount === 'number' ? data.selectedCount : data.items.length;
  const selDelCountEl = document.getElementById('selected-delete-count');
  if (selDelCountEl) selDelCountEl.textContent = selectedCount;

  const btnRemoveSel = document.getElementById('btn-remove-selected');
  if (btnRemoveSel) {
    btnRemoveSel.disabled = selectedCount === 0;
    btnRemoveSel.style.opacity = selectedCount === 0 ? '0.5' : '1';
    btnRemoveSel.style.cursor = selectedCount === 0 ? 'not-allowed' : 'pointer';
  }

  const checkoutCountEl = document.getElementById('cart-selected-count');
  if (checkoutCountEl) checkoutCountEl.textContent = selectedCount;

  const checkoutBtn = document.getElementById('cart-checkout-btn');
  if (checkoutBtn) {
    checkoutBtn.style.opacity = selectedCount === 0 ? '0.6' : '1';
  }

  // 4. Cập nhật checkbox, số lượng và tổng tiền từng dòng món ăn
  data.items.forEach(item => {
    const chk = document.getElementById(`cart-check-${item.cartKey}`);
    if (chk) {
      chk.checked = item.selected !== false;
    }
    const qtyInput = document.getElementById(`qty-input-${item.cartKey}`);
    if (qtyInput) {
      qtyInput.value = item.qty;
      qtyInput.dataset.lastQty = item.qty;
    }
    const itemTotalEl = document.getElementById(`item-total-${item.cartKey}`);
    if (itemTotalEl) {
      itemTotalEl.textContent = formatVND(item.itemTotal);
    }
  });

  // 5. Cập nhật bảng tổng kết thanh toán
  const subtotalEl = document.getElementById('cart-subtotal');
  if (subtotalEl) {
    subtotalEl.textContent = formatVND(data.subtotal);
  }

  const shippingEl = document.getElementById('cart-shipping-fee');
  if (shippingEl) {
    if (data.shippingFee > 0) {
      shippingEl.innerHTML = formatVND(data.shippingFee);
    } else {
      shippingEl.innerHTML = '<span style="color:var(--success);">Miễn phí</span>';
    }
  }

  const foodDiscountVal = (typeof data.foodDiscount === 'number') ? data.foodDiscount : (data.appliedCoupon ? Number(data.appliedCoupon.discount_amount || data.discount || 0) : 0);
  const shipDiscountVal = (typeof data.shippingDiscount === 'number') ? data.shippingDiscount : (data.appliedFreeship ? Number(data.appliedFreeship.discount_amount || 0) : 0);

  const discountEl = document.getElementById('cart-discount-amount');
  if (discountEl) {
    discountEl.textContent = '-' + formatVND(foodDiscountVal);
  }

  const shipDiscRow = document.getElementById('cart-ship-discount-row');
  const shipDiscEl = document.getElementById('cart-ship-discount-amount');
  if (shipDiscRow && shipDiscEl) {
    shipDiscRow.style.display = shipDiscountVal > 0 ? '' : 'none';
    shipDiscEl.textContent = '-' + formatVND(shipDiscountVal);
  }

  const totalEl = document.getElementById('cart-total-amount');
  if (totalEl) {
    totalEl.textContent = formatVND(data.total);
  }

  const escHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;'
  }[ch]));

  // 6. Cập nhật khung mã giảm giá voucher món
  const voucherBox = document.getElementById('cart-voucher-box');
  if (voucherBox) {
    voucherBox.className = 'summary-voucher-box' + (data.appliedCoupon ? ' is-applied' : '');
    if (data.appliedCoupon) {
      voucherBox.innerHTML = `
        <div class="svb-applied-top">
          <span class="svb-code-pill">${escHtml(data.appliedCoupon.code)}</span>
          <span class="svb-discount-pill">-${formatVND(foodDiscountVal)}</span>
        </div>
        <div class="svb-applied-title">
          ${escHtml(data.appliedCoupon.title)}
        </div>
        <div class="svb-applied-actions">
          <button type="button" class="svb-action-btn svb-action-change" onclick="openCartVoucherPicker()">
            Đổi mã
          </button>
          <button type="button" class="svb-action-btn svb-action-remove" onclick="removeCoupon('food')">
            Gỡ bỏ
          </button>
        </div>
      `;
    } else {
      voucherBox.innerHTML = `
        <div class="svb-header">
          <label for="cart-coupon-input" class="svb-label">
            Mã Giảm Giá / Voucher
          </label>
          <button type="button" class="svb-picker-link" onclick="openCartVoucherPicker()">
            Chọn từ Ví ➔
          </button>
        </div>
        <div class="svb-input-row">
          <input type="text" id="cart-coupon-input" placeholder="Nhập mã (GIAM5K, DEAL10P3K...)" onkeydown="if(event.key==='Enter'){event.preventDefault();applyCoupon();}">
          <button type="button" class="svb-apply-btn" onclick="applyCoupon()">
            Áp dụng
          </button>
        </div>
      `;
    }
  }

  // 7. Cập nhật khung Freeship theo sản phẩm
  const freeshipBox = document.getElementById('cart-freeship-box');
  if (freeshipBox) {
    const fsData = data.freeshipSuggestions || {};
    const truckSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex-shrink:0;"><rect x="1" y="3" width="15" height="13" rx="2"/><path d="M16 8h4l3 3v5h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>';
    if (data.appliedFreeship) {
      freeshipBox.className = 'svb-freeship-box is-applied';
      freeshipBox.innerHTML = `
        <div class="svb-applied-top">
          <span class="svb-code-pill is-ship">${escHtml(data.appliedFreeship.code)}</span>
          <span class="svb-discount-pill">-${formatVND(shipDiscountVal)} ship</span>
        </div>
        <div class="svb-applied-title">${escHtml(data.appliedFreeship.title)}</div>
        <div class="svb-freeship-actions">
          <button type="button" class="svb-action-btn svb-action-change is-ship" onclick="openCartVoucherPicker()">Đổi mã ship</button>
          <button type="button" class="svb-action-btn svb-action-remove" onclick="removeCoupon('freeship')">Gỡ bỏ</button>
        </div>
      `;
    } else if (fsData.already_free) {
      freeshipBox.className = 'svb-freeship-box is-free-auto';
      freeshipBox.innerHTML = `${truckSvg}<span>${escHtml(fsData.context_label || 'Đơn từ 100.000đ đã được Miễn phí vận chuyển tự động')}</span>`;
    } else if (Array.isArray(fsData.vouchers) && fsData.vouchers.length > 0) {
      freeshipBox.className = 'svb-freeship-box';
      const rowsHtml = fsData.vouchers.map((fs) => `
        <div class="svb-fs-row">
          <div class="svb-fs-info">
            <div class="svb-fs-top">
              <span class="svb-fs-code">${escHtml(fs.code)}</span>
              <span class="svb-fs-save">-${formatVND(fs.estimated_saving)} ship</span>
            </div>
            <span class="svb-fs-sub">${fs.is_eligible ? escHtml(fs.title) : `Thêm ${formatVND(fs.missing_amount)} để áp dụng`}</span>
          </div>
          <button type="button" class="svb-fs-btn" ${fs.is_eligible ? `onclick="applyCouponCode('${escHtml(fs.code)}')"` : 'disabled'}>${fs.is_eligible ? 'Áp dụng' : 'Chưa đạt'}</button>
        </div>
      `).join('');
      freeshipBox.innerHTML = `
        <div class="svb-header" style="margin-bottom:0.5rem;">
          <span class="svb-freeship-label">${truckSvg} <span>${escHtml(fsData.context_label || 'Freeship theo món trong giỏ')}</span></span>
          <button type="button" class="svb-freeship-picker-link" onclick="openCartVoucherPicker()">Xem tất cả</button>
        </div>
        <div class="svb-fs-list">${rowsHtml}</div>
      `;
    } else {
      freeshipBox.className = 'svb-freeship-box';
      freeshipBox.innerHTML = `${truckSvg}<span>Chọn sản phẩm để xem gợi ý mã Freeship phù hợp.</span>`;
    }
  }
}

async function sendQtyUpdate(productId, newQty, inputEl, fallbackQty) {
  inputEl.value = newQty;
  try {
    const res = await fetch('<?= getUrl('api/cart.php') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'update', productId, qty: newQty })
    });
    const result = await res.json();
    if (result.success && result.data) {
      updateCartUI(result.data);
    } else {
      inputEl.value = fallbackQty;
      showCartToast(result.message || 'Không thể cập nhật số lượng.', 'error');
    }
  } catch (err) {
    console.error(err);
    inputEl.value = fallbackQty;
  }
}

async function changeItemQty(productId, delta) {
  const input = document.getElementById(`qty-input-${productId}`);
  if (!input) return;
  const currentQty = parseInt(input.value, 10) || 1;
  const newQty = currentQty + delta;
  if (newQty < 1) {
    showCartToast('Số lượng đặt tối thiểu là 1 phần.', 'warning');
    return;
  }
  if (newQty > MAX_CART_QTY) {
    showCartToast(`Số lượng đặt tối đa cho mỗi món là ${MAX_CART_QTY} phần.`, 'warning');
    return;
  }
  await sendQtyUpdate(productId, newQty, input, currentQty);
}

async function onManualQtyChange(productId, input) {
  const lastQty = parseInt(input.dataset.lastQty, 10) || 1;
  const raw = String(input.value || '').trim();
  let parsed = parseInt(raw, 10);

  if (!raw || isNaN(parsed) || parsed < 1) {
    showCartToast('Số lượng không hợp lệ, đã đặt lại tối thiểu 1 phần.', 'warning');
    parsed = 1;
  } else if (parsed > MAX_CART_QTY) {
    showCartToast(`Số lượng đặt tối đa cho mỗi món là ${MAX_CART_QTY} phần.`, 'warning');
    parsed = MAX_CART_QTY;
  }

  if (parsed === lastQty) {
    input.value = lastQty;
    return;
  }
  await sendQtyUpdate(productId, parsed, input, lastQty);
}

async function toggleSelectItem(productId, selected) {
  try {
    const res = await fetch('<?= getUrl('api/cart.php') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'toggle_select', productId, selected: !!selected })
    });
    const result = await res.json();
    if (result.success && result.data) {
      updateCartUI(result.data);
    }
  } catch (err) {
    console.error(err);
  }
}

async function toggleSelectAll(selected) {
  try {
    const res = await fetch('<?= getUrl('api/cart.php') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'select_all', selected: !!selected })
    });
    const result = await res.json();
    if (result.success && result.data) {
      updateCartUI(result.data);
    }
  } catch (err) {
    console.error(err);
  }
}

async function removeSelectedItems() {
  const checked = Array.from(document.querySelectorAll('.cart-item-checkbox:checked'));
  const productIds = checked.map(el => el.dataset.key).filter(Boolean);
  if (productIds.length === 0) {
    showCartToast('Vui lòng chọn ít nhất 1 món để xóa.', 'warning');
    return;
  }
  if (!confirm(`Bạn có chắc muốn xóa ${productIds.length} món đã chọn khỏi giỏ hàng?`)) return;

  try {
    const res = await fetch('<?= getUrl('api/cart.php') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'remove_selected', productIds })
    });
    const result = await res.json();
    if (result.success && result.data) {
      productIds.forEach(pid => {
        const row = document.getElementById(`cart-item-row-${pid}`);
        if (row) row.remove();
      });
      updateCartUI(result.data);
      showCartToast(`Đã xóa ${productIds.length} món đã chọn.`, 'success');
    }
  } catch (err) {
    console.error(err);
  }
}

function proceedToCheckout() {
  const checkedCount = document.querySelectorAll('.cart-item-checkbox:checked').length;
  if (checkedCount === 0) {
    showCartToast('Vui lòng chọn ít nhất 1 món để tiến hành thanh toán.', 'warning');
    return;
  }
  window.location.href = '<?= getUrl('checkout.php') ?>';
}

async function removeItem(productId) {
  if (!confirm('Bạn có chắc muốn xóa món này khỏi giỏ hàng?')) return;
  try {
    const res = await fetch('<?= getUrl('api/cart.php') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'remove', productId })
    });
    const result = await res.json();
    if (result.success && result.data) {
      const row = document.getElementById(`cart-item-row-${productId}`);
      if (row) {
        row.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
        row.style.opacity = '0';
        row.style.transform = 'translateX(20px)';
        setTimeout(() => {
          row.remove();
          updateCartUI(result.data);
        }, 250);
      } else {
        updateCartUI(result.data);
      }
    }
  } catch (err) {
    console.error(err);
  }
}

async function clearCart() {
  if (!confirm('Bạn có chắc muốn xóa toàn bộ giỏ hàng?')) return;
  try {
    const res = await fetch('<?= getUrl('api/cart.php') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'clear' })
    });
    const result = await res.json();
    if (result.success && result.data) {
      updateCartUI(result.data);
    }
  } catch (err) {
    console.error(err);
  }
}

async function applyCouponCode(code) {
  const cleanCode = String(code || '').trim();
  if (!cleanCode) return;
  try {
    const res = await fetch('<?= getUrl('api/cart.php') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'apply_coupon', code: cleanCode })
    });
    const result = await res.json();
    if (result.success && result.data) {
      updateCartUI(result.data);
      if (typeof UIComponents !== 'undefined' && UIComponents.showToast) {
        UIComponents.showToast(result.message || 'Đã áp dụng mã ưu đãi!', 'success');
      } else {
        alert(result.message || 'Đã áp dụng mã ưu đãi thành công!');
      }
    } else {
      alert(result.message || 'Không thể áp dụng mã ưu đãi này.');
    }
  } catch (err) {
    console.error(err);
    alert('Lỗi kết nối khi áp dụng mã ưu đãi.');
  }
}

async function applyCoupon() {
  const input = document.getElementById('cart-coupon-input');
  if (!input) return;
  const code = input.value.trim();
  if (!code) {
    alert('Vui lòng nhập mã giảm giá.');
    input.focus();
    return;
  }
  await applyCouponCode(code);
}

async function removeCoupon(slot = '') {
  try {
    const res = await fetch('<?= getUrl('api/cart.php') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'remove_coupon', slot })
    });
    const result = await res.json();
    if (result.success && result.data) {
      updateCartUI(result.data);
      if (typeof UIComponents !== 'undefined' && UIComponents.showToast) {
        UIComponents.showToast(result.message || 'Đã hủy áp dụng mã.', 'info');
      }
    }
  } catch (err) {
    console.error(err);
  }
}

async function fetchCartSummaryAndUpdate() {
  try {
    const res = await fetch('<?= getUrl('api/cart.php') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'get' })
    });
    const result = await res.json();
    if (result.success && result.data) {
      updateCartUI(result.data);
    }
  } catch (err) {
    console.error(err);
  }
}

function openCartVoucherPicker() {
  const subtotalText = document.getElementById('cart-subtotal')?.textContent || '0';
  const subtotal = parseInt(subtotalText.replace(/\D/g, ''), 10) || 0;
  if (typeof VoucherModal !== 'undefined') {
    VoucherModal.open({
      subtotal: subtotal,
      onApplied: function(data, msg) {
        fetchCartSummaryAndUpdate();
        if (typeof UIComponents !== 'undefined' && UIComponents.showToast) {
          UIComponents.showToast(msg || 'Đã áp dụng voucher thành công!', 'success');
        } else {
          alert(msg || 'Đã áp dụng voucher thành công!');
        }
      },
      onRemoved: function(data, msg) {
        fetchCartSummaryAndUpdate();
        if (typeof UIComponents !== 'undefined' && UIComponents.showToast) {
          UIComponents.showToast(msg || 'Đã hủy áp dụng voucher.', 'info');
        }
      }
    });
  }
}
</script>

<?php require_once ROOT_PATH . '/includes/voucher-modal.php'; ?>
<?php require_once ROOT_PATH . '/includes/footer.php'; ?>

