<?php
/**
 * FASTFOOD - Điểm Thưởng, Kho Voucher & Đặc Quyền Cấp Bậc
 * File: rewards.php
 */
require_once __DIR__ . '/config/config.php';
require_once ROOT_PATH . '/helpers/loyalty.php';
require_once ROOT_PATH . '/helpers/voucher.php';

requireLogin();

$currentUser = currentUser();
$userId = (int)$currentUser['id'];
$db = getDB();

$stmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    die("Không tìm thấy thông tin tài khoản.");
}

$tiers = getMembershipTiers();
$settings = getLoyaltySettings();
$pointRate = (float)($settings['point_to_vnd_rate'] ?? 100.0);

$currentTierCode = strtoupper($user['member_tier'] ?? 'BRONZE');
$currentTier = $tiers[$currentTierCode] ?? $tiers['BRONZE'];
$pointsBalance = (int)$user['points_balance'];
$pointsVndValue = $pointsBalance * $pointRate;

$voucherPackages = getVoucherPackages();
$walletVouchers = getUserWalletVouchers($userId);
$userCoupons = $walletVouchers;
$couponCount = count($userCoupons);
$pointHistory = getUserPointHistory($userId, 50);

$tabParam = strtolower(trim((string)($_GET['tab'] ?? 'vouchers')));
$tabParam = preg_replace('/^tab-/', '', $tabParam);
$activeTabId = match ($tabParam) {
    'tiers'   => 'tab-tiers',
    'history' => 'tab-history',
    default   => 'tab-vouchers',
};

$pageTitle = 'Điểm Thưởng & Đặc Quyền Thành Viên - FASTFOOD';
$activeNav = 'profile';
$cssVer = @filemtime(__DIR__ . '/css/profile.css') ?: '20261205';
$jsVer  = @filemtime(__DIR__ . '/js/profile.js') ?: '20261205';
$extraCss = ['css/pages.css', 'css/profile.css?v=' . $cssVer];
$extraJs  = ['js/profile.js?v=' . $jsVer];

require_once ROOT_PATH . '/includes/header.php';
?>

<div class="page-header-bar">
  <div class="container">
    <div class="breadcrumb">
      <a href="<?= getUrl('index.php') ?>">Trang chủ</a> <span>/</span>
      <a href="<?= getUrl('profile.php') ?>">Tài khoản</a> <span>/</span>
      <span>Điểm thưởng &amp; Đặc quyền</span>
    </div>
    <h1 class="page-title">Điểm Thưởng &amp; Đặc Quyền Thành Viên</h1>
  </div>
</div>

<main class="profile-dashboard-wrap">

  <!-- Tóm tắt nhanh hạng & điểm -->
  <div class="tier-tracker-card" style="margin-bottom: 1.5rem;">
    <div class="tracker-main-body">
      <div class="tracker-title-row" style="margin-bottom: 0.75rem;">
        <div class="tracker-heading-group">
          <div class="tracker-icon-badge" aria-hidden="true"><?= renderTierIconSvg($currentTierCode, 20) ?></div>
          <div>
            <h2 class="tracker-title">Ưu Đãi Thành Viên <?= escapeHtml($currentTier['tier_name']) ?></h2>
            <p class="tracker-subtitle">Đổi điểm lấy voucher, xem đặc quyền cấp bậc &amp; lịch sử điểm thưởng</p>
          </div>
        </div>
        <a href="<?= getUrl('profile.php') ?>" class="btn btn-outline btn-sm" style="white-space:nowrap;">
          ← Hồ sơ &amp; Hạng thành viên
        </a>
      </div>

      <div class="tracker-quick-stats" style="margin-bottom: 0;">
        <div class="stat-item">
          <div class="stat-item-label">Hạng Hiện Tại</div>
          <div class="stat-item-val has-tier-icon"><?= renderTierIconSvg($currentTierCode, 18) ?> <span><?= escapeHtml($currentTier['tier_name']) ?></span></div>
        </div>
        <div class="stat-item">
          <div class="stat-item-label">Điểm Khả Dụng</div>
          <div class="stat-item-val text-orange">
            <span class="js-user-points-balance" data-raw-points="<?= $pointsBalance ?>"><?= number_format($pointsBalance, 0, ',', '.') ?></span> pts
          </div>
        </div>
        <div class="stat-item">
          <div class="stat-item-label">Giá Trị Quy Đổi</div>
          <div class="stat-item-val"><span class="js-user-points-vnd">~ <?= number_format($pointsVndValue, 0, ',', '.') ?> đ</span></div>
        </div>
        <div class="stat-item">
          <div class="stat-item-label">Voucher Đang Có</div>
          <div class="stat-item-val"><span class="js-voucher-count"><?= $couponCount ?></span> mã</div>
        </div>
      </div>
    </div>
  </div>

  <!-- Thanh điều hướng 3 mục đã tách từ Hồ sơ -->
  <nav class="profile-tabs-nav" role="tablist">
    <button type="button" class="profile-tab-btn js-profile-tab <?= $activeTabId === 'tab-vouchers' ? 'active' : '' ?>" data-target="tab-vouchers" role="tab" aria-selected="<?= $activeTabId === 'tab-vouchers' ? 'true' : 'false' ?>">
      <span class="tab-nav-icon" aria-hidden="true">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
          <path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/>
          <path d="M13 5v2M13 17v2M13 11v2"/>
        </svg>
      </span>
      <span>Đổi Thưởng &amp; Kho Voucher</span>
    </button>
    <button type="button" class="profile-tab-btn js-profile-tab <?= $activeTabId === 'tab-tiers' ? 'active' : '' ?>" data-target="tab-tiers" role="tab" aria-selected="<?= $activeTabId === 'tab-tiers' ? 'true' : 'false' ?>">
      <span class="tab-nav-icon" aria-hidden="true">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
          <path d="M3 17l1.5-9 5 4.2L12 5l2.5 7.2 5-4.2L21 17H3z"/>
          <line x1="4" y1="20" x2="20" y2="20"/>
        </svg>
      </span>
      <span>Đặc Quyền Cấp Bậc</span>
    </button>
    <button type="button" class="profile-tab-btn js-profile-tab <?= $activeTabId === 'tab-history' ? 'active' : '' ?>" data-target="tab-history" role="tab" aria-selected="<?= $activeTabId === 'tab-history' ? 'true' : 'false' ?>">
      <span class="tab-nav-icon" aria-hidden="true">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
          <path d="M3 12a9 9 0 1 0 3-6.7L3 8"/>
          <path d="M3 3v5h5"/>
          <path d="M12 7v5l3 2"/>
        </svg>
      </span>
      <span>Lịch Sử Điểm Thưởng</span>
    </button>
  </nav>

  <!-- TAB 1: ĐỔI THƯỞNG & KHO VOUCHER -->
  <div id="tab-vouchers" class="profile-tab-pane js-profile-panel <?= $activeTabId === 'tab-vouchers' ? 'active' : '' ?>" role="tabpanel">
    <div class="reward-exchange-wrap">
      <div class="tab-section-header">
        <h2 class="tab-section-title">
          <span class="section-title-icon" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="9" cy="9" r="7"/>
              <path d="M16 9a7 7 0 1 1-7 7"/>
              <path d="M9 6v6M7 8h4"/>
            </svg>
          </span>
          <span>Sàn Đổi Điểm Thưởng Lấy Voucher</span>
        </h2>
        <p class="tab-section-subtitle">
          Quy đổi điểm thưởng tích lũy thành các mã giảm giá trực tiếp cho các đơn hàng tiếp theo.
          Số dư khả dụng: <strong class="text-orange"><span class="js-user-points-balance" data-raw-points="<?= $pointsBalance ?>"><?= number_format($pointsBalance, 0, ',', '.') ?></span> Điểm</strong>
          (~ <span class="js-user-points-vnd"><?= number_format($pointsVndValue, 0, ',', '.') ?> đ</span>).
        </p>
      </div>

      <div class="voucher-exchange-grid">
        <?php foreach ($voucherPackages as $pkgId => $pkg):
            $canAfford = ($pointsBalance >= $pkg['points_cost']);
            $pointsNeeded = max(0, $pkg['points_cost'] - $pointsBalance);
        ?>
          <div class="voucher-pkg-card <?= !$canAfford ? 'package-locked' : '' ?>">
            <div class="voucher-pkg-badge"><?= escapeHtml($pkg['badge']) ?></div>
            <div class="voucher-pkg-val"><?= number_format($pkg['discount_amount'], 0, ',', '.') ?> đ</div>
            <div class="voucher-pkg-price">Chi phí: <?= number_format($pkg['points_cost']) ?> điểm</div>
            <div class="voucher-pkg-desc"><?= escapeHtml($pkg['description']) ?></div>

            <button type="button"
                    class="btn-exchange js-exchange-voucher-btn <?= !$canAfford ? 'btn-disabled' : '' ?>"
                    data-package-id="<?= $pkgId ?>"
                    data-points-cost="<?= $pkg['points_cost'] ?>"
                    data-package-name="<?= escapeHtml($pkg['name']) ?>"
                    <?= !$canAfford ? 'disabled' : '' ?>>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/>
                <path d="M13 5v2M13 17v2"/>
              </svg>
              <span class="btn-text"><?= $canAfford ? 'Đổi Ngay' : 'Cần thêm ' . number_format($pointsNeeded) . ' điểm' ?></span>
            </button>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="my-vouchers-wrap">
      <div class="tab-section-header">
        <h2 class="tab-section-title">
          <span class="section-title-icon" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/>
              <path d="M13 5v2M13 17v2M13 11v2"/>
            </svg>
          </span>
          <span>Kho Voucher Của Tôi (<span class="js-voucher-count"><?= $couponCount ?></span>)</span>
        </h2>
        <p class="tab-section-subtitle">
          Danh sách mã ưu đãi độc quyền dành riêng cho bạn. Nhấn sao chép và áp dụng tại bước thanh toán.
        </p>
      </div>

      <div id="user-vouchers-container" class="active-vouchers-grid">
        <?php if (!empty($userCoupons)): ?>
          <?php foreach ($userCoupons as $coupon):
              $discountVal = (float)$coupon['discount_value'];
              $vType = $coupon['voucher_type'] ?? ($coupon['discount_type'] ?? 'percentage');
              $discountDisplay = $coupon['discount_display'] ?? (
                  $vType === 'percentage'
                      ? rtrim(rtrim(number_format($discountVal, 1), '0'), '.') . '%'
                      : ($vType === 'free_shipping' ? 'FREESHIP' : number_format($discountVal, 0, ',', '.') . 'đ')
              );
              $minOrder = (float)($coupon['min_order_value'] ?? 0);
              $endDate = !empty($coupon['effective_end_date']) ? date('d/m/Y', strtotime($coupon['effective_end_date'])) : (!empty($coupon['end_date']) ? date('d/m/Y', strtotime($coupon['end_date'])) : 'Không thời hạn');
              $typeBadge = $coupon['type_badge'] ?? 'Ưu Đãi';
              $isBirthday = !empty($coupon['is_birthday_voucher']) || (!empty($coupon['source']) && $coupon['source'] === 'birthday');
          ?>
            <div class="voucher-ticket">
              <div class="voucher-ticket-left">
                <div class="ticket-discount-tag"><?= $discountDisplay ?></div>
                <div class="ticket-discount-sub"><?= $typeBadge ?></div>
              </div>

              <div class="voucher-ticket-right">
                <div>
                  <div style="display:flex; align-items:center; gap:0.4rem; margin-bottom:0.25rem;">
                    <?php if ($isBirthday): ?>
                      <span style="background:#fef3c7; color:#b45309; font-weight:800; font-size:0.7rem; padding:0.15rem 0.45rem; border-radius:4px; display:inline-flex; align-items:center; gap:3px;"><?= ffIcon('cake', 12) ?> Sinh Nhật</span>
                    <?php endif; ?>
                    <span style="background:#ffedd5; color:#ea580c; font-weight:750; font-size:0.7rem; padding:0.15rem 0.45rem; border-radius:4px;"><?= $typeBadge ?></span>
                  </div>
                  <h4 class="ticket-title"><?= escapeHtml($coupon['title'] ?: 'Mã Ưu Đãi VIP FASTFOOD') ?></h4>
                  <div class="ticket-condition">
                    <?= $minOrder > 0 ? 'Đơn tối thiểu ' . number_format($minOrder, 0, ',', '.') . 'đ' : 'Áp dụng cho mọi đơn hàng' ?>
                  </div>
                </div>

                <div>
                  <?php
                    $isCouponUsed = !empty($coupon['is_used']);
                    $displayCouponCode = $isCouponUsed
                      ? str_repeat('x', max(8, strlen((string)$coupon['code'])))
                      : $coupon['code'];
                  ?>
                  <div class="ticket-code-row">
                    <span class="ticket-code-badge" <?= $isCouponUsed ? 'style="user-select:none; -webkit-user-select:none; background:#f1f5f9; color:#94a3b8; border-color:#cbd5e1;"' : '' ?>>
                      <?= $isCouponUsed ? ffIcon('lock', 12) . ' ' : '' ?><?= escapeHtml($displayCouponCode) ?>
                    </span>
                    <?php if (!$isCouponUsed): ?>
                      <button type="button" class="ticket-copy-btn js-copy-code" data-code="<?= escapeHtml($coupon['code']) ?>" title="Sao chép mã vào clipboard">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                          <rect x="9" y="9" width="13" height="13" rx="2" ry="2"/>
                          <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>
                        </svg>
                        <span class="copy-btn-text">Sao Chép</span>
                      </button>
                    <?php else: ?>
                      <span style="font-size:0.75rem; font-weight:750; color:#64748b; background:#f1f5f9; padding:0.25rem 0.55rem; border-radius:8px;">Đã dùng</span>
                    <?php endif; ?>
                  </div>
                  <div class="ticket-expiry-row">
                    <span>HSD: <?= $endDate ?></span>
                    <?php if (!$isCouponUsed): ?>
                      <a href="<?= getUrl('foods.php') ?>" style="color: var(--ff-primary); font-weight: 700; text-decoration: none;">Dùng ngay →</a>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="empty-vouchers-card js-no-vouchers" style="grid-column: 1 / -1;">
            <div class="empty-vouchers-icon" style="display:inline-flex; align-items:center; justify-content:center; width:56px; height:56px; border-radius:16px; background:#fff7ed; color:#ea580c; margin:0 auto 0.75rem;"><?= ffIcon('ticket', 28) ?></div>
            <h3 style="margin: 0 0 0.5rem; color: var(--ff-dark-slate); font-weight: 800;">Bạn chưa có mã voucher nào</h3>
            <p style="margin: 0 0 1.25rem;">Hãy dùng điểm thưởng tích lũy ở phía trên để đổi lấy các ưu đãi giảm giá hấp dẫn ngay hôm nay!</p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- TAB 2: ĐẶC QUYỀN CẤP BẬC -->
  <div id="tab-tiers" class="profile-tab-pane js-profile-panel <?= $activeTabId === 'tab-tiers' ? 'active' : '' ?>" role="tabpanel">
    <div class="tab-section-header">
      <h2 class="tab-section-title">
        <span class="section-title-icon" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 17l1.5-9 5 4.2L12 5l2.5 7.2 5-4.2L21 17H3z"/>
            <line x1="4" y1="20" x2="20" y2="20"/>
          </svg>
        </span>
        <span>Bảng Đặc Quyền Các Cấp Bậc Thành Viên</span>
      </h2>
      <p class="tab-section-subtitle">
        Càng tích lũy chi tiêu nhiều, bạn càng nhận được tỷ lệ nhân điểm thưởng cao và nhiều đặc quyền vượt trội.
      </p>
    </div>

    <div class="privileges-grid">
      <?php foreach ($tiers as $tCode => $tData):
          $isCurrent = ($currentTierCode === $tCode);
          $benefits = is_array($tData['benefits']) ? $tData['benefits'] : (json_decode($tData['benefits'] ?? '[]', true) ?: []);
          $minSpentFmt = (float)$tData['min_spent'] > 0
              ? 'Chi tiêu từ ' . number_format((float)$tData['min_spent'], 0, ',', '.') . 'đ'
              : 'Mặc định khi đăng ký';
      ?>
        <div class="privilege-card tier-card <?= $isCurrent ? 'active is-current current-tier tier-active' : '' ?>" data-tier-item data-is-current="<?= $isCurrent ? 'true' : 'false' ?>">
          <?php if ($isCurrent): ?>
            <div class="privilege-ribbon badge-current-tier">★ Hạng hiện tại</div>
          <?php endif; ?>

          <div class="privilege-card-top">
            <div class="privilege-icon tier-emblem-<?= escapeHtml(strtolower($tCode)) ?>">
              <?= renderTierIconSvg($tCode, 28) ?>
            </div>
            <h3 class="privilege-name"><?= escapeHtml($tData['tier_name']) ?></h3>
            <div class="privilege-spent"><?= $minSpentFmt ?></div>
            <div class="privilege-multiplier-badge">
              Tích lũy x<?= number_format((float)$tData['point_ratio'], 1) ?> điểm/10k
            </div>
          </div>

          <ul class="privilege-list">
            <?php foreach ($benefits as $bText): ?>
              <li>
                <span class="privilege-check-icon">✓</span>
                <span><?= escapeHtml($bText) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- TAB 3: LỊCH SỬ ĐIỂM THƯỞNG -->
  <div id="tab-history" class="profile-tab-pane js-profile-panel <?= $activeTabId === 'tab-history' ? 'active' : '' ?>" role="tabpanel">
    <div class="tab-section-header">
      <h2 class="tab-section-title">
        <span class="section-title-icon" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 12a9 9 0 1 0 3-6.7L3 8"/>
            <path d="M3 3v5h5"/>
            <path d="M12 7v5l3 2"/>
          </svg>
        </span>
        <span>Lịch Sử Tích Lũy &amp; Sử Dụng Điểm Thưởng</span>
      </h2>
      <p class="tab-section-subtitle">
        Theo dõi minh bạch toàn bộ các giao dịch biến động điểm thưởng gắn liền với đơn hàng và đổi voucher.
      </p>
    </div>

    <div class="points-history-card">
      <?php if (!empty($pointHistory)): ?>
        <div class="points-table-wrap">
          <table class="points-table">
            <thead>
              <tr>
                <th>Thời Gian</th>
                <th>Loại Giao Dịch</th>
                <th>Biến Động Điểm</th>
                <th>Nội Dung &amp; Ghi Chú</th>
                <th>Số Dư Sau</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pointHistory as $tx):
                  $pts = (int)$tx['points'];
                  $isPlus = ($pts > 0);
                  $type = $tx['transaction_type'];

                  $badgeMeta = match ($type) {
                      'EARN'            => ['class' => 'badge-earn',     'label' => '+ Tích điểm đơn hàng'],
                      'REDEEM_CHECKOUT' => ['class' => 'badge-checkout', 'label' => '- Trừ điểm thanh toán'],
                      'REDEEM_VOUCHER'  => ['class' => 'badge-voucher',  'label' => '- Đổi mã voucher'],
                      'REFUND_RESTORE'  => ['class' => 'badge-restore',  'label' => '+ Hoàn điểm đơn hủy'],
                      'REFUND_REVOKE'   => ['class' => 'badge-revoke',   'label' => '- Thu hồi điểm hoàn trả'],
                      default           => ['class' => 'badge-adjust',   'label' => '± Điều chỉnh'],
                  };
              ?>
                <tr>
                  <td><?= date('d/m/Y H:i', strtotime($tx['created_at'])) ?></td>
                  <td>
                    <span class="points-badge <?= $badgeMeta['class'] ?>"><?= $badgeMeta['label'] ?></span>
                  </td>
                  <td>
                    <span class="<?= $isPlus ? 'pts-val-plus' : 'pts-val-minus' ?>">
                      <?= $isPlus ? '+' . number_format($pts) : number_format($pts) ?>
                    </span>
                  </td>
                  <td>
                    <?= escapeHtml($tx['description']) ?>
                    <?php if (!empty($tx['order_code'])): ?>
                      <strong style="color: var(--ff-primary);">(#<?= escapeHtml($tx['order_code']) ?>)</strong>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="pts-balance-pill"><?= number_format((int)$tx['balance_after']) ?> pts</span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="points-mobile-stream" style="padding: 1rem;">
          <?php foreach ($pointHistory as $tx):
              $pts = (int)$tx['points'];
              $isPlus = ($pts > 0);
              $type = $tx['transaction_type'];
              $badgeMeta = match ($type) {
                  'EARN'            => ['class' => 'badge-earn',     'label' => '+ Tích điểm'],
                  'REDEEM_CHECKOUT' => ['class' => 'badge-checkout', 'label' => '- Thanh toán'],
                  'REDEEM_VOUCHER'  => ['class' => 'badge-voucher',  'label' => '- Đổi voucher'],
                  'REFUND_RESTORE'  => ['class' => 'badge-restore',  'label' => '+ Hoàn trả'],
                  'REFUND_REVOKE'   => ['class' => 'badge-revoke',   'label' => '- Thu hồi'],
                  default           => ['class' => 'badge-adjust',   'label' => '± Điều chỉnh'],
              };
          ?>
            <div class="points-mobile-card">
              <div class="points-mobile-top">
                <span class="points-badge <?= $badgeMeta['class'] ?>"><?= $badgeMeta['label'] ?></span>
                <span class="<?= $isPlus ? 'pts-val-plus' : 'pts-val-minus' ?>">
                  <?= $isPlus ? '+' . number_format($pts) : number_format($pts) ?>
                </span>
              </div>
              <div class="points-mobile-desc">
                <?= escapeHtml($tx['description']) ?>
              </div>
              <div class="points-mobile-bottom">
                <span><?= date('d/m/Y H:i', strtotime($tx['created_at'])) ?></span>
                <span>Số dư: <strong><?= number_format((int)$tx['balance_after']) ?> pts</strong></span>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

      <?php else: ?>
        <div style="padding: 3rem 1.5rem; text-align: center; color: var(--ff-muted-slate);">
          <div style="width:56px; height:56px; border-radius:16px; background:#f1f5f9; color:#64748b; display:inline-flex; align-items:center; justify-content:center; margin-bottom:0.75rem;"><?= ffIcon('history', 26) ?></div>
          <h3 style="color: var(--ff-dark-slate); font-weight: 700; margin: 0 0 0.5rem;">Chưa có giao dịch điểm nào</h3>
          <p style="margin: 0;">Các biến động tích lũy và đổi điểm của bạn sẽ được ghi nhận chi tiết tại đây.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

</main>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
