<?php
/**
 * FASTFOOD - Trang báo lỗi 404 (Không tìm thấy trang)
 */
http_response_code(404);
require_once __DIR__ . '/config/config.php';

$pageTitle = '404 - Không Tìm Thấy Trang - FASTFOOD';
$activeNav = '';
$extraCss  = ['css/pages.css'];

require_once ROOT_PATH . '/includes/header.php';
?>

<main class="container" style="padding: 3.5rem 1rem 5rem;">
  <div class="state-box" style="max-width: 620px; margin: 0 auto; padding: 3.5rem 2rem; border-radius: 20px; box-shadow: var(--shadow-md);">
    <div style="font-size: 5.5rem; font-weight: 900; line-height: 1; color: var(--primary-color); letter-spacing: -2px; margin-bottom: 0.75rem;">
      404
    </div>
    <div style="font-size: 2.5rem; margin-bottom: 0.75rem;">🍔</div>
    <h1 class="state-title" style="font-size: 1.5rem; margin-bottom: 0.75rem;">
      Oops! Không tìm thấy trang này
    </h1>
    <p class="state-desc" style="color: var(--text-muted); margin: 0 auto 2rem; max-width: 440px; line-height: 1.6;">
      Đường dẫn bạn truy cập có thể bị sai chính tả, đã bị xóa hoặc không còn tồn tại trên hệ thống FASTFOOD.
    </p>
    <div style="display: flex; justify-content: center; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
      <a href="<?= getUrl('index.php') ?>" class="btn btn-primary btn-lg">
        Về Trang Chủ
      </a>
      <a href="<?= getUrl('foods.php') ?>" class="btn btn-outline btn-lg">
        Xem Thực Đơn
      </a>
      <button type="button" onclick="history.back()" class="btn btn-outline btn-lg">
        Quay Lại
      </button>
    </div>
  </div>
</main>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
