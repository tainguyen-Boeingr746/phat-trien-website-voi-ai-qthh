<?php
/**
 * FASTFOOD - Thực đơn món ăn (Foods Catalog)
 */
require_once __DIR__ . '/config/config.php';

$pageTitle = 'Thực Đơn Món Ăn - FASTFOOD';
$activeNav = 'foods';
$extraCss  = ['css/pages.css'];

$db = getDB();

// Lấy danh sách danh mục để hiển thị sidebar (loại bỏ trùng lặp, ưu tiên id >= 30)
$rawCategories = $db->query("SELECT * FROM categories WHERE is_active = 1 ORDER BY (id >= 30) DESC, display_order ASC, id ASC")->fetchAll();
$categories = [];
$seenCatNames = [];
foreach ($rawCategories as $cat) {
    $cleanName = mb_strtolower(trim($cat['name']), 'UTF-8');
    if (!isset($seenCatNames[$cleanName])) {
        $seenCatNames[$cleanName] = true;
        $categories[] = $cat;
    }
}
usort($categories, fn($a, $b) => ($a['display_order'] ?? 0) <=> ($b['display_order'] ?? 0));

// Lọc tham số tìm kiếm, danh mục & mức giá
$selectedCat = trim($_GET['category'] ?? 'all');
$search      = trim($_GET['search'] ?? '');
$sort        = trim($_GET['sort'] ?? 'default');
$priceRange  = trim($_GET['price'] ?? 'all');
$validPriceRanges = ['all', 'under-30', '30-60', '60-100', 'over-100'];
if (!in_array($priceRange, $validPriceRanges, true)) {
    $priceRange = 'all';
}

$buildFoodsUrl = static function (array $overrides = []) use ($selectedCat, $search, $sort, $priceRange): string {
    $q = [
        'category' => $overrides['category'] ?? $selectedCat,
        'search'   => $overrides['search'] ?? $search,
        'sort'     => $overrides['sort'] ?? $sort,
        'price'    => $overrides['price'] ?? $priceRange,
    ];
    $params = [];
    if ($q['category'] !== '' && $q['category'] !== 'all') $params['category'] = $q['category'];
    if ($q['search'] !== '') $params['search'] = $q['search'];
    if ($q['sort'] !== '' && $q['sort'] !== 'default') $params['sort'] = $q['sort'];
    if ($q['price'] !== '' && $q['price'] !== 'all') $params['price'] = $q['price'];
    return getUrl('foods.php' . (!empty($params) ? '?' . http_build_query($params) : ''));
};

$where = ["p.is_available = 1"];
$params = [];

if ($selectedCat && $selectedCat !== 'all') {
    $where[] = "(c.slug = ? OR c.id = ?)";
    $params[] = $selectedCat;
    $params[] = is_numeric($selectedCat) ? (int)$selectedCat : 0;
}

if ($search) {
    $where[] = "(p.name LIKE ? OR p.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$effectivePriceExpr = "COALESCE(NULLIF(p.discount_price, 0), p.base_price)";
if ($priceRange === 'under-30') {
    $where[] = "$effectivePriceExpr < 30000";
} elseif ($priceRange === '30-60') {
    $where[] = "$effectivePriceExpr >= 30000 AND $effectivePriceExpr <= 60000";
} elseif ($priceRange === '60-100') {
    $where[] = "$effectivePriceExpr > 60000 AND $effectivePriceExpr <= 100000";
} elseif ($priceRange === 'over-100') {
    $where[] = "$effectivePriceExpr > 100000";
}

$orderBy = "p.id DESC";
if ($sort === 'price-asc') {
    $orderBy = "COALESCE(NULLIF(p.discount_price, 0), p.base_price) ASC";
} elseif ($sort === 'price-desc') {
    $orderBy = "COALESCE(NULLIF(p.discount_price, 0), p.base_price) DESC";
} elseif ($sort === 'popular') {
    $orderBy = "p.is_featured DESC, p.id DESC";
} elseif ($sort === 'name') {
    $orderBy = "p.name ASC";
}

$sql = "SELECT p.*, r.name AS restaurant_name, c.name AS category_name, c.slug AS category_slug
        FROM products p
        LEFT JOIN restaurants r ON p.restaurant_id = r.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY $orderBy";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();
$totalCount = count($products);

require_once ROOT_PATH . '/includes/header.php';
?>

<!-- Page Header Bar -->
<div class="page-header-bar">
  <div class="container">
    <div class="breadcrumb">
      <a href="<?= getUrl('index.php') ?>">Trang chủ</a> <span>/</span> <span>Thực đơn</span>
    </div>
    <h1 class="page-title">Thực Đơn Món Ăn FASTFOOD</h1>
  </div>
</div>

<main class="container foods-page">
  <!-- Mobile Quick Category & Sort Chips (GrabFood style) -->
  <div class="foods-mobile-chips-bar" role="navigation" aria-label="Danh mục món ăn nhanh">
    <a href="<?= escapeHtml($buildFoodsUrl(['category' => 'all'])) ?>"
       class="foods-mobile-chip <?= $selectedCat === 'all' ? 'active' : '' ?>">Tất cả</a>
    <?php foreach ($categories as $cat):
      $val = $cat['slug'] ?: (string)$cat['id'];
      $isChecked = ($selectedCat === $val || $selectedCat == $cat['id']);
      $catHref = $buildFoodsUrl(['category' => $val]);
    ?>
      <a href="<?= escapeHtml($catHref) ?>" class="foods-mobile-chip <?= $isChecked ? 'active' : '' ?>">
        <?= escapeHtml($cat['name']) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php
    $sortChipList = [
      'default'    => 'Tất cả',
      'popular'    => 'Bán chạy',
      'price-asc'  => 'Giá thấp',
      'price-desc' => 'Giá cao',
      'name'       => 'A - Z',
    ];
    $priceOptions = [
      'all'      => 'Tất cả mức giá',
      'under-30' => 'Dưới 30.000đ',
      '30-60'    => '30.000đ – 60.000đ',
      '60-100'   => '60.000đ – 100.000đ',
      'over-100' => 'Trên 100.000đ',
    ];
  ?>
  <div class="foods-mobile-sort-bar" role="navigation" aria-label="Sắp xếp món ăn">
    <span class="foods-mobile-sort-label">Sắp xếp:</span>
    <?php foreach ($sortChipList as $sVal => $sLbl): ?>
      <a href="<?= escapeHtml($buildFoodsUrl(['sort' => $sVal])) ?>"
         class="foods-mobile-sort-chip <?= $sort === $sVal ? 'active' : '' ?>">
        <?= escapeHtml($sLbl) ?>
      </a>
    <?php endforeach; ?>
  </div>
  <div class="foods-mobile-sort-bar" role="navigation" aria-label="Lọc theo mức giá">
    <span class="foods-mobile-sort-label">Mức giá:</span>
    <?php foreach ($priceOptions as $pKey => $pLbl): ?>
      <a href="<?= escapeHtml($buildFoodsUrl(['price' => $pKey])) ?>"
         class="foods-mobile-sort-chip <?= $priceRange === $pKey ? 'active' : '' ?>">
        <?= escapeHtml($pLbl) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="layout-with-sidebar">
    
    <!-- Filter Sidebar -->
    <aside class="filter-sidebar">
      <h3 style="font-size:1.1rem; font-weight:800; margin-bottom:1.25rem;">Lọc Món Ăn</h3>

      <!-- Danh mục -->
      <div class="filter-group">
        <h4 class="filter-group-title">Danh Mục</h4>
        <label class="filter-checkbox-item">
          <input type="radio" name="f-cat" class="food-cat-filter" value="all" <?= $selectedCat === 'all' ? 'checked' : '' ?>
                 onchange="location.href='<?= escapeHtml($buildFoodsUrl(['category' => 'all'])) ?>'">
          <span>Tất cả danh mục</span>
        </label>
        <?php foreach ($categories as $cat): 
          $val = $cat['slug'] ?: (string)$cat['id'];
          $isChecked = ($selectedCat === $val || $selectedCat == $cat['id']);
        ?>
          <label class="filter-checkbox-item">
            <input type="radio" name="f-cat" class="food-cat-filter" value="<?= escapeHtml($val) ?>" <?= $isChecked ? 'checked' : '' ?>
                   onchange="location.href='<?= escapeHtml($buildFoodsUrl(['category' => $val])) ?>'">
            <span><?= escapeHtml($cat['name']) ?></span>
          </label>
        <?php endforeach; ?>
      </div>

      <!-- Lọc theo giá -->
      <div class="filter-group">
        <h4 class="filter-group-title">Mức Giá</h4>
        <?php foreach ($priceOptions as $pKey => $pLbl): ?>
          <label class="filter-checkbox-item">
            <input type="radio" name="f-price" class="food-price-filter" value="<?= escapeHtml($pKey) ?>" <?= $priceRange === $pKey ? 'checked' : '' ?>
                   onchange="location.href='<?= escapeHtml($buildFoodsUrl(['price' => $pKey])) ?>'">
            <span><?= escapeHtml($pLbl) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </aside>

    <!-- Main Content Area -->
    <div>
      <div class="content-top-toolbar">
        <form action="<?= getUrl('foods.php') ?>" method="GET" autocomplete="off" class="ff-search-suggest-host" style="flex:1; max-width:340px; display:flex; gap:0.5rem; position:relative;">
          <?php if ($selectedCat && $selectedCat !== 'all'): ?>
            <input type="hidden" name="category" value="<?= escapeHtml($selectedCat) ?>">
          <?php endif; ?>
          <?php if ($sort !== 'default'): ?>
            <input type="hidden" name="sort" value="<?= escapeHtml($sort) ?>">
          <?php endif; ?>
          <?php if ($priceRange !== 'all'): ?>
            <input type="hidden" name="price" value="<?= escapeHtml($priceRange) ?>">
          <?php endif; ?>
          <input type="text" name="search" id="food-search-input" class="form-control" 
                 placeholder="Tìm theo tên món hoặc mô tả..." value="<?= escapeHtml($search) ?>" autocomplete="off">
          <button type="submit" class="btn btn-primary btn-sm" style="padding:0.4rem 0.8rem;">Tìm</button>
        </form>

        <div style="display:flex; align-items:center; gap:1rem;">
          <span id="food-results-count" style="font-size:0.85rem; color:var(--text-muted); font-weight:600;">
            <?= $totalCount ?> món ăn
          </span>
          <select id="food-sort-select" class="form-control" style="width:auto; padding:0.5rem 1rem;" 
                  onchange="location.href='<?= escapeHtml($buildFoodsUrl(['sort' => '__SORT__'])) ?>'.replace('__SORT__', encodeURIComponent(this.value))">
            <option value="default" <?= $sort === 'default' ? 'selected' : '' ?>>Mặc định</option>
            <option value="price-asc" <?= $sort === 'price-asc' ? 'selected' : '' ?>>Giá: Thấp đến cao</option>
            <option value="price-desc" <?= $sort === 'price-desc' ? 'selected' : '' ?>>Giá: Cao đến thấp</option>
            <option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>Món nổi bật nhất</option>
            <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Tên: A-Z</option>
          </select>
        </div>
      </div>

      <!-- Foods Grid -->
      <?php if (empty($products)): ?>
        <div style="text-align:center; padding:4rem 1rem; color:var(--text-muted);">
          <div style="width:64px; height:64px; border-radius:18px; background:var(--primary-light); color:var(--primary-color); display:inline-flex; align-items:center; justify-content:center; margin-bottom:1rem;"><?= ffIcon('utensils', 30) ?></div>
          <h3>Không tìm thấy món ăn phù hợp</h3>
          <p>Thử tìm với từ khóa khác hoặc quay lại danh mục tất cả.</p>
          <a href="<?= getUrl('foods.php') ?>" class="btn btn-primary" style="margin-top:1rem;">Xem toàn bộ thực đơn</a>
        </div>
      <?php else: ?>
        <div class="grid grid-cols-3" id="foods-grid-container">
          <?php foreach ($products as $p): ?>
            <?= renderProductCard($p) ?>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

    </div>
  </div>
</main>

<script>
function toggleFavorite(productId, btn) {
  if (window.FavoritesManager) {
    window.FavoritesManager.toggle(productId, btn);
  } else {
    const isLiked = btn.classList.toggle('is-liked');
    if (!btn.querySelector('svg')) btn.textContent = isLiked ? '♥' : '♡';
  }
}

async function addToCart(productId) {
  if (window.UIComponents && !window.UIComponents.requireCustomerAuth('Vui lòng đăng nhập hoặc đăng ký tài khoản để mua hàng.')) {
    return;
  }
  try {
    const res = await fetch('<?= getUrl('api/cart.php') ?>', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'add', productId, qty: 1 })
    });
    const result = await res.json();
    if (res.status === 401) {
      if (window.UIComponents?.requireCustomerAuth) {
        window.UIComponents.requireCustomerAuth(result.message || 'Vui lòng đăng nhập hoặc đăng ký tài khoản để mua hàng.');
      } else {
        window.location.href = '<?= getUrl('login.php?redirect=') ?>' + encodeURIComponent(window.location.pathname + window.location.search);
      }
      return;
    }
    if (result.success) {
      if (window.UIComponents?.showToast) {
        window.UIComponents.showToast('Đã thêm món vào giỏ hàng!', 'success');
      } else {
        alert('Đã thêm món vào giỏ hàng!');
      }
      const badge = document.getElementById('nav-cart-badge');
      if (badge) {
        badge.textContent = result.data.totalCount;
        badge.style.display = result.data.totalCount > 0 ? 'flex' : 'none';
      }
    } else {
      alert(result.message || 'Không thể thêm món.');
    }
  } catch (err) {
    console.error(err);
  }
}
</script>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>

