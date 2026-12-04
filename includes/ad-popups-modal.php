<?php
/**
 * FASTFOOD - 2 Pop-up Quảng Cáo Sản Phẩm Dành Cho Tài Khoản Khách Hàng
 */
if (!function_exists('isLoggedIn') || !isLoggedIn() || !isCustomer()) {
    return;
}

// Không làm phiền khi khách đang ở trang thanh toán / checkout hoặc đang mở modal chào mừng bạn mới
$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
if (in_array($currentScript, ['checkout.php', 'payment.php', 'login.php', 'register.php'], true)) {
    return;
}
if (!empty($_SESSION['show_voucher_claim_modal']) || !empty($showWelcomeModal)) {
    return;
}

require_once ROOT_PATH . '/helpers/ad_popups.php';

try {
    $adDb = getDB();
    $adPayload = resolveActiveAdPopupsForCustomer($adDb);
} catch (Exception $e) {
    $adPayload = ['popups' => []];
}

if (empty($adPayload['popups'])) {
    return;
}

$adUser = currentUser();
$adClientConfig = [
    'userId'    => (int)($adUser['id'] ?? 0),
    'frequency' => $adPayload['frequency'] ?? 'session',
    'delayMs'   => (int)($adPayload['delay_ms'] ?? 1200),
    'popups'    => $adPayload['popups'],
];
?>
<link rel="stylesheet" href="<?= getAssetUrl('css/ad-popups.css') ?>?v=<?= @filemtime(ROOT_PATH . '/css/ad-popups.css') ?: '1' ?>">

<div class="ff-ad-popup-overlay" id="ff-ad-popup-overlay" role="dialog" aria-modal="true" aria-labelledby="ff-ad-popup-title" hidden>
  <div class="ff-ad-popup-card">
    <button type="button" class="ff-ad-popup-close" id="ff-ad-popup-close" aria-label="Đóng quảng cáo" title="Đóng">✕</button>

    <div class="ff-ad-popup-media">
      <img id="ff-ad-popup-img" src="" alt="Quảng cáo sản phẩm">
      <div class="ff-ad-popup-badges">
        <span class="ff-ad-popup-badge" id="ff-ad-popup-badge">HOT DEAL</span>
        <span class="ff-ad-popup-step" id="ff-ad-popup-step">Ưu đãi 1 / 2</span>
      </div>
      <span class="ff-ad-popup-discount-tag" id="ff-ad-popup-discount" style="display:none;">-20%</span>
    </div>

    <div class="ff-ad-popup-body">
      <h3 class="ff-ad-popup-title" id="ff-ad-popup-title"></h3>
      <p class="ff-ad-popup-subtitle" id="ff-ad-popup-subtitle"></p>

      <div class="ff-ad-popup-product-box" id="ff-ad-popup-product-box">
        <div class="ff-ad-popup-product-info">
          <div class="ff-ad-popup-product-cat" id="ff-ad-popup-product-cat">Món ngon đề xuất</div>
          <p class="ff-ad-popup-product-name" id="ff-ad-popup-product-name"></p>
        </div>
        <div class="ff-ad-popup-price-wrap">
          <span class="ff-ad-popup-price" id="ff-ad-popup-price"></span>
          <span class="ff-ad-popup-original-price" id="ff-ad-popup-original-price"></span>
        </div>
      </div>

      <div class="ff-ad-popup-actions">
        <a href="<?= getUrl('foods.php') ?>" class="ff-ad-popup-cta" id="ff-ad-popup-cta">
          <span>Đặt Món Ngay</span>
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
        </a>
        <div class="ff-ad-popup-secondary-row">
          <button type="button" class="ff-ad-popup-skip-btn" id="ff-ad-popup-mute-btn">Không hiển thị lại hôm nay</button>
          <button type="button" class="ff-ad-popup-next-btn" id="ff-ad-popup-next-btn" style="display:none;">Xem ưu đãi tiếp →</button>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
  window.FASTFOOD_AD_POPUPS = <?= json_encode($adClientConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="<?= getAssetUrl('js/ad-popups.js') ?>?v=<?= @filemtime(ROOT_PATH . '/js/ad-popups.js') ?: '1' ?>"></script>
